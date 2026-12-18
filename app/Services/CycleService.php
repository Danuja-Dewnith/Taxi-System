<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivationLog;
use App\Models\CancelBill;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Models\VehicleRunCycle;
use Core\Database;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Turn cycle: lowest cycle number first, then lowest turn number.
 *
 * Lifecycle:
 *   1. Vehicle must be active (`vehicle.status = 'active'`, valid permit, active driver)
 *      and its turn must be active (`turn.is_active = 1`) to participate in the cycle.
 *   2. When a PAX bill is assigned to a turn, `turn.is_active` is set to `0` (inactive)
 *      inside the same transaction as the bill & run-cycle insert.
 *   3. When the vehicle returns and scans its RFID tag (or manual check-in fallback),
 *      eligibility is re-checked, `turn.is_active` is set back to `1` (active), and an
 *      `activation_log` row (`method = 'RFID'` / `'MANUAL'`) is recorded.
 *
 * vehicle_run_cycle (one new row per assignment, latest row = current state)
 *   vrc       last cycle whose turn this vehicle has used
 *   src       cycle used up by its latest special request
 *   src_count total special requests served
 *
 * A vehicle on a trip holds its place until the cycle ends. Missed cycles are
 * not carried over, so nobody collects several turns in a row.
 */
class CycleService
{
    /** Active, paid vehicle with an active turn (`turn.is_active = 1`) and active driver. */
    private const AVAILABLE = "
        FROM vehicle v
        JOIN turn t ON t.turn_id = v.turn_id AND t.is_active = 1
        JOIN driver d ON d.driver_id = v.driver_id AND d.status = 'active'
        JOIN vehicle_type vt ON vt.vehicle_type_id = v.vehicle_type_id
        LEFT JOIN vehicle_run_cycle r ON r.run_cycle_id =
            (SELECT MAX(x.run_cycle_id) FROM vehicle_run_cycle x
             WHERE x.vehicle_id = v.vehicle_id)
        WHERE v.status = 'active'
          AND (v.expiry_date IS NULL OR v.expiry_date >= CURDATE())";

    /**
     * Peek at the next vehicle in the normal turn queue without mutating state.
     *
     * @return array<string, mixed>|null
     */
    public function peekNext(): ?array
    {
        $db = $this->db();
        $cycle = $this->currentCycle($db);

        return $this->pick($db, $cycle);
    }

    /**
     * Pick the next vehicle, save the bill, advance the cycle, and mark the turn inactive together.
     *
     * @param callable(array, callable): int $issueBill receives the vehicle and a
     *        callback that must run inside the bill's database transaction
     * @return array{refNo: int, vehicle: array<string, mixed>, special: bool}
     */
    public function dispatch(string $capacity, string $actype, callable $issueBill, bool $specialRequest = false): array
    {
        return $this->locked(function (PDO $db) use ($capacity, $actype, $issueBill, $specialRequest): array {
            $cycle = $this->currentCycle($db);
            $next = $this->pick($db, $cycle);
            if ($next === null) {
                throw new DomainException('No vehicle is available right now.');
            }

            // Only filter by capacity when Special Request is explicitly enabled.
            $needCapacity = $specialRequest ? $capacity : null;
            $needAc = $actype === 'AC' ? $actype : null;

            $special = ($needCapacity !== null && $next['capacity'] !== $needCapacity)
                || ($needAc !== null && $next['actype'] !== $needAc);

            $vehicle = $special ? $this->pick($db, $cycle, $needCapacity, $needAc) : $next;
            if ($vehicle === null) {
                $wanted = implode(' ', array_filter([$needAc, $needCapacity]));
                throw new DomainException("No {$wanted} vehicle is available right now.");
            }

            $vrc = (int) $vehicle['effective_vrc'] + 1;
            $turnId = (int) $vehicle['turn_id'];
            $refNo = $issueBill($vehicle, static function () use ($vehicle, $turnId, $vrc, $special): void {
                VehicleRunCycle::recordCycle([
                    'vehicle_id' => (int) $vehicle['vehicle_id'],
                    'vrc'        => $vrc,
                    'src'        => $special ? $vrc : $vehicle['src'],
                    'src_count'  => (int) $vehicle['src_count'] + ($special ? 1 : 0),
                ]);
                Turn::setActive($turnId, 0);
            });

            return ['refNo' => $refNo, 'vehicle' => $vehicle, 'special' => $special];
        });
    }

    /**
     * Reactivate an inactive turn into the cycle (via RFID scan or manual check-in).
     * Re-checks vehicle status, driver status, and permit expiry before activating.
     *
     * @return array{
     *   already_active: bool,
     *   activation_id: ?int,
     *   turn_id: int,
     *   turn_no: string,
     *   registration_no: string,
     *   rfid_uid: ?string
     * }
     */
    public function activateTurn(int $turnId, string $operator, string $method = 'RFID'): array
    {
        return $this->locked(function (PDO $db) use ($turnId, $operator, $method): array {
            $stmt = $db->prepare(
                "SELECT t.turn_id, t.turn_no, t.turn_name, t.is_active,
                        v.vehicle_id, v.registration_no, v.rfid_uid,
                        v.status AS vehicle_status, v.expiry_date,
                        d.status AS driver_status
                 FROM turn t
                 LEFT JOIN vehicle v ON v.turn_id = t.turn_id
                 LEFT JOIN driver d ON d.driver_id = v.driver_id
                 WHERE t.turn_id = ?
                 ORDER BY v.vehicle_id DESC
                 LIMIT 1"
            );
            $stmt->execute([$turnId]);
            $row = $stmt->fetch();

            if (!$row) {
                throw new DomainException('Turn not found.');
            }

            $turnNo = Turn::displayNo($row, '#' . $turnId);
            if (empty($row['vehicle_id'])) {
                throw new DomainException("Turn {$turnNo} has no vehicle assigned.");
            }

            $plate = (string) ($row['registration_no'] ?? '');
            $rfidUid = isset($row['rfid_uid']) && $row['rfid_uid'] !== '' ? (string) $row['rfid_uid'] : null;
            $vehStatus = strtolower(trim((string) ($row['vehicle_status'] ?? '')));
            if ($vehStatus !== 'active') {
                throw new DomainException("Vehicle {$plate} ({$turnNo}) is {$vehStatus} and cannot enter the turn cycle.");
            }

            $expiry = trim((string) ($row['expiry_date'] ?? ''));
            if ($expiry !== '' && $expiry < date('Y-m-d')) {
                throw new DomainException("Vehicle {$plate} ({$turnNo}) permit expired on {$expiry} and cannot enter the turn cycle.");
            }

            $drvStatus = strtolower(trim((string) ($row['driver_status'] ?? '')));
            if ($drvStatus !== 'active') {
                throw new DomainException("Assigned driver for {$plate} ({$turnNo}) is {$drvStatus} and cannot enter the turn cycle.");
            }

            if ((int) ($row['is_active'] ?? 0) === 1) {
                return [
                    'already_active'  => true,
                    'activation_id'   => null,
                    'turn_id'         => $turnId,
                    'turn_no'         => $turnNo,
                    'registration_no' => $plate,
                    'rfid_uid'        => $rfidUid,
                ];
            }

            $cleanMethod = strtoupper(trim($method)) ?: 'RFID';
            $cleanOp = mb_substr(trim($operator) ?: 'operator', 0, 150);

            $db->beginTransaction();
            try {
                Turn::setActive($turnId, 1);
                $activationId = ActivationLog::create([
                    'turn_id'         => $turnId,
                    'activation_date' => date('Y-m-d'),
                    'activation_time' => date('H:i:s'),
                    'method'          => $cleanMethod,
                    'cycle'           => $this->currentCycle($db),
                    'operator'        => $cleanOp,
                ]);
                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            return [
                'already_active'  => false,
                'activation_id'   => $activationId,
                'turn_id'         => $turnId,
                'turn_no'         => $turnNo,
                'registration_no' => $plate,
                'rfid_uid'        => $rfidUid,
            ];
        });
    }

    /**
     * Resolve an RFID UID, turn number, or vehicle registration plate and reactivate its turn.
     *
     * @return array{
     *   already_active: bool,
     *   activation_id: ?int,
     *   turn_id: int,
     *   turn_no: string,
     *   registration_no: string,
     *   rfid_uid: ?string
     * }
     */
    public function activateByScanCode(string $scanCode, string $operator, string $method = 'RFID'): array
    {
        $clean = strtoupper(trim($scanCode));
        if ($clean === '') {
            throw new DomainException('Please scan a vehicle RFID tag or enter a turn number / plate.');
        }

        $byRfid = Vehicle::findByRfidUid($clean);
        if ($byRfid !== null) {
            $tId = (int) ($byRfid['turn_id'] ?? 0);
            if ($tId <= 0) {
                throw new DomainException('Vehicle ' . (string) ($byRfid['registration_no'] ?? $clean) . ' has no turn assigned.');
            }
            return $this->activateTurn($tId, $operator, $method);
        }

        $turn = Turn::findByScanCode($clean);
        if ($turn === null) {
            throw new DomainException("No vehicle or turn matched \"{$clean}\".");
        }

        return $this->activateTurn((int) $turn['turn_id'], $operator, $method);
    }

    /**
     * Place a newly registered vehicle at the back of the queue by seeding its initial
     * `vehicle_run_cycle` row at the current cycle (or highest active non-special vrc).
     * Must be called inside the caller's registration transaction when history already exists.
     */
    public function seedNewVehicle(int $vehicleId): void
    {
        if ($vehicleId <= 0) {
            return;
        }
        $db = $this->db();
        $hasHistory = $db->query('SELECT 1 FROM vehicle_run_cycle LIMIT 1')->fetchColumn();
        if ($hasHistory === false) {
            return;
        }

        $cycle = $this->currentCycle($db);
        $maxActiveVrc = $db->query(
            "SELECT MAX(r.vrc)
             FROM vehicle v
             JOIN vehicle_run_cycle r ON r.run_cycle_id = (
                 SELECT MAX(x.run_cycle_id) FROM vehicle_run_cycle x WHERE x.vehicle_id = v.vehicle_id
             )
             WHERE v.status = 'active'
               AND (r.src IS NULL OR r.src <> r.vrc)"
        )->fetchColumn();

        $seedVrc = max($cycle, (int) ($maxActiveVrc !== false && $maxActiveVrc !== null ? $maxActiveVrc : 0));
        VehicleRunCycle::recordCycle([
            'vehicle_id' => $vehicleId,
            'vrc'        => $seedVrc,
            'src'        => null,
            'src_count'  => 0,
        ]);
    }

    /**
     * Cancel a PAX bill, record the `cancelbill` row, and — if the bill's vehicle is still
     * inactive on this exact trip (no newer active bill for that turn) — reactivate its turn
     * and restore its previous `vehicle_run_cycle` snapshot so it does not lose its turn.
     *
     * @return array{
     *   refNo: int,
     *   turn_id: int,
     *   turn_no: string,
     *   turn_restored: bool,
     *   cycle_restored: bool,
     *   price: float
     * }
     */
    public function cancelBillAndRestoreTurn(int $refNo, string $operator, string $reason, ?string $approvedBy = null): array
    {
        if ($refNo <= 0) {
            throw new DomainException('Invalid bill reference number.');
        }

        return $this->locked(function (PDO $db) use ($refNo, $operator, $reason, $approvedBy): array {
            $stmt = $db->prepare('SELECT * FROM billdetail WHERE refNo = ? LIMIT 1');
            $stmt->execute([$refNo]);
            $bill = $stmt->fetch();
            if (!$bill) {
                throw new DomainException("Bill #{$refNo} was not found.");
            }

            if (strtoupper(trim((string) ($bill['CancelState'] ?? 'N'))) === 'Y') {
                throw new DomainException("Bill #{$refNo} is already cancelled.");
            }

            $turnId = (int) ($bill['turn_id'] ?? 0);
            $turnNo = '';
            $turnRestored = false;
            $cycleRestored = false;
            $cleanUser = mb_substr(trim($operator) ?: 'operator', 0, 50);
            $cleanOp = mb_substr(trim($operator) ?: 'operator', 0, 150);
            $cleanReason = trim($reason);
            $cleanApproved = $approvedBy !== null && trim($approvedBy) !== ''
                ? mb_substr(trim($approvedBy), 0, 150)
                : null;

            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE billdetail SET CancelState = 'Y' WHERE refNo = ? LIMIT 1");
                $upd->execute([$refNo]);

                CancelBill::record([
                    'refNo'       => $refNo,
                    'userId'      => $cleanUser,
                    'reason'      => $cleanReason,
                    'approved_by' => $cleanApproved,
                ]);

                if ($turnId > 0) {
                    $tStmt = $db->prepare('SELECT turn_id, turn_no, is_active FROM turn WHERE turn_id = ? LIMIT 1');
                    $tStmt->execute([$turnId]);
                    $turn = $tStmt->fetch();
                    if ($turn) {
                        $turnNo = Turn::displayNo($turn, '#' . $turnId);
                        $newerStmt = $db->prepare(
                            "SELECT MAX(refNo) FROM billdetail
                             WHERE turn_id = ? AND refNo <> ? AND COALESCE(CancelState, 'N') <> 'Y'"
                        );
                        $newerStmt->execute([$turnId, $refNo]);
                        $newerRef = $newerStmt->fetchColumn();
                        $isLatestTrip = ($newerRef === false || $newerRef === null || (int) $newerRef < $refNo);

                        if ($isLatestTrip && (int) ($turn['is_active'] ?? 0) === 0) {
                            // Restore the vehicle's prior cycle snapshot before reading currentCycle for the log.
                            $vStmt = $db->prepare('SELECT vehicle_id FROM vehicle WHERE turn_id = ? ORDER BY vehicle_id DESC LIMIT 1');
                            $vStmt->execute([$turnId]);
                            $vehicleId = (int) ($vStmt->fetchColumn() ?: 0);
                            if ($vehicleId > 0) {
                                $cStmt = $db->prepare(
                                    'SELECT run_cycle_id FROM vehicle_run_cycle WHERE vehicle_id = ? ORDER BY run_cycle_id DESC LIMIT 1'
                                );
                                $cStmt->execute([$vehicleId]);
                                $latestCycleId = (int) ($cStmt->fetchColumn() ?: 0);
                                if ($latestCycleId > 0) {
                                    $delStmt = $db->prepare('DELETE FROM vehicle_run_cycle WHERE run_cycle_id = ? LIMIT 1');
                                    $delStmt->execute([$latestCycleId]);
                                    $cycleRestored = $delStmt->rowCount() > 0;
                                }
                            }

                            Turn::setActive($turnId, 1);
                            ActivationLog::create([
                                'turn_id'         => $turnId,
                                'activation_date' => date('Y-m-d'),
                                'activation_time' => date('H:i:s'),
                                'method'          => 'CANCEL',
                                'cycle'           => $this->currentCycle($db),
                                'operator'        => $cleanOp,
                            ]);
                            $turnRestored = true;
                        }
                    }
                }

                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            return [
                'refNo'          => $refNo,
                'turn_id'        => $turnId,
                'turn_no'        => $turnNo,
                'turn_restored'  => $turnRestored,
                'cycle_restored' => $cycleRestored,
                'price'          => (float) ($bill['price'] ?? 0),
            ];
        });
    }

    /**
     * Record that a vehicle is back from its trip and reactivate its turn.
     *
     * @return int|null New activation_log ID, or null if the turn is already active.
     */
    public function checkIn(int $turnId, string $operator, string $method = 'MANUAL'): ?int
    {
        $result = $this->activateTurn($turnId, $operator, $method);

        return $result['already_active'] ? null : $result['activation_id'];
    }

    /** @return array<int, array<string, mixed>> Active vehicles whose turn is inactive (awaiting RFID). */
    public function onTrip(): array
    {
        $db = $this->db();
        return $db->query(
            "SELECT v.turn_id, t.turn_no, v.registration_no, v.rfid_uid,
                    b.refNo AS last_ref,
                    IF(b.bdate IS NOT NULL, TIMESTAMP(b.bdate, COALESCE(b.btime, '00:00:00')), t.updated_at) AS left_at
             FROM vehicle v
             JOIN turn t ON t.turn_id = v.turn_id AND t.is_active = 0
             LEFT JOIN billdetail b ON b.refNo = (
                 SELECT MAX(b2.refNo)
                 FROM billdetail b2
                 WHERE b2.turn_id = v.turn_id
                   AND COALESCE(b2.CancelState, 'N') <> 'Y'
             )
             WHERE v.status = 'active'
             ORDER BY left_at ASC, v.turn_id ASC"
        )->fetchAll();
    }

    /** Cycle number of the latest normal (not special) assignment. */
    private function currentCycle(PDO $db): int
    {
        $vrc = $db->query(
            "SELECT vrc FROM vehicle_run_cycle
             WHERE src IS NULL OR src <> vrc
             ORDER BY run_cycle_id DESC LIMIT 1"
        )->fetchColumn();

        return $vrc === false ? 1 : max(1, (int) $vrc);
    }

    /** @return array<string, mixed>|null */
    private function pick(PDO $db, int $cycle, ?string $capacity = null, ?string $actype = null): ?array
    {
        // A vehicle that missed whole cycles is owed only the current one.
        $floor = $cycle - 1;
        $sql = "SELECT v.vehicle_id, v.turn_id, v.registration_no, v.actype, vt.type_name, vt.capacity,
                       t.turn_no, r.src, COALESCE(r.src_count, 0) AS src_count,
                       GREATEST(COALESCE(r.vrc, 0), {$floor}) AS effective_vrc"
            . self::AVAILABLE;
        $params = [];
        if ($capacity !== null) {
            $sql .= " AND vt.capacity = ?";
            $params[] = $capacity;
        }
        if ($actype !== null) {
            $sql .= " AND v.actype = ?";
            $params[] = $actype;
        }
        // Turn codes look like T0001; compare their numbers.
        $sql .= " ORDER BY effective_vrc, CAST(REPLACE(t.turn_no, 'T', '') AS UNSIGNED), v.vehicle_id LIMIT 1";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch() ?: null;
    }

    private function db(): PDO
    {
        return Database::connection() ?? throw new RuntimeException('Database unavailable.');
    }

    /** Only one counter may assign or check in at a time. */
    private function locked(callable $work): mixed
    {
        $db = $this->db();
        if ((int) $db->query("SELECT GET_LOCK('taxi_dispatch', 5)")->fetchColumn() !== 1) {
            throw new DomainException('Another counter is assigning a vehicle. Please try again.');
        }
        try {
            return $work($db);
        } finally {
            $db->query("SELECT RELEASE_LOCK('taxi_dispatch')")->fetchColumn();
        }
    }
}
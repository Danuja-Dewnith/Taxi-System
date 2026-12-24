<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivationLog;
use App\Models\CancelBill;
use App\Models\MonthIncome;
use App\Models\MonthlyIncomeLimit;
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
        LEFT JOIN month_income mi ON mi.vehicle_id = v.vehicle_id AND mi.income_month = ?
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
        $monthlyCap = MonthlyIncomeLimit::currentLimit();

        return $this->pick($db, $cycle, null, null, null, $monthlyCap);
    }

    /**
     * Preview which vehicle `dispatch()` would assign for the selected request options
     * without acquiring locks or mutating database state.
     *
     * @return array{
     *   vehicle: ?array<string, mixed>,
     *   normalVehicle: ?array<string, mixed>,
     *   special: bool,
     *   error: ?string
     * }
     */
    public function peekDispatch(
        string $capacity = 'F0',
        string $actype = 'AC',
        bool $specialRequest = false,
        float $fareAmount = 0.0
    ): array {
        $db = $this->db();
        $cycle = $this->currentCycle($db);
        $monthlyCap = MonthlyIncomeLimit::currentLimit();
        $fareCheck = $fareAmount > 0.0 ? round($fareAmount, 2) : null;

        $normal = $this->pick($db, $cycle, null, null, $fareCheck, $monthlyCap);
        if ($normal === null) {
            $error = ($monthlyCap !== null && $this->pick($db, $cycle, null, null, null, null) !== null)
                ? 'No eligible vehicle is available under the monthly income limit (LKR ' . number_format($monthlyCap, 2) . ').'
                : 'No active vehicle available in queue.';

            return [
                'vehicle' => null,
                'normalVehicle' => null,
                'special' => false,
                'error' => $error,
            ];
        }

        $needCapacity = $specialRequest ? $capacity : null;
        $needAc = $actype === 'AC' ? $actype : null;

        $normalCap = strtoupper(trim((string) ($normal['capacity'] ?? '')));
        $normalAc = strtoupper(trim((string) ($normal['actype'] ?? '')));
        $special = ($needCapacity !== null && $normalCap !== $needCapacity)
            || ($needAc !== null && $normalAc !== $needAc);

        $vehicle = $special ? $this->pick($db, $cycle, $needCapacity, $needAc, $fareCheck, $monthlyCap) : $normal;
        if ($vehicle === null) {
            $wanted = implode(' ', array_filter([$needAc, $needCapacity]));
            $error = ($monthlyCap !== null && $this->pick($db, $cycle, $needCapacity, $needAc, null, null) !== null)
                ? "No {$wanted} vehicle is available under the monthly income limit (LKR " . number_format($monthlyCap, 2) . ').'
                : "No {$wanted} vehicle is available right now.";

            return [
                'vehicle' => null,
                'normalVehicle' => $normal,
                'special' => true,
                'error' => $error,
            ];
        }

        return [
            'vehicle' => $vehicle,
            'normalVehicle' => $normal,
            'special' => $special,
            'error' => null,
        ];
    }

    /**
     * Return the current fleet cycle number (latest normal non-special vrc).
     */
    public function currentCycleNumber(): int
    {
        return $this->currentCycle($this->db());
    }

    /**
     * Peek at the next eligible Special Request turn/vehicle for each active capacity (`F0`–`F3`) and `AC`.
     *
     * @return array<int, array{key: string, label: string, vehicle: ?array<string, mixed>}>
     */
    public function peekSpecialByCategory(): array
    {
        $db = $this->db();
        $cycle = $this->currentCycle($db);
        $monthlyCap = MonthlyIncomeLimit::currentLimit();

        $slots = [
            ['key' => 'F0', 'label' => 'F0', 'capacity' => 'F0', 'actype' => null],
            ['key' => 'F1', 'label' => 'F1', 'capacity' => 'F1', 'actype' => null],
            ['key' => 'F2', 'label' => 'F2', 'capacity' => 'F2', 'actype' => null],
            ['key' => 'F3', 'label' => 'F3', 'capacity' => 'F3', 'actype' => null],
            ['key' => 'AC', 'label' => 'AC', 'capacity' => null, 'actype' => 'AC'],
        ];

        $result = [];
        foreach ($slots as $slot) {
            $result[] = [
                'key' => $slot['key'],
                'label' => $slot['label'],
                'vehicle' => $this->pick($db, $cycle, $slot['capacity'], $slot['actype'], null, $monthlyCap),
            ];
        }

        return $result;
    }

    /**
     * Return the most recently dispatched Special Request turn (`src = vrc` in `vehicle_run_cycle`), or null.
     *
     * @return array<string, mixed>|null
     */
    public function latestSpecialTurn(): ?array
    {
        $db = $this->db();
        $row = $db->query(
            "SELECT r.run_cycle_id, r.vehicle_id, r.vrc, r.src, COALESCE(r.src_count, 0) AS src_count, r.recorded_at,
                    v.turn_id, v.registration_no, v.actype,
                    t.turn_no, vt.type_name, vt.capacity, d.name AS driver_name
             FROM vehicle_run_cycle r
             JOIN vehicle v ON v.vehicle_id = r.vehicle_id
             LEFT JOIN turn t ON t.turn_id = v.turn_id
             LEFT JOIN vehicle_type vt ON vt.vehicle_type_id = v.vehicle_type_id
             LEFT JOIN driver d ON d.driver_id = v.driver_id
             WHERE r.src IS NOT NULL AND r.src = r.vrc
             ORDER BY r.run_cycle_id DESC
             LIMIT 1"
        )->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Pick the next vehicle under the monthly income cap, save the bill, advance the cycle,
     * update `month_income`, and mark the turn inactive together.
     *
     * @param callable(array, callable): int $issueBill receives the vehicle and a
     *        callback that must run inside the bill's database transaction
     * @return array{refNo: int, vehicle: array<string, mixed>, special: bool}
     */
    public function dispatch(
        string $capacity,
        string $actype,
        callable $issueBill,
        bool $specialRequest = false,
        float $fareAmount = 0.0
    ): array {
        return $this->locked(function (PDO $db) use ($capacity, $actype, $issueBill, $specialRequest, $fareAmount): array {
            $cycle = $this->currentCycle($db);
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
            $fareCheck = $fareAmount > 0.0 ? round($fareAmount, 2) : null;

            $next = $this->pick($db, $cycle, null, null, $fareCheck, $monthlyCap);
            if ($next === null) {
                if ($monthlyCap !== null && $this->pick($db, $cycle, null, null, null, null) !== null) {
                    throw new DomainException(
                        'No eligible vehicle is available under the monthly income limit (LKR ' . number_format($monthlyCap, 2) . ').'
                    );
                }
                throw new DomainException('No vehicle is available right now.');
            }

            // Only filter by capacity when Special Request is explicitly enabled.
            $needCapacity = $specialRequest ? $capacity : null;
            $needAc = $actype === 'AC' ? $actype : null;

            $special = ($needCapacity !== null && $next['capacity'] !== $needCapacity)
                || ($needAc !== null && $next['actype'] !== $needAc);

            $vehicle = $special ? $this->pick($db, $cycle, $needCapacity, $needAc, $fareCheck, $monthlyCap) : $next;
            if ($vehicle === null) {
                $wanted = implode(' ', array_filter([$needAc, $needCapacity]));
                if ($monthlyCap !== null && $this->pick($db, $cycle, $needCapacity, $needAc, null, null) !== null) {
                    throw new DomainException(
                        "No {$wanted} vehicle is available under the monthly income limit (LKR " . number_format($monthlyCap, 2) . ').'
                    );
                }
                throw new DomainException("No {$wanted} vehicle is available right now.");
            }

            $vrc = (int) $vehicle['effective_vrc'] + 1;
            $turnId = (int) $vehicle['turn_id'];
            $vehicleId = (int) $vehicle['vehicle_id'];
            $billMonth = date('Y-m-01');

            $refNo = $issueBill($vehicle, static function () use ($vehicle, $vehicleId, $turnId, $vrc, $special, $fareAmount, $billMonth): void {
                VehicleRunCycle::recordCycle([
                    'vehicle_id' => $vehicleId,
                    'vrc'        => $vrc,
                    'src'        => $special ? $vrc : $vehicle['src'],
                    'src_count'  => (int) $vehicle['src_count'] + ($special ? 1 : 0),
                ]);
                Turn::setActive($turnId, 0);
                if ($fareAmount > 0.0) {
                    MonthIncome::addAmount($vehicleId, $fareAmount, $billMonth);
                }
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

            $vehicleId = (int) ($row['vehicle_id'] ?? 0);
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
            $vehMonthIncome = MonthIncome::currentForVehicle($vehicleId);
            $capReached = $monthlyCap !== null && $vehMonthIncome >= $monthlyCap;

            if ((int) ($row['is_active'] ?? 0) === 1) {
                return [
                    'already_active'  => true,
                    'activation_id'   => null,
                    'turn_id'         => $turnId,
                    'turn_no'         => $turnNo,
                    'registration_no' => $plate,
                    'rfid_uid'        => $rfidUid,
                    'cap_reached'     => $capReached,
                    'month_income'    => $vehMonthIncome,
                    'monthly_cap'     => $monthlyCap,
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
                'cap_reached'     => $capReached,
                'month_income'    => $vehMonthIncome,
                'monthly_cap'     => $monthlyCap,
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

            if (!(new ShiftSaleService())->isBillInOpenShift($bill)) {
                throw new DomainException("Bill #{$refNo} belongs to a closed shift and cannot be cancelled.");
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
                    $vLookup = $db->prepare('SELECT vehicle_id FROM vehicle WHERE turn_id = ? ORDER BY vehicle_id DESC LIMIT 1');
                    $vLookup->execute([$turnId]);
                    $billVehicleId = (int) ($vLookup->fetchColumn() ?: 0);
                    $billPrice = round((float) ($bill['price'] ?? 0.0), 2);
                    if ($billVehicleId > 0 && $billPrice > 0.0) {
                        $billMonth = MonthIncome::normalizeMonth((string) ($bill['bdate'] ?? ''));
                        MonthIncome::subtractAmount($billVehicleId, $billPrice, $billMonth);
                    }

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
                            if ($billVehicleId > 0) {
                                $cStmt = $db->prepare(
                                    'SELECT run_cycle_id FROM vehicle_run_cycle WHERE vehicle_id = ? ORDER BY run_cycle_id DESC LIMIT 1'
                                );
                                $cStmt->execute([$billVehicleId]);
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

    /**
     * Active vehicles whose current-month income has reached or exceeded the monthly benchmark.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cappedVehicles(): array
    {
        $cap = MonthlyIncomeLimit::currentLimit();
        if ($cap === null) {
            return [];
        }
        $db = $this->db();
        $stmt = $db->prepare(
            "SELECT v.vehicle_id, v.registration_no, t.turn_no, mi.amount AS month_income
             FROM vehicle v
             LEFT JOIN turn t ON t.turn_id = v.turn_id
             JOIN month_income mi ON mi.vehicle_id = v.vehicle_id AND mi.income_month = ?
             WHERE v.status = 'active' AND mi.amount >= ?
             ORDER BY mi.amount DESC, v.vehicle_id ASC"
        );
        $stmt->execute([date('Y-m-01'), $cap]);
        return $stmt->fetchAll();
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
    private function pick(
        PDO $db,
        int $cycle,
        ?string $capacity = null,
        ?string $actype = null,
        ?float $fareAmount = null,
        ?float $monthlyCap = null
    ): ?array {
        // A vehicle that missed whole cycles is owed only the current one.
        $floor = $cycle - 1;
        $sql = "SELECT v.vehicle_id, v.turn_id, v.registration_no, v.actype, vt.type_name, vt.capacity,
                       t.turn_no, d.name AS driver_name, r.src, COALESCE(r.src_count, 0) AS src_count,
                       COALESCE(mi.amount, 0) AS month_income,
                       GREATEST(COALESCE(r.vrc, 0), {$floor}) AS effective_vrc"
            . self::AVAILABLE;
        $params = [date('Y-m-01')];
        if ($monthlyCap !== null && $monthlyCap > 0.0) {
            if ($fareAmount !== null && $fareAmount > 0.0) {
                $sql .= " AND (COALESCE(mi.amount, 0) + ?) <= ?";
                $params[] = $fareAmount;
                $params[] = $monthlyCap;
            } else {
                $sql .= " AND COALESCE(mi.amount, 0) < ?";
                $params[] = $monthlyCap;
            }
        }
        if ($capacity !== null) {
            $sql .= " AND vt.capacity = ?";
            $params[] = $capacity;
        }
        if ($actype !== null) {
            $sql .= " AND v.actype = ?";
            $params[] = $actype;
        }
        $sql .= " ORDER BY effective_vrc ASC, v.vehicle_id ASC";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return null;
        }

        // Only vehicles tied at the lowest effective_vrc compete for the next dispatch slot.
        // Order them with Turn::compareTurnCodes(): all old-system turns (any format, natural order)
        // dispatch first, followed by new-owner TN turns (TN0001, TN0002, ...), then vehicle_id.
        $minVrc = (int) $rows[0]['effective_vrc'];
        $best = null;
        foreach ($rows as $row) {
            if ((int) $row['effective_vrc'] !== $minVrc) {
                break;
            }
            if ($best === null) {
                $best = $row;
                continue;
            }
            $cmp = Turn::compareTurnCodes($row['turn_no'] ?? '', $best['turn_no'] ?? '');
            if ($cmp < 0 || ($cmp === 0 && ((int) $row['vehicle_id']) < ((int) $best['vehicle_id']))) {
                $best = $row;
            }
        }

        return $best;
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
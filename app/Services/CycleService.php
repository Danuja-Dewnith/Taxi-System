<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivationLog;
use App\Models\VehicleRunCycle;
use Core\Database;
use DomainException;
use PDO;
use RuntimeException;

/**
 * Turn cycle: lowest cycle number first, then lowest turn number.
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
    /** Active, paid vehicle with a turn, and not currently out on a trip. */
    private const AVAILABLE = "
        FROM vehicle v
        JOIN turn t ON t.turn_id = v.turn_id AND t.is_active = 1
        JOIN vehicle_type vt ON vt.vehicle_type_id = v.vehicle_type_id
        LEFT JOIN vehicle_run_cycle r ON r.run_cycle_id =
            (SELECT MAX(x.run_cycle_id) FROM vehicle_run_cycle x
             WHERE x.vehicle_id = v.vehicle_id)
        WHERE v.status = 'active'
          AND (v.expiry_date IS NULL OR v.expiry_date >= CURDATE())
          AND NOT EXISTS (" . self::OPEN_TRIP . ")";

    /** A bill for this turn that has no check-in after it. */
    private const OPEN_TRIP = "
        SELECT 1 FROM billdetail b
        WHERE b.turn_id = v.turn_id
          AND b.bdate >= CURDATE() - INTERVAL 1 DAY
          AND COALESCE(b.CancelState, 'N') <> 'Y'
          AND NOT EXISTS (
              SELECT 1 FROM activation_log a
              WHERE a.turn_id = b.turn_id
                AND a.method <> 'PAYMENT'
                AND TIMESTAMP(a.activation_date, a.activation_time) >= TIMESTAMP(b.bdate, b.btime))";

    /**
     * Pick the next vehicle, save the bill and advance the cycle together.
     *
     * @param callable(array, callable): int $issueBill receives the vehicle and a
     *        callback that must run inside the bill's database transaction
     * @return array{refNo: int, vehicle: array<string, mixed>, special: bool}
     */
    public function dispatch(string $capacity, string $actype, callable $issueBill): array
    {
        return $this->locked(function (PDO $db) use ($capacity, $actype, $issueBill): array {
            $cycle = $this->currentCycle($db);
            $next = $this->pick($db, $cycle);
            if ($next === null) {
                throw new DomainException('No vehicle is available right now.');
            }

            // F0 and Non-AC can be served by any vehicle.
            $needCapacity = $capacity !== 'F0' ? $capacity : null;
            $needAc = $actype === 'AC' ? $actype : null;

            $special = ($needCapacity !== null && $next['capacity'] !== $needCapacity)
                || ($needAc !== null && $next['actype'] !== $needAc);

            $vehicle = $special ? $this->pick($db, $cycle, $needCapacity, $needAc) : $next;
            if ($vehicle === null) {
                throw new DomainException(trim("No {$needAc} {$needCapacity} vehicle is available right now."));
            }

            $vrc = (int) $vehicle['effective_vrc'] + 1;
            $refNo = $issueBill($vehicle, static function () use ($vehicle, $vrc, $special): void {
                VehicleRunCycle::recordCycle([
                    'vehicle_id' => (int) $vehicle['vehicle_id'],
                    'vrc'        => $vrc,
                    'src'        => $special ? $vrc : $vehicle['src'],
                    'src_count'  => (int) $vehicle['src_count'] + ($special ? 1 : 0),
                ]);
            });

            return ['refNo' => $refNo, 'vehicle' => $vehicle, 'special' => $special];
        });
    }

    /** Record that a vehicle is back from its trip. */
    public function checkIn(int $turnId, string $operator, string $method = 'MANUAL'): void
    {
        $this->locked(function (PDO $db) use ($turnId, $operator, $method): void {
            ActivationLog::create([
                'turn_id'         => $turnId,
                'activation_date' => date('Y-m-d'),
                'activation_time' => date('H:i:s'),
                'method'          => $method,
                'cycle'           => $this->currentCycle($db),
                'operator'        => $operator,
            ]);
        });
    }

    /** @return array<int, array<string, mixed>> Vehicles still out, oldest trip first. */
    public function onTrip(): array
    {
        $db = $this->db();
        return $db->query(
            "SELECT v.turn_id, t.turn_no, v.registration_no,
                    MIN(TIMESTAMP(b.bdate, b.btime)) AS left_at
             FROM vehicle v
             JOIN turn t ON t.turn_id = v.turn_id
             JOIN billdetail b ON b.turn_id = v.turn_id
             WHERE b.bdate >= CURDATE() - INTERVAL 1 DAY
               AND COALESCE(b.CancelState, 'N') <> 'Y'
               AND NOT EXISTS (
                   SELECT 1 FROM activation_log a
                   WHERE a.turn_id = b.turn_id AND a.method <> 'PAYMENT'
                     AND TIMESTAMP(a.activation_date, a.activation_time) >= TIMESTAMP(b.bdate, b.btime))
             GROUP BY v.turn_id, t.turn_no, v.registration_no
             ORDER BY left_at"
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
        $sql = "SELECT v.vehicle_id, v.turn_id, v.registration_no, v.actype, vt.capacity,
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
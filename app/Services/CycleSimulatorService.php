<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivationLog;
use App\Models\Driver;
use App\Models\MonthIncome;
use App\Models\MonthlyIncomeLimit;
use App\Models\Owner;
use App\Models\Turn;
use App\Models\Vehicle;
use App\Models\VehicleRunCycle;
use App\Models\VehicleType;
use Core\Database;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Live DB Cycle-Only Simulator Service.
 *
 * Reads the real `taxi_f` fleet/turn/cycle/income state and executes the real
 * `CycleService` turn-cycle operations (`vehicle_run_cycle`, `turn.is_active`,
 * `month_income`, `activation_log`, `monthlyincome`) without creating fake
 * `billdetail` rows or requiring an open shift.
 */
class CycleSimulatorService
{
    public const SIM_REMARK = '[SIMULATOR]';

    private const VALID_CAPACITIES = ['F0', 'F1', 'F2', 'F3'];
    private const VALID_AC_TYPES = ['AC', 'NON-AC'];

    private CycleService $cycleService;

    public function __construct(?CycleService $cycleService = null)
    {
        $this->cycleService = $cycleService ?? new CycleService();
    }

    /**
     * Load the complete live cycle snapshot from MySQL (`taxi_f`), including
     * the exact PHP-computed eligible dispatch order.
     *
     * @param array<int, array{run_cycle_id: int, fare: float, month: string, special: bool}> $sessionDispatches
     * @return array<string, mixed>
     */
    public function snapshot(array $sessionDispatches = []): array
    {
        $db = $this->db();
        $cycle = $this->cycleService->currentCycleNumber();
        $floor = $cycle - 1;
        $monthlyCap = MonthlyIncomeLimit::currentLimit();
        $monthStart = date('Y-m-01');
        $today = date('Y-m-d');

        $stmt = $db->prepare(
            "SELECT v.vehicle_id, v.turn_id, v.registration_no, v.rfid_uid, v.actype,
                    v.status AS vehicle_status, v.expiry_date, v.remark,
                    t.turn_no, t.turn_name, COALESCE(t.is_active, 0) AS turn_active,
                    vt.vehicle_type_id, vt.type_name, vt.capacity,
                    d.driver_id, d.name AS driver_name, d.status AS driver_status,
                    r.run_cycle_id AS latest_run_cycle_id, r.vrc, r.src, COALESCE(r.src_count, 0) AS src_count,
                    r.recorded_at AS last_cycle_at,
                    COALESCE(mi.amount, 0) AS month_income
             FROM vehicle v
             LEFT JOIN turn t ON t.turn_id = v.turn_id
             LEFT JOIN vehicle_type vt ON vt.vehicle_type_id = v.vehicle_type_id
             LEFT JOIN driver d ON d.driver_id = v.driver_id
             LEFT JOIN vehicle_run_cycle r ON r.run_cycle_id = (
                 SELECT MAX(x.run_cycle_id) FROM vehicle_run_cycle x WHERE x.vehicle_id = v.vehicle_id
             )
             LEFT JOIN month_income mi ON mi.vehicle_id = v.vehicle_id AND mi.income_month = ?
             ORDER BY v.vehicle_id ASC"
        );
        $stmt->execute([$monthStart]);
        $rawVehicles = $stmt->fetchAll();

        $vehicles = [];
        $eligible = [];
        $simulatedCount = 0;

        foreach ($rawVehicles as $row) {
            $vehicleId = (int) ($row['vehicle_id'] ?? 0);
            $turnId = !empty($row['turn_id']) ? (int) $row['turn_id'] : null;
            $hasTurn = $turnId !== null && $turnId > 0;
            $turnNo = $hasTurn
                ? Turn::displayNo(['turn_no' => $row['turn_no'] ?? '', 'turn_name' => $row['turn_name'] ?? ''], '#' . $turnId)
                : '—';

            $regNo = (string) ($row['registration_no'] ?? '');
            $remark = (string) ($row['remark'] ?? '');
            $isSimulated = stripos($regNo, 'SIM-') === 0 && strpos($remark, self::SIM_REMARK) !== false;
            if ($isSimulated) {
                $simulatedCount++;
            }

            $expiry = trim((string) ($row['expiry_date'] ?? ''));
            $permitExpired = $expiry !== '' && $expiry < $today;
            $vehStatus = strtolower(trim((string) ($row['vehicle_status'] ?? 'inactive')));
            $drvStatus = strtolower(trim((string) ($row['driver_status'] ?? 'inactive')));
            $turnActive = $hasTurn && (int) ($row['turn_active'] ?? 0) === 1;

            $vrc = $row['vrc'] !== null ? (int) $row['vrc'] : null;
            $src = $row['src'] !== null ? (int) $row['src'] : null;
            $srcCount = (int) ($row['src_count'] ?? 0);
            $effectiveVrc = max($vrc ?? 0, $floor);
            $monthIncome = round((float) ($row['month_income'] ?? 0.0), 2);
            $latestRunCycleId = $row['latest_run_cycle_id'] !== null ? (int) $row['latest_run_cycle_id'] : null;

            $sessionTrip = $sessionDispatches[$vehicleId] ?? null;
            if (
                is_array($sessionTrip)
                && $latestRunCycleId !== null
                && (int) ($sessionTrip['run_cycle_id'] ?? 0) !== $latestRunCycleId
            ) {
                $sessionTrip = null;
            }

            $item = [
                'vehicle_id'          => $vehicleId,
                'turn_id'             => $turnId,
                'has_turn'            => $hasTurn,
                'turn_no'             => $turnNo,
                'is_new_series'       => $hasTurn && Turn::isNewSeries($turnNo),
                'registration_no'     => $regNo,
                'rfid_uid'            => isset($row['rfid_uid']) && $row['rfid_uid'] !== '' ? (string) $row['rfid_uid'] : null,
                'type_name'           => (string) ($row['type_name'] ?? 'Taxi'),
                'capacity'            => strtoupper(trim((string) ($row['capacity'] ?? 'F0'))),
                'actype'              => strtoupper(trim((string) ($row['actype'] ?? 'NON-AC'))),
                'driver_id'           => (int) ($row['driver_id'] ?? 0),
                'driver_name'         => (string) ($row['driver_name'] ?? '—'),
                'driver_status'       => $drvStatus,
                'vehicle_status'      => $vehStatus,
                'expiry_date'         => $expiry !== '' ? $expiry : null,
                'permit_expired'      => $permitExpired,
                'turn_active'         => $turnActive,
                'vrc'                 => $vrc,
                'src'                 => $src,
                'src_count'           => $srcCount,
                'effective_vrc'       => $effectiveVrc,
                'month_income'        => $monthIncome,
                'latest_run_cycle_id' => $latestRunCycleId,
                'is_simulated'        => $isSimulated,
                'last_trip'           => (!$turnActive && is_array($sessionTrip))
                    ? [
                        'run_cycle_id' => (int) ($sessionTrip['run_cycle_id'] ?? 0),
                        'fare'         => round((float) ($sessionTrip['fare'] ?? 0.0), 2),
                        'special'      => !empty($sessionTrip['special']),
                    ]
                    : null,
            ];

            $vehicles[] = $item;

            // Exact CycleService::AVAILABLE + monthlyCap eligibility check
            $underCap = $monthlyCap === null || $monthlyCap <= 0.0 || $monthIncome < $monthlyCap;
            if (
                $hasTurn
                && $turnActive
                && $vehStatus === 'active'
                && $drvStatus === 'active'
                && !$permitExpired
                && $underCap
            ) {
                $eligible[] = $item;
            }
        }

        // Exact CycleService::pick() ordering using Turn::compareTurnCodes()
        usort($eligible, static function (array $a, array $b): int {
            if ($a['effective_vrc'] !== $b['effective_vrc']) {
                return $a['effective_vrc'] <=> $b['effective_vrc'];
            }
            $cmp = Turn::compareTurnCodes($a['turn_no'], $b['turn_no']);
            if ($cmp !== 0) {
                return $cmp;
            }
            return $a['vehicle_id'] <=> $b['vehicle_id'];
        });
        $eligibleOrder = array_map(static fn(array $v): int => (int) $v['vehicle_id'], $eligible);

        $historyRows = $db->query(
            "SELECT r.run_cycle_id, r.vehicle_id, r.vrc, r.src, COALESCE(r.src_count, 0) AS src_count, r.recorded_at,
                    v.registration_no, t.turn_no, t.turn_name
             FROM vehicle_run_cycle r
             JOIN vehicle v ON v.vehicle_id = r.vehicle_id
             LEFT JOIN turn t ON t.turn_id = v.turn_id
             ORDER BY r.run_cycle_id DESC
             LIMIT 30"
        )->fetchAll();

        $history = [];
        foreach ($historyRows as $hr) {
            $vrcVal = $hr['vrc'] !== null ? (int) $hr['vrc'] : null;
            $srcVal = $hr['src'] !== null ? (int) $hr['src'] : null;
            $isSpecialRow = $srcVal !== null && $vrcVal !== null && $srcVal === $vrcVal;
            $history[] = [
                'run_cycle_id'    => (int) ($hr['run_cycle_id'] ?? 0),
                'vehicle_id'      => (int) ($hr['vehicle_id'] ?? 0),
                'turn_no'         => Turn::displayNo(['turn_no' => $hr['turn_no'] ?? '', 'turn_name' => $hr['turn_name'] ?? ''], '—'),
                'registration_no' => (string) ($hr['registration_no'] ?? ''),
                'vrc'             => $vrcVal,
                'src'             => $srcVal,
                'src_count'       => (int) ($hr['src_count'] ?? 0),
                'recorded_at'     => (string) ($hr['recorded_at'] ?? ''),
                'event'           => $isSpecialRow ? 'SPECIAL' : 'NORMAL',
            ];
        }

        $vehicleTypes = [];
        foreach (VehicleType::activeTypes() as $vt) {
            $vehicleTypes[] = [
                'vehicle_type_id' => (int) ($vt['vehicle_type_id'] ?? 0),
                'type_name'       => (string) ($vt['type_name'] ?? ''),
                'capacity'        => strtoupper(trim((string) ($vt['capacity'] ?? 'F0'))),
            ];
        }

        return [
            'currentCycle'   => $cycle,
            'floor'          => $floor,
            'monthlyCap'     => $monthlyCap,
            'incomeMonth'    => $monthStart,
            'vehicles'       => $vehicles,
            'eligibleOrder'  => $eligibleOrder,
            'history'        => $history,
            'vehicleTypes'   => $vehicleTypes,
            'simulatedCount' => $simulatedCount,
            'serverTime'     => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Preview which vehicle the real `CycleService::peekDispatch()` selects.
     *
     * @return array<string, mixed>
     */
    public function previewDispatch(
        string $capacity = 'F0',
        string $actype = 'AC',
        bool $specialRequest = false,
        float $fareAmount = 0.0
    ): array {
        $cleanCap = $this->normalizeCapacity($capacity);
        $cleanAc = $this->normalizeAcType($actype);
        $cleanFare = max(0.0, round($fareAmount, 2));

        $cycle = $this->cycleService->currentCycleNumber();
        $res = $this->cycleService->peekDispatch($cleanCap, $cleanAc, $specialRequest, $cleanFare);

        $chosen = $res['vehicle'];
        $normal = $res['normalVehicle'];

        if ($chosen === null) {
            return [
                'ok'          => false,
                'cycle'       => $cycle,
                'special'     => (bool) $res['special'],
                'normalFront' => $this->formatPickRow($normal),
                'chosen'      => null,
                'newVrc'      => null,
                'fare'        => $cleanFare,
                'error'       => (string) ($res['error'] ?? 'No active vehicle available in queue.'),
            ];
        }

        return [
            'ok'          => true,
            'cycle'       => $cycle,
            'special'     => (bool) $res['special'],
            'normalFront' => $this->formatPickRow($normal),
            'chosen'      => $this->formatPickRow($chosen),
            'newVrc'      => (int) ($chosen['effective_vrc'] ?? 0) + 1,
            'fare'        => $cleanFare,
            'error'       => null,
        ];
    }

    /**
     * Execute a real cycle-only dispatch through `CycleService::dispatch()`:
     * inserts `vehicle_run_cycle`, sets `turn.is_active = 0`, and updates `month_income`
     * without inserting into `billdetail` / `passenger` or requiring an open shift.
     *
     * @return array<string, mixed>
     */
    public function dispatchCycleOnly(
        string $capacity = 'F0',
        string $actype = 'AC',
        bool $specialRequest = false,
        float $fareAmount = 0.0
    ): array {
        $cleanCap = $this->normalizeCapacity($capacity);
        $cleanAc = $this->normalizeAcType($actype);
        $cleanFare = max(0.0, round($fareAmount, 2));

        $db = $this->db();
        $cycleBefore = $this->cycleService->currentCycleNumber();
        $previewBefore = $this->cycleService->peekDispatch($cleanCap, $cleanAc, $specialRequest, $cleanFare);
        $normalFrontBefore = $this->formatPickRow($previewBefore['normalVehicle']);
        $insertedRow = null;

        $result = $this->cycleService->dispatch(
            $cleanCap,
            $cleanAc,
            static function (array $vehicle, callable $advanceCycle) use ($db, &$insertedRow): int {
                $db->beginTransaction();
                try {
                    $advanceCycle();
                    $latest = VehicleRunCycle::latestForVehicle((int) $vehicle['vehicle_id']);
                    $insertedRow = $latest;
                    $db->commit();
                    return (int) ($latest['run_cycle_id'] ?? 0);
                } catch (Throwable $error) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    throw $error;
                }
            },
            $specialRequest,
            $cleanFare
        );

        $cycleAfter = $this->cycleService->currentCycleNumber();
        $chosen = $result['vehicle'];

        return [
            'ok'          => true,
            'runCycleId'  => (int) $result['refNo'],
            'vehicle'     => $this->formatPickRow($chosen),
            'normalFront' => $normalFrontBefore ?? $this->formatPickRow($chosen),
            'special'     => (bool) $result['special'],
            'cycleBefore' => $cycleBefore,
            'cycleAfter'  => $cycleAfter,
            'effectiveVrc'=> (int) ($chosen['effective_vrc'] ?? 0),
            'fare'        => $cleanFare,
            'month'       => date('Y-m-01'),
            'row'         => $insertedRow !== null
                ? [
                    'run_cycle_id' => (int) ($insertedRow['run_cycle_id'] ?? 0),
                    'vehicle_id'   => (int) ($insertedRow['vehicle_id'] ?? 0),
                    'vrc'          => $insertedRow['vrc'] !== null ? (int) $insertedRow['vrc'] : null,
                    'src'          => $insertedRow['src'] !== null ? (int) $insertedRow['src'] : null,
                    'src_count'    => (int) ($insertedRow['src_count'] ?? 0),
                ]
                : null,
        ];
    }

    /**
     * Reactivate one on-trip vehicle via the real `CycleService::activateTurn()`.
     *
     * @return array<string, mixed>
     */
    public function checkInByVehicleId(int $vehicleId, string $operator): array
    {
        if ($vehicleId <= 0) {
            throw new DomainException('Invalid vehicle ID.');
        }

        $vehicle = Vehicle::findById($vehicleId);
        if ($vehicle === null) {
            throw new DomainException('Vehicle not found.');
        }

        $turnId = (int) ($vehicle['turn_id'] ?? 0);
        if ($turnId <= 0) {
            throw new DomainException('Vehicle has no turn assigned.');
        }

        $res = $this->cycleService->activateTurn($turnId, $operator, 'RFID');
        $res['vehicle_id'] = $vehicleId;
        $res['cycle'] = $this->cycleService->currentCycleNumber();

        return $res;
    }

    /**
     * Reactivate all eligible on-trip vehicles via `CycleService::activateTurn()`.
     *
     * @return array{activated: array<int, array<string, mixed>>, skipped: array<int, array{turn_no: string, error: string}>, cycle: int}
     */
    public function checkInAll(string $operator): array
    {
        $onTrip = $this->cycleService->onTrip();
        $activated = [];
        $skipped = [];

        foreach ($onTrip as $row) {
            $turnId = (int) ($row['turn_id'] ?? 0);
            if ($turnId <= 0) {
                continue;
            }
            $turnNo = (string) ($row['turn_no'] ?? ('#' . $turnId));
            try {
                $res = $this->cycleService->activateTurn($turnId, $operator, 'RFID');
                if (empty($res['already_active'])) {
                    $veh = Vehicle::findOneBy(['turn_id' => $turnId]);
                    $res['vehicle_id'] = $veh !== null ? (int) ($veh['vehicle_id'] ?? 0) : 0;
                    $activated[] = $res;
                }
            } catch (DomainException $e) {
                $skipped[] = [
                    'turn_no' => $turnNo,
                    'error'   => $e->getMessage(),
                ];
            }
        }

        return [
            'activated' => $activated,
            'skipped'   => $skipped,
            'cycle'     => $this->cycleService->currentCycleNumber(),
        ];
    }

    /**
     * Roll back an on-trip vehicle's latest `vehicle_run_cycle` row, refund the tracked
     * simulated fare (if dispatched in this session), and restore `turn.is_active = 1`.
     * Does not alter `billdetail` or `cancelbill`.
     *
     * @return array<string, mixed>
     */
    public function rollbackTrip(
        int $vehicleId,
        string $operator,
        float $refundFare = 0.0,
        ?string $refundMonth = null,
        ?int $expectedRunCycleId = null
    ): array {
        if ($vehicleId <= 0) {
            throw new DomainException('Invalid vehicle ID.');
        }

        return $this->locked(function (PDO $db) use ($vehicleId, $operator, $refundFare, $refundMonth, $expectedRunCycleId): array {
            $stmt = $db->prepare(
                "SELECT v.vehicle_id, v.turn_id, v.registration_no, t.turn_no, t.turn_name, t.is_active
                 FROM vehicle v
                 LEFT JOIN turn t ON t.turn_id = v.turn_id
                 WHERE v.vehicle_id = ?
                 LIMIT 1"
            );
            $stmt->execute([$vehicleId]);
            $row = $stmt->fetch();

            if (!$row) {
                throw new DomainException('Vehicle not found.');
            }

            $turnId = (int) ($row['turn_id'] ?? 0);
            if ($turnId <= 0) {
                throw new DomainException('Vehicle has no turn assigned.');
            }
            if ((int) ($row['is_active'] ?? 0) === 1) {
                throw new DomainException('Vehicle is already active in the queue (not on a trip).');
            }

            $turnNo = Turn::displayNo(['turn_no' => $row['turn_no'] ?? '', 'turn_name' => $row['turn_name'] ?? ''], '#' . $turnId);
            $cleanOp = mb_substr(trim($operator) ?: 'simulator', 0, 150);

            $deletedId = null;
            $refunded = 0.0;

            $db->beginTransaction();
            try {
                $latestStmt = $db->prepare(
                    'SELECT run_cycle_id FROM vehicle_run_cycle WHERE vehicle_id = ? ORDER BY run_cycle_id DESC LIMIT 1'
                );
                $latestStmt->execute([$vehicleId]);
                $latestId = (int) ($latestStmt->fetchColumn() ?: 0);

                if ($latestId > 0) {
                    $delStmt = $db->prepare('DELETE FROM vehicle_run_cycle WHERE run_cycle_id = ? LIMIT 1');
                    $delStmt->execute([$latestId]);
                    if ($delStmt->rowCount() > 0) {
                        $deletedId = $latestId;
                    }
                }

                // Only refund session-tracked simulated fare if the deleted cycle matches the simulated dispatch.
                if ($refundFare > 0.0 && ($expectedRunCycleId === null || $deletedId === $expectedRunCycleId)) {
                    MonthIncome::subtractAmount($vehicleId, $refundFare, $refundMonth);
                    $refunded = round($refundFare, 2);
                }

                Turn::setActive($turnId, 1);
                ActivationLog::create([
                    'turn_id'         => $turnId,
                    'activation_date' => date('Y-m-d'),
                    'activation_time' => date('H:i:s'),
                    'method'          => 'SIM_CANCEL',
                    'cycle'           => $this->cycleService->currentCycleNumber(),
                    'operator'        => $cleanOp,
                ]);

                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            $prior = VehicleRunCycle::latestForVehicle($vehicleId);

            return [
                'ok'           => true,
                'vehicle_id'   => $vehicleId,
                'turn_id'      => $turnId,
                'turn_no'      => $turnNo,
                'deleted_id'   => $deletedId,
                'refunded'     => $refunded,
                'restored_vrc' => $prior !== null && $prior['vrc'] !== null ? (int) $prior['vrc'] : null,
                'cycle'        => $this->cycleService->currentCycleNumber(),
            ];
        });
    }

    /**
     * Register a synthetic `[SIMULATOR]` owner/driver/turn/vehicle in MySQL and seed it
     * via the real `CycleService::seedNewVehicle($vehicleId)`.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function registerAndSeedVehicle(array $input): array
    {
        $series = strtolower(trim((string) ($input['series'] ?? 'new')));
        if (!in_array($series, ['new', 'existing'], true)) {
            $series = 'new';
        }
        $rawTurnNo = trim((string) ($input['turn_no'] ?? ''));
        $typeName = trim((string) ($input['type_name'] ?? 'Car'));
        $capacity = $this->normalizeCapacity((string) ($input['capacity'] ?? 'F0'));
        $actype = $this->normalizeAcType((string) ($input['actype'] ?? 'AC'));
        $typeIdInput = (int) ($input['vehicle_type_id'] ?? 0);

        $vehicleType = $typeIdInput > 0
            ? VehicleType::findById($typeIdInput)
            : VehicleType::findByTypeAndCapacity($typeName, $capacity, true);

        if ($vehicleType === null || (int) ($vehicleType['is_active'] ?? 0) !== 1) {
            throw new DomainException("Vehicle category {$typeName} ({$capacity}) was not found in vehicle_type.");
        }

        return $this->locked(function (PDO $db) use ($series, $rawTurnNo, $vehicleType, $actype): array {
            if ($series === 'new') {
                $turnNo = Turn::nextNewTurnCode();
            } else {
                if (!Turn::isValidOldTurnNo($rawTurnNo)) {
                    throw new DomainException('Enter a valid Old-System turn number (1–20 chars, not TN+digits).');
                }
                $turnNo = Turn::normalizeOldTurnNo($rawTurnNo);
                if (Turn::findByTurnNo($turnNo) !== null) {
                    throw new DomainException("Turn {$turnNo} already exists in the database.");
                }
            }

            $seq = max(1001, ((int) ($db->query('SELECT COALESCE(MAX(vehicle_id), 0) FROM vehicle')->fetchColumn() ?: 0)) + 1001);
            $plate = '';
            $rfid = '';
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $candPlate = 'SIM-' . ($seq + $attempt);
                $candRfid = 'RFID-SIM-' . ($seq + $attempt);
                if (Vehicle::findByRegistrationNo($candPlate) === null && Vehicle::findByRfidUid($candRfid) === null) {
                    $plate = $candPlate;
                    $rfid = $candRfid;
                    break;
                }
            }
            if ($plate === '') {
                throw new RuntimeException('Could not generate a unique simulated vehicle plate.');
            }

            $token = strtoupper(bin2hex(random_bytes(4)));
            $ownerNic = 'SIMOWN' . $token;
            $driverNic = 'SIMDRV' . $token;
            $today = date('Y-m-d');
            $nextYear = date('Y-m-d', strtotime('+1 year'));

            $db->beginTransaction();
            try {
                $ownerId = Owner::createOwner([
                    'name'       => 'Sim Owner ' . $turnNo,
                    'nic_number' => $ownerNic,
                    'address'    => 'Simulator Test Record',
                    'contact'    => '+94 70 000 0000',
                    'status'     => 'active',
                    'remark'     => self::SIM_REMARK,
                ]);

                $driverId = Driver::createDriver([
                    'owner_id'   => $ownerId,
                    'name'       => ($series === 'new' ? 'Sim New Driver ' : 'Sim Old Driver ') . $turnNo,
                    'nic_number' => $driverNic,
                    'address'    => 'Simulator Test Record',
                    'contact'    => '+94 70 000 0001',
                    'status'     => 'active',
                    'remark'     => self::SIM_REMARK,
                ]);

                $turnId = Turn::createTurn([
                    'turn_no'   => $turnNo,
                    'turn_name' => $turnNo,
                    'is_active' => 1,
                ]);

                $vehicleId = Vehicle::createVehicle([
                    'registration_no'   => $plate,
                    'rfid_uid'          => $rfid,
                    'actype'            => $actype,
                    'vehicle_type_id'   => (int) $vehicleType['vehicle_type_id'],
                    'owner_id'          => $ownerId,
                    'driver_id'         => $driverId,
                    'turn_id'           => $turnId,
                    'status'            => 'active',
                    'active_date'       => $today,
                    'expiry_date'       => $nextYear,
                    'registration_date' => $today,
                    'area'              => 'R',
                    'remark'            => self::SIM_REMARK,
                ]);

                // Call the real CycleService::seedNewVehicle() inside the registration transaction
                $this->cycleService->seedNewVehicle($vehicleId);

                $seeded = VehicleRunCycle::latestForVehicle($vehicleId);
                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            return [
                'ok'              => true,
                'vehicle_id'      => $vehicleId,
                'turn_id'         => $turnId,
                'turn_no'         => $turnNo,
                'registration_no' => $plate,
                'type_name'       => (string) ($vehicleType['type_name'] ?? ''),
                'capacity'        => strtoupper((string) ($vehicleType['capacity'] ?? 'F0')),
                'actype'          => $actype,
                'seed_vrc'        => $seeded !== null && $seeded['vrc'] !== null ? (int) $seeded['vrc'] : null,
                'run_cycle_id'    => $seeded !== null ? (int) ($seeded['run_cycle_id'] ?? 0) : null,
            ];
        });
    }

    /**
     * Toggle vehicle status (`active` / `suspended`) for cycle eligibility checks.
     *
     * @return array{vehicle_id: int, turn_no: string, status: string}
     */
    public function setVehicleStatus(int $vehicleId, string $status): array
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, ['active', 'suspended', 'inactive'], true)) {
            throw new DomainException('Invalid vehicle status.');
        }

        $vehicle = Vehicle::findById($vehicleId);
        if ($vehicle === null) {
            throw new DomainException('Vehicle not found.');
        }

        Vehicle::setStatus($vehicleId, $clean);
        $turn = !empty($vehicle['turn_id']) ? Turn::findById((int) $vehicle['turn_id']) : null;

        return [
            'vehicle_id' => $vehicleId,
            'turn_no'    => Turn::displayNo($turn, (string) ($vehicle['registration_no'] ?? ('#' . $vehicleId))),
            'status'     => $clean,
        ];
    }

    /**
     * Toggle assigned driver status (`active` / `inactive` / `suspended`) for cycle eligibility checks.
     *
     * @return array{vehicle_id: int, driver_id: int, turn_no: string, status: string}
     */
    public function setDriverStatus(int $vehicleId, string $status): array
    {
        $clean = strtolower(trim($status));
        if (!in_array($clean, ['active', 'inactive', 'suspended'], true)) {
            throw new DomainException('Invalid driver status.');
        }

        $vehicle = Vehicle::findById($vehicleId);
        if ($vehicle === null) {
            throw new DomainException('Vehicle not found.');
        }

        $driverId = (int) ($vehicle['driver_id'] ?? 0);
        if ($driverId <= 0) {
            throw new DomainException('No driver is linked to this vehicle.');
        }

        Driver::setStatus($driverId, $clean);
        $turn = !empty($vehicle['turn_id']) ? Turn::findById((int) $vehicle['turn_id']) : null;

        return [
            'vehicle_id' => $vehicleId,
            'driver_id'  => $driverId,
            'turn_no'    => Turn::displayNo($turn, (string) ($vehicle['registration_no'] ?? ('#' . $vehicleId))),
            'status'     => $clean,
        ];
    }

    /**
     * Expire or renew a vehicle's permit (`vehicle.expiry_date`).
     *
     * @return array{vehicle_id: int, turn_no: string, expired: bool, expiry_date: string}
     */
    public function setPermitState(int $vehicleId, bool $expired): array
    {
        $vehicle = Vehicle::findById($vehicleId);
        if ($vehicle === null) {
            throw new DomainException('Vehicle not found.');
        }

        $newDate = $expired
            ? date('Y-m-d', strtotime('-1 day'))
            : date('Y-m-d', strtotime('+1 year'));

        Vehicle::updateVehicle($vehicleId, ['expiry_date' => $newDate]);
        $turn = !empty($vehicle['turn_id']) ? Turn::findById((int) $vehicle['turn_id']) : null;

        return [
            'vehicle_id'  => $vehicleId,
            'turn_no'     => Turn::displayNo($turn, (string) ($vehicle['registration_no'] ?? ('#' . $vehicleId))),
            'expired'     => $expired,
            'expiry_date' => $newDate,
        ];
    }

    /**
     * Clear a vehicle's current-month income (`month_income.amount = 0.00`).
     *
     * @return array{vehicle_id: int, turn_no: string, income_month: string}
     */
    public function resetVehicleIncome(int $vehicleId): array
    {
        $vehicle = Vehicle::findById($vehicleId);
        if ($vehicle === null) {
            throw new DomainException('Vehicle not found.');
        }

        $month = date('Y-m-01');
        $db = $this->db();
        $stmt = $db->prepare(
            'UPDATE `month_income` SET `amount` = 0.00 WHERE `vehicle_id` = ? AND `income_month` = ? LIMIT 1'
        );
        $stmt->execute([$vehicleId, $month]);

        $turn = !empty($vehicle['turn_id']) ? Turn::findById((int) $vehicle['turn_id']) : null;

        return [
            'vehicle_id'   => $vehicleId,
            'turn_no'      => Turn::displayNo($turn, (string) ($vehicle['registration_no'] ?? ('#' . $vehicleId))),
            'income_month' => $month,
        ];
    }

    /**
     * Update the global monthly income benchmark (`monthlyincome.value`). Pass 0 to disable.
     *
     * @return array{monthlyCap: ?float}
     */
    public function setBenchmark(float $amount): array
    {
        $clean = round(max(0.0, $amount), 2);
        MonthlyIncomeLimit::setLimit($clean);

        return [
            'monthlyCap' => MonthlyIncomeLimit::currentLimit(),
        ];
    }

    /**
     * Remove synthetic `[SIMULATOR]` vehicles (and their owner/driver/turn/cycle/income rows)
     * created via mid-cycle test registration, skipping any tied to real bills or complaints.
     *
     * @return array{deleted: int, skipped: int}
     */
    public function cleanupSimulatedVehicles(): array
    {
        return $this->locked(function (PDO $db): array {
            $rows = $db->query(
                "SELECT v.vehicle_id, v.turn_id, v.driver_id, v.owner_id
                 FROM vehicle v
                 WHERE v.registration_no LIKE 'SIM-%'
                   AND v.remark = '[SIMULATOR]'"
            )->fetchAll();

            if ($rows === []) {
                return ['deleted' => 0, 'skipped' => 0];
            }

            $deleted = 0;
            $skipped = 0;

            $billCheck = $db->prepare('SELECT 1 FROM billdetail WHERE turn_id = ? LIMIT 1');
            $complaintCheck = $db->prepare('SELECT 1 FROM taxicomplaint_table WHERE turn_id = ? LIMIT 1');
            $delCycle = $db->prepare('DELETE FROM vehicle_run_cycle WHERE vehicle_id = ?');
            $delIncome = $db->prepare('DELETE FROM month_income WHERE vehicle_id = ?');
            $delAct = $db->prepare('DELETE FROM activation_log WHERE turn_id = ?');
            $delVehicle = $db->prepare('DELETE FROM vehicle WHERE vehicle_id = ? LIMIT 1');
            $delTurn = $db->prepare('DELETE FROM turn WHERE turn_id = ? LIMIT 1');
            $delDriver = $db->prepare('DELETE FROM driver WHERE driver_id = ? LIMIT 1');
            $delOwner = $db->prepare('DELETE FROM owner WHERE owner_id = ? LIMIT 1');

            $db->beginTransaction();
            try {
                foreach ($rows as $r) {
                    $vehicleId = (int) $r['vehicle_id'];
                    $turnId = !empty($r['turn_id']) ? (int) $r['turn_id'] : 0;
                    $driverId = (int) $r['driver_id'];
                    $ownerId = (int) $r['owner_id'];

                    if ($turnId > 0) {
                        $billCheck->execute([$turnId]);
                        if ($billCheck->fetchColumn() !== false) {
                            $skipped++;
                            continue;
                        }
                        $complaintCheck->execute([$turnId]);
                        if ($complaintCheck->fetchColumn() !== false) {
                            $skipped++;
                            continue;
                        }
                    }

                    $delCycle->execute([$vehicleId]);
                    $delIncome->execute([$vehicleId]);
                    if ($turnId > 0) {
                        $delAct->execute([$turnId]);
                    }
                    $delVehicle->execute([$vehicleId]);
                    if ($turnId > 0) {
                        $delTurn->execute([$turnId]);
                    }
                    $delDriver->execute([$driverId]);
                    $delOwner->execute([$ownerId]);
                    $deleted++;
                }

                $db->commit();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }

            return ['deleted' => $deleted, 'skipped' => $skipped];
        });
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    private function formatPickRow(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }

        return [
            'vehicle_id'      => (int) ($row['vehicle_id'] ?? 0),
            'turn_id'         => (int) ($row['turn_id'] ?? 0),
            'turn_no'         => (string) ($row['turn_no'] ?? ''),
            'registration_no' => (string) ($row['registration_no'] ?? ''),
            'type_name'       => (string) ($row['type_name'] ?? 'Taxi'),
            'capacity'        => strtoupper(trim((string) ($row['capacity'] ?? 'F0'))),
            'actype'          => strtoupper(trim((string) ($row['actype'] ?? 'NON-AC'))),
            'driver_name'     => (string) ($row['driver_name'] ?? '—'),
            'effective_vrc'   => (int) ($row['effective_vrc'] ?? 0),
            'src'             => $row['src'] !== null ? (int) $row['src'] : null,
            'src_count'       => (int) ($row['src_count'] ?? 0),
            'month_income'    => round((float) ($row['month_income'] ?? 0.0), 2),
        ];
    }

    private function normalizeCapacity(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        return in_array($clean, self::VALID_CAPACITIES, true) ? $clean : 'F0';
    }

    private function normalizeAcType(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        return in_array($clean, self::VALID_AC_TYPES, true) ? $clean : 'AC';
    }

    private function db(): PDO
    {
        return Database::connection() ?? throw new RuntimeException('Database unavailable.');
    }

    /** Coordinate writes under the same MySQL advisory lock used by `CycleService`. */
    private function locked(callable $work): mixed
    {
        $db = $this->db();
        if ((int) $db->query("SELECT GET_LOCK('taxi_dispatch', 5)")->fetchColumn() !== 1) {
            throw new DomainException('Another counter is updating the turn cycle. Please try again.');
        }
        try {
            return $work($db);
        } finally {
            $db->query("SELECT RELEASE_LOCK('taxi_dispatch')")->fetchColumn();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivationLog;
use App\Models\BillDetail;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\DriverPayment;
use App\Models\Owner;
use App\Models\Pasenger;
use App\Models\Turn;
use App\Models\UserAccount;
use App\Models\UserActivityLog;
use App\Models\Vehicle;
use App\Models\VehiclePayments;
use App\Models\VehicleType;
use App\Services\BillPricing;
use App\Services\CycleService;
use Core\Controller;
use Core\Database;
use Core\Security;
use DateTimeImmutable;
use PDOException;
use RuntimeException;
use DomainException;

class OperatorController extends Controller
{
    public function dashboard(): void
    {
        $operator = $this->requireRole('operator');

        $rawName = trim((string) ($operator['name'] ?? $operator['username'] ?? 'Operator'));
        $firstName = explode(' ', $rawName)[0] ?: $rawName;
        $initials = $this->buildInitials($rawName);

        $hour = (int) date('G');
        $greeting = $hour < 12 ? 'Good Morning' : ($hour < 17 ? 'Good Afternoon' : 'Good Evening');

        $recentBills = [];
        $passengerMap = [];
        $activationLogs = [];
        $turnNameMap = [];
        $activeVehicles = 0;
        $totalVehicles = 0;
        $totalDrivers = 0;
        $totalBillsCount = 0;

        try {
            $recentBills = BillDetail::recent(25);
            $totalBillsCount = BillDetail::countAll();
            $activeVehicles = Vehicle::countActive();
            $totalVehicles = Vehicle::countAll();
            $totalDrivers = Driver::countAll();

            foreach (Turn::allTurns() as $t) {
                $tId = (int) ($t['turn_id'] ?? 0);
                if ($tId > 0) {
                    $turnNameMap[$tId] = Turn::displayNo($t, '#' . $tId);
                }
            }

            $refNos = array_values(array_map(
                static fn(array $b): int => (int) ($b['refNo'] ?? 0),
                $recentBills
            ));
            $passengerMap = Pasenger::mapByRefNos($refNos);
            $activationLogs = ActivationLog::recent(5);
        } catch (PDOException|RuntimeException $exception) {
            // Render gracefully with empty metrics if operational tables are unavailable.
        }

        $todayIso = date('Y-m-d');
        $weekCutoff = date('Y-m-d', strtotime('-6 days'));
        $monthPrefix = date('Y-m');

        $todayRev = 0.0;
        $weekRev = 0.0;
        $monthRev = 0.0;
        $totalRev = 0.0;
        $todayCount = 0;
        $pendingCount = 0;

        $bills = [];
        $dateOptionsMap = [];
        $dailyBuckets = [];
        for ($i = 6; $i >= 0; $i--) {
            $iso = date('Y-m-d', strtotime("-{$i} days"));
            $label = $i === 0 ? 'Today' : date('D', strtotime($iso));
            $dailyBuckets[$iso] = ['label' => $label, 'pax' => 0.0, 'other' => 0.0];
        }

        foreach ($recentBills as $row) {
            $refNo = (int) ($row['refNo'] ?? 0);
            $price = (float) ($row['price'] ?? 0.0);
            $bdate = (string) ($row['bdate'] ?? '');
            $btime = substr((string) ($row['btime'] ?? '00:00:00'), 0, 8);
            $billType = strtoupper(trim((string) ($row['BillType'] ?? 'CASH')));
            $cancelled = strtoupper(trim((string) ($row['CancelState'] ?? 'N'))) === 'Y';

            $opType = $billType === 'VOUCHER'
                ? 'Sale End'
                : ($billType === 'CARD' ? 'Registration' : 'PAX Bill');
            $status = $cancelled ? 'Pending' : 'Completed';

            if (!$cancelled) {
                $totalRev += $price;
                if ($bdate === $todayIso) {
                    $todayRev += $price;
                    $todayCount++;
                }
                if ($bdate >= $weekCutoff && $bdate <= $todayIso) {
                    $weekRev += $price;
                }
                if ($bdate !== '' && strpos($bdate, $monthPrefix) === 0) {
                    $monthRev += $price;
                }
                if (isset($dailyBuckets[$bdate])) {
                    if ($opType === 'PAX Bill') {
                        $dailyBuckets[$bdate]['pax'] += $price;
                    } else {
                        $dailyBuckets[$bdate]['other'] += $price;
                    }
                }
            } else {
                $pendingCount++;
            }

            $ts = strtotime(trim($bdate . ' ' . $btime));
            $when = $ts !== false ? date('d M Y, h:i A', $ts) : ($bdate !== '' ? $bdate : date('d M Y, h:i A'));
            $dateKey = substr($when, 0, 11);
            if ($dateKey !== '') {
                $dateOptionsMap[$dateKey] = true;
            }

            $tId = (int) ($row['turn_id'] ?? 0);
            $turnLabel = $tId > 0 ? ($turnNameMap[$tId] ?? ('#' . $tId)) : '-';
            $pax = $passengerMap[$refNo] ?? null;
            $paxName = $pax !== null && trim((string) ($pax['passenger_name'] ?? '')) !== ''
                ? (string) $pax['passenger_name']
                : ('Turn ' . $turnLabel . ' · ' . (string) ($row['DesNO'] ?? ''));

            $bills[] = [
                'BL-' . $refNo,
                $paxName,
                $opType,
                $when,
                $price,
                $status,
            ];
        }

        // Normalize 7-day chart bars to 10–95% heights
        $maxBucket = 0.0;
        foreach ($dailyBuckets as $bucket) {
            $maxBucket = max($maxBucket, $bucket['pax'], $bucket['other']);
        }
        $chart = [];
        foreach ($dailyBuckets as $bucket) {
            $paxPct = $maxBucket > 0 ? (int) max(8, round(($bucket['pax'] / $maxBucket) * 95)) : 12;
            $otherPct = $maxBucket > 0 ? (int) max(8, round(($bucket['other'] / $maxBucket) * 95)) : 8;
            $chart[] = [$bucket['label'], $paxPct, $otherPct];
        }

        // Build Live Activity Feed from activation_log + recent bills
        $activity = [];
        foreach ($activationLogs as $log) {
            $tId = (int) ($log['turn_id'] ?? 0);
            $turnLabel = $tId > 0 ? ($turnNameMap[$tId] ?? ('#' . $tId)) : '-';
            $method = (string) ($log['method'] ?? 'RFID');
            $dateStr = trim(((string) ($log['activation_date'] ?? '')) . ' ' . ((string) ($log['activation_time'] ?? '')));
            $activity[] = [
                "Turn {$turnLabel} activated via {$method}",
                $dateStr !== '' ? $dateStr : 'Recently',
                'Recorded',
                $method === 'RFID' ? 'green' : 'blue',
            ];
        }
        if ($activity === []) {
            foreach (array_slice($bills, 0, 5) as [$id, $ref, $type, $when, , $status]) {
                $activity[] = [
                    "{$id} · {$ref} ({$type})",
                    $when,
                    $status,
                    $status === 'Completed' ? 'green' : 'orange',
                ];
            }
        }

        $stats = [
            [
                'label' => 'Total Bills Issued',
                'value' => number_format($totalBillsCount),
                'sub' => $todayCount . ' issued today',
                'subTone' => 'blue',
                'tone' => 'blue',
                'icon' => 'file',
            ],
            [
                'label' => 'Active Fleet',
                'value' => $activeVehicles . ' / ' . $totalVehicles,
                'sub' => $totalDrivers . ' registered drivers',
                'subTone' => 'green',
                'tone' => 'green',
                'icon' => 'clip',
            ],
            [
                'label' => 'Cancelled / Pending',
                'value' => number_format($pendingCount),
                'sub' => $pendingCount > 0 ? 'Requires review' : 'All clear',
                'subTone' => 'muted',
                'tone' => 'orange',
                'icon' => 'cal',
            ],
            [
                'label' => 'Recent Revenue',
                'value' => 'LKR ' . number_format($totalRev, 0),
                'sub' => 'From active bills',
                'subTone' => 'green',
                'tone' => 'yellow',
                'icon' => 'cash',
            ],
        ];

        $revenue = [
            'today' => 'LKR ' . number_format($todayRev, 2),
            'week' => 'LKR ' . number_format($weekRev, 2),
            'month' => 'LKR ' . number_format($monthRev > 0 ? $monthRev : $totalRev, 2),
        ];

        $this->render('operator/dashboard', [
            'title' => 'Operator Dashboard',
            'name' => $rawName,
            'firstName' => $firstName,
            'initials' => $initials,
            'role' => 'ASA Operator',
            'greeting' => $greeting,
            'today' => date('D, d M Y'),
            'time' => date('h:i A'),
            'unread' => $pendingCount,
            'stats' => $stats,
            'bills' => $bills,
            'dateOptions' => array_keys($dateOptionsMap),
            'revenue' => $revenue,
            'chart' => $chart,
            'activity' => $activity,
        ], null);
    }

    /**
     * Issue Bill to PAX: recent bills list + "Create PAX Bill" pop-up.
     */
    public function paxBill(): void
    {
        $operator = $this->requireRole('operator');

        $bills = [];
        $passengersByRef = [];
        $destinations = [];
        $turns = [];
        $onTrip = [];
        $nextVehicle = null;
        $dbError = null;


        try {
            $destinations = Destination::allDestinations();
            $turns = Turn::allTurns();
            $cycleService = new CycleService();
            $onTrip = $cycleService->onTrip();
            $nextVehicle = $this->formatNextVehicle($cycleService->peekNext());
            $bills = BillDetail::recent(100);
            $passengersByRef = Pasenger::groupByRefNos(array_map(
                static fn(array $b): int => (int) ($b['refNo'] ?? 0),
                $bills
            ));
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Bills could not be loaded: ' . $exception->getMessage();
        }

        $destNames = [];
        foreach ($destinations as $d) {
            $code = trim((string) ($d['desNO'] ?? ''));
            if ($code !== '') {
                $destNames[$code] = (string) ($d['name'] ?? $code);
            }
        }

        $turnLabels = [];
        foreach ($turns as $t) {
            $tId = (int) ($t['turn_id'] ?? 0);
            if ($tId > 0) {
                $turnLabels[$tId] = Turn::displayNo($t, '#' . $tId);
            }
        }

        $today = date('Y-m-d');
        $stats = ['bills' => 0, 'revenue' => 0.0, 'passengers' => 0, 'cancelled' => 0];
        foreach ($bills as $b) {
            if ((string) ($b['bdate'] ?? '') !== $today) {
                continue;
            }
            if (strtoupper((string) ($b['CancelState'] ?? 'N')) === 'Y') {
                $stats['cancelled']++;
                continue;
            }
            $stats['bills']++;
            $stats['revenue'] += (float) ($b['price'] ?? 0);
            $stats['passengers'] += (int) ($b['NoOfPassenger'] ?? 0);
        }

        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $openCreate = strpos($requestUri, '/pax-bill/create') !== false
            || (isset($_GET['modal']) && $_GET['modal'] === 'create');

        $this->render('operator/pax_bill', $this->operatorHeaderMeta($operator) + [
            'title' => 'Issue Bill to PAX',
            'activeNav' => 'pax',
            'bills' => $bills,
            'passengersByRef' => $passengersByRef,
            'destinations' => $destinations,
            'destNames' => $destNames,
            'turns' => $turns,
            'turnLabels' => $turnLabels,
            'onTrip' => $onTrip,
            'nextVehicle' => $nextVehicle,
            'stats' => $stats,
            'dbError' => $dbError,
            'openCreate' => $openCreate,
            'pricing' => [
                'f3' => BillPricing::F3_SURCHARGE,
                'drop' => BillPricing::EXTRA_DROP_RATE,
                'mile' => BillPricing::EXTRA_MILE_RATE,
                'maxPassengers' => BillPricing::MAX_PASSENGERS,
            ],
        ], null);
    }

    /**
     * JSON: peek at the next available vehicle in the normal turn queue.
     */
    public function nextPaxVehicle(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        try {
            $vehicle = $this->formatNextVehicle((new CycleService())->peekNext());
            $this->json(['ok' => true, 'vehicle' => $vehicle]);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Could not load the next turn vehicle.'], 500);
        }
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    private function formatNextVehicle(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }

        return [
            'vehicle_id' => (int) ($row['vehicle_id'] ?? 0),
            'turn_id' => (int) ($row['turn_id'] ?? 0),
            'turn_no' => (string) ($row['turn_no'] ?? ''),
            'registration_no' => (string) ($row['registration_no'] ?? ''),
            'type_name' => (string) ($row['type_name'] ?? ''),
            'capacity' => strtoupper(trim((string) ($row['capacity'] ?? 'F0'))),
            'actype' => strtoupper(trim((string) ($row['actype'] ?? 'AC'))),
        ];
    }

    /**
     * JSON: validate and save a passenger bill with one or more passengers.
     */
    public function storePaxBill(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $desNo = trim((string) ($body['destination'] ?? ''));
        $actype = strtoupper(trim((string) ($body['actype'] ?? '')));
        $specialRequest = filter_var($body['special_request'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $capacity = strtoupper(trim((string) ($body['capacity'] ?? '')));
        $billType = strtoupper(trim((string) ($body['bill_type'] ?? 'CASH')));
        $extDropsRaw = $body['ext_drops'] ?? 0;
        $extMilesRaw = $body['ext_miles'] ?? 0;
        $bagsRaw = $body['bags'] ?? 0;
        $remarks = trim((string) ($body['remarks'] ?? ''));
        $rawPassengers = is_array($body['passengers'] ?? null) ? $body['passengers'] : [];

        if ($desNo === '') {
            $this->json(['error' => 'Please select a destination.'], 422);
            return;
        }
        if (!in_array($actype, BillPricing::AC_TYPES, true)) {
            $this->json(['error' => 'Please choose AC or Non-AC.'], 422);
            return;
        }
        if ($specialRequest) {
            if (!in_array($capacity, BillPricing::CAPACITIES, true)) {
                $this->json(['error' => 'Please select a capacity (F0 - F3) for this special request.'], 422);
                return;
            }
        } elseif (!in_array($capacity, BillPricing::CAPACITIES, true)) {
            $capacity = 'F0';
        }
        if (!in_array($billType, BillPricing::BILL_TYPES, true)) {
            $this->json(['error' => 'Please select a valid payment type.'], 422);
            return;
        }
        if (!is_numeric($extDropsRaw) || (int) $extDropsRaw != $extDropsRaw || (int) $extDropsRaw < 0 || (int) $extDropsRaw > BillPricing::MAX_EXTRA_DROPS) {
            $this->json(['error' => 'Extra drops must be a whole number from 0 to ' . BillPricing::MAX_EXTRA_DROPS . '.'], 422);
            return;
        }
        if (!is_numeric($extMilesRaw) || (float) $extMilesRaw < 0 || (float) $extMilesRaw > BillPricing::MAX_EXTRA_MILES) {
            $this->json(['error' => 'Extra miles must be a number from 0 to ' . (int) BillPricing::MAX_EXTRA_MILES . '.'], 422);
            return;
        }
        if (!is_numeric($bagsRaw) || (int) $bagsRaw != $bagsRaw || (int) $bagsRaw < 0 || (int) $bagsRaw > BillPricing::MAX_BAGS) {
            $this->json(['error' => 'Number of bags must be a whole number from 0 to ' . BillPricing::MAX_BAGS . '.'], 422);
            return;
        }
        if (strlen($remarks) > 500) {
            $this->json(['error' => 'Remarks must be 500 characters or fewer.'], 422);
            return;
        }

        $extDrops = (int) $extDropsRaw;
        $extMiles = round((float) $extMilesRaw, 2);
        $bags = (int) $bagsRaw;

        if ($rawPassengers === [] || count($rawPassengers) > BillPricing::MAX_PASSENGERS) {
            $this->json(['error' => 'Add between 1 and ' . BillPricing::MAX_PASSENGERS . ' passengers.'], 422);
            return;
        }

        $passengers = [];
        $seen = [];
        foreach (array_values($rawPassengers) as $i => $p) {
            $row = $i + 1;
            if (!is_array($p)) {
                $this->json(['error' => 'Passenger ' . $row . ' is not valid.'], 422);
                return;
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($p['name'] ?? '')));
            $nic = strtoupper(trim((string) ($p['nic'] ?? '')));

            if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match("/^[\\p{L}][\\p{L} .'\\-]*$/u", $name) !== 1) {
                $this->json(['error' => 'Passenger ' . $row . ': enter a valid name (2-100 letters).'], 422);
                return;
            }
            if ($nic !== '' && preg_match('/^[A-Z0-9\-]{4,20}$/', $nic) !== 1) {
                $this->json(['error' => 'Passenger ' . $row . ': NIC / passport must be 4-20 letters or digits.'], 422);
                return;
            }
            $key = mb_strtolower($name) . '|' . $nic;
            if (isset($seen[$key])) {
                $this->json(['error' => 'Passenger ' . $row . ' is entered twice.'], 422);
                return;
            }
            $seen[$key] = true;
            $passengers[] = ['passenger_name' => $name, 'nic_number' => $nic !== '' ? $nic : null];
        }

        try {
            $destination = Destination::findByDesNo($desNo);
            if ($destination === null) {
                $this->json(['error' => 'The selected destination no longer exists. Please refresh the page.'], 422);
                return;
            }

            $basePricing = BillPricing::calculate($destination, $actype, 'F0', 0, 0.0);
            if ($basePricing['base'] <= 0) {
                $this->json(['error' => 'This destination has no price set. Please contact the supervisor.'], 422);
                return;
            }

            $billBaseData = [
                'operator' => mb_substr((string) ($operator['username'] ?? 'operator'), 0, 50),
                'extMiles' => $extMiles,
                'extDrops' => $extDrops,
                'actype' => $actype,
                'DesNO' => (string) $destination['desNO'],
                'btime' => date('H:i:s') . '.000000',
                'bdate' => date('Y-m-d'),
                'BillType' => $billType,
                'CancelState' => 'N',
                'NoOfPassenger' => count($passengers),
                'NoOfBages' => $bags,
                'Remarks' => $remarks !== '' ? $remarks : null,
            ];

            $cycleService = new CycleService();
            $finalCapacity = $capacity;
            $finalPricing = $basePricing;

            $result = $cycleService->dispatch(
                $capacity,
                $actype,
                static function (array $vehicle, callable $advanceCycle) use (
                    $destination,
                    $actype,
                    $capacity,
                    $specialRequest,
                    $extDrops,
                    $extMiles,
                    $billBaseData,
                    $passengers,
                    &$finalCapacity,
                    &$finalPricing
                ): int {
                    $assignedCap = strtoupper(trim((string) ($vehicle['capacity'] ?? '')));
                    $finalCapacity = $specialRequest
                        ? $capacity
                        : (in_array($assignedCap, BillPricing::CAPACITIES, true) ? $assignedCap : 'F0');
                    $finalPricing = BillPricing::calculate($destination, $actype, $finalCapacity, $extDrops, $extMiles);

                    return BillDetail::issue(
                        [
                            'turn_id' => (int) $vehicle['turn_id'],
                            'price' => $finalPricing['total'],
                            'capacity' => $finalCapacity,
                        ] + $billBaseData,
                        $passengers,
                        $advanceCycle
                    );
                },
                $specialRequest
            );
            $refNo = $result['refNo'];
            $assigned = $result['vehicle']['turn_no'] . ' · ' . $result['vehicle']['registration_no'];
            $nextVehicle = null;
            try {
                $nextVehicle = $this->formatNextVehicle($cycleService->peekNext());
            } catch (PDOException|RuntimeException $peekEx) {
                $nextVehicle = null;
            }

            $this->logActivity(
                $operator,
                'CREATE',
                'Bills',
                'billdetail',
                $refNo,
                sprintf('Issued PAX bill #%d to %s (%d passenger%s, LKR %s)', $refNo, (string) ($destination['name'] ?? $desNo), count($passengers), count($passengers) === 1 ? '' : 's', number_format($finalPricing['total'], 2)),
                null,
                ['destination' => $desNo, 'actype' => $actype, 'capacity' => $finalCapacity, 'special_request' => $specialRequest, 'passengers' => count($passengers), 'price' => $finalPricing['total']]
            );

            $this->json([
                'ok' => true,
                'refNo' => $refNo,
                'vehicle' => $assigned,
                'capacity' => $finalCapacity,
                'special' => $result['special'],
                'nextVehicle' => $nextVehicle,
                'total' => $finalPricing['total'],
                'passengers' => count($passengers),
                'destination' => (string) ($destination['name'] ?? $desNo),
                'billUrl' => $this->url('/operator/bills/' . $refNo),
                'message' => 'Bill #' . $refNo . ' issued successfully.',
            ], 201);
        } catch (DomainException $exception) {
            $this->json(['error' => $exception->getMessage()], 409);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['error' => 'The bill could not be saved, so nothing was recorded. Please try again.'], 500);
        }
    }

    /**
     * JSON: scan a vehicle RFID tag (or turn code / plate) to reactivate an inactive turn into the cycle.
     */
    public function rfidActivateTurn(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $code = trim((string) ($body['code'] ?? $body['rfid_uid'] ?? ''));
        if ($code === '') {
            $this->json(['ok' => false, 'error' => 'Please scan a vehicle RFID tag or enter a turn number / plate.'], 422);
            return;
        }

        try {
            $cycleService = new CycleService();
            $result = $cycleService->activateByScanCode(
                $code,
                (string) ($operator['username'] ?? 'operator'),
                'RFID'
            );

            $nextVehicle = null;
            try {
                $nextVehicle = $this->formatNextVehicle($cycleService->peekNext());
            } catch (PDOException|RuntimeException $peekEx) {
                $nextVehicle = null;
            }

            if ($result['already_active']) {
                $this->json([
                    'ok' => true,
                    'already_active' => true,
                    'turn_id' => $result['turn_id'],
                    'turn_no' => $result['turn_no'],
                    'vehicle' => $result['registration_no'],
                    'rfid_uid' => $result['rfid_uid'],
                    'nextVehicle' => $nextVehicle,
                    'message' => sprintf('Turn %s (%s) is already active in the cycle.', $result['turn_no'], $result['registration_no']),
                ]);
                return;
            }

            $this->logActivity(
                $operator,
                'RFID_ACTIVATE',
                'Bills',
                'activation_log',
                $result['activation_id'],
                sprintf('Activated turn %s (%s) via RFID scan.', $result['turn_no'], $result['registration_no']),
                null,
                [
                    'turn_id' => $result['turn_id'],
                    'turn_no' => $result['turn_no'],
                    'registration_no' => $result['registration_no'],
                    'rfid_uid' => $result['rfid_uid'],
                    'scan_code' => $code,
                    'method' => 'RFID',
                ]
            );

            $this->json([
                'ok' => true,
                'already_active' => false,
                'activation_id' => $result['activation_id'],
                'turn_id' => $result['turn_id'],
                'turn_no' => $result['turn_no'],
                'vehicle' => $result['registration_no'],
                'rfid_uid' => $result['rfid_uid'],
                'nextVehicle' => $nextVehicle,
                'message' => sprintf('Turn %s (%s) activated via RFID and returned to the cycle.', $result['turn_no'], $result['registration_no']),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'RFID activation could not be saved. Please try again.'], 500);
        }
    }

    /**
     * JSON API for external / hardware RFID gate readers (authenticates via X-RFID-Key header).
     */
    public function rfidGateActivate(): void
    {
        $configuredKey = trim((string) (getenv('RFID_API_KEY') ?: ''));
        if ($configuredKey === '') {
            $this->json(['ok' => false, 'error' => 'Hardware RFID API key is not configured on this server.'], 503);
            return;
        }

        $providedKey = trim((string) ($_SERVER['HTTP_X_RFID_KEY'] ?? ''));
        if ($providedKey === '' || !hash_equals($configuredKey, $providedKey)) {
            $this->json(['ok' => false, 'error' => 'Unauthorized RFID scanner key.'], 401);
            return;
        }

        $body = $this->readJsonBody();
        $code = trim((string) ($body['rfid_uid'] ?? $body['code'] ?? $_POST['rfid_uid'] ?? $_POST['code'] ?? ''));
        if ($code === '') {
            $this->json(['ok' => false, 'error' => 'Missing rfid_uid or code.'], 422);
            return;
        }

        try {
            $result = (new CycleService())->activateByScanCode($code, 'RFID_GATE', 'RFID');

            $this->json([
                'ok' => true,
                'already_active' => $result['already_active'],
                'activation_id' => $result['activation_id'],
                'turn_id' => $result['turn_id'],
                'turn_no' => $result['turn_no'],
                'vehicle' => $result['registration_no'],
                'rfid_uid' => $result['rfid_uid'],
                'message' => $result['already_active']
                    ? sprintf('Turn %s (%s) is already active.', $result['turn_no'], $result['registration_no'])
                    : sprintf('Turn %s (%s) activated via RFID.', $result['turn_no'], $result['registration_no']),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'RFID activation failed.'], 500);
        }
    }

    /**
     * A vehicle is back from its trip and can receive bills again (manual desk fallback).
     */
    public function checkInVehicle(): void
    {
        $operator = $this->requireRole('operator');

        $token = isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : null;
        if (!$this->verifyCsrf($token)) {
            $this->redirect('/operator/pax-bill', 'error', 'Invalid form token. Please try again.');
        }

        $turnId = (int) ($_POST['turn_id'] ?? 0);
        $turn = null;
        $activationId = null;
        try {
            $turn = Turn::findById($turnId);
            if ($turn === null) {
                $this->redirect('/operator/pax-bill', 'error', 'Turn not found.');
            }
            $activationId = (new CycleService())->checkIn($turnId, (string) ($operator['username'] ?? 'operator'), 'MANUAL');
        } catch (DomainException $exception) {
            $this->redirect('/operator/pax-bill', 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/pax-bill', 'error', 'Check-in could not be saved.');
        }

        if ($activationId === null) {
            $this->redirect('/operator/pax-bill', 'info', 'Turn is already active in the cycle.');
        }

        $turnLabel = Turn::displayNo($turn, '#' . $turnId);
        $this->logActivity(
            $operator,
            'CHECK_IN',
            'Bills',
            'activation_log',
            $activationId,
            "Activated turn {$turnLabel} back into cycle (manual check-in).",
            null,
            ['turn_id' => $turnId, 'turn_no' => $turnLabel, 'method' => 'MANUAL']
        );

        $this->redirect('/operator/pax-bill', 'success', "Turn {$turnLabel} activated and returned to the cycle.");
    }

    public function registration(): void
    {
        $operator = $this->requireRole('operator');
        $meta = $this->operatorHeaderMeta($operator);

        $vehiclesRaw = [];
        $ownersRaw = [];
        $driversRaw = [];
        $turnsRaw = [];
        $vehicleTypesRaw = [];
        $nextTurnNo = 1;
        $dbError = null;

        try {
            $vehiclesRaw = Vehicle::allVehicles();
            $ownersRaw = Owner::allOwners();
            $driversRaw = Driver::allDrivers();
            $turnsRaw = Turn::allTurns();
            $vehicleTypesRaw = VehicleType::allTypes();
            $nextTurnNo = Turn::nextTurnNo();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable or schema mismatch detected: ' . $exception->getMessage();
        }

        $formatStatus = static function (string $raw): array {
            $k = strtolower(trim($raw));
            $key = in_array($k, ['active', 'inactive', 'suspended'], true) ? $k : 'active';
            $label = $key === 'suspended' ? 'Suspended' : ($key === 'inactive' ? 'Inactive' : 'Active');
            return [$key, $label];
        };

        $ownerMap = [];
        foreach ($ownersRaw as $o) {
            $oId = (int) ($o['owner_id'] ?? 0);
            if ($oId <= 0) {
                continue;
            }
            [$oStKey, $oStLabel] = $formatStatus((string) ($o['status'] ?? 'active'));
            $ownerMap[$oId] = [
                'id' => $oId,
                'name' => (string) ($o['name'] ?? '—'),
                'nic' => (string) ($o['nic_number'] ?? '—'),
                'contact' => (string) ($o['contact'] ?? '—'),
                'contact2' => (string) ($o['contact2'] ?? ''),
                'address' => (string) ($o['address'] ?? '—'),
                'status_key' => $oStKey,
                'status_label' => $oStLabel,
                'remark' => (string) ($o['remark'] ?? ''),
            ];
        }

        $driverMap = [];
        foreach ($driversRaw as $d) {
            $dId = (int) ($d['driver_id'] ?? 0);
            if ($dId <= 0) {
                continue;
            }
            [$dStKey, $dStLabel] = $formatStatus((string) ($d['status'] ?? 'active'));
            $driverMap[$dId] = [
                'id' => $dId,
                'owner_id' => (int) ($d['owner_id'] ?? 0),
                'name' => (string) ($d['name'] ?? '—'),
                'nic' => (string) ($d['nic_number'] ?? '—'),
                'contact' => (string) ($d['contact'] ?? '—'),
                'contact2' => (string) ($d['contact2'] ?? ''),
                'address' => (string) ($d['address'] ?? '—'),
                'status_key' => $dStKey,
                'status_label' => $dStLabel,
                'remark' => (string) ($d['remark'] ?? ''),
            ];
        }

        $turnMap = [];
        foreach ($turnsRaw as $t) {
            $tId = (int) ($t['turn_id'] ?? 0);
            if ($tId <= 0) {
                continue;
            }
            $tNo = Turn::parseTurnNumber($t['turn_no'] ?? 0);
            $tCode = Turn::formatTurnNo($t['turn_no'] ?? '');
            $turnMap[$tId] = [
                'id' => $tId,
                'turn_no' => $tNo,
                'turn_code' => $tCode,
                'turn_name' => (string) ($t['turn_name'] ?? $tCode),
            ];
        }

        $vehicleTypeOptions = [];
        $vehicleTypeMap = [];
        foreach ($vehicleTypesRaw as $vt) {
            $vtId = (int) ($vt['vehicle_type_id'] ?? 0);
            $vtName = trim((string) ($vt['type_name'] ?? ''));
            $vtCap = strtoupper(trim((string) ($vt['capacity'] ?? '')));
            if ($vtId <= 0 || $vtName === '') {
                continue;
            }
            $label = $vtCap !== '' ? ($vtCap . ' — ' . $vtName) : $vtName;
            $vehicleTypeMap[$vtId] = [
                'type_name' => $vtName,
                'capacity' => $vtCap,
                'label' => $label,
            ];
            if ((int) ($vt['is_active'] ?? 1) === 1) {
                $vehicleTypeOptions[] = [
                    'id' => $vtId,
                    'type_name' => $vtName,
                    'capacity' => $vtCap,
                    'label' => $label,
                ];
            }
        }

        $registrations = [];
        $stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'suspended' => 0];
        foreach (array_reverse($vehiclesRaw) as $v) {
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $oId = (int) ($v['owner_id'] ?? 0);
            $dId = (int) ($v['driver_id'] ?? 0);
            $tId = (int) ($v['turn_id'] ?? 0);
            $vtId = (int) ($v['vehicle_type_id'] ?? 0);

            [$vStKey, $vStLabel] = $formatStatus((string) ($v['status'] ?? 'active'));
            $stats['total']++;
            $stats[$vStKey]++;

            $vtInfo = $vehicleTypeMap[$vtId] ?? [
                'type_name' => (string) ($v['vehicle_type'] ?? 'Taxi'),
                'capacity' => (string) ($v['capacity'] ?? ''),
                'label' => trim(((string) ($v['capacity'] ?? '')) . ' — ' . ((string) ($v['vehicle_type'] ?? 'Taxi')), ' —'),
            ];
            $tInfo = $tId > 0
                ? ($turnMap[$tId] ?? ['id' => $tId, 'turn_no' => $tId, 'turn_code' => Turn::formatTurnNo($tId), 'turn_name' => 'Turn #' . $tId])
                : ['id' => 0, 'turn_no' => 0, 'turn_code' => '—', 'turn_name' => 'Unassigned'];

            $areaCode = strtoupper(trim((string) ($v['area'] ?? '')));
            $areaLabel = $areaCode === 'R' ? 'R (Regular)' : ($areaCode === 'D' ? 'D (Domestic)' : '—');
            $activeRaw = trim((string) ($v['active_date'] ?? ''));
            $expiryRaw = trim((string) ($v['expiry_date'] ?? ''));
            $regRaw = trim((string) ($v['registration_date'] ?? ''));
            $activeTs = $activeRaw !== '' ? strtotime($activeRaw) : false;
            $expiryTs = $expiryRaw !== '' ? strtotime($expiryRaw) : false;
            $regTs = $regRaw !== '' ? strtotime($regRaw) : false;
            $isExpired = $expiryTs !== false && $expiryTs < strtotime('today');

            $ownerData = $ownerMap[$oId] ?? [
                'id' => $oId, 'name' => 'Owner #' . $oId, 'nic' => '—', 'contact' => '—',
                'contact2' => '', 'address' => '—', 'status_key' => 'active', 'status_label' => 'Active', 'remark' => '',
            ];
            $driverData = $driverMap[$dId] ?? [
                'id' => $dId, 'owner_id' => $oId, 'name' => 'Driver #' . $dId, 'nic' => '—', 'contact' => '—',
                'contact2' => '', 'address' => '—', 'status_key' => 'active', 'status_label' => 'Active', 'remark' => '',
            ];

            $registrations[] = [
                'id' => $vId,
                'plate' => (string) ($v['registration_no'] ?? '—'),
                'type_name' => $vtInfo['type_name'],
                'capacity' => $vtInfo['capacity'],
                'type_label' => $vtInfo['label'],
                'actype' => strtoupper(trim((string) ($v['actype'] ?? 'AC'))),
                'area' => $areaCode,
                'area_label' => $areaLabel,
                'registration_date' => $regTs !== false ? date('d M Y', $regTs) : '—',
                'active_date' => $activeTs !== false ? date('d M Y', $activeTs) : 'Not Set',
                'expiry_date' => $expiryTs !== false ? date('d M Y', $expiryTs) : 'Not Set',
                'is_expired' => $isExpired,
                'status_key' => $vStKey,
                'status_label' => $vStLabel,
                'is_active' => $vStKey === 'active',
                'is_suspended' => $vStKey === 'suspended',
                'remark' => (string) ($v['remark'] ?? ''),
                'turn_no' => $tInfo['turn_no'],
                'turn_code' => $tInfo['turn_code'],
                'turn_name' => $tInfo['turn_name'],
                'owner' => $ownerData,
                'driver' => $driverData,
            ];
        }

        $old = [];
        if (isset($_SESSION['_old_step_reg']) && is_array($_SESSION['_old_step_reg'])) {
            $old = $_SESSION['_old_step_reg'];
            unset($_SESSION['_old_step_reg']);
        }

        $this->render('operator/step_registration', array_merge($meta, [
            'title' => 'Vehicle Registration',
            'activeNav' => 'vehicle_reg',
            'registrations' => $registrations,
            'regStats' => $stats,
            'vehicleTypeOptions' => $vehicleTypeOptions,
            'nextTurnNo' => $nextTurnNo,
            'nextTurnCode' => Turn::formatTurnNo($nextTurnNo),
            'today' => date('Y-m-d'),
            'openCreate' => (isset($_GET['modal']) && $_GET['modal'] === 'create') || $old !== [],
            'old' => $old,
            'dbError' => $dbError,
        ]), null);
    }

    public function storeStepRegistration(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Session expired. Please try again.');
        }

        // Step 1: Owner inputs (always a new owner: one owner = one vehicle + one driver)
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['owner_nic'] ?? ''))) ?? '');
        $ownerContact = $this->formatSriLankaPhone((string) ($_POST['owner_contact'] ?? ''));
        $ownerContact2 = $this->formatSriLankaPhone((string) ($_POST['owner_contact2'] ?? ''));
        $ownerAddress = trim((string) ($_POST['owner_address'] ?? ''));
        $ownerStatus = $this->parseEntityStatus((string) ($_POST['owner_status'] ?? 'active'));

        // Step 2: Driver inputs (always a new driver linked to the new owner)
        $driverName = trim((string) ($_POST['driver_name'] ?? ''));
        $driverNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['driver_nic'] ?? ''))) ?? '');
        $driverContact = $this->formatSriLankaPhone((string) ($_POST['driver_contact'] ?? ''));
        $driverContact2 = $this->formatSriLankaPhone((string) ($_POST['driver_contact2'] ?? ''));
        $driverAddress = trim((string) ($_POST['driver_address'] ?? ''));
        $driverStatus = $this->parseEntityStatus((string) ($_POST['driver_status'] ?? 'active'));

        // Step 3: Vehicle + Auto Turn inputs
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $rfidUid = strtoupper(trim((string) ($_POST['rfid_uid'] ?? '')));
        $postedTypeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $area = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $turnName = trim((string) ($_POST['turn_name'] ?? ''));
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $activeRaw = strtolower(trim((string) ($_POST['is_active'] ?? '1')));
        $vehicleStatus = ($activeRaw === '1' || $activeRaw === 'yes' || $activeRaw === 'active') ? 'active' : 'inactive';

        $_SESSION['_old_step_reg'] = [
            'owner_name' => $ownerName,
            'owner_nic' => $ownerNic,
            'owner_contact' => trim((string) ($_POST['owner_contact'] ?? '')),
            'owner_contact2' => trim((string) ($_POST['owner_contact2'] ?? '')),
            'owner_address' => $ownerAddress,
            'owner_status' => $ownerStatus,
            'driver_name' => $driverName,
            'driver_nic' => $driverNic,
            'driver_contact' => trim((string) ($_POST['driver_contact'] ?? '')),
            'driver_contact2' => trim((string) ($_POST['driver_contact2'] ?? '')),
            'driver_address' => $driverAddress,
            'driver_status' => $driverStatus,
            'registration_no' => $plate,
            'rfid_uid' => $rfidUid,
            'vehicle_type_id' => $postedTypeId > 0 ? (string) $postedTypeId : '',
            'actype' => $acType,
            'area' => $area,
            'registration_date' => $regDate,
            'is_active' => $vehicleStatus === 'active' ? '1' : '0',
            'turn_name' => $turnName,
            'remark' => $remark,
        ];

        // Validate Step 1 (Owner)
        if ($ownerName === '' || $ownerNic === '' || $ownerContact === '' || $ownerAddress === '') {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Please fill in Owner Full Name, NIC Number, Primary Contact, and Address.');
        }
        $err = $this->nameError($ownerName, 'Owner Full Name')
            ?? $this->nicError($ownerNic, 'Owner NIC Number')
            ?? $this->phoneError($ownerContact, 'Owner Primary Contact')
            ?? $this->phoneError($ownerContact2, 'Owner Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: ' . $err);
        }

        // Validate Step 2 (Driver)
        if ($driverName === '' || $driverNic === '' || $driverContact === '' || $driverAddress === '') {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: Please fill in Driver Full Name, NIC Number, Primary Contact, and Address.');
        }
        $err = $this->nameError($driverName, 'Driver Full Name')
            ?? $this->nicError($driverNic, 'Driver NIC Number')
            ?? $this->phoneError($driverContact, 'Driver Primary Contact')
            ?? $this->phoneError($driverContact2, 'Driver Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: ' . $err);
        }

        // Validate Step 3 (Vehicle & Turn)
        if ($plate === '' || $postedTypeId <= 0 || $regDate === '' || $turnName === '') {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Registration Number, Vehicle Capacity, Registration Date, and Turn Name are required.');
        }
        if (strlen($turnName) > 150) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Turn Name must be 150 characters or fewer.');
        }
        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: AC Type must be AC or NON-AC.');
        }
        if (!in_array($area, ['R', 'D'], true)) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Area must be R or D.');
        }

        try {
            if (Owner::findByNic($ownerNic) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 1: An owner with NIC {$ownerNic} is already registered. Each owner can have only one vehicle and one driver.");
            }
            if (Driver::findByNic($driverNic) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 2: A driver with NIC {$driverNic} is already registered. Each driver can drive only one vehicle.");
            }

            if (Vehicle::findByRegistrationNo($plate) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 3: A vehicle with registration number {$plate} already exists.");
            }
            if ($rfidUid !== '' && Vehicle::findByRfidUid($rfidUid) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 3: RFID tag {$rfidUid} is already assigned to another vehicle.");
            }

            $vehicleType = VehicleType::findById($postedTypeId);
            if ($vehicleType === null || (int) ($vehicleType['is_active'] ?? 0) !== 1) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Please select a valid Vehicle Capacity from the master list.');
            }
            $vehicleTypeId = (int) $vehicleType['vehicle_type_id'];

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            $ownerId = 0;
            $driverId = 0;
            $ownerUserId = null;
            $ownerInitialUsername = null;
            $driverUserId = null;
            $driverInitialUsername = null;
            $assignedTurnNo = 0;
            $assignedTurnCode = '';
            $turnId = 0;
            $vehicleId = 0;

            $pdo->beginTransaction();
            try {
                // 1. Owner (always new)
                $ownerInitialUsername = UserAccount::resolveInitialUsername($ownerNic, 'OWN');
                $ownerId = Owner::createOwner([
                    'name' => substr($ownerName, 0, 150),
                    'nic_number' => substr($ownerNic, 0, 20),
                    'address' => substr($ownerAddress, 0, 255),
                    'contact' => substr($ownerContact, 0, 20),
                    'contact2' => $ownerContact2 !== '' ? substr($ownerContact2, 0, 20) : null,
                    'status' => $ownerStatus,
                ]);
                $ownerUserId = UserAccount::create([
                    'username' => $ownerInitialUsername,
                    'password' => Security::hashPassword($ownerNic),
                    'access_level' => 'OWNER',
                    'driver_id' => null,
                    'owner_id' => $ownerId,
                    'is_active' => $ownerStatus === 'active' ? 1 : 0,
                    'must_change_credentials' => 1,
                    'last_login' => null,
                ]);

                // 2. Driver (always new, linked to the owner above)
                $driverInitialUsername = UserAccount::resolveInitialUsername($driverNic, 'DRV');
                $driverId = Driver::createDriver([
                    'owner_id' => $ownerId,
                    'name' => substr($driverName, 0, 150),
                    'nic_number' => substr($driverNic, 0, 20),
                    'address' => substr($driverAddress, 0, 255),
                    'contact' => substr($driverContact, 0, 20),
                    'contact2' => $driverContact2 !== '' ? substr($driverContact2, 0, 20) : null,
                    'status' => $driverStatus,
                ]);
                $driverUserId = UserAccount::create([
                    'username' => $driverInitialUsername,
                    'password' => Security::hashPassword($driverNic),
                    'access_level' => 'DRIVER',
                    'driver_id' => $driverId,
                    'owner_id' => null,
                    'is_active' => $driverStatus === 'active' ? 1 : 0,
                    'must_change_credentials' => 1,
                    'last_login' => null,
                ]);

                // 3. Auto-assign Turn Number (current max turn_no + 1, stored as T0001)
                $assignedTurnNo = Turn::nextTurnNo();
                $assignedTurnCode = Turn::formatTurnNo($assignedTurnNo);
                $turnId = Turn::createTurn([
                    'turn_no' => $assignedTurnCode,
                    'turn_name' => substr($turnName, 0, 150),
                    'is_active' => 1,
                ]);

                // 4. Vehicle linked to Owner, Driver, and newly created Turn
                $vehiclePayload = [
                    'owner_id' => $ownerId,
                    'driver_id' => $driverId,
                    'turn_id' => $turnId,
                    'registration_no' => substr($plate, 0, 50),
                    'rfid_uid' => $rfidUid !== '' ? substr($rfidUid, 0, 64) : null,
                    'actype' => $acType,
                    'vehicle_type_id' => $vehicleTypeId,
                    'registration_date' => $regDate,
                    'expiry_date' => null,
                    'area' => $area,
                    'status' => $vehicleStatus,
                    'remark' => $remark !== '' ? $remark : null,
                ];
                if ($vehicleStatus === 'active') {
                    $vehiclePayload['active_date'] = date('Y-m-d');
                }
                $vehicleId = Vehicle::createVehicle($vehiclePayload);

                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }

            unset($_SESSION['_old_step_reg']);

            Security::auditLog('step_registration_completed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
                'turn_id' => $turnId,
                'turn_code' => $assignedTurnCode,
                'turn_name' => $turnName,
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'registration',
                'vehicle',
                $vehicleId,
                "Completed 3-step registration for {$plate} (Turn {$assignedTurnCode} · {$turnName}, Owner #{$ownerId}, Driver #{$driverId})",
                null,
                [
                    'owner_id' => $ownerId,
                    'owner_username' => $ownerInitialUsername,
                    'driver_id' => $driverId,
                    'driver_username' => $driverInitialUsername,
                    'vehicle_id' => $vehicleId,
                    'registration_no' => $plate,
                    'turn_id' => $turnId,
                    'turn_no' => $assignedTurnCode,
                    'turn_code' => $assignedTurnCode,
                    'turn_name' => $turnName,
                ]
            );

            $this->redirect(
                '/operator/vehicle-reg',
                'success',
                "Registration complete! Vehicle {$plate} assigned Turn {$assignedTurnCode} ({$turnName}) under Owner {$ownerName} (#{$ownerId}) & Driver {$driverName} (#{$driverId})."
            );
        } catch (PDOException $exception) {
            $this->redirect('/operator/vehicle-reg', 'error', $this->friendlyDbError($exception, 'Could not complete registration.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Could not complete registration: ' . $exception->getMessage());
        }
    }

    public function createDriver(): void
    {
        $this->requireRole('operator');
        if (isset($_GET['type']) && is_string($_GET['type']) && strtolower(trim($_GET['type'])) === 'owner') {
            $this->redirect('/operator/owners?modal=create');
        }
        $this->redirect('/operator/drivers?modal=create');
    }

    public function createOwner(): void
    {
        $this->requireRole('operator');
        $this->redirect('/operator/owners?modal=create');
    }

    public function drivers(): void
    {
        $operator = $this->requireRole('operator');
        if (isset($_GET['type']) && is_string($_GET['type']) && strtolower(trim($_GET['type'])) === 'owner') {
            $modal = isset($_GET['modal']) && $_GET['modal'] === 'create' ? '?modal=create' : '';
            $this->redirect('/operator/owners' . $modal);
        }
        $meta = $this->operatorHeaderMeta($operator);

        $driversRaw = [];
        $ownersRaw = [];
        $dbError = null;

        try {
            $driversRaw = Driver::allDrivers();
            $ownersRaw = Owner::allOwners();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable or schema mismatch detected: ' . $exception->getMessage();
        }

        // One owner = one driver: remember which driver each owner already has.
        $driverByOwner = [];
        foreach ($driversRaw as $d) {
            $dOwner = (int) ($d['owner_id'] ?? 0);
            if ($dOwner > 0) {
                $driverByOwner[$dOwner] = ['driver_id' => (int) ($d['driver_id'] ?? 0), 'name' => (string) ($d['name'] ?? '')];
            }
        }

        $ownerMap = [];
        $ownerOptions = [];
        $freeOwnerOptions = [];
        $ownerDriverInfo = [];
        foreach ($ownersRaw as $o) {
            $oId = (int) ($o['owner_id'] ?? 0);
            $oName = (string) ($o['name'] ?? '');
            if ($oId > 0) {
                $ownerMap[$oId] = $oName;
                $ownerOptions[(string) $oId] = $oName . ' (#' . $oId . ')';
                if (!isset($driverByOwner[$oId])) {
                    $freeOwnerOptions[(string) $oId] = $ownerOptions[(string) $oId];
                }
                $ownerDriverInfo[(string) $oId] = $driverByOwner[$oId] ?? null;
            }
        }

        $records = [];
        $activeDrivers = 0;
        $inactiveDrivers = 0;

        foreach ($driversRaw as $d) {
            $id = (int) ($d['driver_id'] ?? 0);
            $ownerId = (int) ($d['owner_id'] ?? 0);
            $rawStatus = strtolower(trim((string) ($d['status'] ?? 'active')));
            $statusKey = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
            $isSuspended = $statusKey === 'suspended';
            $isActive = $statusKey === 'active';

            if ($isActive) {
                $activeDrivers++;
            } else {
                $inactiveDrivers++;
            }

            $records[] = [
                'id' => $id,
                'type' => 'driver',
                'name' => (string) ($d['name'] ?? ''),
                'nic' => (string) ($d['nic_number'] ?? ''),
                'contact' => (string) ($d['contact'] ?? ''),
                'contact2' => (string) ($d['contact2'] ?? ''),
                'address' => (string) ($d['address'] ?? ''),
                'owner_id' => $ownerId,
                'owner_name' => $ownerMap[$ownerId] ?? ($ownerId > 0 ? '#' . $ownerId : '—'),
                'active' => $isActive,
                'is_suspended' => $isSuspended,
                'status_key' => $statusKey,
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
                'remark' => (string) ($d['remark'] ?? ''),
            ];
        }

        $openCreate = isset($_GET['modal']) && $_GET['modal'] === 'create';

        $this->render('operator/drivers', array_merge($meta, [
            'freeOwnerOptions' => $freeOwnerOptions,
            'ownerDriverInfo' => $ownerDriverInfo,
            'title' => 'Drivers Management',
            'records' => $records,
            'ownerOptions' => $ownerOptions,
            'stats' => [
                'total' => count($driversRaw),
                'active' => $activeDrivers,
                'inactive' => $inactiveDrivers,
                'owners' => count($ownersRaw),
            ],
            'openCreate' => $openCreate,
            'old' => ['account_type' => 'driver'],
            'errors' => [],
            'dbError' => $dbError,
        ]), null);
    }

    public function owners(): void
    {
        $operator = $this->requireRole('operator');
        $meta = $this->operatorHeaderMeta($operator);

        $ownersRaw = [];
        $driversRaw = [];
        $dbError = null;

        try {
            $ownersRaw = Owner::allOwners();
            $driversRaw = Driver::allDrivers();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable or schema mismatch detected: ' . $exception->getMessage();
        }

        $driversByOwner = [];
        foreach ($driversRaw as $d) {
            $oId = (int) ($d['owner_id'] ?? 0);
            if ($oId > 0) {
                $driversByOwner[$oId][] = $d;
            }
        }

        $records = [];
        $activeOwners = 0;
        $inactiveOwners = 0;
        $linkedDriversTotal = 0;

        foreach ($ownersRaw as $o) {
            $id = (int) ($o['owner_id'] ?? 0);
            $linkedDrivers = $driversByOwner[$id] ?? [];
            $rawStatus = strtolower(trim((string) ($o['status'] ?? 'active')));
            $statusKey = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
            $isSuspended = $statusKey === 'suspended';
            $isActive = $statusKey === 'active';

            if ($isActive) {
                $activeOwners++;
            } else {
                $inactiveOwners++;
            }
            $dCount = count($linkedDrivers);
            $linkedDriversTotal += $dCount;

            $records[] = [
                'id' => $id,
                'type' => 'owner',
                'name' => (string) ($o['name'] ?? ''),
                'nic' => (string) ($o['nic_number'] ?? ''),
                'contact' => (string) ($o['contact'] ?? ''),
                'contact2' => (string) ($o['contact2'] ?? ''),
                'address' => (string) ($o['address'] ?? ''),
                'driver_count' => $dCount,
                'driver_label' => $dCount . ' driver' . ($dCount === 1 ? '' : 's'),
                'active' => $isActive,
                'is_suspended' => $isSuspended,
                'status_key' => $statusKey,
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
                'remark' => (string) ($o['remark'] ?? ''),
            ];
        }

        $openCreate = isset($_GET['modal']) && $_GET['modal'] === 'create';

        $this->render('operator/owners', array_merge($meta, [
            'title' => 'Owners Management',
            'records' => $records,
            'stats' => [
                'total' => count($ownersRaw),
                'active' => $activeOwners,
                'inactive' => $inactiveOwners,
                'drivers' => $linkedDriversTotal,
            ],
            'openCreate' => $openCreate,
            'old' => ['account_type' => 'owner'],
            'errors' => [],
            'dbError' => $dbError,
        ]), null);
    }

    public function storeOwner(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/owners', 'error', 'Session expired. Please try again.');
        }

        $fullName = trim((string) ($_POST['full_name'] ?? $_POST['name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic_number'] ?? $_POST['nic'] ?? ''))) ?? '');
        $contact = $this->formatSriLankaPhone((string) ($_POST['contact'] ?? $_POST['phone'] ?? ''));
        $contact2 = $this->formatSriLankaPhone((string) ($_POST['contact2'] ?? ''));
        $address = $this->readCombinedAddress();
        $status = $this->parseEntityStatus((string) ($_POST['status'] ?? $_POST['is_active'] ?? 'active'));

        if ($fullName === '' || $nic === '' || $contact === '' || $address === '') {
            $this->redirect(
                '/operator/owners?modal=create',
                'error',
                'Please fill in Full Name, NIC Number, Primary Contact, and Address.'
            );
        }

        $err = $this->nameError($fullName)
            ?? $this->nicError($nic)
            ?? $this->phoneError($contact, 'Primary Contact')
            ?? $this->phoneError($contact2, 'Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/owners?modal=create', 'error', $err);
        }

        try {
            if (Owner::findByNic($nic) !== null) {
                $this->redirect('/operator/owners?modal=create', 'error', "An owner with NIC {$nic} is already registered.");
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            // Allow owner-drivers (same NIC already used by a DRIVER account gets OWN-<NIC>)
            $initialUsername = UserAccount::resolveInitialUsername($nic, 'OWN');
            $accountActive = $status === 'active' ? 1 : 0;

            $pdo->beginTransaction();
            try {
                $ownerPayload = [
                    'name' => substr($fullName, 0, 150),
                    'nic_number' => substr($nic, 0, 20),
                    'address' => substr($address, 0, 255),
                    'contact' => substr($contact, 0, 20),
                    'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
                    'status' => $status,
                ];
                $ownerId = Owner::createOwner($ownerPayload);

                // Create OWNER login in `user_account` (initial password = NIC; change required on first login)
                $userId = UserAccount::create([
                    'username' => $initialUsername,
                    'password' => Security::hashPassword($nic),
                    'access_level' => 'OWNER',
                    'driver_id' => null,
                    'owner_id' => $ownerId,
                    'is_active' => $accountActive,
                    'must_change_credentials' => 1,
                    'last_login' => null,
                ]);

                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }

            Security::auditLog('owner_created', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'user_id' => $userId,
                'username' => $initialUsername,
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'owners',
                'owner',
                $ownerId,
                "Registered owner {$fullName} (#{$ownerId}) with portal login {$initialUsername}",
                null,
                $ownerPayload + ['user_id' => $userId, 'username' => $initialUsername]
            );

            $loginHint = $initialUsername === $nic
                ? "Initial username & password set to NIC ({$nic})"
                : "Initial username set to {$initialUsername} (or sign in using NIC {$nic}), initial password set to NIC";

            $this->redirect(
                '/operator/owners',
                'success',
                "Owner {$fullName} (#{$ownerId}) registered. {$loginHint} — must be changed on first sign-in."
            );
        } catch (PDOException $exception) {
            $this->redirect('/operator/owners?modal=create', 'error', $this->friendlyDbError($exception, 'Could not save owner.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/owners?modal=create', 'error', 'Could not save owner: ' . $exception->getMessage());
        }
    }

    public function storeDriver(): void
    {
        if (isset($_POST['account_type']) && $_POST['account_type'] === 'owner') {
            $this->storeOwner();
            return;
        }

        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? $_POST['name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic_number'] ?? $_POST['nic'] ?? ''))) ?? '');
        $contact = $this->formatSriLankaPhone((string) ($_POST['contact'] ?? $_POST['phone'] ?? ''));
        $contact2 = $this->formatSriLankaPhone((string) ($_POST['contact2'] ?? ''));
        $address = $this->readCombinedAddress();
        $status = $this->parseEntityStatus((string) ($_POST['status'] ?? $_POST['is_active'] ?? 'active'));

        if ($ownerId <= 0 || $fullName === '' || $nic === '' || $contact === '' || $address === '') {
            $this->redirect(
                '/operator/drivers?modal=create',
                'error',
                'Please fill in Assigned Owner, Full Name, NIC Number, Primary Contact, and Address.'
            );
        }

        $err = $this->nameError($fullName)
            ?? $this->nicError($nic)
            ?? $this->phoneError($contact, 'Primary Contact')
            ?? $this->phoneError($contact2, 'Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/drivers?modal=create', 'error', $err);
        }

        try {
            if (Owner::findById($ownerId) === null) {
                $this->redirect('/operator/drivers?modal=create', 'error', 'Selected owner does not exist. Please register an owner first.');
            }
            $ownersDriver = Driver::otherDriverForOwner($ownerId);
            if ($ownersDriver !== null) {
                $this->redirect(
                    '/operator/drivers?modal=create',
                    'error',
                    'This owner already has a driver (' . (string) ($ownersDriver['name'] ?? '#' . $ownersDriver['driver_id']) . '). Each owner can have only one driver.'
                );
            }
            if (Driver::findByNic($nic) !== null) {
                $this->redirect('/operator/drivers?modal=create', 'error', "A driver with NIC {$nic} is already registered.");
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            // Allow owner-drivers (same NIC already used by an OWNER account gets DRV-<NIC>)
            $initialUsername = UserAccount::resolveInitialUsername($nic, 'DRV');
            $accountActive = $status === 'active' ? 1 : 0;

            $pdo->beginTransaction();
            try {
                $driverPayload = [
                    'owner_id' => $ownerId,
                    'name' => substr($fullName, 0, 150),
                    'nic_number' => substr($nic, 0, 20),
                    'address' => substr($address, 0, 255),
                    'contact' => substr($contact, 0, 20),
                    'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
                    'status' => $status,
                ];
                $driverId = Driver::createDriver($driverPayload);

                // Create DRIVER login in `user_account` (initial password = NIC; change required on first login)
                $userId = UserAccount::create([
                    'username' => $initialUsername,
                    'password' => Security::hashPassword($nic),
                    'access_level' => 'DRIVER',
                    'driver_id' => $driverId,
                    'owner_id' => null,
                    'is_active' => $accountActive,
                    'must_change_credentials' => 1,
                    'last_login' => null,
                ]);

                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }

            Security::auditLog('driver_created', [
                'operator' => $operator['username'] ?? 'operator',
                'driver_id' => $driverId,
                'owner_id' => $ownerId,
                'user_id' => $userId,
                'username' => $initialUsername,
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'drivers',
                'driver',
                $driverId,
                "Registered driver {$fullName} (#{$driverId}) with portal login {$initialUsername}",
                null,
                $driverPayload + ['user_id' => $userId, 'username' => $initialUsername]
            );

            $loginHint = $initialUsername === $nic
                ? "Initial username & password set to NIC ({$nic})"
                : "Initial username set to {$initialUsername} (or sign in using NIC {$nic}), initial password set to NIC";

            $this->redirect(
                '/operator/drivers',
                'success',
                "Driver {$fullName} (#{$driverId}) registered. {$loginHint} — must be changed on first sign-in."
            );
        } catch (PDOException $exception) {
            $this->redirect('/operator/drivers?modal=create', 'error', $this->friendlyDbError($exception, 'Could not save driver.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/drivers?modal=create', 'error', 'Could not save driver: ' . $exception->getMessage());
        }
    }

    public function updateOwner(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/owners', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['record_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic_number'] ?? $_POST['nic'] ?? ''))) ?? '');
        $contact = trim((string) ($_POST['contact'] ?? ''));
        $contact2 = trim((string) ($_POST['contact2'] ?? ''));
        $address = $this->readCombinedAddress();

        if ($ownerId <= 0 || $name === '' || $nic === '' || $contact === '' || $address === '') {
            $this->redirect('/operator/owners', 'error', 'Name, NIC Number, Contact, and Address are required to update.');
        }
        $err = $this->nameError($name)
            ?? $this->nicError($nic)
            ?? $this->phoneError($this->formatSriLankaPhone($contact), 'Primary Contact')
            ?? $this->phoneError($this->formatSriLankaPhone($contact2), 'Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/owners', 'error', $err);
        }

        try {
            $existing = Owner::findByNic($nic);
            if ($existing !== null && (int) ($existing['owner_id'] ?? 0) !== $ownerId) {
                $this->redirect('/operator/owners', 'error', "NIC {$nic} is already assigned to another owner.");
            }

            $before = Owner::findById($ownerId);
            $payload = [
                'name' => substr($name, 0, 150),
                'nic_number' => substr($nic, 0, 20),
                'address' => substr($address, 0, 255),
                'contact' => substr($contact, 0, 20),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
            ];
            Owner::updateOwner($ownerId, $payload);

            Security::auditLog('owner_updated', ['operator' => $operator['username'] ?? 'operator', 'owner_id' => $ownerId]);
            $this->logActivity(
                $operator,
                'UPDATE',
                'owners',
                'owner',
                $ownerId,
                "Updated owner {$name} (#{$ownerId})",
                $before,
                $payload
            );
            $this->redirect('/operator/owners', 'success', "Owner {$name} (#{$ownerId}) updated.");
        } catch (PDOException $exception) {
            $this->redirect('/operator/owners', 'error', $this->friendlyDbError($exception, 'Owner update failed.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/owners', 'error', 'Update failed: ' . $exception->getMessage());
        }
    }

    public function updateDriver(): void
    {
        if (isset($_POST['record_type']) && $_POST['record_type'] === 'owner') {
            $this->updateOwner();
            return;
        }

        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $driverId = (int) ($_POST['record_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic_number'] ?? $_POST['nic'] ?? ''))) ?? '');
        $contact = trim((string) ($_POST['contact'] ?? ''));
        $contact2 = trim((string) ($_POST['contact2'] ?? ''));
        $address = $this->readCombinedAddress();
        $ownerId = (int) ($_POST['owner_id'] ?? 0);

        if ($driverId <= 0 || $name === '' || $nic === '' || $contact === '' || $address === '') {
            $this->redirect('/operator/drivers', 'error', 'Name, NIC Number, Contact, and Address are required to update.');
        }
        $err = $this->nameError($name)
            ?? $this->nicError($nic)
            ?? $this->phoneError($this->formatSriLankaPhone($contact), 'Primary Contact')
            ?? $this->phoneError($this->formatSriLankaPhone($contact2), 'Secondary Contact', false);
        if ($err !== null) {
            $this->redirect('/operator/drivers', 'error', $err);
        }

        try {
            $existing = Driver::findByNic($nic);
            if ($existing !== null && (int) ($existing['driver_id'] ?? 0) !== $driverId) {
                $this->redirect('/operator/drivers', 'error', "NIC {$nic} is already assigned to another driver.");
            }

            $before = Driver::findById($driverId);
            $payload = [
                'name' => substr($name, 0, 150),
                'nic_number' => substr($nic, 0, 20),
                'address' => substr($address, 0, 255),
                'contact' => substr($contact, 0, 20),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
            ];
            if ($ownerId > 0) {
                if (Owner::findById($ownerId) === null) {
                    $this->redirect('/operator/drivers', 'error', 'Selected owner does not exist.');
                }
                $ownersDriver = Driver::otherDriverForOwner($ownerId, $driverId);
                if ($ownersDriver !== null) {
                    $this->redirect(
                        '/operator/drivers',
                        'error',
                        'That owner already has a driver (' . (string) ($ownersDriver['name'] ?? '#' . $ownersDriver['driver_id']) . '). Each owner can have only one driver.'
                    );
                }
                $payload['owner_id'] = $ownerId;
            }
            Driver::updateDriver($driverId, $payload);

            Security::auditLog('driver_updated', ['operator' => $operator['username'] ?? 'operator', 'driver_id' => $driverId]);
            $this->logActivity(
                $operator,
                'UPDATE',
                'drivers',
                'driver',
                $driverId,
                "Updated driver {$name} (#{$driverId})",
                $before,
                $payload
            );
            $this->redirect('/operator/drivers', 'success', "Driver {$name} (#{$driverId}) updated.");
        } catch (PDOException $exception) {
            $this->redirect('/operator/drivers', 'error', $this->friendlyDbError($exception, 'Driver update failed.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/drivers', 'error', 'Update failed: ' . $exception->getMessage());
        }
    }

    public function toggleOwner(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/owners', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['record_id'] ?? 0);
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;
        $targetStatus = $targetActive === 1 ? 'active' : 'inactive';
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($ownerId <= 0) {
            $this->redirect('/operator/owners', 'error', 'Invalid owner selected.');
        }

        try {
            $existing = Owner::findById($ownerId);
            if ($targetActive === 1 && $existing !== null && strtolower((string) ($existing['status'] ?? '')) === 'suspended') {
                $this->redirect('/operator/owners', 'error', "Owner #{$ownerId} is suspended. Unsuspend this owner first before activating.");
            }
            Owner::setStatus($ownerId, $targetStatus);
            UserAccount::setActiveByOwnerId($ownerId, $targetActive);

            Security::auditLog('owner_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'status' => $targetStatus,
            ]);
            $this->logActivity(
                $operator,
                'STATUS_CHANGE',
                'owners',
                'owner',
                $ownerId,
                "Owner #{$ownerId} {$stateLabel}",
                ['status' => $existing['status'] ?? null],
                ['status' => $targetStatus]
            );
            $this->redirect('/operator/owners', 'success', "Owner #{$ownerId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/owners', 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

    public function suspendOwner(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/owners', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['record_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $targetStatus = $targetSuspend === 1 ? 'suspended' : 'inactive';
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($ownerId <= 0) {
            $this->redirect('/operator/owners', 'error', 'Invalid owner selected.');
        }

        if ($targetSuspend === 1 && $remark === '') {
            $this->redirect('/operator/owners', 'error', 'Please enter a suspension reason (remark) before suspending an owner.');
        }

        try {
            $existing = Owner::findById($ownerId);
            Owner::setSuspendedState($ownerId, $targetSuspend, $targetSuspend === 1 ? $remark : null);
            if ($targetSuspend === 1) {
                UserAccount::setActiveByOwnerId($ownerId, 0);
            }
            Security::auditLog('owner_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'status' => $targetStatus,
                'remark' => $targetSuspend === 1 ? $remark : null,
            ]);
            $this->logActivity(
                $operator,
                'SUSPEND_CHANGE',
                'owners',
                'owner',
                $ownerId,
                "Owner #{$ownerId} {$label}" . ($targetSuspend === 1 ? " — Reason: {$remark}" : ''),
                ['status' => $existing['status'] ?? null, 'remark' => $existing['remark'] ?? null],
                ['status' => $targetStatus, 'remark' => $targetSuspend === 1 ? $remark : ($existing['remark'] ?? null)]
            );
            $this->redirect('/operator/owners', 'success', "Owner #{$ownerId} has been {$label}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/owners', 'error', 'Suspension update failed: ' . $exception->getMessage());
        }
    }

    public function toggleDriver(): void
    {
        if (isset($_POST['record_type']) && $_POST['record_type'] === 'owner') {
            $this->toggleOwner();
            return;
        }

        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $driverId = (int) ($_POST['record_id'] ?? 0);
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;
        $targetStatus = $targetActive === 1 ? 'active' : 'inactive';
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($driverId <= 0) {
            $this->redirect('/operator/drivers', 'error', 'Invalid driver selected.');
        }

        try {
            $existing = Driver::findById($driverId);
            if ($targetActive === 1 && $existing !== null && strtolower((string) ($existing['status'] ?? '')) === 'suspended') {
                $this->redirect('/operator/drivers', 'error', "Driver #{$driverId} is suspended. Unsuspend this driver first before activating.");
            }
            Driver::setStatus($driverId, $targetStatus);
            UserAccount::setActiveByDriverId($driverId, $targetActive);

            Security::auditLog('driver_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'driver_id' => $driverId,
                'status' => $targetStatus,
            ]);
            $this->logActivity(
                $operator,
                'STATUS_CHANGE',
                'drivers',
                'driver',
                $driverId,
                "Driver #{$driverId} {$stateLabel}",
                ['status' => $existing['status'] ?? null],
                ['status' => $targetStatus]
            );
            $this->redirect('/operator/drivers', 'success', "Driver #{$driverId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/drivers', 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

    public function suspendDriver(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $driverId = (int) ($_POST['record_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $targetStatus = $targetSuspend === 1 ? 'suspended' : 'inactive';
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($driverId <= 0) {
            $this->redirect('/operator/drivers', 'error', 'Invalid driver selected.');
        }

        if ($targetSuspend === 1 && $remark === '') {
            $this->redirect('/operator/drivers', 'error', 'Please enter a suspension reason (remark) before suspending a driver.');
        }

        try {
            $existing = Driver::findById($driverId);
            Driver::setSuspendedState($driverId, $targetSuspend, $targetSuspend === 1 ? $remark : null);
            if ($targetSuspend === 1) {
                UserAccount::setActiveByDriverId($driverId, 0);
            }
            Security::auditLog('driver_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'driver_id' => $driverId,
                'status' => $targetStatus,
                'remark' => $targetSuspend === 1 ? $remark : null,
            ]);
            $this->logActivity(
                $operator,
                'SUSPEND_CHANGE',
                'drivers',
                'driver',
                $driverId,
                "Driver #{$driverId} {$label}" . ($targetSuspend === 1 ? " — Reason: {$remark}" : ''),
                ['status' => $existing['status'] ?? null, 'remark' => $existing['remark'] ?? null],
                ['status' => $targetStatus, 'remark' => $targetSuspend === 1 ? $remark : ($existing['remark'] ?? null)]
            );
            $this->redirect('/operator/drivers', 'success', "Driver #{$driverId} has been {$label}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/drivers', 'error', 'Suspension update failed: ' . $exception->getMessage());
        }
    }

    public function createVehicle(): void
    {
        $this->requireRole('operator');
        $this->redirect('/operator/vehicles?modal=create');
    }

    public function vehicles(): void
    {
        $operator = $this->requireRole('operator');
        $meta = $this->operatorHeaderMeta($operator);

        $vehiclesRaw = [];
        $vehicleTypesRaw = [];
        $driversRaw = [];
        $ownersRaw = [];
        $turnsRaw = [];
        $nextTurnNo = 1;
        $dbError = null;

        try {
            $vehiclesRaw = Vehicle::allVehicles();
            $vehicleTypesRaw = VehicleType::allTypes();
            $driversRaw = Driver::allDrivers();
            $ownersRaw = Owner::allOwners();
            $turnsRaw = Turn::allTurns();
            $nextTurnNo = Turn::nextTurnNo();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable or schema mismatch detected: ' . $exception->getMessage();
        }

        $vehicleTypeDetailsMap = [];
        $vehicleTypeOptions = [];
        foreach ($vehicleTypesRaw as $vt) {
            $vtId = (int) ($vt['vehicle_type_id'] ?? 0);
            $vtName = trim((string) ($vt['type_name'] ?? ''));
            $vtCap = strtoupper(trim((string) ($vt['capacity'] ?? '')));
            if ($vtId <= 0 || $vtName === '') {
                continue;
            }
            $label = $vtCap !== '' ? ($vtCap . ' — ' . $vtName) : $vtName;
            $vehicleTypeDetailsMap[$vtId] = [
                'type_name' => $vtName,
                'capacity' => $vtCap,
                'label' => $label,
            ];
            if ((int) ($vt['is_active'] ?? 1) === 1) {
                $vehicleTypeOptions[] = [
                    'id' => $vtId,
                    'type_name' => $vtName,
                    'capacity' => $vtCap,
                    'label' => $label,
                ];
            }
        }
        $vehicleTypesList = VehicleType::groupByTypeName($vehicleTypesRaw);

        // One owner = one vehicle, one turn = one vehicle: remember which vehicle already uses each.
        $vehicleByOwner = [];
        $vehicleByTurn = [];
        foreach ($vehiclesRaw as $v) {
            $taken = ['vehicle_id' => (int) ($v['vehicle_id'] ?? 0), 'plate' => (string) ($v['registration_no'] ?? '')];
            if ((int) ($v['owner_id'] ?? 0) > 0) {
                $vehicleByOwner[(int) $v['owner_id']] = $taken;
            }
            if ((int) ($v['turn_id'] ?? 0) > 0) {
                $vehicleByTurn[(int) $v['turn_id']] = $taken;
            }
        }

        $ownerMap = [];
        $ownersList = [];
        $ownerOptions = [];
        foreach ($ownersRaw as $o) {
            $oId = (int) ($o['owner_id'] ?? 0);
            if ($oId <= 0) {
                continue;
            }
            $oName = (string) ($o['name'] ?? '');
            $oNic = (string) ($o['nic_number'] ?? '');
            $ownerMap[$oId] = $oName;
            $ownerOptions[(string) $oId] = $oName;
            $ownersList[] = [
                'id' => $oId,
                'name' => $oName,
                'nic' => $oNic,
                'vehicle_id' => $vehicleByOwner[$oId]['vehicle_id'] ?? 0,
                'vehicle_plate' => $vehicleByOwner[$oId]['plate'] ?? '',
            ];
        }

        $driverMap = [];
        $driversList = [];
        $driverOptions = [];
        foreach ($driversRaw as $d) {
            $dId = (int) ($d['driver_id'] ?? 0);
            if ($dId <= 0) {
                continue;
            }
            $dOwnerId = (int) ($d['owner_id'] ?? 0);
            $dName = (string) ($d['name'] ?? '');
            $dNic = (string) ($d['nic_number'] ?? '');
            $driverMap[$dId] = $dName;
            $driverOptions[(string) $dId] = $dName;
            $driversList[] = [
                'id' => $dId,
                'owner_id' => $dOwnerId,
                'name' => $dName,
                'nic' => $dNic,
                'owner_name' => $ownerMap[$dOwnerId] ?? ('#' . $dOwnerId),
            ];
        }

        $turnMap = [];
        $turnOptions = [];
        $turnsList = [];
        foreach ($turnsRaw as $t) {
            $tId = (int) ($t['turn_id'] ?? 0);
            if ($tId <= 0) {
                continue;
            }
            $tNo = Turn::parseTurnNumber($t['turn_no'] ?? 0);
            $tCode = Turn::formatTurnNo($t['turn_no'] ?? '');
            $tName = (string) ($t['turn_name'] ?? $tCode);
            $turnMap[$tId] = ['turn_no' => $tNo, 'turn_code' => $tCode, 'turn_name' => $tName];
            $turnOptions[(string) $tId] = $tCode . ' — ' . $tName;
            $turnsList[] = [
                'id' => $tId,
                'turn_no' => $tNo,
                'turn_code' => $tCode,
                'turn_name' => $tName,
                'vehicle_id' => $vehicleByTurn[$tId]['vehicle_id'] ?? 0,
                'vehicle_plate' => $vehicleByTurn[$tId]['plate'] ?? '',
            ];
        }

        $vehicles = [];
        $activeCount = 0;
        $inactiveCount = 0;
        $acCount = 0;

        foreach ($vehiclesRaw as $v) {
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $rawStatus = strtolower(trim((string) ($v['status'] ?? 'active')));
            $statusKey = in_array($rawStatus, ['active', 'inactive', 'suspended'], true) ? $rawStatus : 'active';
            $isSuspended = $statusKey === 'suspended';
            $isActive = $statusKey === 'active';
            $acType = strtoupper(trim((string) ($v['actype'] ?? 'AC')));

            if ($isActive) {
                $activeCount++;
            } else {
                $inactiveCount++;
            }
            if ($acType === 'AC') {
                $acCount++;
            }

            $dId = (int) ($v['driver_id'] ?? 0);
            $oId = (int) ($v['owner_id'] ?? 0);
            $tId = (int) ($v['turn_id'] ?? 0);
            $vtId = (int) ($v['vehicle_type_id'] ?? 0);
            $vtInfo = $vtId > 0 ? ($vehicleTypeDetailsMap[$vtId] ?? null) : null;
            $vtName = $vtInfo !== null ? $vtInfo['type_name'] : (string) ($v['vehicle_type'] ?? '');
            $vtCap = $vtInfo !== null ? $vtInfo['capacity'] : (string) ($v['capacity'] ?? '');
            $turnInfo = $tId > 0
                ? ($turnMap[$tId] ?? ['turn_no' => $tId, 'turn_code' => Turn::formatTurnNo($tId), 'turn_name' => 'Turn #' . $tId])
                : ['turn_no' => 0, 'turn_code' => '—', 'turn_name' => '—'];

            $vehicles[] = [
                'id' => $vId,
                'turn_id' => $tId,
                'turn_no' => $turnInfo['turn_no'],
                'turn_code' => $turnInfo['turn_code'],
                'turn_name' => $turnInfo['turn_name'],
                'plate' => (string) ($v['registration_no'] ?? ''),
                'rfid_uid' => (string) ($v['rfid_uid'] ?? ''),
                'vehicle_type_id' => $vtId,
                'type' => $vtName,
                'actype' => $acType,
                'capacity' => $vtCap,
                'area' => (string) ($v['area'] ?? ''),
                'driver_id' => $dId,
                'driver_name' => $driverMap[$dId] ?? ('#' . $dId),
                'owner_id' => $oId,
                'owner_name' => $ownerMap[$oId] ?? ('#' . $oId),
                'registration_date' => (string) ($v['registration_date'] ?? ''),
                'exp_date' => (string) ($v['expiry_date'] ?? ''),
                'remark' => (string) ($v['remark'] ?? ''),
                'status_key' => $statusKey,
                'is_suspended' => $isSuspended,
                'is_active_row' => $isActive,
                'active' => $isActive,
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
            ];
        }

        $oldVehicle = [];
        if (isset($_SESSION['_old_vehicle']) && is_array($_SESSION['_old_vehicle'])) {
            $oldVehicle = $_SESSION['_old_vehicle'];
            unset($_SESSION['_old_vehicle']);
        }

        $this->render('operator/vehicles', array_merge($meta, [
            'title' => 'Vehicles Management',
            'vehicles' => $vehicles,
            'vehicleTypes' => $vehicleTypesList,
            'vehicleTypeOptions' => $vehicleTypeOptions,
            'capacityLabels' => VehicleType::CAPACITY_LABELS,
            'owners' => $ownersList,
            'drivers' => $driversList,
            'turns' => $turnsList,
            'ownerOptions' => $ownerOptions,
            'driverOptions' => $driverOptions,
            'turnOptions' => $turnOptions,
            'nextTurnNo' => $nextTurnNo,
            'nextTurnCode' => Turn::formatTurnNo($nextTurnNo),
            'stats' => [
                'total' => count($vehicles),
                'active' => $activeCount,
                'inactive' => $inactiveCount,
                'ac' => $acCount,
            ],
            'openCreate' => isset($_GET['modal']) && $_GET['modal'] === 'create',
            'old' => $oldVehicle,
            'errors' => [],
            'dbError' => $dbError,
        ]), null);
    }

    public function storeVehicle(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $rfidUid = strtoupper(trim((string) ($_POST['rfid_uid'] ?? '')));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $vehicleTypeName = trim((string) ($_POST['vehicle_type'] ?? ''));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $postedTypeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $turnId = (int) ($_POST['turn_id'] ?? 0);
        $turnName = trim((string) ($_POST['turn_name'] ?? ''));
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $expDate = trim((string) ($_POST['expiry_date'] ?? ''));
        $area = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $remark = trim((string) ($_POST['remark'] ?? ''));

        $activeRaw = strtolower(trim((string) ($_POST['is_active'] ?? '1')));
        $isActive = ($activeRaw === '1' || $activeRaw === 'yes' || $activeRaw === 'active') ? 1 : 0;

        $suspendedRaw = strtolower(trim((string) ($_POST['is_suspended'] ?? '0')));
        $isSuspended = ($suspendedRaw === '1' || $suspendedRaw === 'yes') ? 1 : 0;
        $status = $isSuspended === 1 ? 'suspended' : ($isActive === 1 ? 'active' : 'inactive');

        $_SESSION['_old_vehicle'] = [
            'owner_id' => $ownerId > 0 ? (string) $ownerId : '',
            'driver_id' => $driverId > 0 ? (string) $driverId : '',
            'registration_no' => $plate,
            'rfid_uid' => $rfidUid,
            'vehicle_type_id' => $postedTypeId > 0 ? (string) $postedTypeId : '',
            'actype' => $acType,
            'area' => $area,
            'registration_date' => $regDate,
            'expiry_date' => $expDate,
            'turn_id' => $turnId > 0 ? (string) $turnId : '',
            'turn_name' => $turnName,
            'is_active' => (string) $isActive,
            'is_suspended' => (string) $isSuspended,
            'remark' => $remark,
        ];

        $hasTypeChoice = $postedTypeId > 0 || ($vehicleTypeName !== '' && $capacity !== '');
        if ($ownerId <= 0 || $driverId <= 0 || $plate === '' || !$hasTypeChoice || $regDate === '') {
            $this->redirect(
                '/operator/vehicles?modal=create',
                'error',
                'Owner, Assigned Driver, Registration Number, Vehicle Capacity, and Registration Date are required.'
            );
        }

        if ($turnId <= 0 && $turnName === '') {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Please enter a Turn Name for the auto-assigned Turn Number.');
        }

        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'AC Type must be AC or NON-AC.');
        }

        if (!in_array($area, ['R', 'D'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Area must be R or D.');
        }

        try {
            if (Vehicle::findByRegistrationNo($plate) !== null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', "A vehicle with registration number {$plate} already exists.");
            }
            if ($rfidUid !== '' && Vehicle::findByRfidUid($rfidUid) !== null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', "RFID tag {$rfidUid} is already assigned to another vehicle.");
            }

            $vehicleType = $postedTypeId > 0
                ? VehicleType::findById($postedTypeId)
                : VehicleType::findByTypeAndCapacity($vehicleTypeName, $capacity, true);

            if ($vehicleType === null || (int) ($vehicleType['is_active'] ?? 0) !== 1) {
                $this->redirect(
                    '/operator/vehicles?modal=create',
                    'error',
                    'Please select a valid Vehicle Capacity from the master list.'
                );
            }
            $vehicleTypeId = (int) $vehicleType['vehicle_type_id'];

            if (Owner::findById($ownerId) === null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', 'Selected owner does not exist.');
            }

            $driver = Driver::findById($driverId);
            if ($driver === null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', 'Selected driver does not exist.');
            }
            if ((int) ($driver['owner_id'] ?? 0) !== $ownerId) {
                $this->redirect(
                    '/operator/vehicles?modal=create',
                    'error',
                    'Selected driver does not belong to the chosen owner. Pick a driver assigned to that owner.'
                );
            }

            if ($turnId > 0 && Turn::findById($turnId) === null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', 'Selected turn does not exist.');
            }

            $oneToOneError = $this->vehicleAssignmentError($ownerId, $driverId, $turnId, 0);
            if ($oneToOneError !== null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', $oneToOneError);
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            $assignedTurnCode = '';
            $pdo->beginTransaction();
            try {
                if ($turnId <= 0) {
                    $assignedTurnNo = Turn::nextTurnNo();
                    $assignedTurnCode = Turn::formatTurnNo($assignedTurnNo);
                    $turnId = Turn::createTurn([
                        'turn_no' => $assignedTurnCode,
                        'turn_name' => substr($turnName, 0, 150),
                        'is_active' => 1,
                    ]);
                }

                $payload = [
                    'owner_id' => $ownerId,
                    'driver_id' => $driverId,
                    'turn_id' => $turnId,
                    'registration_no' => substr($plate, 0, 50),
                    'rfid_uid' => $rfidUid !== '' ? substr($rfidUid, 0, 64) : null,
                    'actype' => $acType,
                    'vehicle_type_id' => $vehicleTypeId,
                    'registration_date' => $regDate,
                    'expiry_date' => $this->normalizeDateOrNull($expDate),
                    'area' => $area,
                    'status' => $status,
                    'remark' => $remark !== '' ? $remark : null,
                ];

                if ($status === 'active') {
                    $payload['active_date'] = date('Y-m-d');
                }

                $vehicleId = Vehicle::createVehicle($payload);
                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }
            unset($_SESSION['_old_vehicle']);

            Security::auditLog('vehicle_created', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
                'vehicle_type_id' => $vehicleTypeId,
                'turn_id' => $turnId,
                'turn_code' => $assignedTurnCode,
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'vehicles',
                'vehicle',
                $vehicleId,
                "Registered vehicle {$plate} (#{$vehicleId})" . ($assignedTurnCode !== '' ? " with Turn {$assignedTurnCode} ({$turnName})" : ''),
                null,
                $payload
            );

            $this->redirect(
                '/operator/vehicles',
                'success',
                "Vehicle {$plate} registered successfully" . ($assignedTurnCode !== '' ? " with Turn {$assignedTurnCode} ({$turnName})." : '.')
            );
        } catch (PDOException $exception) {
            $this->redirect('/operator/vehicles?modal=create', 'error', $this->friendlyDbError($exception, 'Could not save vehicle.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Could not save vehicle: ' . $exception->getMessage());
        }
    }

    public function updateVehicle(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? $_POST['plate'] ?? '')));
        $rfidUid = strtoupper(trim((string) ($_POST['rfid_uid'] ?? '')));
        $vehicleTypeName = trim((string) ($_POST['vehicle_type'] ?? ''));
        $postedTypeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? 'AC')));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $areaRaw = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $turnId = (int) ($_POST['turn_id'] ?? 0);
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $expDate = trim((string) ($_POST['expiry_date'] ?? $_POST['exp_date'] ?? ''));
        $remark = trim((string) ($_POST['remark'] ?? ''));

        $activeRaw = strtolower(trim((string) ($_POST['is_active'] ?? '1')));
        $isActive = ($activeRaw === '1' || $activeRaw === 'yes' || $activeRaw === 'active') ? 1 : 0;

        $suspendedStr = strtolower(trim((string) ($_POST['is_suspended'] ?? '0')));
        $isSuspended = ($suspendedStr === '1' || $suspendedStr === 'yes') ? 1 : 0;
        $status = $isSuspended === 1 ? 'suspended' : ($isActive === 1 ? 'active' : 'inactive');

        $hasTypeChoice = $postedTypeId > 0 || ($vehicleTypeName !== '' && $capacity !== '');
        if ($vehicleId <= 0 || $plate === '' || !$hasTypeChoice || $ownerId <= 0 || $driverId <= 0) {
            $this->redirect('/operator/vehicles', 'error', 'Vehicle ID, Registration Number, Vehicle Capacity, Owner, and Driver are required.');
        }

        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicles', 'error', 'AC Type must be AC or NON-AC.');
        }
        if (!in_array($areaRaw, ['R', 'D'], true)) {
            $this->redirect('/operator/vehicles', 'error', 'Area must be R or D.');
        }
        if ($isSuspended === 1 && $remark === '') {
            $this->redirect('/operator/vehicles', 'error', 'Please enter a suspension reason in the Remark field when suspending a vehicle.');
        }

        try {
            $existing = Vehicle::findByRegistrationNo($plate);
            if ($existing !== null && (int) ($existing['vehicle_id'] ?? 0) !== $vehicleId) {
                $this->redirect('/operator/vehicles', 'error', "Registration number {$plate} is already used by another vehicle.");
            }
            if ($rfidUid !== '') {
                $existingRfid = Vehicle::findByRfidUid($rfidUid);
                if ($existingRfid !== null && (int) ($existingRfid['vehicle_id'] ?? 0) !== $vehicleId) {
                    $this->redirect('/operator/vehicles', 'error', "RFID tag {$rfidUid} is already assigned to another vehicle.");
                }
            }

            $vehicleType = $postedTypeId > 0
                ? VehicleType::findById($postedTypeId)
                : VehicleType::findByTypeAndCapacity($vehicleTypeName, $capacity, false);

            if ($vehicleType === null) {
                $this->redirect(
                    '/operator/vehicles',
                    'error',
                    'Please select a valid Vehicle Capacity from the master list.'
                );
            }
            $vehicleTypeId = (int) $vehicleType['vehicle_type_id'];

            $driver = Driver::findById($driverId);
            if ($driver === null || (int) ($driver['owner_id'] ?? 0) !== $ownerId) {
                $this->redirect('/operator/vehicles', 'error', 'Selected driver must belong to the selected owner.');
            }

            if ($turnId > 0 && Turn::findById($turnId) === null) {
                $this->redirect('/operator/vehicles', 'error', 'Selected turn does not exist.');
            }

            $oneToOneError = $this->vehicleAssignmentError($ownerId, $driverId, $turnId, $vehicleId);
            if ($oneToOneError !== null) {
                $this->redirect('/operator/vehicles', 'error', $oneToOneError);
            }

            $currentVehicle = Vehicle::findById($vehicleId);
            $updatePayload = [
                'registration_no' => substr($plate, 0, 50),
                'rfid_uid' => $rfidUid !== '' ? substr($rfidUid, 0, 64) : null,
                'vehicle_type_id' => $vehicleTypeId,
                'actype' => $acType,
                'area' => $areaRaw,
                'owner_id' => $ownerId,
                'driver_id' => $driverId,
                'turn_id' => $turnId > 0 ? $turnId : null,
                'registration_date' => $this->normalizeDateOrNull($regDate),
                'expiry_date' => $this->normalizeDateOrNull($expDate),
                'status' => $status,
                'remark' => $remark !== '' ? $remark : null,
            ];

            if ($status === 'active' && ($currentVehicle === null || strtolower((string) ($currentVehicle['status'] ?? '')) !== 'active')) {
                $updatePayload['active_date'] = date('Y-m-d');
            }

            Vehicle::updateVehicle($vehicleId, $updatePayload);

            Security::auditLog('vehicle_updated', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
                'vehicle_type_id' => $vehicleTypeId,
            ]);
            $this->logActivity(
                $operator,
                'UPDATE',
                'vehicles',
                'vehicle',
                $vehicleId,
                "Updated vehicle {$plate} (#{$vehicleId})",
                $currentVehicle,
                $updatePayload
            );
            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} (#{$vehicleId}) updated.");
        } catch (PDOException $exception) {
            $this->redirect('/operator/vehicles', 'error', $this->friendlyDbError($exception, 'Vehicle update failed.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/vehicles', 'error', 'Vehicle update failed: ' . $exception->getMessage());
        }
    }

    public function toggleVehicle(): void
    {
        $operator = $this->requireRole('operator');
        $returnTo = $this->resolveVehicleReturnPath();
        if (!$this->verifyPostCsrf()) {
            $this->redirect($returnTo, 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;
        $targetStatus = $targetActive === 1 ? 'active' : 'inactive';

        if ($vehicleId <= 0) {
            $this->redirect($returnTo, 'error', 'Invalid vehicle selected.');
        }

        try {
            $existing = Vehicle::findById($vehicleId);
            if ($targetActive === 1 && $existing !== null && strtolower((string) ($existing['status'] ?? '')) === 'suspended') {
                $this->redirect($returnTo, 'error', "Vehicle #{$vehicleId} is suspended. Unsuspend this vehicle first before activating.");
            }
            Vehicle::setStatus($vehicleId, $targetStatus);

            $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';
            Security::auditLog('vehicle_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'status' => $targetStatus,
            ]);
            $this->logActivity(
                $operator,
                'STATUS_CHANGE',
                'vehicles',
                'vehicle',
                $vehicleId,
                "Vehicle #{$vehicleId} {$stateLabel}",
                ['status' => $existing['status'] ?? null],
                ['status' => $targetStatus]
            );
            $this->redirect($returnTo, 'success', "Vehicle #{$vehicleId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($returnTo, 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

    public function suspendVehicle(): void
    {
        $operator = $this->requireRole('operator');
        $returnTo = $this->resolveVehicleReturnPath();
        if (!$this->verifyPostCsrf()) {
            $this->redirect($returnTo, 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $targetStatus = $targetSuspend === 1 ? 'suspended' : 'inactive';
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($vehicleId <= 0) {
            $this->redirect($returnTo, 'error', 'Invalid vehicle selected.');
        }

        if ($targetSuspend === 1 && $remark === '') {
            $this->redirect($returnTo, 'error', 'Please enter a suspension reason (remark) before suspending a vehicle.');
        }

        try {
            $existing = Vehicle::findById($vehicleId);
            Vehicle::setSuspendedState($vehicleId, $targetSuspend, $targetSuspend === 1 ? $remark : null);

            Security::auditLog('vehicle_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'status' => $targetStatus,
                'remark' => $targetSuspend === 1 ? $remark : null,
            ]);
            $this->logActivity(
                $operator,
                'SUSPEND_CHANGE',
                'vehicles',
                'vehicle',
                $vehicleId,
                "Vehicle #{$vehicleId} {$label}" . ($targetSuspend === 1 ? " — Reason: {$remark}" : ''),
                ['status' => $existing['status'] ?? null, 'remark' => $existing['remark'] ?? null],
                ['status' => $targetStatus, 'remark' => $targetSuspend === 1 ? $remark : ($existing['remark'] ?? null)]
            );
            $this->redirect($returnTo, 'success', "Vehicle #{$vehicleId} has been {$label}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($returnTo, 'error', 'Suspension update failed: ' . $exception->getMessage());
        }
    }

    private function resolveVehicleReturnPath(): string
    {
        $raw = isset($_POST['return_to']) && is_string($_POST['return_to']) ? trim($_POST['return_to']) : '';
        return in_array($raw, ['/operator/vehicles', '/operator/vehicle-reg'], true)
            ? $raw
            : '/operator/vehicles';
    }

    private function verifyPostCsrf(): bool
    {
        $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return $this->verifyCsrf(is_string($token) ? $token : null);
    }

    private function readCombinedAddress(): string
    {
        $single = trim((string) ($_POST['address'] ?? ''));
        if ($single !== '') {
            return $single;
        }
        $line1 = trim((string) ($_POST['address1'] ?? ''));
        $line2 = trim((string) ($_POST['address2'] ?? ''));
        return trim($line1 . ($line2 !== '' ? ', ' . $line2 : ''), ', ');
    }

    private function parseEntityStatus(string $raw): string
    {
        $clean = strtolower(trim($raw));
        if ($clean === 'suspended') {
            return 'suspended';
        }
        if ($clean === 'inactive' || $clean === '0' || $clean === 'no') {
            return 'inactive';
        }
        return 'active';
    }

    private function normalizeDateOrNull(string $raw): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean) === 1) {
            return $clean;
        }
        $ts = strtotime($clean);
        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    /**
     * Sri Lankan NIC: 9 digits + V/X (old format) or 12 digits (new format). Input is already upper-cased.
     */
    private function nicError(string $nic, string $label = 'NIC Number'): ?string
    {
        if (preg_match('/^(\d{9}[VX]|\d{12})$/', $nic) !== 1) {
            return $label . ' is not valid. Use 9 digits followed by V (e.g. 881234567V) or 12 digits (e.g. 199012345678).';
        }
        return null;
    }

    /**
     * Validates a number already passed through formatSriLankaPhone(): "+" followed by digits (spaces allowed).
     * Sri Lankan numbers (+94) must have exactly 9 digits after the country code; other countries 8-15 digits.
     */
    private function phoneError(string $formatted, string $label, bool $required = true): ?string
    {
        if ($formatted === '') {
            return $required ? $label . ' is required.' : null;
        }
        $digits = preg_replace('/\D+/', '', $formatted) ?? '';
        $lengthOk = str_starts_with($digits, '94')
            ? strlen($digits) === 11
            : strlen($digits) >= 8 && strlen($digits) <= 15;
        if (preg_match('/^\+[\d ]+$/', $formatted) !== 1 || !$lengthOk) {
            return $label . ' is not valid. Enter a 9-digit number after +94 (digits only), e.g. 77 123 4567 or 077 123 4567.';
        }
        return null;
    }

    /**
     * One owner = one vehicle + one driver, and each turn belongs to one vehicle.
     * Returns an error message if the owner, driver or turn is already used by another vehicle.
     */
    private function vehicleAssignmentError(int $ownerId, int $driverId, int $turnId, int $exceptVehicleId): ?string
    {
        $other = Vehicle::otherVehicleForOwner($ownerId, $exceptVehicleId);
        if ($other !== null) {
            return 'This owner already has a vehicle (' . (string) ($other['registration_no'] ?? '#' . $other['vehicle_id'])
                . '). Each owner can have only one vehicle.';
        }
        $other = Vehicle::otherVehicleForDriver($driverId, $exceptVehicleId);
        if ($other !== null) {
            return 'This driver is already assigned to vehicle ' . (string) ($other['registration_no'] ?? '#' . $other['vehicle_id'])
                . '. Each driver can drive only one vehicle.';
        }
        $other = Vehicle::otherVehicleForTurn($turnId, $exceptVehicleId);
        if ($other !== null) {
            return 'That turn is already used by vehicle ' . (string) ($other['registration_no'] ?? '#' . $other['vehicle_id'])
                . '. Each turn belongs to one vehicle; leave it blank to create a new turn.';
        }
        return null;
    }

    /**
     * Person names: 2-150 characters, letters, spaces, dots, apostrophes and hyphens only.
     */
    private function nameError(string $name, string $label = 'Full Name'): ?string
    {
        $len = mb_strlen($name);
        if ($len < 2 || $len > 150 || preg_match("/^[\\p{L}][\\p{L} .'\\-]*$/u", $name) !== 1) {
            return $label . ' is not valid. Use letters only (spaces, dots, apostrophes and hyphens allowed).';
        }
        return null;
    }

    private function formatSriLankaPhone(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }
        if (strpos($trimmed, '+') === 0) {
            return $trimmed;
        }
        $clean = ltrim($trimmed, '0');
        return '+94 ' . $clean;
    }

    /**
     * @param array<string, mixed> $operator
     * @param int|string|null $recordId
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function logActivity(
        array $operator,
        string $actionType,
        string $module,
        ?string $targetTable,
        $recordId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        UserActivityLog::record([
            'actor_type' => strtoupper((string) ($operator['access_level'] ?? $operator['role'] ?? 'OPERATOR')),
            'actor_user_id' => isset($operator['user_id']) ? (int) $operator['user_id'] : null,
            'actor_username' => (string) ($operator['username'] ?? ''),
            'actor_name' => (string) ($operator['name'] ?? ''),
            'action_type' => $actionType,
            'module' => $module,
            'target_table' => $targetTable,
            'target_record_id' => $recordId,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'action_status' => 'SUCCESS',
        ]);
    }

    private function friendlyDbError(PDOException $exception, string $fallback): string
    {
        $code = (int) ($exception->errorInfo[1] ?? 0);
        $msg = (string) $exception->getMessage();
        if ($code === 1062) {
            if (stripos($msg, 'registration') !== false) {
                return 'A vehicle with that registration number already exists.';
            }
            if (stripos($msg, 'rfid') !== false) {
                return 'That RFID tag UID is already assigned to another vehicle.';
            }
            if (stripos($msg, 'turn_no') !== false) {
                return 'That turn number already exists. Pick it from the list or use a new number.';
            }
            if (stripos($msg, 'uq_vehicle_type') !== false) {
                return 'That vehicle type and capacity combination already exists.';
            }
            return 'A duplicate unique value (NIC, username, or registration number) already exists.';
        }
        if ($code === 1452) {
            if (stripos($msg, 'fk_vehicle_type') !== false) {
                return 'Selected vehicle type does not exist.';
            }
            if (stripos($msg, 'fk_vehicle_driver_owner') !== false) {
                return 'Selected driver must belong to the selected owner.';
            }
            if (stripos($msg, 'fk_vehicle_turn') !== false) {
                return 'Selected turn does not exist.';
            }
            return 'Invalid owner, driver, vehicle type, or turn reference selected.';
        }
        if ($code === 1451) {
            return 'This record is linked to another record and cannot be modified in this way.';
        }
        return $fallback . ' ' . $msg;
    }

    /**
     * @param array<string, mixed> $operator
     * @return array{name: string, initials: string, role: string, unread: int}
     */
    private function operatorHeaderMeta(array $operator): array
    {
        $rawName = trim((string) ($operator['name'] ?? $operator['username'] ?? 'Operator'));
        return [
            'name' => $rawName,
            'initials' => $this->buildInitials($rawName),
            'role' => 'ASA Operator',
            'unread' => 0,
        ];
    }

    // =========================================================================
    // MANUAL PAYMENT (Operator Counter Payment)
    // =========================================================================

    public function manualPayment(): void
    {
        $operator = $this->requireRole('operator');

        $allPayments = [];
        $stats = [
            'total' => 0,
            'success' => 0,
            'pending' => 0,
            'failed' => 0,
            'collected' => 0.0,
            'manual_count' => 0,
        ];
        try {
            if (VehiclePayments::isAvailable()) {
                $allPayments = VehiclePayments::recentAll(500);
                $stats['total'] = count($allPayments);
                foreach ($allPayments as $p) {
                    $st = strtolower(trim((string) ($p['status'] ?? 'pending')));
                    if ($st === 'success') {
                        $stats['success']++;
                        $stats['collected'] += (float) ($p['amount'] ?? 0.0);
                    } elseif ($st === 'pending') {
                        $stats['pending']++;
                    } else {
                        $stats['failed']++;
                    }
                    if (strtoupper(trim((string) ($p['payment_method'] ?? ''))) === 'MANUAL') {
                        $stats['manual_count']++;
                    }
                }
            }
        } catch (PDOException|RuntimeException $e) {
            $allPayments = [];
        }

        $this->render('operator/manual_payment', $this->operatorHeaderMeta($operator) + [
            'title' => 'Payments & Manual Counter',
            'activeNav' => 'manual_payment',
            'defaultDate' => date('Y-m-d'),
            'defaultAmount' => DriverPayment::MONTHLY_FEE,
            'allPayments' => $allPayments,
            'paymentStats' => $stats,
            'openCreate' => isset($_GET['modal']) && $_GET['modal'] === 'create',
        ], null);
    }

    public function lookupManualPaymentOwner(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $paymentHelper = new DriverPayment();
        $nic = $paymentHelper->normalizeNic((string) ($body['nic'] ?? ''));
        if (!$paymentHelper->isValidNic($nic)) {
            $this->json(['error' => 'Enter a valid Sri Lankan NIC (9 digits + V/X, or 12 digits).'], 422);
            return;
        }

        try {
            $owner = Owner::findByNic($nic);
            if ($owner === null) {
                $this->json(['error' => 'No registered owner found with NIC ' . $nic . '.'], 404);
                return;
            }

            $ownerId = (int) ($owner['owner_id'] ?? 0);
            $rawVehicles = Vehicle::findByOwnerId($ownerId);
            $rawDrivers = Driver::findByOwnerId($ownerId);

            $driverMap = [];
            foreach ($rawDrivers as $d) {
                $dId = (int) ($d['driver_id'] ?? 0);
                if ($dId > 0) {
                    $driverMap[$dId] = $d;
                }
            }

            $turnMap = [];
            try {
                foreach (Turn::allTurns() as $t) {
                    $tId = (int) ($t['turn_id'] ?? 0);
                    if ($tId > 0) {
                        $turnMap[$tId] = Turn::displayNo($t, '#' . $tId);
                    }
                }
            } catch (PDOException|RuntimeException $turnEx) {
                $turnMap = [];
            }

            $vehicles = [];
            foreach ($rawVehicles as $v) {
                $dId = (int) ($v['driver_id'] ?? 0);
                $tId = (int) ($v['turn_id'] ?? 0);
                $drv = $driverMap[$dId] ?? null;

                $rawSt = strtolower(trim((string) ($v['status'] ?? 'active')));
                $stKey = in_array($rawSt, ['active', 'inactive', 'suspended'], true) ? $rawSt : 'active';
                $expRaw = trim((string) ($v['expiry_date'] ?? ''));
                $expTs = $expRaw !== '' ? strtotime($expRaw) : false;
                $areaCode = strtoupper(trim((string) ($v['area'] ?? '')));
                $areaLabel = $areaCode === 'R' ? 'R (Regular)' : ($areaCode === 'D' ? 'D (Domestic)' : '—');

                $vehicles[] = [
                    'vehicle_id' => (int) ($v['vehicle_id'] ?? 0),
                    'registration_no' => (string) ($v['registration_no'] ?? ''),
                    'vehicle_type' => (string) ($v['vehicle_type'] ?? 'Taxi'),
                    'capacity' => (string) ($v['capacity'] ?? ''),
                    'actype' => strtoupper(trim((string) ($v['actype'] ?? '—'))),
                    'area' => $areaCode,
                    'area_label' => $areaLabel,
                    'status' => $stKey,
                    'status_label' => $stKey === 'suspended' ? 'Suspended' : ($stKey === 'inactive' ? 'Inactive' : 'Active'),
                    'active_date' => (string) ($v['active_date'] ?? ''),
                    'expiry_date' => $expRaw,
                    'expiry_label' => $expTs !== false ? date('d M Y', $expTs) : 'Not Set',
                    'turn_id' => $tId,
                    'turn_name' => $turnMap[$tId] ?? ($tId > 0 ? 'Turn #' . $tId : 'Not Assigned'),
                    'driver_id' => $dId,
                    'driver_name' => $drv !== null ? (string) ($drv['name'] ?? 'Unassigned') : 'Unassigned',
                    'driver_nic' => $drv !== null ? (string) ($drv['nic_number'] ?? '') : '',
                    'driver_contact' => $drv !== null ? (string) ($drv['contact'] ?? '') : '',
                    'remark' => (string) ($v['remark'] ?? ''),
                ];
            }

            $oRawSt = strtolower(trim((string) ($owner['status'] ?? 'active')));
            $oStKey = in_array($oRawSt, ['active', 'inactive', 'suspended'], true) ? $oRawSt : 'active';

            $this->json([
                'owner' => [
                    'owner_id' => $ownerId,
                    'name' => (string) ($owner['name'] ?? ''),
                    'nic_number' => (string) ($owner['nic_number'] ?? $nic),
                    'contact' => (string) ($owner['contact'] ?? ''),
                    'contact2' => (string) ($owner['contact2'] ?? ''),
                    'address' => (string) ($owner['address'] ?? ''),
                    'status' => $oStKey,
                    'status_label' => $oStKey === 'suspended' ? 'Suspended' : ($oStKey === 'inactive' ? 'Inactive' : 'Active'),
                ],
                'vehicles' => $vehicles,
                'default_amount' => DriverPayment::MONTHLY_FEE,
            ]);
        } catch (PDOException|RuntimeException $e) {
            $this->json(['error' => 'Could not verify owner NIC. Please check the database connection.'], 500);
        }
    }

    public function finalizeManualPayment(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $paymentHelper = new DriverPayment();
        $paymentDate = trim((string) ($body['payment_date'] ?? ''));
        $ownerId = isset($body['owner_id']) && is_numeric($body['owner_id']) ? (int) $body['owner_id'] : 0;
        $ownerNic = $paymentHelper->normalizeNic((string) ($body['owner_nic'] ?? ''));
        $vehicleId = isset($body['vehicle_id']) && is_numeric($body['vehicle_id']) ? (int) $body['vehicle_id'] : 0;
        $receiptNo = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($body['receipt_no'] ?? ''))) ?? '');
        $amountRaw = $body['amount'] ?? DriverPayment::MONTHLY_FEE;
        $amount = is_numeric($amountRaw) ? round((float) $amountRaw, 2) : 0.0;

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $paymentDate);
        if ($dt === false || $dt->format('Y-m-d') !== $paymentDate) {
            $this->json(['error' => 'Please select a valid payment date.'], 422);
            return;
        }

        if ($ownerId <= 0 || !$paymentHelper->isValidNic($ownerNic)) {
            $this->json(['error' => 'Please verify a valid owner NIC first.'], 422);
            return;
        }

        if ($vehicleId <= 0) {
            $this->json(['error' => 'Please select a vehicle for this payment.'], 422);
            return;
        }

        if ($receiptNo === '' || strlen($receiptNo) < 2 || strlen($receiptNo) > 40 || preg_match('/^[A-Z0-9\-\/_. ]+$/', $receiptNo) !== 1) {
            $this->json(['error' => 'Enter a valid Receipt No (2–40 characters: letters, numbers, -, /, _, .).'], 422);
            return;
        }

        if ($amount <= 0.0 || $amount > 9999999.99) {
            $this->json(['error' => 'Enter a valid payment amount greater than 0.'], 422);
            return;
        }

        try {
            $owner = Owner::findById($ownerId);
            if ($owner === null || $paymentHelper->normalizeNic((string) ($owner['nic_number'] ?? '')) !== $ownerNic) {
                $this->json(['error' => 'Owner record does not match the verified NIC. Please re-check NIC.'], 404);
                return;
            }

            $vehicle = Vehicle::findById($vehicleId);
            if ($vehicle === null || (int) ($vehicle['owner_id'] ?? 0) !== $ownerId) {
                $this->json(['error' => 'Selected vehicle does not belong to this owner.'], 422);
                return;
            }

            if (VehiclePayments::findByReference($receiptNo) !== null) {
                $this->json(['error' => 'Receipt No "' . $receiptNo . '" is already recorded. Please verify the receipt number.'], 409);
                return;
            }

            $validFrom = $dt->format('Y-m-d');
            $validUntil = $dt->modify('+1 month')->format('Y-m-d');
            $paidAt = $validFrom . ' ' . date('H:i:s');
            $vehicleNo = (string) ($vehicle['registration_no'] ?? '');

            $paymentPayload = [
                'reference' => $receiptNo,
                'account_role' => 'owner',
                'owner_id' => $ownerId,
                'vehicle_id' => $vehicleId,
                'payer_nic' => (string) $owner['nic_number'],
                'payer_name' => (string) $owner['name'],
                'vehicle_no' => $vehicleNo,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'amount' => $amount,
                'currency' => 'LKR',
                'status' => 'success',
                'payment_method' => 'MANUAL',
                'paid_at' => $paidAt,
            ];

            $paymentId = VehiclePayments::create($paymentPayload);

            // Activate vehicle, driver, and owner for the 1-month eligibility cycle (skipping suspended records)
            $wasSuspended = strtolower(trim((string) ($vehicle['status'] ?? ''))) === 'suspended';
            $paymentHelper->activateAfterSuccess(
                $vehicleId,
                (int) ($vehicle['driver_id'] ?? 0),
                $ownerId,
                $validFrom,
                $validUntil
            );

            // Record activation log entry when vehicle has a linked turn
            $turnId = (int) ($vehicle['turn_id'] ?? 0);
            if ($turnId > 0 && !$wasSuspended) {
                try {
                    ActivationLog::create([
                        'turn_id' => $turnId,
                        'activation_date' => $validFrom,
                        'activation_time' => date('H:i:s'),
                        'method' => 'PAYMENT',
                        'cycle' => 1,
                        'operator' => (string) ($operator['username'] ?? $operator['name'] ?? 'operator'),
                    ]);
                } catch (PDOException|RuntimeException $actEx) {
                    // Non-fatal if activation log insert fails
                }
            }

            $this->logActivity(
                $operator,
                'MANUAL_PAYMENT',
                'PAYMENTS',
                'payments',
                $receiptNo,
                'Recorded manual counter payment ' . $receiptNo . ' for ' . $vehicleNo . ' (Owner: ' . (string) $owner['name'] . ').',
                null,
                [
                    'payment_id' => $paymentId,
                    'reference' => $receiptNo,
                    'owner_id' => $ownerId,
                    'vehicle_id' => $vehicleId,
                    'vehicle_no' => $vehicleNo,
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                    'amount' => $amount,
                    'payment_method' => 'MANUAL',
                ]
            );

            $billUrl = $this->url('/operator/manual-payment/bill?ref=' . rawurlencode($receiptNo) . '&print=1');
            $viewBillUrl = $this->url('/operator/manual-payment/bill?ref=' . rawurlencode($receiptNo));

            $this->json([
                'ok' => true,
                'payment_id' => $paymentId,
                'reference' => $receiptNo,
                'bill_url' => $billUrl,
                'view_bill_url' => $viewBillUrl,
                'vehicle_suspended' => $wasSuspended,
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
                'period_label' => date('d M Y', strtotime($validFrom)) . ' – ' . date('d M Y', strtotime($validUntil)),
            ]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                $this->json(['error' => 'Receipt No "' . $receiptNo . '" is already recorded. Please enter a unique receipt number.'], 409);
                return;
            }
            $this->json(['error' => $this->friendlyDbError($e, 'Could not finalize manual payment.')], 500);
        } catch (RuntimeException $e) {
            $this->json(['error' => 'Database connection unavailable. Please try again.'], 500);
        }
    }

    public function manualPaymentBill(): void
    {
        $operator = $this->requireRole('operator');
        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';

        if ($ref === '') {
            $this->redirect('/operator/manual-payment', 'error', 'No receipt reference provided.');
        }

        $payment = null;
        $owner = null;
        $vehicle = null;
        $driver = null;
        $turn = null;

        try {
            $payment = VehiclePayments::findByReference($ref);
            if ($payment !== null) {
                $ownerId = (int) ($payment['owner_id'] ?? 0);
                $vehicleId = (int) ($payment['vehicle_id'] ?? 0);
                if ($ownerId > 0) {
                    $owner = Owner::findById($ownerId);
                }
                if ($vehicleId > 0) {
                    $vehicle = Vehicle::findById($vehicleId);
                    if ($vehicle !== null) {
                        $dId = (int) ($vehicle['driver_id'] ?? 0);
                        $tId = (int) ($vehicle['turn_id'] ?? 0);
                        if ($dId > 0) {
                            $driver = Driver::findById($dId);
                        }
                        if ($tId > 0) {
                            $turn = Turn::findById($tId);
                        }
                    }
                }
            }
        } catch (PDOException|RuntimeException $e) {
            $payment = null;
        }

        if ($payment === null) {
            $this->redirect('/operator/manual-payment', 'error', 'Payment bill not found for receipt ' . $ref . '.');
        }

        $this->render('operator/manual_payment_bill', [
            'payment' => $payment,
            'owner' => $owner,
            'vehicle' => $vehicle,
            'driver' => $driver,
            'turn' => $turn,
            'operatorName' => (string) ($operator['name'] ?? $operator['username'] ?? 'ASA Operator'),
            'operatorUsername' => (string) ($operator['username'] ?? ''),
            'print' => !empty($_GET['print']),
        ], null);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requireOperatorJsonAuth(): ?array
    {
        Security::sendNoCacheHeaders();
        $user = Security::currentAuthUser();
        if ($user === null || (string) ($user['role'] ?? '') !== 'operator') {
            $this->json(['error' => 'Operator session expired. Please sign in again.'], 401);
            return null;
        }
        return $user;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function verifyJsonCsrf(array $body): bool
    {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $token = is_string($headerToken) && $headerToken !== ''
            ? $headerToken
            : (isset($body['_token']) && is_string($body['_token']) ? $body['_token'] : null);
        return $this->verifyCsrf($token);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function saleEnd(): void
    {
        $this->comingSoon('Sale End');
    }

    /**
     * Bill History: searchable, filterable list of issued and cancelled PAX bills.
     */
    public function bills(): void
    {
        $operator = $this->requireRole('operator');

        $bills = [];
        $totalCount = 0;
        $passengersByRef = [];
        $destNames = [];
        $turnLabels = [];
        $dbError = null;

        try {
            $bills = BillDetail::recent(500);
            $totalCount = BillDetail::countAll();
            $passengersByRef = Pasenger::groupByRefNos(array_map(
                static fn(array $b): int => (int) ($b['refNo'] ?? 0),
                $bills
            ));
            $destNames = Destination::nameMapByDesNo();
            foreach (Turn::allTurns() as $t) {
                $tId = (int) ($t['turn_id'] ?? 0);
                if ($tId > 0) {
                    $turnLabels[$tId] = Turn::displayNo($t, '#' . $tId);
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Bills could not be loaded: ' . $exception->getMessage();
        }

        $stats = ['total' => count($bills), 'issued' => 0, 'cancelled' => 0, 'revenue' => 0.0];
        $dateOptionsMap = [];
        foreach ($bills as $b) {
            $bdate = trim((string) ($b['bdate'] ?? ''));
            if ($bdate !== '') {
                $ts = strtotime($bdate);
                if ($ts !== false) {
                    $dateOptionsMap[date('d M Y', $ts)] = true;
                }
            }
            if (strtoupper(trim((string) ($b['CancelState'] ?? 'N'))) === 'Y') {
                $stats['cancelled']++;
                continue;
            }
            $stats['issued']++;
            $stats['revenue'] += (float) ($b['price'] ?? 0);
        }

        $this->render('operator/bills', $this->operatorHeaderMeta($operator) + [
            'title' => 'Bill History',
            'activeNav' => 'bills',
            'bills' => $bills,
            'totalCount' => $totalCount,
            'passengersByRef' => $passengersByRef,
            'destNames' => $destNames,
            'turnLabels' => $turnLabels,
            'dateOptions' => array_keys($dateOptionsMap),
            'stats' => $stats,
            'dbError' => $dbError,
        ], null);
    }

    /**
     * Printable bill with its passengers.
     */
    public function billDetail(string $id): void
    {
        $operator = $this->requireRole('operator');

        $refNo = ctype_digit($id) ? (int) $id : 0;
        $bill = null;
        $passengers = [];
        $destination = null;
        $turnLabel = '';

        try {
            $bill = BillDetail::findByRefNo($refNo);
            if ($bill !== null) {
                $passengers = Pasenger::forBill($refNo);
                $destination = Destination::findByDesNo((string) ($bill['DesNO'] ?? ''));
                $turnId = (int) ($bill['turn_id'] ?? 0);
                if ($turnId > 0) {
                    $turn = Turn::findById($turnId);
                    $turnLabel = Turn::displayNo($turn, '');
                }
            }
        } catch (PDOException|RuntimeException $exception) {
            $bill = null;
        }

        if ($bill === null) {
            $this->redirect('/operator/pax-bill', 'error', 'Bill #' . ($refNo > 0 ? $refNo : $id) . ' was not found.');
            return;
        }

        $this->render('operator/bill_detail', $this->operatorHeaderMeta($operator) + [
            'title' => 'Bill #' . $refNo,
            'bill' => $bill,
            'passengers' => $passengers,
            'destination' => $destination,
            'turnLabel' => $turnLabel,
            'autoPrint' => isset($_GET['print']),
        ], null);
    }

    public function reports(): void
    {
        $this->comingSoon('Reports');
    }

    public function notifications(): void
    {
        $this->comingSoon('Notifications');
    }

    public function help(): void
    {
        $this->comingSoon('Help & Support');
    }

    public function profile(): void
    {
        $this->comingSoon('My Profile');
    }

    private function comingSoon(string $section): void
    {
        $this->requireRole('operator');
        $this->redirect('/operator/dashboard', 'info', $section . ' module is not implemented yet.');
    }

    private function buildInitials(string $name): string
    {
        $parts = preg_split('/[\s_-]+/', trim($name)) ?: [];
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}

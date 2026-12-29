<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivationLog;
use App\Models\BillDetail;
use App\Models\CancelBill;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\DriverPayment;
use App\Models\MonthlyIncomeLimit;
use App\Models\Owner;
use App\Models\Pasenger;
use App\Models\ShiftSale;
use App\Models\ShiftType;
use App\Models\Turn;
use App\Models\UserAccount;
use App\Models\UserActivityLog;
use App\Models\Vehicle;
use App\Models\VehiclePayments;
use App\Models\VehicleType;
use App\Services\BillPricing;
use App\Services\CycleService;
use App\Services\ShiftSaleService;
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
        // [Live Turn Status Card - removable]
        $liveTurnStatus = [
            'currentCycle' => 1,
            'currentVehicle' => null,
            'specialNext' => [],
            'lastSpecialTurn' => null,
            'onTripCount' => 0,
            'monthlyCap' => null,
        ];

        try {
            $recentBills = BillDetail::recent(25);
            $totalBillsCount = BillDetail::countAll();
            $activeVehicles = Vehicle::countActive();
            $totalVehicles = Vehicle::countAll();
            $totalDrivers = Driver::countAll();

            // [Live Turn Status Card - removable]
            $cycleService = new CycleService();
            $dashMonthlyCap = MonthlyIncomeLimit::currentLimit();
            $specialSlots = [];
            foreach ($cycleService->peekSpecialByCategory() as $slot) {
                $specialSlots[] = [
                    'key' => $slot['key'],
                    'label' => $slot['label'],
                    'vehicle' => $this->formatNextVehicle($slot['vehicle'], $dashMonthlyCap),
                ];
            }
            $liveTurnStatus = [
                'currentCycle' => $cycleService->currentCycleNumber(),
                'currentVehicle' => $this->formatNextVehicle($cycleService->peekNext(), $dashMonthlyCap),
                'specialNext' => $specialSlots,
                'lastSpecialTurn' => $cycleService->latestSpecialTurn(),
                'onTripCount' => count($cycleService->onTrip()),
                'monthlyCap' => $dashMonthlyCap,
            ];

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
            'liveTurnStatus' => $liveTurnStatus,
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
        $openShift = null;
        $monthlyCap = null;
        $cappedVehicles = [];
        $dbError = null;


        try {
            $destinations = Destination::allDestinations();
            $turns = Turn::allTurns();
            $cycleService = new CycleService();
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
            $onTrip = $cycleService->onTrip();
            $nextVehicle = $this->formatNextVehicle($cycleService->peekNext(), $monthlyCap);
            $cappedVehicles = $cycleService->cappedVehicles();
            $openShift = (new ShiftSaleService())->currentOpen();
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
        $openCreate = $openShift !== null && (strpos($requestUri, '/pax-bill/create') !== false
            || (isset($_GET['modal']) && $_GET['modal'] === 'create'));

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
            'openShift' => $openShift,
            'monthlyCap' => $monthlyCap,
            'cappedVehicles' => $cappedVehicles,
            'stats' => $stats,
            'dbError' => $dbError,
            'openCreate' => $openCreate,
            'pricing' => BillPricing::config(),
        ], null);
    }

    /**
     * JSON: peek at the next available vehicle matching the current PAX bill selection
     * (normal queue front, or filtered Special Request / AC / fare-cap vehicle).
     */
    public function nextPaxVehicle(): void
    {
        $operator = $this->requireOperatorJsonAuth();
        if ($operator === null) {
            return;
        }

        try {
            $cycleService = new CycleService();
            $monthlyCap = MonthlyIncomeLimit::currentLimit();

            $hasFilters = isset($_GET['special_request'])
                || isset($_GET['capacity'])
                || isset($_GET['actype'])
                || isset($_GET['fare']);

            if (!$hasFilters) {
                $vehicle = $this->formatNextVehicle($cycleService->peekNext(), $monthlyCap);
                $this->json([
                    'ok' => true,
                    'vehicle' => $vehicle,
                    'normalVehicle' => $vehicle,
                    'special' => false,
                    'monthlyCap' => $monthlyCap,
                    'message' => $vehicle === null ? 'No active vehicle available in queue.' : null,
                ]);
                return;
            }

            $specialRequest = filter_var($_GET['special_request'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $rawAc = strtoupper(trim((string) ($_GET['actype'] ?? '')));
            $actype = in_array($rawAc, BillPricing::AC_TYPES, true) ? $rawAc : 'NON-AC';
            $rawCap = strtoupper(trim((string) ($_GET['capacity'] ?? '')));
            $capacity = in_array($rawCap, BillPricing::CAPACITIES, true) ? $rawCap : 'F0';
            $rawFare = $_GET['fare'] ?? 0;
            $fare = is_numeric($rawFare) ? max(0.0, round((float) $rawFare, 2)) : 0.0;

            $preview = $cycleService->peekDispatch($capacity, $actype, $specialRequest, $fare);
            $this->json([
                'ok' => true,
                'vehicle' => $this->formatNextVehicle($preview['vehicle'], $monthlyCap),
                'normalVehicle' => $this->formatNextVehicle($preview['normalVehicle'], $monthlyCap),
                'special' => (bool) $preview['special'],
                'monthlyCap' => $monthlyCap,
                'message' => $preview['error'],
            ]);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Could not load the next turn vehicle.'], 500);
        }
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    private function formatNextVehicle(?array $row, ?float $monthlyCap = null): ?array
    {
        if ($row === null) {
            return null;
        }

        $monthIncome = round((float) ($row['month_income'] ?? 0.0), 2);
        $remainingCap = $monthlyCap !== null ? round(max(0.0, $monthlyCap - $monthIncome), 2) : null;

        return [
            'vehicle_id' => (int) ($row['vehicle_id'] ?? 0),
            'turn_id' => (int) ($row['turn_id'] ?? 0),
            'turn_no' => (string) ($row['turn_no'] ?? ''),
            'registration_no' => (string) ($row['registration_no'] ?? ''),
            'type_name' => (string) ($row['type_name'] ?? ''),
            'capacity' => strtoupper(trim((string) ($row['capacity'] ?? 'F0'))),
            'actype' => strtoupper(trim((string) ($row['actype'] ?? 'AC'))),
            'driver_name' => (string) ($row['driver_name'] ?? ''),
            'effective_vrc' => (int) ($row['effective_vrc'] ?? 0),
            'month_income' => $monthIncome,
            'monthly_cap' => $monthlyCap,
            'remaining_cap' => $remainingCap,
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
                $this->json(['error' => 'Please select a category (F0 - F3) for this special request.'], 422);
                return;
            }
        } elseif (!in_array($capacity, BillPricing::CAPACITIES, true)) {
            $capacity = 'F0';
        }
        if (!in_array($billType, BillPricing::BILL_TYPES, true)) {
            $this->json(['error' => 'Please select a valid payment type.'], 422);
            return;
        }
        $maxExtraDrops = BillPricing::maxExtraDrops();
        $maxExtraKm = BillPricing::maxExtraKm();
        $maxBags = BillPricing::maxBags();
        $maxPassengers = BillPricing::maxPassengers();

        if (!is_numeric($extDropsRaw) || (int) $extDropsRaw != $extDropsRaw || (int) $extDropsRaw < 0 || (int) $extDropsRaw > $maxExtraDrops) {
            $this->json(['error' => 'Extra drops must be a whole number from 0 to ' . $maxExtraDrops . '.'], 422);
            return;
        }
        if (!is_numeric($extMilesRaw) || (float) $extMilesRaw < 0 || (float) $extMilesRaw > $maxExtraKm) {
            $this->json(['error' => 'Extra KM must be a number from 0 to ' . rtrim(rtrim(number_format($maxExtraKm, 2, '.', ''), '0'), '.') . '.'], 422);
            return;
        }
        if (!is_numeric($bagsRaw) || (int) $bagsRaw != $bagsRaw || (int) $bagsRaw < 0 || (int) $bagsRaw > $maxBags) {
            $this->json(['error' => 'Number of bags must be a whole number from 0 to ' . $maxBags . '.'], 422);
            return;
        }
        if (strlen($remarks) > 500) {
            $this->json(['error' => 'Remarks must be 500 characters or fewer.'], 422);
            return;
        }

        $extDrops = (int) $extDropsRaw;
        $extMiles = round((float) $extMilesRaw, 2);
        $bags = (int) $bagsRaw;

        if ($rawPassengers === [] || count($rawPassengers) > $maxPassengers) {
            $this->json(['error' => 'Add between 1 and ' . $maxPassengers . ' passengers.'], 422);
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
            $nic = strtoupper((string) preg_replace('/[\s\-]+/', '', (string) ($p['nic'] ?? '')));

            if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match("/^[\\p{L}][\\p{L} .'\\-]*$/u", $name) !== 1) {
                $this->json(['error' => 'Passenger ' . $row . ': enter a valid name (2-100 letters).'], 422);
                return;
            }
            if ($nic !== '' && !$this->isValidNicOrPassport($nic)) {
                $this->json(['error' => 'Passenger ' . $row . ': NIC / passport number is not valid. Check it against the document. NIC: 9 digits + V or X, or 12 digits. Passport: 6-9 letters and digits.'], 422);
                return;
            }
            $key = mb_strtolower($name) . '|' . $nic;
            if (isset($seen[$key])) {
                $this->json(['error' => 'Passenger ' . $row . ' is entered twice.'], 422);
                return;
            }
            $seen[$key] = true;
            $passengers[] = [
                'passenger_name' => $name,
                'nic_number' => $nic !== '' ? Security::hashNic($nic) : null,
            ];
        }

        try {
            $destination = Destination::findByDesNo($desNo);
            if ($destination === null) {
                $this->json(['error' => 'The selected destination no longer exists. Please refresh the page.'], 422);
                return;
            }

            $basePricing = BillPricing::calculate($destination, $actype, 0, 0.0);
            if ($basePricing['base'] <= 0) {
                $this->json(['error' => 'This destination has no price set. Please contact the supervisor.'], 422);
                return;
            }

            $shiftService = new ShiftSaleService();
            if ($shiftService->currentOpen() === null) {
                $this->json(['error' => 'No shift is open. Go to Sale End to start the first shift before issuing bills.'], 409);
                return;
            }

            $billBaseData = [
                'operator' => mb_substr((string) ($operator['username'] ?? 'operator'), 0, 50),
                'extMiles' => $extMiles,
                'extDrops' => $extDrops,
                'actype' => $actype,
                'DesNO' => (string) $destination['desNO'],
                'BillType' => $billType,
                'CancelState' => 'N',
                'NoOfPassenger' => count($passengers),
                'NoOfBages' => $bags,
                'Remarks' => $remarks !== '' ? $remarks : null,
            ];

            $cycleService = new CycleService();
            $operatorUserId = (int) ($operator['user_id'] ?? 0);
            $finalCapacity = $capacity;
            $finalPricing = BillPricing::calculate($destination, $actype, $extDrops, $extMiles);
            $fareAmount = (float) $finalPricing['total'];

            $result = $cycleService->dispatch(
                $capacity,
                $actype,
                static function (array $vehicle, callable $advanceCycle) use (
                    $shiftService,
                    $operatorUserId,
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
                    // Re-verify open shift under the shared taxi_dispatch lock & stamp bdate/btime inside the window.
                    $openShift = $shiftService->currentOpen();
                    if ($openShift === null) {
                        throw new DomainException('No shift is open. Go to Sale End to start the first shift before issuing bills.');
                    }
                    $nowTs = date('Y-m-d H:i:s');
                    $openStart = substr((string) ($openShift['started_at'] ?? ''), 0, 19);
                    if ($openStart !== '' && $nowTs < $openStart) {
                        $nowTs = $openStart;
                    }
                    $openShiftId = (int) ($openShift['shift_sale_id'] ?? 0);

                    $assignedCap = strtoupper(trim((string) ($vehicle['capacity'] ?? '')));
                    $finalCapacity = $specialRequest
                        ? $capacity
                        : (in_array($assignedCap, BillPricing::CAPACITIES, true) ? $assignedCap : 'F0');
                    $finalPricing = BillPricing::calculate($destination, $actype, $extDrops, $extMiles);

                    return BillDetail::issue(
                        [
                            'turn_id' => (int) $vehicle['turn_id'],
                            'price' => $finalPricing['total'],
                            'capacity' => $finalCapacity,
                            'bdate' => substr($nowTs, 0, 10),
                            'btime' => substr($nowTs, 11, 8) . '.000000',
                        ] + $billBaseData,
                        $passengers,
                        static function () use ($advanceCycle, $shiftService, $openShiftId, $operatorUserId): void {
                            $advanceCycle();
                            if ($openShiftId > 0 && $operatorUserId > 0) {
                                $shiftService->recordOperator($openShiftId, $operatorUserId);
                            }
                        }
                    );
                },
                $specialRequest,
                $fareAmount
            );
            $refNo = $result['refNo'];
            $assigned = $result['vehicle']['turn_no'] . ' · ' . $result['vehicle']['registration_no'];
            $nextVehicle = null;
            try {
                $nextVehicle = $this->formatNextVehicle($cycleService->peekNext(), MonthlyIncomeLimit::currentLimit());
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
                $nextVehicle = $this->formatNextVehicle($cycleService->peekNext(), MonthlyIncomeLimit::currentLimit());
            } catch (PDOException|RuntimeException $peekEx) {
                $nextVehicle = null;
            }

            $capNote = !empty($result['cap_reached'])
                ? ' Note: this vehicle has reached the monthly income limit and will wait until next month.'
                : '';

            if ($result['already_active']) {
                $this->json([
                    'ok' => true,
                    'already_active' => true,
                    'turn_id' => $result['turn_id'],
                    'turn_no' => $result['turn_no'],
                    'vehicle' => $result['registration_no'],
                    'rfid_uid' => $result['rfid_uid'],
                    'cap_reached' => !empty($result['cap_reached']),
                    'nextVehicle' => $nextVehicle,
                    'message' => sprintf('Turn %s (%s) is already active in the cycle.', $result['turn_no'], $result['registration_no']) . $capNote,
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
                'cap_reached' => !empty($result['cap_reached']),
                'nextVehicle' => $nextVehicle,
                'message' => sprintf('Turn %s (%s) activated via RFID and returned to the cycle.', $result['turn_no'], $result['registration_no']) . $capNote,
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
        $actResult = null;
        try {
            $turn = Turn::findById($turnId);
            if ($turn === null) {
                $this->redirect('/operator/pax-bill', 'error', 'Turn not found.');
            }
            $actResult = (new CycleService())->activateTurn($turnId, (string) ($operator['username'] ?? 'operator'), 'MANUAL');
        } catch (DomainException $exception) {
            $this->redirect('/operator/pax-bill', 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/pax-bill', 'error', 'Check-in could not be saved.');
        }

        $capNote = !empty($actResult['cap_reached'])
            ? ' Note: this vehicle has reached the monthly income limit and will wait until next month.'
            : '';

        if (!empty($actResult['already_active'])) {
            $this->redirect('/operator/pax-bill', 'info', 'Turn is already active in the cycle.' . $capNote);
        }

        $turnLabel = Turn::displayNo($turn, '#' . $turnId);
        $this->logActivity(
            $operator,
            'CHECK_IN',
            'Bills',
            'activation_log',
            $actResult['activation_id'],
            "Activated turn {$turnLabel} back into cycle (manual check-in).",
            null,
            ['turn_id' => $turnId, 'turn_no' => $turnLabel, 'method' => 'MANUAL']
        );

        $this->redirect('/operator/pax-bill', 'success', "Turn {$turnLabel} activated and returned to the cycle." . $capNote);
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
            $nextTurnNo = Turn::nextNewTurnNo();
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
                'nic' => Security::displayNic($o['nic_number'] ?? null, '—'),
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
                'nic' => Security::displayNic($d['nic_number'] ?? null, '—'),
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
            $tName = trim((string) ($t['turn_name'] ?? ''));
            if ($tName === '' || strcasecmp($tName, $tCode) === 0) {
                $tName = '';
            }
            $turnMap[$tId] = [
                'id' => $tId,
                'turn_no' => $tNo,
                'turn_code' => $tCode,
                'turn_name' => $tName,
                'is_new_turn' => Turn::isNewSeries($t['turn_no'] ?? ''),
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
                ? ($turnMap[$tId] ?? ['id' => $tId, 'turn_no' => $tId, 'turn_code' => Turn::formatTurnNo($tId), 'turn_name' => 'Turn #' . $tId, 'is_new_turn' => false])
                : ['id' => 0, 'turn_no' => 0, 'turn_code' => '—', 'turn_name' => 'Unassigned', 'is_new_turn' => false];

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
                'rfid_uid' => (string) ($v['rfid_uid'] ?? ''),
                'vehicle_type_id' => $vtId,
                'turn_id' => $tId,
                'registration_date_raw' => $regTs !== false ? date('Y-m-d', $regTs) : '',
                'expiry_date_raw' => $expiryTs !== false ? date('Y-m-d', $expiryTs) : '',
                'turn_no' => $tInfo['turn_no'],
                'turn_code' => $tInfo['turn_code'],
                'turn_name' => $tInfo['turn_name'],
                'is_new_turn' => !empty($tInfo['is_new_turn']),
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
            'nextTurnCode' => Turn::formatNewTurnNo($nextTurnNo),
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

        // Step 1: Owner Registration Type (existing old-system owner vs new owner) + Owner inputs
        $ownerRegType = strtolower(trim((string) ($_POST['owner_reg_type'] ?? '')));
        $turnNoInput = is_string($_POST['turn_no'] ?? null) ? Turn::normalizeOldTurnNo($_POST['turn_no']) : '';
        if ($ownerRegType === 'new') {
            $turnNoInput = '';
        }

        // Step 1: Owner inputs (each owner registers one vehicle and one driver)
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

        // Step 3: Vehicle + Turn Name inputs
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
            'owner_reg_type' => $ownerRegType,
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
            'turn_no' => $turnNoInput,
            'turn_name' => $turnName,
            'remark' => $remark,
        ];

        // Validate Step 1 (Owner Type, Old Turn No if existing, and Owner Details)
        if (!in_array($ownerRegType, ['existing', 'new'], true)) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Please select whether this is an Existing Owner (Old System) or a New Owner.');
        }
        if ($ownerRegType === 'existing') {
            if ($turnNoInput === '') {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Enter the Existing Owner\'s Old Turn Number.');
            }
            if (Turn::isNewSeries($turnNoInput)) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: TN numbers (e.g. TN0001) are reserved for New Owners. Enter the old system turn number.');
            }
            if (!Turn::isValidOldTurnNo($turnNoInput)) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Old Turn Number must be 1–20 characters (letters, numbers, -, /, _, ., or space).');
            }
        }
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
            $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Registration Number, Vehicle Category, Registration Date, and Turn Name are required.');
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
                $masked = Security::maskNic($ownerNic);
                $this->redirect('/operator/vehicle-reg', 'error', "Step 1: An owner with NIC {$masked} is already registered. Each owner can have only one vehicle and one driver.");
            }
            if (Driver::findByNic($driverNic) !== null) {
                $masked = Security::maskNic($driverNic);
                $this->redirect('/operator/vehicle-reg', 'error', "Step 2: A driver with NIC {$masked} is already registered. Each driver can drive only one vehicle.");
            }

            if (Vehicle::findByRegistrationNo($plate) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 3: A vehicle with registration number {$plate} already exists.");
            }
            if ($rfidUid !== '' && Vehicle::findByRfidUid($rfidUid) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 3: RFID tag {$rfidUid} is already assigned to another vehicle.");
            }

            $vehicleType = VehicleType::findById($postedTypeId);
            if ($vehicleType === null || (int) ($vehicleType['is_active'] ?? 0) !== 1) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 3: Please select a valid Vehicle Category from the master list.');
            }
            $vehicleTypeId = (int) $vehicleType['vehicle_type_id'];

            // Existing old-system turn number may be reused only while no other vehicle holds it
            $existingTurn = null;
            if ($ownerRegType === 'existing') {
                $oldTurnCode = Turn::formatOldTurnNo($turnNoInput);
                $existingTurn = Turn::findByTurnNo($oldTurnCode);
                if ($existingTurn !== null) {
                    $holder = Vehicle::otherVehicleForTurn((int) $existingTurn['turn_id']);
                    if ($holder !== null) {
                        $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Old Turn ' . $oldTurnCode . ' is already assigned to vehicle ' . (string) ($holder['registration_no'] ?? '') . '.');
                    }
                }
            }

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

            $gotTurnLock = false;
            if ($ownerRegType === 'new') {
                $gotTurnLock = (int) $pdo->query("SELECT GET_LOCK('taxi_turn_alloc', 5)")->fetchColumn() === 1;
                if (!$gotTurnLock) {
                    $this->redirect('/operator/vehicle-reg', 'error', 'Another counter is assigning a new turn number. Please try again.');
                }
            }

            try {
                $pdo->beginTransaction();
                try {
                    // 1. Owner (always new in this database; NIC is stored as <mask>$<HMAC-SHA-512> in nic_number)
                    $defaultOwnerMonthlyFee = Owner::currentMonthlyFee();
                    $ownerId = Owner::createOwner([
                        'name' => substr($ownerName, 0, 150),
                        'nic_number' => $ownerNic,
                        'address' => substr($ownerAddress, 0, 255),
                        'contact' => substr($ownerContact, 0, 20),
                        'contact2' => $ownerContact2 !== '' ? substr($ownerContact2, 0, 20) : null,
                        'monthly_fee' => $defaultOwnerMonthlyFee ?? 0.00,
                        'status' => $ownerStatus,
                    ]);
                    $ownerInitialUsername = UserAccount::resolveInitialUsernameById($ownerId, 'OWN');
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

                    // 2. Driver (always new, linked to the owner above; NIC stored as <mask>$<HMAC-SHA-512> in nic_number)
                    $driverId = Driver::createDriver([
                        'owner_id' => $ownerId,
                        'name' => substr($driverName, 0, 150),
                        'nic_number' => $driverNic,
                        'address' => substr($driverAddress, 0, 255),
                        'contact' => substr($driverContact, 0, 20),
                        'contact2' => $driverContact2 !== '' ? substr($driverContact2, 0, 20) : null,
                        'status' => $driverStatus,
                    ]);
                    $driverInitialUsername = UserAccount::resolveInitialUsernameById($driverId, 'DRV');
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

                    // 3. Turn Number:
                    //    - Existing (old-system) owner -> stored exactly as entered (any legacy structure)
                    //    - New owner -> next sequential TN series (`TN0001`, `TN0002`, ...)
                    if ($ownerRegType === 'existing') {
                        $assignedTurnCode = Turn::normalizeOldTurnNo($turnNoInput);
                        $assignedTurnNo = Turn::parseTurnNumber($assignedTurnCode);
                        $existingTurn = Turn::findByTurnNo($assignedTurnCode);
                        if ($existingTurn !== null) {
                            $holder = Vehicle::otherVehicleForTurn((int) $existingTurn['turn_id']);
                            if ($holder !== null) {
                                throw new DomainException('Step 1: Old Turn ' . $assignedTurnCode . ' is already assigned to vehicle ' . (string) ($holder['registration_no'] ?? '') . '.');
                            }
                        }
                    } else {
                        $assignedTurnNo = Turn::nextNewTurnNo();
                        $assignedTurnCode = Turn::formatNewTurnNo($assignedTurnNo);
                        $existingTurn = null;
                    }

                    $turnPayload = [
                        'turn_no' => $assignedTurnCode,
                        'turn_name' => substr($turnName, 0, 150),
                        'is_active' => 1,
                    ];
                    if ($existingTurn !== null) {
                        $turnId = (int) $existingTurn['turn_id'];
                        Turn::updateTurn($turnId, $turnPayload);
                    } else {
                        $turnId = Turn::createTurn($turnPayload);
                    }

                    // 4. Vehicle linked to Owner, Driver, and Turn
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

                    // Seed the newly registered vehicle into the next cycle so nobody jumps the current queue.
                    (new CycleService())->seedNewVehicle($vehicleId);

                    $pdo->commit();
                } catch (DomainException|PDOException|RuntimeException $txException) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $txException;
                }
            } finally {
                if ($gotTurnLock) {
                    $pdo->query("SELECT RELEASE_LOCK('taxi_turn_alloc')")->fetchColumn();
                }
            }

            unset($_SESSION['_old_step_reg']);

            Security::auditLog('step_registration_completed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_reg_type' => $ownerRegType,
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
                    'owner_reg_type' => $ownerRegType,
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
        } catch (DomainException $exception) {
            $this->redirect('/operator/vehicle-reg', 'error', $exception->getMessage());
        } catch (PDOException $exception) {
            $this->redirect('/operator/vehicle-reg', 'error', $this->friendlyDbError($exception, 'Could not complete registration.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/vehicle-reg', 'error', 'Could not complete registration: ' . $exception->getMessage());
        }
    }

    public function updateStepRegistration(): void
    {
        $operator = $this->requireRole('operator');
        $back = '/operator/vehicle-reg';
        if (!$this->verifyPostCsrf()) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);

        // Owner
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['owner_nic'] ?? ''))) ?? '');
        $ownerContact = $this->formatSriLankaPhone((string) ($_POST['owner_contact'] ?? ''));
        $ownerContact2 = $this->formatSriLankaPhone((string) ($_POST['owner_contact2'] ?? ''));
        $ownerAddress = trim((string) ($_POST['owner_address'] ?? ''));
        $ownerStatus = $this->parseEntityStatus((string) ($_POST['owner_status'] ?? 'active'));
        $ownerRemark = trim((string) ($_POST['owner_remark'] ?? ''));

        // Driver
        $driverName = trim((string) ($_POST['driver_name'] ?? ''));
        $driverNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['driver_nic'] ?? ''))) ?? '');
        $driverContact = $this->formatSriLankaPhone((string) ($_POST['driver_contact'] ?? ''));
        $driverContact2 = $this->formatSriLankaPhone((string) ($_POST['driver_contact2'] ?? ''));
        $driverAddress = trim((string) ($_POST['driver_address'] ?? ''));
        $driverStatus = $this->parseEntityStatus((string) ($_POST['driver_status'] ?? 'active'));
        $driverRemark = trim((string) ($_POST['driver_remark'] ?? ''));

        // Vehicle & Turn
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $rfidUid = strtoupper(trim((string) ($_POST['rfid_uid'] ?? '')));
        $typeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $area = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $regDate = $this->normalizeDateOrNull((string) ($_POST['registration_date'] ?? ''));
        $expDate = $this->normalizeDateOrNull((string) ($_POST['expiry_date'] ?? ''));
        $turnName = trim((string) ($_POST['turn_name'] ?? ''));
        $vehicleStatus = $this->parseEntityStatus((string) ($_POST['vehicle_status'] ?? 'active'));
        $vehicleRemark = trim((string) ($_POST['remark'] ?? ''));

        if ($vehicleId <= 0) {
            $this->redirect($back, 'error', 'Invalid registration selected.');
        }
        if ($ownerName === '' || $ownerContact === '' || $ownerAddress === '') {
            $this->redirect($back, 'error', 'Owner: Full Name, Primary Contact, and Address are required.');
        }
        $err = $this->nameError($ownerName, 'Owner Full Name')
            ?? ($ownerNic !== '' ? $this->nicError($ownerNic, 'Owner NIC Number') : null)
            ?? $this->phoneError($ownerContact, 'Owner Primary Contact')
            ?? $this->phoneError($ownerContact2, 'Owner Secondary Contact', false);
        if ($err !== null) {
            $this->redirect($back, 'error', 'Owner: ' . $err);
        }
        if ($driverName === '' || $driverContact === '' || $driverAddress === '') {
            $this->redirect($back, 'error', 'Driver: Full Name, Primary Contact, and Address are required.');
        }
        $err = $this->nameError($driverName, 'Driver Full Name')
            ?? ($driverNic !== '' ? $this->nicError($driverNic, 'Driver NIC Number') : null)
            ?? $this->phoneError($driverContact, 'Driver Primary Contact')
            ?? $this->phoneError($driverContact2, 'Driver Secondary Contact', false);
        if ($err !== null) {
            $this->redirect($back, 'error', 'Driver: ' . $err);
        }
        if ($plate === '' || $typeId <= 0) {
            $this->redirect($back, 'error', 'Vehicle: Registration Number and Vehicle Category are required.');
        }
        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect($back, 'error', 'Vehicle: AC Type must be AC or NON-AC.');
        }
        if (!in_array($area, ['R', 'D'], true)) {
            $this->redirect($back, 'error', 'Vehicle: Area must be R or D.');
        }
        if (strlen($turnName) > 150) {
            $this->redirect($back, 'error', 'Turn Name must be 150 characters or fewer.');
        }
        if ($ownerStatus === 'suspended' && $ownerRemark === '') {
            $this->redirect($back, 'error', 'Owner: enter a suspension reason in the Remark field.');
        }
        if ($driverStatus === 'suspended' && $driverRemark === '') {
            $this->redirect($back, 'error', 'Driver: enter a suspension reason in the Remark field.');
        }
        if ($vehicleStatus === 'suspended' && $vehicleRemark === '') {
            $this->redirect($back, 'error', 'Vehicle: enter a suspension reason in the Remark field.');
        }

        try {
            $current = Vehicle::findById($vehicleId);
            if ($current === null) {
                $this->redirect($back, 'error', 'Registration not found.');
            }
            // IDs always come from the stored record, never from the form.
            $ownerId = (int) ($current['owner_id'] ?? 0);
            $driverId = (int) ($current['driver_id'] ?? 0);
            $turnId = (int) ($current['turn_id'] ?? 0);

            if ($ownerNic !== '') {
                $dup = Owner::findByNic($ownerNic);
                if ($dup !== null && (int) ($dup['owner_id'] ?? 0) !== $ownerId) {
                    $masked = Security::maskNic($ownerNic);
                    $this->redirect($back, 'error', "Owner: NIC {$masked} is already assigned to another owner.");
                }
            }
            if ($driverNic !== '') {
                $dup = Driver::findByNic($driverNic);
                if ($dup !== null && (int) ($dup['driver_id'] ?? 0) !== $driverId) {
                    $masked = Security::maskNic($driverNic);
                    $this->redirect($back, 'error', "Driver: NIC {$masked} is already assigned to another driver.");
                }
            }
            $dup = Vehicle::findByRegistrationNo($plate);
            if ($dup !== null && (int) ($dup['vehicle_id'] ?? 0) !== $vehicleId) {
                $this->redirect($back, 'error', "Vehicle: registration number {$plate} is already used by another vehicle.");
            }
            if ($rfidUid !== '') {
                $dup = Vehicle::findByRfidUid($rfidUid);
                if ($dup !== null && (int) ($dup['vehicle_id'] ?? 0) !== $vehicleId) {
                    $this->redirect($back, 'error', "Vehicle: RFID tag {$rfidUid} is already assigned to another vehicle.");
                }
            }
            $vehicleType = VehicleType::findById($typeId);
            $currentTypeId = (int) ($current['vehicle_type_id'] ?? 0);
            if ($vehicleType === null || ((int) ($vehicleType['is_active'] ?? 0) !== 1 && $typeId !== $currentTypeId)) {
                $this->redirect($back, 'error', 'Vehicle: please select a valid Vehicle Capacity.');
            }

            $ownerBefore = Owner::findById($ownerId);
            $driverBefore = Driver::findById($driverId);

            $ownerPayload = [
                'name' => substr($ownerName, 0, 150),
                'address' => substr($ownerAddress, 0, 255),
                'contact' => substr($ownerContact, 0, 20),
                'contact2' => $ownerContact2 !== '' ? substr($ownerContact2, 0, 20) : null,
                'status' => $ownerStatus,
                'remark' => $ownerRemark !== '' ? $ownerRemark : null,
            ];
            if ($ownerNic !== '') {
                $ownerPayload['nic_number'] = $ownerNic;
            }
            $driverPayload = [
                'name' => substr($driverName, 0, 150),
                'address' => substr($driverAddress, 0, 255),
                'contact' => substr($driverContact, 0, 20),
                'contact2' => $driverContact2 !== '' ? substr($driverContact2, 0, 20) : null,
                'status' => $driverStatus,
                'remark' => $driverRemark !== '' ? $driverRemark : null,
            ];
            if ($driverNic !== '') {
                $driverPayload['nic_number'] = $driverNic;
            }
            $vehiclePayload = [
                'registration_no' => substr($plate, 0, 50),
                'rfid_uid' => $rfidUid !== '' ? substr($rfidUid, 0, 64) : null,
                'vehicle_type_id' => $typeId,
                'actype' => $acType,
                'area' => $area,
                'registration_date' => $regDate,
                'expiry_date' => $expDate,
                'status' => $vehicleStatus,
                'remark' => $vehicleRemark !== '' ? $vehicleRemark : null,
            ];
            if ($vehicleStatus === 'active' && strtolower((string) ($current['status'] ?? '')) !== 'active') {
                $vehiclePayload['active_date'] = date('Y-m-d');
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }
            $pdo->beginTransaction();
            try {
                Owner::updateOwner($ownerId, $ownerPayload);
                UserAccount::setActiveByOwnerId($ownerId, $ownerStatus === 'active' ? 1 : 0);
                Driver::updateDriver($driverId, $driverPayload);
                UserAccount::setActiveByDriverId($driverId, $driverStatus === 'active' ? 1 : 0);
                if ($turnId > 0 && $turnName !== '') {
                    Turn::updateTurn($turnId, ['turn_name' => substr($turnName, 0, 150)]);
                }
                Vehicle::updateVehicle($vehicleId, $vehiclePayload);
                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }

            Security::auditLog('step_registration_updated', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
            ]);
            $stripSensitiveNic = static function (?array $row): ?array {
                if ($row === null) {
                    return null;
                }
                if (isset($row['nic_number']) && is_string($row['nic_number'])) {
                    $row['nic_number'] = Security::displayNic($row['nic_number'], '—');
                }
                return $row;
            };

            $this->logActivity(
                $operator,
                'UPDATE',
                'registration',
                'vehicle',
                $vehicleId,
                "Updated registration {$plate} (Owner #{$ownerId}, Driver #{$driverId})",
                ['vehicle' => $current, 'owner' => $stripSensitiveNic($ownerBefore), 'driver' => $stripSensitiveNic($driverBefore)],
                ['vehicle' => $vehiclePayload, 'owner' => $stripSensitiveNic($ownerPayload), 'driver' => $stripSensitiveNic($driverPayload)]
            );

            $this->redirect($back, 'success', "Registration for vehicle {$plate} updated successfully.");
        } catch (PDOException $exception) {
            $this->redirect($back, 'error', $this->friendlyDbError($exception, 'Registration update failed.'));
        } catch (RuntimeException $exception) {
            $this->redirect($back, 'error', 'Registration update failed: ' . $exception->getMessage());
        }
    }

    public function toggleVehicle(): void
    {
        $operator = $this->requireRole('operator');
        $returnTo = '/operator/vehicle-reg';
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
        $returnTo = '/operator/vehicle-reg';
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

    private function verifyPostCsrf(): bool
    {
        $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return $this->verifyCsrf(is_string($token) ? $token : null);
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
     * Passenger ID, either type in the same box. Keep in step with isValidId() in operator-pax-bill.js.
     *  - Sri Lankan NIC: birth year + day of year (001-366, or 501-866 for women) + serial, old (V/X) or 12-digit format.
     *  - Passport of any country: 6-9 letters/digits (ICAO Doc 9303 allows at most 9). Digits + V/X is refused
     *    because it is a mistyped NIC; German numbers may have no digits at all.
     */
    private function isValidNicOrPassport(string $id): bool
    {
        $day = '(?!000|500)(?:[0-2]\d\d|3[0-5]\d|36[0-6]|[5-7]\d\d|8[0-5]\d|86[0-6])';
        return preg_match('/^\d{2}' . $day . '\d{4}[VX]$/D', $id) === 1
            || preg_match('/^(?:19\d\d|20[0-2]\d)' . $day . '\d{5}$/D', $id) === 1
            || preg_match('/^(?!\d+[VX]$)(?=.*\d)[A-Z0-9]{6,9}$/D', $id) === 1
            || preg_match('/^[CFGHJKLMNPRTVWXYZ]{9}$/D', $id) === 1;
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
            if (stripos($msg, 'uq_one_open_shift') !== false) {
                return 'Another shift is already open. Refresh the Sale End page.';
            }
            if (stripos($msg, 'uq_driver_owner') !== false) {
                return 'That owner already has a registered driver. Each owner can have only one driver.';
            }
            if (stripos($msg, 'uq_vehicle_owner') !== false) {
                return 'That owner already has a registered vehicle. Each owner can have only one vehicle.';
            }
            if (stripos($msg, 'uq_vehicle_driver') !== false) {
                return 'That driver is already assigned to a vehicle. Each driver can drive only one vehicle.';
            }
            if (stripos($msg, 'uq_vehicle_turn') !== false) {
                return 'That turn is already assigned to another vehicle.';
            }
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
                return 'That vehicle type and category combination already exists.';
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
            'online' => 0,
            'manual_cash' => 0,
            'manual_card' => 0,
            'manual' => 0,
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
                    $stats[VehiclePayments::methodKey($p['payment_method'] ?? null)]++;
                }
            }
        } catch (PDOException|RuntimeException $e) {
            $allPayments = [];
        }

        $currentMonthlyFee = null;
        try {
            $currentMonthlyFee = Owner::currentMonthlyFee();
        } catch (PDOException|RuntimeException $e) {
            $currentMonthlyFee = null;
        }

        $this->render('operator/manual_payment', $this->operatorHeaderMeta($operator) + [
            'title' => 'Payments & Manual Counter',
            'activeNav' => 'manual_payment',
            'defaultDate' => date('Y-m-d'),
            'defaultAmount' => $currentMonthlyFee,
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
                $this->json(['error' => 'No registered owner found matching that NIC number.'], 404);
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
                    'driver_nic' => $drv !== null ? Security::displayNic($drv['nic_number'] ?? null, '') : '',
                    'driver_contact' => $drv !== null ? (string) ($drv['contact'] ?? '') : '',
                    'months' => $paymentHelper->buildMonthCalendar((int) ($v['vehicle_id'] ?? 0)),
                    'remark' => (string) ($v['remark'] ?? ''),
                ];
            }

            $oRawSt = strtolower(trim((string) ($owner['status'] ?? 'active')));
            $oStKey = in_array($oRawSt, ['active', 'inactive', 'suspended'], true) ? $oRawSt : 'active';
            $ownerMonthlyFee = Owner::monthlyFeeFromRow($owner);

            $ownerNicMasked = Security::displayNic($owner['nic_number'] ?? null, Security::maskNic($nic));

            $this->json([
                'owner' => [
                    'owner_id' => $ownerId,
                    'name' => (string) ($owner['name'] ?? ''),
                    'nic_number' => $ownerNicMasked,
                    'contact' => (string) ($owner['contact'] ?? ''),
                    'contact2' => (string) ($owner['contact2'] ?? ''),
                    'address' => (string) ($owner['address'] ?? ''),
                    'monthly_fee' => $ownerMonthlyFee,
                    'status' => $oStKey,
                    'status_label' => $oStKey === 'suspended' ? 'Suspended' : ($oStKey === 'inactive' ? 'Inactive' : 'Active'),
                ],
                'vehicles' => $vehicles,
                'default_amount' => $ownerMonthlyFee,
                'fee_configured' => $ownerMonthlyFee !== null,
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
        $paymentMethod = is_string($body['payment_method'] ?? null) ? strtoupper(trim($body['payment_method'])) : '';
        $billingMonthRaw = isset($body['billing_month']) && is_string($body['billing_month']) ? trim($body['billing_month']) : '';

        $dt = DateTimeImmutable::createFromFormat('Y-m-d', $paymentDate);
        if ($dt === false || $dt->format('Y-m-d') !== $paymentDate) {
            $this->json(['error' => 'Please select a valid payment date.'], 422);
            return;
        }

        $month = $paymentHelper->parseMonth($billingMonthRaw);
        if ($month === null) {
            $this->json(['error' => 'Please select one valid payment month.'], 422);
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

        if (!isset(VehiclePayments::MANUAL_METHODS[$paymentMethod])) {
            $this->json(['error' => 'Please select the payment method (Manual Cash or Manual Card).'], 422);
            return;
        }

        if ($receiptNo === '' || strlen($receiptNo) < 2 || strlen($receiptNo) > 40 || preg_match('/^[A-Z0-9\-\/_. ]+$/', $receiptNo) !== 1) {
            $this->json(['error' => 'Enter a valid Receipt No (2–40 characters: letters, numbers, -, /, _, .).'], 422);
            return;
        }

        try {
            $owner = Owner::findById($ownerId);
            if ($owner === null || !Security::verifyNic($ownerNic, (string) ($owner['nic_number'] ?? ''))) {
                $this->json(['error' => 'Owner record does not match the verified NIC. Please re-check NIC.'], 404);
                return;
            }

            // Strictly enforce the owner's configured monthly_fee on the server (ignore any client-sent amount).
            $amount = Owner::monthlyFeeFromRow($owner);
            if ($amount === null) {
                $this->json([
                    'error' => 'Monthly fee is not configured for this owner. Please ask System Admin or ASA Supervisor to set the monthly fee before recording payment.',
                ], 422);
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

            if (VehiclePayments::isMonthPaidForVehicle($vehicleId, $month['month'])) {
                $this->json(['error' => $month['month_label'] . ' is already paid for this vehicle.'], 409);
                return;
            }

            $validFrom = $month['valid_from'];
            $validUntil = $month['valid_until'];
            $paidAt = $dt->format('Y-m-d') . ' ' . date('H:i:s');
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
                'payment_method' => $paymentMethod,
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
                        'activation_date' => $dt->format('Y-m-d'),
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
                    'payment_method' => $paymentMethod,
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
                'month_label' => $month['month_label'],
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
        $operator = $this->requireRole('operator');
        $meta = $this->operatorHeaderMeta($operator);

        $svc = new ShiftSaleService();
        $openShift = null;
        $liveSummary = null;
        $hasAnyShift = true;
        $shiftTypes = [];
        $suggestedFirstType = null;
        $suggestedNextType = null;
        $recentShifts = [];
        $dbError = null;

        try {
            $shiftTypes = ShiftType::activeTypes();
            $hasAnyShift = $svc->hasAnyShift();
            $openShift = $svc->currentOpen();
            if ($openShift !== null) {
                $liveSummary = $svc->liveSummary($openShift);
                $closingType = ShiftType::findById((int) ($openShift['shift_type_id'] ?? 0));
                $suggestedNextType = $svc->suggestShiftTypeForTime(date('H:i:s'), $closingType);
            } elseif (!$hasAnyShift) {
                $suggestedFirstType = $svc->suggestShiftTypeForTime(date('H:i:s'));
            }
            $recentShifts = $svc->enrichShifts(ShiftSale::listRecent(40));
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Sale End data could not be loaded (verify migration 009_shift_sales.sql has been applied): ' . $exception->getMessage();
        }

        $this->render('operator/sale_end', array_merge($meta, [
            'title' => 'Sale End',
            'activeNav' => 'sale',
            'openShift' => $openShift,
            'liveSummary' => $liveSummary,
            'hasAnyShift' => $hasAnyShift,
            'shiftTypes' => $shiftTypes,
            'suggestedFirstType' => $suggestedFirstType,
            'suggestedNextType' => $suggestedNextType,
            'recentShifts' => $recentShifts,
            'today' => date('Y-m-d'),
            'dbError' => $dbError,
        ]), null);
    }

    public function startFirstShift(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/sale-end', 'error', 'Session expired. Please try again.');
        }

        $typeId = isset($_POST['shift_type_id']) && is_numeric($_POST['shift_type_id'])
            ? (int) $_POST['shift_type_id']
            : null;

        try {
            $opened = (new ShiftSaleService())->startFirst($operator, $typeId);
            $shiftId = (int) ($opened['shift_sale_id'] ?? 0);
            $label = trim(((string) ($opened['type_code'] ?? '')) . ' · ' . ((string) ($opened['type_name'] ?? 'Shift')), ' ·');

            Security::auditLog('shift_started_first', [
                'operator' => $operator['username'] ?? 'operator',
                'shift_sale_id' => $shiftId,
                'shift_type' => $label,
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'shift_sales',
                'shift_sale',
                $shiftId,
                "Started first shift #{$shiftId} ({$label})",
                null,
                ['shift_sale_id' => $shiftId, 'shift_type' => $label, 'started_at' => $opened['started_at'] ?? null]
            );

            $this->redirect('/operator/sale-end', 'success', "First shift #{$shiftId} ({$label}) started. PAX billing is now enabled.");
        } catch (DomainException $exception) {
            $this->redirect('/operator/sale-end', 'error', $exception->getMessage());
        } catch (PDOException $exception) {
            $this->redirect('/operator/sale-end', 'error', $this->friendlyDbError($exception, 'Could not start the first shift.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/sale-end', 'error', 'Could not start the first shift: ' . $exception->getMessage());
        }
    }

    public function closeShift(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/sale-end', 'error', 'Session expired. Please try again.');
        }

        $shiftSaleId = (int) ($_POST['shift_sale_id'] ?? 0);
        $nextTypeId = isset($_POST['next_shift_type_id']) && is_numeric($_POST['next_shift_type_id'])
            ? (int) $_POST['next_shift_type_id']
            : null;
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $includeManual = !empty($_POST['include_manual']) && (string) $_POST['include_manual'] === '1';
        $manualInput = $includeManual ? [
            'manual_book_no'         => $_POST['manual_book_no'] ?? '',
            'manual_opening_no'      => $_POST['manual_opening_no'] ?? '',
            'manual_closing_no'      => $_POST['manual_closing_no'] ?? '',
            'downtime_from'          => $_POST['downtime_from'] ?? '',
            'downtime_to'            => $_POST['downtime_to'] ?? '',
            'manual_reason'          => $_POST['manual_reason'] ?? '',
            'manual_bill_count'      => $_POST['manual_bill_count'] ?? 0,
            'manual_cancelled_count' => $_POST['manual_cancelled_count'] ?? 0,
            'manual_cash_total'      => $_POST['manual_cash_total'] ?? 0,
            'manual_card_total'      => $_POST['manual_card_total'] ?? 0,
        ] : null;

        if ($shiftSaleId <= 0) {
            $this->redirect('/operator/sale-end', 'error', 'No active shift selected to close.');
        }

        try {
            $res = (new ShiftSaleService())->closeShift($shiftSaleId, $operator, $nextTypeId, $remark, $manualInput);
            $closed = $res['closed'];
            $opened = $res['opened'];

            $closedLabel = trim(((string) ($closed['type_code'] ?? '')) . ' ' . ((string) ($closed['type_name'] ?? '')), ' ');
            $openedLabel = trim(((string) ($opened['type_code'] ?? '')) . ' ' . ((string) ($opened['type_name'] ?? '')), ' ');
            $openedId = (int) ($opened['shift_sale_id'] ?? 0);
            $totalFormatted = number_format((float) ($closed['total_sales'] ?? 0), 2);
            $closedType = strtoupper((string) ($closed['sale_type'] ?? 'SYSTEM'));
            $typeSuffix = $closedType === 'COMBINED'
                ? ' (System + Manual)'
                : ($closedType === 'MANUAL' ? ' (Manual)' : '');

            Security::auditLog('shift_closed', [
                'operator' => $operator['username'] ?? 'operator',
                'closed_shift_id' => $shiftSaleId,
                'opened_shift_id' => $openedId,
                'sale_type' => $closedType,
                'bill_count' => (int) ($closed['bill_count'] ?? 0),
                'total_sales' => (float) ($closed['total_sales'] ?? 0),
                'manual_total_sales' => (float) ($closed['man_total_sales'] ?? 0),
            ]);
            $this->logActivity(
                $operator,
                'CLOSE',
                'shift_sales',
                'shift_sale',
                $shiftSaleId,
                "Closed shift #{$shiftSaleId} ({$closedLabel}{$typeSuffix}, LKR {$totalFormatted}) and opened shift #{$openedId} ({$openedLabel})",
                ['status' => 'open'],
                [
                    'status' => 'closed',
                    'sale_type' => $closedType,
                    'bill_count' => (int) ($closed['bill_count'] ?? 0),
                    'cancelled_count' => (int) ($closed['cancelled_count'] ?? 0),
                    'total_sales' => (float) ($closed['total_sales'] ?? 0),
                    'manual_total_sales' => (float) ($closed['man_total_sales'] ?? 0),
                    'manual_opening_no' => $closed['manual_opening_no'] ?? null,
                    'manual_closing_no' => $closed['manual_closing_no'] ?? null,
                    'next_shift_id' => $openedId,
                ]
            );

            $this->redirect(
                '/operator/sale-end',
                'success',
                "Shift #{$shiftSaleId} ({$closedLabel}{$typeSuffix}) closed with LKR {$totalFormatted} total sales. Shift #{$openedId} ({$openedLabel}) is now open."
            );
        } catch (DomainException $exception) {
            $this->redirect('/operator/sale-end', 'error', $exception->getMessage());
        } catch (PDOException $exception) {
            $this->redirect('/operator/sale-end', 'error', $this->friendlyDbError($exception, 'Could not close shift.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/sale-end', 'error', 'Could not close shift: ' . $exception->getMessage());
        }
    }

    public function storeManualSale(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/sale-end', 'error', 'Session expired. Please try again.');
        }

        try {
            $saved = (new ShiftSaleService())->enterManual($_POST, $operator);
            $shiftId = (int) ($saved['shift_sale_id'] ?? 0);
            $label = trim(((string) ($saved['type_code'] ?? '')) . ' ' . ((string) ($saved['type_name'] ?? '')), ' ');
            $totalFormatted = number_format((float) ($saved['total_sales'] ?? 0), 2);

            Security::auditLog('shift_manual_recorded', [
                'operator' => $operator['username'] ?? 'operator',
                'shift_sale_id' => $shiftId,
                'shift_date' => $saved['shift_date'] ?? '',
                'total_sales' => (float) ($saved['total_sales'] ?? 0),
            ]);
            $this->logActivity(
                $operator,
                'CREATE',
                'shift_sales',
                'shift_sale',
                $shiftId,
                "Recorded manual downtime sales #{$shiftId} ({$label}, {$saved['shift_date']}, LKR {$totalFormatted})",
                null,
                [
                    'sale_type' => 'MANUAL',
                    'manual_opening_no' => $saved['manual_opening_no'] ?? null,
                    'manual_closing_no' => $saved['manual_closing_no'] ?? null,
                    'total_sales' => (float) ($saved['total_sales'] ?? 0),
                    'manual_reason' => $saved['manual_reason'] ?? null,
                ]
            );

            $this->redirect(
                '/operator/sale-end',
                'success',
                "Manual sales record #{$shiftId} (LKR {$totalFormatted}) saved and submitted for ASA Supervisor approval."
            );
        } catch (DomainException $exception) {
            $this->redirect('/operator/sale-end', 'error', $exception->getMessage());
        } catch (PDOException $exception) {
            $this->redirect('/operator/sale-end', 'error', $this->friendlyDbError($exception, 'Could not save manual sales record.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/sale-end', 'error', 'Could not save manual sales record: ' . $exception->getMessage());
        }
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
        $cancellation = null;
        $canCancel = false;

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
                $isCancelled = strtoupper(trim((string) ($bill['CancelState'] ?? 'N'))) === 'Y';
                if ($isCancelled) {
                    $cancellation = CancelBill::findByRefNo($refNo);
                } else {
                    $canCancel = (new ShiftSaleService())->isBillInOpenShift($bill);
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
            'cancellation' => $cancellation,
            'canCancel' => $canCancel,
            'autoPrint' => isset($_GET['print']),
        ], null);
    }

    /**
     * Cancel an issued PAX bill and return its vehicle turn to the queue if still out on this trip.
     */
    public function cancelBill(string $id): void
    {
        $operator = $this->requireRole('operator');
        $refNo = ctype_digit($id) ? (int) $id : 0;
        $back = $refNo > 0 ? ('/operator/bills/' . $refNo) : '/operator/bills';

        if (!$this->verifyPostCsrf()) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }

        if ($refNo <= 0) {
            $this->redirect('/operator/bills', 'error', 'Invalid bill reference number.');
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));
        $approvedBy = trim((string) ($_POST['approved_by'] ?? ''));
        if ($reason === '' || mb_strlen($reason) < 3) {
            $this->redirect($back, 'error', 'Please enter a cancellation reason (at least 3 characters).');
        }
        if (mb_strlen($reason) > 500) {
            $this->redirect($back, 'error', 'Cancellation reason must be 500 characters or fewer.');
        }
        if (mb_strlen($approvedBy) > 150) {
            $this->redirect($back, 'error', 'Approved by name must be 150 characters or fewer.');
        }

        $opUser = (string) ($operator['username'] ?? 'operator');

        try {
            $result = (new CycleService())->cancelBillAndRestoreTurn(
                $refNo,
                $opUser,
                $reason,
                $approvedBy !== '' ? $approvedBy : null
            );

            Security::auditLog('bill_cancelled', [
                'operator' => $opUser,
                'refNo' => $refNo,
                'reason' => $reason,
                'approved_by' => $approvedBy !== '' ? $approvedBy : null,
                'turn_id' => $result['turn_id'],
                'turn_restored' => $result['turn_restored'],
                'cycle_restored' => $result['cycle_restored'],
            ]);
            $this->logActivity(
                $operator,
                'CANCEL',
                'Bills',
                'billdetail',
                $refNo,
                sprintf(
                    'Cancelled PAX bill #%d (Reason: %s)%s',
                    $refNo,
                    $reason,
                    $result['turn_restored'] ? " — Turn {$result['turn_no']} restored to queue" : ''
                ),
                ['CancelState' => 'N'],
                [
                    'CancelState' => 'Y',
                    'reason' => $reason,
                    'approved_by' => $approvedBy !== '' ? $approvedBy : null,
                    'turn_restored' => $result['turn_restored'],
                    'cycle_restored' => $result['cycle_restored'],
                ]
            );

            $msg = "Bill #{$refNo} has been cancelled.";
            if ($result['turn_restored']) {
                $msg .= " Turn {$result['turn_no']} has been returned to the active queue.";
            }
            $this->redirect($back, 'success', $msg);
        } catch (DomainException $exception) {
            $this->redirect($back, 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Could not cancel bill: ' . $exception->getMessage());
        }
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
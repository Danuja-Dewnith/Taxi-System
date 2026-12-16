<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivationLog;
use App\Models\BillDetail;
use App\Models\Driver;
use App\Models\Owner;
use App\Models\Pasenger;
use App\Models\TaxiGroup;
use App\Models\Turn;
use App\Models\UserAccount;
use App\Models\Vehicle;
use Core\Controller;
use Core\Database;
use Core\Security;
use PDOException;
use RuntimeException;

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

<<<<<<< Updated upstream
=======
            foreach (Turn::allTurns() as $t) {
                $tId = (int) ($t['turn_id'] ?? 0);
                if ($tId > 0) {
                    $turnNameMap[$tId] = (string) ($t['turn_name'] ?? Turn::formatTurnNo($t['turn_no'] ?? $tId));
                }
            }

>>>>>>> Stashed changes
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

            $pax = $passengerMap[$refNo] ?? null;
            $paxName = $pax !== null && trim((string) ($pax['P1Name'] ?? '')) !== ''
                ? (string) $pax['P1Name']
                : ('Turn ' . (string) ($row['turn'] ?? '-') . ' · ' . (string) ($row['DesNO'] ?? ''));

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

        // Build Live Activity Feed from Activation_log + recent bills
        $activity = [];
        foreach ($activationLogs as $log) {
            $turn = (string) ($log['Turn'] ?? '-');
            $method = (string) ($log['Method'] ?? 'RFID');
            $dateStr = trim(((string) ($log['Date'] ?? '')) . ' ' . ((string) ($log['Time'] ?? '')));
            $activity[] = [
                "Turn {$turn} activated via {$method}",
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

    public function paxBill(): void
    {
        $this->comingSoon('Issue Bill to PAX');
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

        $ownersList = [];
        $ownerMap = [];
        foreach ($ownersRaw as $o) {
            $oId = (int) ($o['owner_id'] ?? 0);
            if ($oId <= 0) {
                continue;
            }
            [$oStKey, $oStLabel] = $formatStatus((string) ($o['status'] ?? 'active'));
            $ownersList[] = [
                'id' => $oId,
                'name' => (string) ($o['name'] ?? ''),
                'nic' => (string) ($o['nic_number'] ?? ''),
                'contact' => (string) ($o['contact'] ?? ''),
            ];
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

        $driversList = [];
        $driverMap = [];
        foreach ($driversRaw as $d) {
            $dId = (int) ($d['driver_id'] ?? 0);
            if ($dId <= 0) {
                continue;
            }
            [$dStKey, $dStLabel] = $formatStatus((string) ($d['status'] ?? 'active'));
            $driversList[] = [
                'id' => $dId,
                'owner_id' => (int) ($d['owner_id'] ?? 0),
                'name' => (string) ($d['name'] ?? ''),
                'nic' => (string) ($d['nic_number'] ?? ''),
                'contact' => (string) ($d['contact'] ?? ''),
            ];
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
            'owners' => $ownersList,
            'drivers' => $driversList,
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

        // Step 1: Owner inputs
        $ownerMode = strtolower(trim((string) ($_POST['owner_mode'] ?? 'new'))) === 'existing' ? 'existing' : 'new';
        $existingOwnerId = (int) ($_POST['existing_owner_id'] ?? 0);
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['owner_nic'] ?? ''))) ?? '');
        $ownerContact = $this->formatSriLankaPhone((string) ($_POST['owner_contact'] ?? ''));
        $ownerContact2 = $this->formatSriLankaPhone((string) ($_POST['owner_contact2'] ?? ''));
        $ownerAddress = trim((string) ($_POST['owner_address'] ?? ''));
        $ownerStatus = $this->parseEntityStatus((string) ($_POST['owner_status'] ?? 'active'));

        // Step 2: Driver inputs
        $driverMode = strtolower(trim((string) ($_POST['driver_mode'] ?? 'new'))) === 'existing' ? 'existing' : 'new';
        if ($ownerMode === 'new') {
            $driverMode = 'new';
        }
        $existingDriverId = (int) ($_POST['existing_driver_id'] ?? 0);
        $driverName = trim((string) ($_POST['driver_name'] ?? ''));
        $driverNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['driver_nic'] ?? ''))) ?? '');
        $driverContact = $this->formatSriLankaPhone((string) ($_POST['driver_contact'] ?? ''));
        $driverContact2 = $this->formatSriLankaPhone((string) ($_POST['driver_contact2'] ?? ''));
        $driverAddress = trim((string) ($_POST['driver_address'] ?? ''));
        $driverStatus = $this->parseEntityStatus((string) ($_POST['driver_status'] ?? 'active'));

        // Step 3: Vehicle + Auto Turn inputs
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $postedTypeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $area = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $turnName = trim((string) ($_POST['turn_name'] ?? ''));
        $remark = trim((string) ($_POST['remark'] ?? ''));
        $activeRaw = strtolower(trim((string) ($_POST['is_active'] ?? '1')));
        $vehicleStatus = ($activeRaw === '1' || $activeRaw === 'yes' || $activeRaw === 'active') ? 'active' : 'inactive';

        $_SESSION['_old_step_reg'] = [
            'owner_mode' => $ownerMode,
            'existing_owner_id' => $existingOwnerId > 0 ? (string) $existingOwnerId : '',
            'owner_name' => $ownerName,
            'owner_nic' => $ownerNic,
            'owner_contact' => trim((string) ($_POST['owner_contact'] ?? '')),
            'owner_contact2' => trim((string) ($_POST['owner_contact2'] ?? '')),
            'owner_address' => $ownerAddress,
            'owner_status' => $ownerStatus,
            'driver_mode' => $driverMode,
            'existing_driver_id' => $existingDriverId > 0 ? (string) $existingDriverId : '',
            'driver_name' => $driverName,
            'driver_nic' => $driverNic,
            'driver_contact' => trim((string) ($_POST['driver_contact'] ?? '')),
            'driver_contact2' => trim((string) ($_POST['driver_contact2'] ?? '')),
            'driver_address' => $driverAddress,
            'driver_status' => $driverStatus,
            'registration_no' => $plate,
            'vehicle_type_id' => $postedTypeId > 0 ? (string) $postedTypeId : '',
            'actype' => $acType,
            'area' => $area,
            'registration_date' => $regDate,
            'is_active' => $vehicleStatus === 'active' ? '1' : '0',
            'turn_name' => $turnName,
            'remark' => $remark,
        ];

        // Validate Step 1 (Owner)
        if ($ownerMode === 'existing') {
            if ($existingOwnerId <= 0) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Please select an existing owner.');
            }
        } else {
            if ($ownerName === '' || $ownerNic === '' || $ownerContact === '' || $ownerAddress === '') {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Please fill in Owner Full Name, NIC Number, Primary Contact, and Address.');
            }
            if (strlen($ownerNic) > 20) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Owner NIC Number must be 20 characters or fewer.');
            }
        }

        // Validate Step 2 (Driver)
        if ($driverMode === 'existing') {
            if ($existingDriverId <= 0) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: Please select an existing driver.');
            }
        } else {
            if ($driverName === '' || $driverNic === '' || $driverContact === '' || $driverAddress === '') {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: Please fill in Driver Full Name, NIC Number, Primary Contact, and Address.');
            }
            if (strlen($driverNic) > 20) {
                $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: Driver NIC Number must be 20 characters or fewer.');
            }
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
            if ($ownerMode === 'existing') {
                $existingOwner = Owner::findById($existingOwnerId);
                if ($existingOwner === null) {
                    $this->redirect('/operator/vehicle-reg', 'error', 'Step 1: Selected owner does not exist.');
                }
                $ownerName = (string) ($existingOwner['name'] ?? '');
            } elseif (Owner::findByNic($ownerNic) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 1: An owner with NIC {$ownerNic} is already registered. Choose 'Use Existing Owner' instead.");
            }

            if ($driverMode === 'existing') {
                $existingDriver = Driver::findById($existingDriverId);
                if ($existingDriver === null || (int) ($existingDriver['owner_id'] ?? 0) !== $existingOwnerId) {
                    $this->redirect('/operator/vehicle-reg', 'error', 'Step 2: Selected driver does not belong to the chosen owner.');
                }
                $driverName = (string) ($existingDriver['name'] ?? '');
            } elseif (Driver::findByNic($driverNic) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 2: A driver with NIC {$driverNic} is already registered.");
            }

            if (Vehicle::findByRegistrationNo($plate) !== null) {
                $this->redirect('/operator/vehicle-reg', 'error', "Step 3: A vehicle with registration number {$plate} already exists.");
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

            $ownerId = $existingOwnerId;
            $driverId = $existingDriverId;
            $ownerUserId = null;
            $ownerInitialUsername = null;
            $ownerTempPassword = null;
            $driverUserId = null;
            $driverInitialUsername = null;
            $driverTempPassword = null;
            $assignedTurnNo = 0;
            $assignedTurnCode = '';
            $turnId = 0;
            $vehicleId = 0;

            $pdo->beginTransaction();
            try {
                // 1. Owner
                if ($ownerMode === 'new') {
                    $ownerInitialUsername = UserAccount::resolveInitialUsername($ownerNic, 'OWN');
                    $ownerTempPassword = Security::generateTemporaryPassword(10);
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
                        'password' => Security::hashPassword($ownerTempPassword),
                        'access_level' => 'OWNER',
                        'driver_id' => null,
                        'owner_id' => $ownerId,
                        'is_active' => $ownerStatus === 'active' ? 1 : 0,
                        'must_change_credentials' => 1,
                        'last_login' => null,
                    ]);
                }

                // 2. Driver
                if ($driverMode === 'new') {
                    $driverInitialUsername = UserAccount::resolveInitialUsername($driverNic, 'DRV');
                    $driverTempPassword = Security::generateTemporaryPassword(10);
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
                        'password' => Security::hashPassword($driverTempPassword),
                        'access_level' => 'DRIVER',
                        'driver_id' => $driverId,
                        'owner_id' => null,
                        'is_active' => $driverStatus === 'active' ? 1 : 0,
                        'must_change_credentials' => 1,
                        'last_login' => null,
                    ]);
                }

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

            $credentialNotes = [];
            if ($ownerInitialUsername !== null && $ownerTempPassword !== null) {
                $credentialNotes[] = "Owner login: {$ownerInitialUsername} / temp password: {$ownerTempPassword}";
            }
            if ($driverInitialUsername !== null && $driverTempPassword !== null) {
                $credentialNotes[] = "Driver login: {$driverInitialUsername} / temp password: {$driverTempPassword}";
            }
            $credSuffix = $credentialNotes !== []
                ? ' One-time credentials (shown once, change required on first sign-in): ' . implode(' | ', $credentialNotes) . '.'
                : '';

            $this->redirect(
                '/operator/vehicle-reg',
                'success',
                "Registration complete! Vehicle {$plate} assigned Turn {$assignedTurnCode} ({$turnName}) under Owner {$ownerName} (#{$ownerId}) & Driver {$driverName} (#{$driverId}).{$credSuffix}"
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

        $ownerMap = [];
        $ownerOptions = [];
        foreach ($ownersRaw as $o) {
            $oId = (int) ($o['owner_id'] ?? 0);
            $oName = (string) ($o['name'] ?? '');
            if ($oId > 0) {
                $ownerMap[$oId] = $oName;
                $ownerOptions[(string) $oId] = $oName . ' (#' . $oId . ')';
            }
        }

        $records = [];
        $activeDrivers = 0;
        $inactiveDrivers = 0;

        foreach ($driversRaw as $d) {
            $id = (int) ($d['driver_id'] ?? 0);
            $ownerId = (int) ($d['owner_id'] ?? 0);
            $isActive = (int) ($d['is_active'] ?? 1) === 1;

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
                'address1' => (string) ($d['address1'] ?? ''),
                'address2' => (string) ($d['address2'] ?? ''),
                'owner_id' => $ownerId,
                'owner_name' => $ownerMap[$ownerId] ?? ($ownerId > 0 ? '#' . $ownerId : '—'),
                'active' => $isActive,
            ];
        }

        $openCreate = isset($_GET['modal']) && $_GET['modal'] === 'create';

        $this->render('operator/drivers', array_merge($meta, [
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
            $isActive = (int) ($o['is_active'] ?? 1) === 1;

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
                'address1' => (string) ($o['address1'] ?? ''),
                'address2' => (string) ($o['address2'] ?? ''),
                'driver_count' => $dCount,
                'driver_label' => $dCount . ' driver' . ($dCount === 1 ? '' : 's'),
                'active' => $isActive,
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
        $address1 = trim((string) ($_POST['address1'] ?? $_POST['address'] ?? ''));
        $address2 = trim((string) ($_POST['address2'] ?? ''));
        $statusStr = strtolower(trim((string) ($_POST['status'] ?? $_POST['is_active'] ?? 'active')));
        $isActive = ($statusStr === 'inactive' || $statusStr === '0') ? 0 : 1;

        if ($fullName === '' || $nic === '' || $contact === '' || $address1 === '') {
            $this->redirect(
                '/operator/owners?modal=create',
                'error',
                'Please fill in Full Name, NIC Number, Primary Contact, and Address Line 1.'
            );
        }

        if (strlen($nic) > 20) {
            $this->redirect('/operator/owners?modal=create', 'error', 'NIC Number must be 20 characters or fewer.');
        }

        try {
            if (Owner::findByNic($nic) !== null) {
                $this->redirect('/operator/owners?modal=create', 'error', "An owner with NIC {$nic} is already registered.");
            }

<<<<<<< Updated upstream
            $ownerId = Owner::createOwner([
                'name' => substr($fullName, 0, 150),
                'nic_number' => substr($nic, 0, 20),
                'address1' => substr($address1, 0, 255),
                'address2' => $address2 !== '' ? substr($address2, 0, 255) : null,
                'contact' => substr($contact, 0, 20),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
                'is_active' => $isActive,
            ]);
=======
            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            // Allow owner-drivers (same NIC already used by a DRIVER account gets OWN-<NIC>)
            $initialUsername = UserAccount::resolveInitialUsername($nic, 'OWN');
            $tempPassword = Security::generateTemporaryPassword(10);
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

                // Create OWNER login in `user_account` with a one-time random temporary password
                $userId = UserAccount::create([
                    'username' => $initialUsername,
                    'password' => Security::hashPassword($tempPassword),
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
>>>>>>> Stashed changes

            Security::auditLog('owner_created', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
            ]);
<<<<<<< Updated upstream
            $this->redirect('/operator/owners', 'success', "Owner {$fullName} (#{$ownerId}) registered successfully.");
=======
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

            $loginHint = "Initial username: {$initialUsername} | One-time temporary password (shown once): {$tempPassword}";

            $this->redirect(
                '/operator/owners',
                'success',
                "Owner {$fullName} (#{$ownerId}) registered. {$loginHint} — must be changed on first sign-in."
            );
>>>>>>> Stashed changes
        } catch (PDOException $exception) {
            $this->redirect('/operator/owners?modal=create', 'error', $this->friendlyDbError($exception, 'Could not save owner.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/owners?modal=create', 'error', 'Could not save owner. Please try again.');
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
        $address1 = trim((string) ($_POST['address1'] ?? $_POST['address'] ?? ''));
        $address2 = trim((string) ($_POST['address2'] ?? ''));
        $statusStr = strtolower(trim((string) ($_POST['status'] ?? $_POST['is_active'] ?? 'active')));
        $isActive = ($statusStr === 'inactive' || $statusStr === '0') ? 0 : 1;

        if ($ownerId <= 0 || $fullName === '' || $nic === '' || $contact === '' || $address1 === '') {
            $this->redirect(
                '/operator/drivers?modal=create',
                'error',
                'Please fill in Assigned Owner, Full Name, NIC Number, Primary Contact, and Address Line 1.'
            );
        }

        if (strlen($nic) > 20) {
            $this->redirect('/operator/drivers?modal=create', 'error', 'NIC Number must be 20 characters or fewer.');
        }

        try {
            if (Owner::findById($ownerId) === null) {
                $this->redirect('/operator/drivers?modal=create', 'error', 'Selected owner does not exist. Please register an owner first.');
            }
            if (Driver::findByNic($nic) !== null) {
                $this->redirect('/operator/drivers?modal=create', 'error', "A driver with NIC {$nic} is already registered.");
            }
            if (UserAccount::usernameExists($nic)) {
                $this->redirect('/operator/drivers?modal=create', 'error', "A user account with username {$nic} already exists.");
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

<<<<<<< Updated upstream
=======
            // Allow owner-drivers (same NIC already used by an OWNER account gets DRV-<NIC>)
            $initialUsername = UserAccount::resolveInitialUsername($nic, 'DRV');
            $tempPassword = Security::generateTemporaryPassword(10);
            $accountActive = $status === 'active' ? 1 : 0;

>>>>>>> Stashed changes
            $pdo->beginTransaction();
            try {
                $driverId = Driver::createDriver([
                    'owner_id' => $ownerId,
                    'name' => substr($fullName, 0, 150),
                    'nic_number' => substr($nic, 0, 20),
                    'address1' => substr($address1, 0, 255),
                    'address2' => $address2 !== '' ? substr($address2, 0, 255) : null,
                    'contact' => substr($contact, 0, 20),
                    'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
                    'is_active' => $isActive,
                ]);

<<<<<<< Updated upstream
                // Automatically create DRIVER login account using NIC as initial username & password
                $userId = UserAccount::create([
                    'username' => substr($nic, 0, 100),
                    'password' => Security::hashPassword($nic),
=======
                // Create DRIVER login in `user_account` with a one-time random temporary password
                $userId = UserAccount::create([
                    'username' => $initialUsername,
                    'password' => Security::hashPassword($tempPassword),
>>>>>>> Stashed changes
                    'access_level' => 'DRIVER',
                    'driver_id' => $driverId,
                    'is_active' => $isActive,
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
            ]);
<<<<<<< Updated upstream
=======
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

            $loginHint = "Initial username: {$initialUsername} | One-time temporary password (shown once): {$tempPassword}";
>>>>>>> Stashed changes

            $this->redirect(
                '/operator/drivers',
                'success',
                "Driver {$fullName} (#{$driverId}) registered. Initial username & password set to NIC ({$nic}) — must be changed on first sign-in."
            );
        } catch (PDOException $exception) {
            $this->redirect('/operator/drivers?modal=create', 'error', $this->friendlyDbError($exception, 'Could not save driver.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/drivers?modal=create', 'error', 'Could not save driver. Please try again.');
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
        $address1 = trim((string) ($_POST['address1'] ?? ''));
        $address2 = trim((string) ($_POST['address2'] ?? ''));

        if ($ownerId <= 0 || $name === '' || $nic === '' || $contact === '' || $address1 === '') {
            $this->redirect('/operator/owners', 'error', 'Name, NIC Number, Contact, and Address Line 1 are required to update.');
        }

        try {
            $existing = Owner::findByNic($nic);
            if ($existing !== null && (int) ($existing['owner_id'] ?? 0) !== $ownerId) {
                $this->redirect('/operator/owners', 'error', "NIC {$nic} is already assigned to another owner.");
            }

            Owner::updateOwner($ownerId, [
                'name' => substr($name, 0, 150),
                'nic_number' => substr($nic, 0, 20),
                'address1' => substr($address1, 0, 255),
                'address2' => $address2 !== '' ? substr($address2, 0, 255) : null,
                'contact' => substr($contact, 0, 20),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
            ]);
            Security::auditLog('owner_updated', ['operator' => $operator['username'] ?? 'operator', 'owner_id' => $ownerId]);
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
        $address1 = trim((string) ($_POST['address1'] ?? ''));
        $address2 = trim((string) ($_POST['address2'] ?? ''));
        $ownerId = (int) ($_POST['owner_id'] ?? 0);

        if ($driverId <= 0 || $name === '' || $nic === '' || $contact === '' || $address1 === '') {
            $this->redirect('/operator/drivers', 'error', 'Name, NIC Number, Contact, and Address Line 1 are required to update.');
        }

        try {
            $existing = Driver::findByNic($nic);
            if ($existing !== null && (int) ($existing['driver_id'] ?? 0) !== $driverId) {
                $this->redirect('/operator/drivers', 'error', "NIC {$nic} is already assigned to another driver.");
            }

            $payload = [
                'name' => substr($name, 0, 150),
                'nic_number' => substr($nic, 0, 20),
                'address1' => substr($address1, 0, 255),
                'address2' => $address2 !== '' ? substr($address2, 0, 255) : null,
                'contact' => substr($contact, 0, 20),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
            ];
            if ($ownerId > 0) {
                if (Owner::findById($ownerId) === null) {
                    $this->redirect('/operator/drivers', 'error', 'Selected owner does not exist.');
                }
                $payload['owner_id'] = $ownerId;
            }
            Driver::updateDriver($driverId, $payload);
            Security::auditLog('driver_updated', ['operator' => $operator['username'] ?? 'operator', 'driver_id' => $driverId]);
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
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($ownerId <= 0) {
            $this->redirect('/operator/owners', 'error', 'Invalid owner selected.');
        }

        try {
            Owner::setActiveState($ownerId, $targetActive);
            Security::auditLog('owner_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'is_active' => $targetActive,
            ]);
            $this->redirect('/operator/owners', 'success', "Owner #{$ownerId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/owners', 'error', 'Status update failed: ' . $exception->getMessage());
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
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($driverId <= 0) {
            $this->redirect('/operator/drivers', 'error', 'Invalid driver selected.');
        }

        try {
            Driver::setActiveState($driverId, $targetActive);
            UserAccount::setActiveByDriverId($driverId, $targetActive);
            Security::auditLog('driver_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'driver_id' => $driverId,
                'is_active' => $targetActive,
            ]);
            $this->redirect('/operator/drivers', 'success', "Driver #{$driverId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/drivers', 'error', 'Status update failed: ' . $exception->getMessage());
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
        $driversRaw = [];
        $ownersRaw = [];
        $turnsRaw = [];
<<<<<<< Updated upstream
        $groupsRaw = [];
        $nextTurnNo = 101;
=======
        $nextTurnNo = 1;
>>>>>>> Stashed changes
        $dbError = null;

        try {
            $vehiclesRaw = Vehicle::allVehicles();
            $driversRaw = Driver::allDrivers();
            $ownersRaw = Owner::allOwners();
            $turnsRaw = Turn::allTurns();
            $nextTurnNo = Turn::nextTurnNo();
            try {
                $groupsRaw = TaxiGroup::allGroups();
            } catch (PDOException|RuntimeException $groupEx) {
                $groupsRaw = [];
            }
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable or schema mismatch detected: ' . $exception->getMessage();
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
            $ownerOptions[(string) $oId] = $oName . ' (#' . $oId . ')';
            $ownersList[] = ['id' => $oId, 'name' => $oName, 'nic' => $oNic];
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
            $driverOptions[(string) $dId] = $dName . ' (#' . $dId . ')';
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
        foreach ($turnsRaw as $t) {
            $tId = (int) ($t['turn_id'] ?? 0);
            if ($tId <= 0) {
                continue;
            }
<<<<<<< Updated upstream
            $tNo = (int) ($t['turn_no'] ?? 0);
            $tName = (string) ($t['turn_name'] ?? ('T-' . $tNo));
            $turnMap[$tId] = ['turn_no' => $tNo, 'turn_name' => $tName];
            $turnOptions[(string) $tId] = '#' . $tNo . ' — ' . $tName;
        }

        $groupMap = [];
        $taxiGroupOptions = [];
        foreach ($groupsRaw as $g) {
            $gId = (int) ($g['GroupID'] ?? 0);
            $gName = (string) ($g['Name'] ?? '');
            if ($gId > 0 && $gName !== '') {
                $groupMap[$gId] = $gName;
                $taxiGroupOptions[(string) $gId] = $gName;
            }
=======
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
            ];
>>>>>>> Stashed changes
        }

        $vehicles = [];
        $activeCount = 0;
        $inactiveCount = 0;
        $acCount = 0;

        foreach ($vehiclesRaw as $v) {
            $vId = (int) ($v['vehicle_id'] ?? 0);
            $isSuspended = (int) ($v['is_suspended'] ?? 0) === 1;
            $isActiveRow = (int) ($v['is_active'] ?? 0) === 1;
            $isActive = $isActiveRow && !$isSuspended;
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
<<<<<<< Updated upstream
            $gId = isset($v['taxi_group_id']) && $v['taxi_group_id'] !== null ? (int) $v['taxi_group_id'] : 0;
            $turnInfo = $turnMap[$tId] ?? ['turn_no' => $tId, 'turn_name' => 'Turn #' . $tId];
=======
            $vtId = (int) ($v['vehicle_type_id'] ?? 0);
            $vtInfo = $vtId > 0 ? ($vehicleTypeDetailsMap[$vtId] ?? null) : null;
            $vtName = $vtInfo !== null ? $vtInfo['type_name'] : (string) ($v['vehicle_type'] ?? '');
            $vtCap = $vtInfo !== null ? $vtInfo['capacity'] : (string) ($v['capacity'] ?? '');
            $turnInfo = $tId > 0
                ? ($turnMap[$tId] ?? ['turn_no' => $tId, 'turn_code' => Turn::formatTurnNo($tId), 'turn_name' => 'Turn #' . $tId])
                : ['turn_no' => 0, 'turn_code' => '—', 'turn_name' => '—'];
>>>>>>> Stashed changes

            $vehicles[] = [
                'id' => $vId,
                'turn_id' => $tId,
                'turn_no' => $turnInfo['turn_no'],
                'turn_code' => $turnInfo['turn_code'],
                'turn_name' => $turnInfo['turn_name'],
                'plate' => (string) ($v['registration_no'] ?? ''),
                'type' => (string) ($v['vehicle_type'] ?? ''),
                'actype' => $acType,
                'capacity' => (string) ($v['capacity'] ?? ''),
                'area' => (string) ($v['area'] ?? ''),
                'taxi_group_id' => $gId > 0 ? (string) $gId : '',
                'taxi_group_name' => $gId > 0 ? ($groupMap[$gId] ?? ('Group #' . $gId)) : '',
                'driver_id' => $dId,
                'driver_name' => $driverMap[$dId] ?? ('#' . $dId),
                'owner_id' => $oId,
                'owner_name' => $ownerMap[$oId] ?? ('#' . $oId),
                'manufacture_date' => (string) ($v['manufacture_date'] ?? ''),
                'registration_date' => (string) ($v['registration_date'] ?? ''),
                'issue_date' => (string) ($v['issue_date'] ?? ''),
                'exp_date' => (string) ($v['expiry_date'] ?? ''),
                'pagged' => (string) ($v['pagged'] ?? 'No'),
                'remark' => (string) ($v['remark'] ?? ''),
                'is_suspended' => $isSuspended,
                'is_active_row' => $isActiveRow,
                'active' => $isActive,
                'status_label' => $isActive ? 'Active' : ($isSuspended ? 'Suspended' : 'Inactive'),
            ];
        }

        $this->render('operator/vehicles', array_merge($meta, [
            'title' => 'Vehicles Management',
            'vehicles' => $vehicles,
            'owners' => $ownersList,
            'drivers' => $driversList,
            'ownerOptions' => $ownerOptions,
            'driverOptions' => $driverOptions,
            'turnOptions' => $turnOptions,
            'nextTurnNo' => $nextTurnNo,
<<<<<<< Updated upstream
            'taxiGroupOptions' => $taxiGroupOptions,
=======
            'nextTurnCode' => Turn::formatTurnNo($nextTurnNo),
>>>>>>> Stashed changes
            'stats' => [
                'total' => count($vehicles),
                'active' => $activeCount,
                'inactive' => $inactiveCount,
                'ac' => $acCount,
            ],
            'openCreate' => isset($_GET['modal']) && $_GET['modal'] === 'create',
            'old' => [],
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

        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? $_POST['plate'] ?? '')));
        $vType = trim((string) ($_POST['vehicle_type'] ?? ''));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? 'AC')));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $areaRaw = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $driverId = (int) ($_POST['driver_id'] ?? 0);
<<<<<<< Updated upstream
        $turnSelection = trim((string) ($_POST['turn_id'] ?? ''));
        $newTurnNo = (int) ($_POST['new_turn_no'] ?? 0);
        $newTurnName = trim((string) ($_POST['new_turn_name'] ?? ''));
        $taxiGroupId = (int) ($_POST['taxi_group_id'] ?? 0);
        $manufactureDate = trim((string) ($_POST['manufacture_date'] ?? $_POST['year'] ?? ''));
=======
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $vehicleTypeName = trim((string) ($_POST['vehicle_type'] ?? ''));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $postedTypeId = (int) ($_POST['vehicle_type_id'] ?? 0);
        $turnId = (int) ($_POST['turn_id'] ?? 0);
        $turnName = trim((string) ($_POST['turn_name'] ?? ''));
>>>>>>> Stashed changes
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $issueDate = trim((string) ($_POST['issue_date'] ?? ''));
        $expDate = trim((string) ($_POST['expiry_date'] ?? $_POST['rev_expiry'] ?? ''));
        $statusStr = strtolower(trim((string) ($_POST['is_active'] ?? $_POST['vehicle_status'] ?? 'active')));
        $isActive = ($statusStr === 'inactive' || $statusStr === '0') ? 0 : 1;
        $suspendedStr = strtolower(trim((string) ($_POST['is_suspended'] ?? '0')));
        $isSuspended = ($suspendedStr === '1' || $suspendedStr === 'yes' || $suspendedStr === 'suspended') ? 1 : 0;
        $pagged = trim((string) ($_POST['pagged'] ?? 'No')) ?: 'No';
        $remark = trim((string) ($_POST['remark'] ?? ''));

<<<<<<< Updated upstream
        if ($plate === '' || $vType === '' || $ownerId <= 0 || $driverId <= 0) {
=======
        $activeRaw = strtolower(trim((string) ($_POST['is_active'] ?? '1')));
        $isActive = ($activeRaw === '1' || $activeRaw === 'yes' || $activeRaw === 'active') ? 1 : 0;

        $suspendedRaw = strtolower(trim((string) ($_POST['is_suspended'] ?? '0')));
        $isSuspended = ($suspendedRaw === '1' || $suspendedRaw === 'yes') ? 1 : 0;
        $status = $isSuspended === 1 ? 'suspended' : ($isActive === 1 ? 'active' : 'inactive');

        $_SESSION['_old_vehicle'] = [
            'owner_id' => $ownerId > 0 ? (string) $ownerId : '',
            'driver_id' => $driverId > 0 ? (string) $driverId : '',
            'registration_no' => $plate,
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
>>>>>>> Stashed changes
            $this->redirect(
                '/operator/vehicles?modal=create',
                'error',
                'Registration Number, Vehicle Type, Owner, and Driver are required.'
            );
        }

        if ($turnId <= 0 && $turnName === '') {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Please enter a Turn Name for the auto-assigned Turn Number.');
        }

        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'AC Type must be AC or NON-AC.');
        }

        if (!in_array($capacity, ['F0', 'F1', 'F2', 'F3'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Capacity must be one of F0, F1, F2, or F3.');
        }

        $area = null;
        if ($areaRaw !== '') {
            if (!in_array($areaRaw, ['R', 'D'], true)) {
                $this->redirect('/operator/vehicles?modal=create', 'error', 'Area must be R or D.');
            }
            $area = $areaRaw;
        }

        try {
            if (Vehicle::findByRegistrationNo($plate) !== null) {
                $this->redirect('/operator/vehicles?modal=create', 'error', "A vehicle with registration number {$plate} already exists.");
            }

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

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

<<<<<<< Updated upstream
            $pdo->beginTransaction();
            try {
                if ($turnSelection === '__new__' || $turnSelection === '') {
                    $resolvedTurnNo = $newTurnNo > 0 ? $newTurnNo : Turn::nextTurnNo();
                    $resolvedTurnName = $newTurnName !== '' ? substr($newTurnName, 0, 150) : ('T-' . $resolvedTurnNo);
                    if (Turn::findByTurnNo($resolvedTurnNo) !== null) {
                        throw new RuntimeException("Turn number {$resolvedTurnNo} already exists. Select it from the dropdown or enter a different turn number.");
                    }
                    $turnId = Turn::createTurn([
                        'turn_no' => $resolvedTurnNo,
                        'turn_name' => $resolvedTurnName,
                        'is_active' => 1,
                    ]);
                    $turnLabel = $resolvedTurnName;
                } else {
                    $turnId = (int) $turnSelection;
                    $turnRow = Turn::findById($turnId);
                    if ($turnRow === null) {
                        throw new RuntimeException('Selected turn does not exist.');
                    }
                    $turnLabel = (string) ($turnRow['turn_name'] ?? ('Turn #' . $turnId));
                }

                $today = date('Y-m-d');
                $vehicleId = Vehicle::createVehicle([
                    'registration_no' => substr($plate, 0, 50),
                    'actype' => $acType,
                    'capacity' => $capacity,
                    'vehicle_type' => substr($vType, 0, 50),
                    'owner_id' => $ownerId,
                    'driver_id' => $driverId,
                    'turn_id' => $turnId,
                    'is_active' => $isActive,
                    'is_suspended' => $isSuspended,
                    'active_date' => $isActive === 1 ? $today : null,
                    'active_time' => $isActive === 1 ? date('H:i:s') : null,
                    'manufacture_date' => $manufactureDate !== '' ? substr($manufactureDate, 0, 50) : null,
                    'issue_date' => $issueDate !== '' ? substr($issueDate, 0, 50) : $today,
                    'expiry_date' => $expDate !== '' ? substr($expDate, 0, 50) : date('Y-m-d', strtotime('+1 year')),
                    'registration_date' => $regDate !== '' ? $regDate : $today,
                    'area' => $area,
                    'remark' => $remark !== '' ? $remark : null,
                    'pagged' => substr($pagged, 0, 50),
                    'current_driver' => (string) $driverId,
                    'taxi_group_id' => $taxiGroupId > 0 ? $taxiGroupId : null,
                ]);

=======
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
>>>>>>> Stashed changes
                $pdo->commit();
            } catch (PDOException|RuntimeException $txException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txException;
            }

<<<<<<< Updated upstream
=======
            unset($_SESSION['_old_vehicle']);

>>>>>>> Stashed changes
            Security::auditLog('vehicle_created', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'turn_id' => $turnId,
                'registration_no' => $plate,
<<<<<<< Updated upstream
            ]);

            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} ({$turnLabel}) registered successfully.");
=======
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

            $turnNote = $assignedTurnCode !== '' ? " Assigned Turn {$assignedTurnCode} ({$turnName})." : '';
            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} registered successfully.{$turnNote}");
>>>>>>> Stashed changes
        } catch (PDOException $exception) {
            $this->redirect('/operator/vehicles?modal=create', 'error', $this->friendlyDbError($exception, 'Could not register vehicle.'));
        } catch (RuntimeException $exception) {
            $this->redirect('/operator/vehicles?modal=create', 'error', $exception->getMessage());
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
        $vType = trim((string) ($_POST['vehicle_type'] ?? $_POST['vtype'] ?? ''));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? 'AC')));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $areaRaw = strtoupper(trim((string) ($_POST['area'] ?? '')));
        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $turnId = (int) ($_POST['turn_id'] ?? 0);
        $taxiGroupId = (int) ($_POST['taxi_group_id'] ?? 0);
        $manufactureDate = trim((string) ($_POST['manufacture_date'] ?? $_POST['year'] ?? ''));
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $issueDate = trim((string) ($_POST['issue_date'] ?? ''));
        $expDate = trim((string) ($_POST['expiry_date'] ?? $_POST['exp_date'] ?? ''));
        $suspendedStr = strtolower(trim((string) ($_POST['is_suspended'] ?? '0')));
        $isSuspended = ($suspendedStr === '1' || $suspendedStr === 'yes') ? 1 : 0;
        $pagged = trim((string) ($_POST['pagged'] ?? 'No')) ?: 'No';
        $remark = trim((string) ($_POST['remark'] ?? ''));

        if ($vehicleId <= 0 || $plate === '' || $vType === '' || $ownerId <= 0 || $driverId <= 0 || $turnId <= 0) {
            $this->redirect('/operator/vehicles', 'error', 'Vehicle ID, Plate Number, Type, Owner, Driver, and Turn are required.');
        }

        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicles', 'error', 'AC Type must be AC or NON-AC.');
        }
        if (!in_array($capacity, ['F0', 'F1', 'F2', 'F3'], true)) {
            $this->redirect('/operator/vehicles', 'error', 'Capacity must be one of F0, F1, F2, or F3.');
        }

        $area = null;
        if ($areaRaw !== '') {
            if (!in_array($areaRaw, ['R', 'D'], true)) {
                $this->redirect('/operator/vehicles', 'error', 'Area must be R or D.');
            }
            $area = $areaRaw;
        }

        try {
            $existing = Vehicle::findByRegistrationNo($plate);
            if ($existing !== null && (int) ($existing['vehicle_id'] ?? 0) !== $vehicleId) {
                $this->redirect('/operator/vehicles', 'error', "Registration number {$plate} is already used by another vehicle.");
            }

            $driver = Driver::findById($driverId);
            if ($driver === null || (int) ($driver['owner_id'] ?? 0) !== $ownerId) {
                $this->redirect('/operator/vehicles', 'error', 'Selected driver must belong to the selected owner.');
            }

            if (Turn::findById($turnId) === null) {
                $this->redirect('/operator/vehicles', 'error', 'Selected turn does not exist.');
            }

            Vehicle::updateVehicle($vehicleId, [
                'registration_no' => substr($plate, 0, 50),
                'vehicle_type' => substr($vType, 0, 50),
                'actype' => $acType,
                'capacity' => $capacity,
                'area' => $area,
                'owner_id' => $ownerId,
                'driver_id' => $driverId,
                'current_driver' => (string) $driverId,
                'turn_id' => $turnId,
                'taxi_group_id' => $taxiGroupId > 0 ? $taxiGroupId : null,
                'manufacture_date' => $manufactureDate !== '' ? substr($manufactureDate, 0, 50) : null,
                'registration_date' => $regDate !== '' ? $regDate : null,
                'issue_date' => $issueDate !== '' ? substr($issueDate, 0, 50) : null,
                'expiry_date' => $expDate !== '' ? substr($expDate, 0, 50) : null,
                'is_suspended' => $isSuspended,
                'pagged' => substr($pagged, 0, 50),
                'remark' => $remark !== '' ? $remark : null,
            ]);

            Security::auditLog('vehicle_updated', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
            ]);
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

        if ($vehicleId <= 0) {
            $this->redirect($returnTo, 'error', 'Invalid vehicle selected.');
        }

        try {
<<<<<<< Updated upstream
            Vehicle::setActiveState($vehicleId, $targetActive);
=======
            $existing = Vehicle::findById($vehicleId);
            if ($targetActive === 1 && $existing !== null && strtolower((string) ($existing['status'] ?? '')) === 'suspended') {
                $this->redirect($returnTo, 'error', "Vehicle #{$vehicleId} is suspended. Unsuspend this vehicle first before activating.");
            }
            Vehicle::setStatus($vehicleId, $targetStatus);

            $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';
>>>>>>> Stashed changes
            Security::auditLog('vehicle_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'is_active' => $targetActive,
            ]);
<<<<<<< Updated upstream
            $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';
            $this->redirect('/operator/vehicles', 'success', "Vehicle #{$vehicleId} has been {$stateLabel}.");
=======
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
>>>>>>> Stashed changes
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($returnTo, 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

<<<<<<< Updated upstream
=======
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

>>>>>>> Stashed changes
    private function verifyPostCsrf(): bool
    {
        $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        return $this->verifyCsrf(is_string($token) ? $token : null);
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

    private function friendlyDbError(PDOException $exception, string $fallback): string
    {
        $code = (int) ($exception->errorInfo[1] ?? 0);
        $msg = (string) $exception->getMessage();
        if ($code === 1062) {
            if (stripos($msg, 'registration_no') !== false) {
                return 'A vehicle with that registration number already exists.';
            }
            if (stripos($msg, 'turn_no') !== false) {
                return 'That turn number already exists. Pick it from the list or use a new number.';
            }
            return 'A duplicate unique value (NIC, username, or registration number) already exists.';
        }
        if ($code === 1452) {
            if (stripos($msg, 'fk_vehicle_driver_owner') !== false) {
                return 'Selected driver must belong to the selected owner.';
            }
            if (stripos($msg, 'fk_vehicle_turn') !== false) {
                return 'Selected turn does not exist.';
            }
            return 'Invalid owner, driver, or turn reference selected.';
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

<<<<<<< Updated upstream
=======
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
                        $turnMap[$tId] = (string) ($t['turn_name'] ?? Turn::formatTurnNo($t['turn_no'] ?? $tId));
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
                        'method' => 'MANUAL',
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

>>>>>>> Stashed changes
    public function saleEnd(): void
    {
        $this->comingSoon('Sale End');
    }

    public function bills(): void
    {
        $this->comingSoon('Bill History');
    }

    public function billDetail(string $id): void
    {
        $this->comingSoon('Bill Details (' . $id . ')');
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

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivationLog;
use App\Models\BillDetail;
use App\Models\Driver;
use App\Models\Owner;
use App\Models\Pasenger;
use App\Models\UserAccount;
use App\Models\Vehicle;
use Core\Controller;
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
        $this->requireRole('operator');
        $this->redirect('/operator/drivers?modal=create');
    }

    public function createDriver(): void
    {
        $this->requireRole('operator');
        $type = isset($_GET['type']) && is_string($_GET['type']) && strtolower(trim($_GET['type'])) === 'owner'
            ? '&type=owner'
            : '';
        $this->redirect('/operator/drivers?modal=create' . $type);
    }

    public function drivers(): void
    {
        $operator = $this->requireRole('operator');
        $meta = $this->operatorHeaderMeta($operator);

        $driversRaw = [];
        $ownersRaw = [];
        $vehiclesRaw = [];
        $dbError = null;

        try {
            $driversRaw = Driver::allDrivers();
            $ownersRaw = Owner::allOwners();
            $vehiclesRaw = Vehicle::allVehicles();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable. Check your .env settings and MySQL service.';
        }

        $ownerMap = [];
        foreach ($ownersRaw as $o) {
            $ownerMap[(string) ($o['ownerID'] ?? '')] = (string) ($o['name'] ?? '');
        }

        $vehiclesByDriver = [];
        $vehiclesByOwner = [];
        foreach ($vehiclesRaw as $v) {
            $dId = (string) ($v['driverID'] ?? '');
            $oId = (string) ($v['ownerID'] ?? '');
            if ($dId !== '') {
                $vehiclesByDriver[$dId][] = $v;
            }
            if ($oId !== '') {
                $vehiclesByOwner[$oId][] = $v;
            }
        }

        $records = [];
        $activeDrivers = 0;
        $inactiveCount = 0;

        foreach ($driversRaw as $d) {
            $id = (string) ($d['driverID'] ?? '');
            $linkedVehicles = $vehiclesByDriver[$id] ?? [];
            $primaryVehicle = $linkedVehicles[0] ?? null;

            if (array_key_exists('activestate', $d) && $d['activestate'] !== null) {
                $isActive = (int) $d['activestate'] === 1;
            } elseif ($primaryVehicle !== null) {
                $isActive = (int) ($primaryVehicle['activestate'] ?? 1) === 1
                    && (int) ($primaryVehicle['suspendState'] ?? 0) === 0;
            } else {
                $isActive = true;
            }

            if ($isActive) {
                $activeDrivers++;
            } else {
                $inactiveCount++;
            }

            $ownerId = (string) ($d['ownerID'] ?? '');
            $records[] = [
                'id' => $id,
                'type' => 'driver',
                'name' => (string) ($d['name'] ?? ''),
                'nic' => (string) ($d['IDNumber'] ?? ''),
                'contact' => (string) ($d['contact'] ?? ''),
                'contact2' => (string) ($d['contact2'] ?? ''),
                'address1' => (string) ($d['address1'] ?? ''),
                'address2' => (string) ($d['address2'] ?? ''),
                'owner_id' => $ownerId,
                'owner_name' => $ownerMap[$ownerId] ?? $ownerId,
                'vehicle_label' => $primaryVehicle !== null ? (string) ($primaryVehicle['Vnumber'] ?? '') : 'Unassigned',
                'vehicle_count' => count($linkedVehicles),
                'active' => $isActive,
            ];
        }

        foreach ($ownersRaw as $o) {
            $id = (string) ($o['ownerID'] ?? '');
            $linkedVehicles = $vehiclesByOwner[$id] ?? [];
            $isActive = !array_key_exists('activestate', $o) || $o['activestate'] === null || (int) $o['activestate'] === 1;

            if (!$isActive) {
                $inactiveCount++;
            }

            $records[] = [
                'id' => $id,
                'type' => 'owner',
                'name' => (string) ($o['name'] ?? ''),
                'nic' => (string) ($o['IDNumber'] ?? ''),
                'contact' => (string) ($o['contact'] ?? ''),
                'contact2' => (string) ($o['contact2'] ?? ''),
                'address1' => (string) ($o['address1'] ?? ''),
                'address2' => (string) ($o['address2'] ?? ''),
                'owner_id' => $id,
                'owner_name' => count($linkedVehicles) . ' vehicle' . (count($linkedVehicles) === 1 ? '' : 's'),
                'vehicle_label' => count($linkedVehicles) . ' vehicle' . (count($linkedVehicles) === 1 ? '' : 's'),
                'vehicle_count' => count($linkedVehicles),
                'active' => $isActive,
            ];
        }

        $openCreate = isset($_GET['modal']) && $_GET['modal'] === 'create';
        $modalType = isset($_GET['type']) && strtolower((string) $_GET['type']) === 'owner' ? 'owner' : 'driver';

        $ownerOptions = [];
        foreach ($ownersRaw as $o) {
            $ownerOptions[(string) ($o['ownerID'] ?? '')] = (string) ($o['name'] ?? '') . ' (' . (string) ($o['ownerID'] ?? '') . ')';
        }

        $this->render('operator/drivers', array_merge($meta, [
            'title' => 'Drivers & Owners',
            'records' => $records,
            'ownerOptions' => $ownerOptions,
            'stats' => [
                'drivers' => count($driversRaw),
                'active_drivers' => $activeDrivers,
                'owners' => count($ownersRaw),
                'inactive' => $inactiveCount,
            ],
            'openCreate' => $openCreate,
            'old' => ['account_type' => $modalType],
            'errors' => [],
            'dbError' => $dbError,
        ]), null);
    }

    public function storeDriver(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $accountType = isset($_POST['account_type']) && $_POST['account_type'] === 'owner' ? 'owner' : 'driver';
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic'] ?? ''))) ?? '');
        $phone = $this->formatSriLankaPhone((string) ($_POST['phone'] ?? ''));
        $address1 = trim((string) ($_POST['address'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));
        $district = trim((string) ($_POST['district'] ?? ''));
        $address2 = trim($city . ($district !== '' && strcasecmp($city, $district) !== 0 ? ', ' . $district : ''), ', ');
        $statusStr = strtolower(trim((string) ($_POST['status'] ?? 'active')));
        $isActive = $statusStr === 'active' ? 1 : 0;

        if ($fullName === '' || $nic === '' || $phone === '' || $address1 === '') {
            $this->redirect(
                '/operator/drivers?modal=create&type=' . $accountType,
                'error',
                'Please fill in Full Name, NIC, Mobile Number, and Address.'
            );
        }

        try {
            if ($accountType === 'owner') {
                $ownerId = Owner::nextOwnerId();
                Owner::createOwner([
                    'ownerID' => $ownerId,
                    'name' => substr($fullName, 0, 50),
                    'contact' => substr($phone, 0, 50),
                    'address1' => substr($address1, 0, 50),
                    'address2' => substr($address2 !== '' ? $address2 : 'Sri Lanka', 0, 50),
                    'IDNumber' => substr($nic, 0, 50),
                    'contact2' => null,
                    'activestate' => $isActive,
                ]);

                Security::auditLog('owner_created', [
                    'operator' => $operator['username'] ?? 'operator',
                    'ownerID' => $ownerId,
                ]);
                $this->redirect('/operator/drivers', 'success', "Owner {$fullName} ({$ownerId}) registered successfully.");
            }

            $driverId = Driver::nextDriverId();
            $owners = Owner::allOwners();
            $selectedOwnerId = trim((string) ($_POST['owner_id'] ?? ''));
            if ($selectedOwnerId === '' && $owners !== []) {
                $selectedOwnerId = (string) ($owners[0]['ownerID'] ?? 'OWN001');
            }
            if ($selectedOwnerId === '') {
                $selectedOwnerId = 'OWN001';
            }

            Driver::createDriver([
                'driverID' => $driverId,
                'name' => substr($fullName, 0, 50),
                'address1' => substr($address1, 0, 50),
                'address2' => substr($address2 !== '' ? $address2 : 'Sri Lanka', 0, 50),
                'contact' => substr($phone, 0, 50),
                'ownerID' => substr($selectedOwnerId, 0, 50),
                'contact2' => null,
                'IDNumber' => substr($nic, 0, 50),
                'activestate' => $isActive,
            ]);

            // Create hashed DRIVER login account in user_account when password is supplied
            $password = (string) ($_POST['password'] ?? '');
            $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');
            if ($password !== '' && strlen($password) >= 8 && hash_equals($password, $passwordConfirm)) {
                UserAccount::create([
                    'username' => $driverId,
                    'password' => Security::hashPassword($password),
                    'accesslevel' => 'DRIVER',
                ]);
            }

            // Optionally register any vehicle rows entered in Section 04
            $regs = isset($_POST['vehicle_reg']) && is_array($_POST['vehicle_reg']) ? $_POST['vehicle_reg'] : [];
            $types = isset($_POST['vehicle_type']) && is_array($_POST['vehicle_type']) ? $_POST['vehicle_type'] : [];
            $makes = isset($_POST['vehicle_make']) && is_array($_POST['vehicle_make']) ? $_POST['vehicle_make'] : [];
            $models = isset($_POST['vehicle_model']) && is_array($_POST['vehicle_model']) ? $_POST['vehicle_model'] : [];

            $addedVehicles = 0;
            foreach ($regs as $i => $rawPlate) {
                $plate = strtoupper(trim((string) $rawPlate));
                if ($plate === '') {
                    continue;
                }
                $turn = Vehicle::nextTurnNumber();
                $vType = trim((string) ($types[$i] ?? 'Sedan')) ?: 'Sedan';
                $remark = trim(((string) ($makes[$i] ?? '')) . ' ' . ((string) ($models[$i] ?? '')));

                Vehicle::create([
                    'Vnumber' => substr($plate, 0, 50),
                    'actype' => 'AC',
                    'capasity' => '4 Pax',
                    'driverID' => $driverId,
                    'ownerID' => $selectedOwnerId,
                    'activestate' => $isActive,
                    'activeDate' => date('Y-m-d'),
                    'activeTime' => date('H:i:s'),
                    'suspendState' => $isActive === 1 ? 0 : 1,
                    'turn' => $turn,
                    'Vtype' => substr($vType, 0, 50),
                    'Area' => 'WP',
                    'turnName' => 'T-' . $turn,
                    'IssueDate' => date('Y-m-d'),
                    'ExpDate' => date('Y-m-d', strtotime('+1 year')),
                    'Remark' => $remark !== '' ? $remark : 'Registered via Operator Portal',
                    'Pagged' => 'No',
                    'RegDate' => date('Y-m-d'),
                    'currentDriver' => $driverId,
                    'TaxiGroupID' => 1,
                ]);
                $addedVehicles++;
            }

            Security::auditLog('driver_created', [
                'operator' => $operator['username'] ?? 'operator',
                'driverID' => $driverId,
                'vehicles_added' => $addedVehicles,
            ]);

            $msg = "Driver {$fullName} ({$driverId}) registered successfully"
                . ($addedVehicles > 0 ? " with {$addedVehicles} vehicle" . ($addedVehicles > 1 ? 's' : '') : '') . '.';
            $this->redirect('/operator/drivers', 'success', $msg);
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/drivers?modal=create&type=' . $accountType, 'error', 'Could not save record: ' . $exception->getMessage());
        }
    }

    public function updateDriver(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $recordType = isset($_POST['record_type']) && $_POST['record_type'] === 'owner' ? 'owner' : 'driver';
        $recordId = trim((string) ($_POST['record_id'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $nic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['nic'] ?? ''))) ?? '');
        $contact = trim((string) ($_POST['contact'] ?? ''));
        $contact2 = trim((string) ($_POST['contact2'] ?? ''));
        $address1 = trim((string) ($_POST['address1'] ?? ''));
        $address2 = trim((string) ($_POST['address2'] ?? ''));
        $ownerId = trim((string) ($_POST['owner_id'] ?? ''));

        if ($recordId === '' || $name === '' || $contact === '' || $address1 === '') {
            $this->redirect('/operator/drivers', 'error', 'Name, Contact, and Address are required to update.');
        }

        try {
            if ($recordType === 'owner') {
                Owner::updateOwner($recordId, [
                    'name' => substr($name, 0, 50),
                    'IDNumber' => substr($nic, 0, 50),
                    'contact' => substr($contact, 0, 50),
                    'contact2' => $contact2 !== '' ? $contact2 : null,
                    'address1' => substr($address1, 0, 50),
                    'address2' => substr($address2 !== '' ? $address2 : 'Sri Lanka', 0, 50),
                ]);
                Security::auditLog('owner_updated', ['operator' => $operator['username'] ?? 'operator', 'ownerID' => $recordId]);
                $this->redirect('/operator/drivers', 'success', "Owner {$name} ({$recordId}) updated.");
            }

            $payload = [
                'name' => substr($name, 0, 50),
                'IDNumber' => substr($nic, 0, 50),
                'contact' => substr($contact, 0, 50),
                'contact2' => $contact2 !== '' ? substr($contact2, 0, 50) : null,
                'address1' => substr($address1, 0, 50),
                'address2' => substr($address2 !== '' ? $address2 : 'Sri Lanka', 0, 50),
            ];
            if ($ownerId !== '') {
                $payload['ownerID'] = substr($ownerId, 0, 50);
            }
            Driver::updateDriver($recordId, $payload);
            Security::auditLog('driver_updated', ['operator' => $operator['username'] ?? 'operator', 'driverID' => $recordId]);
            $this->redirect('/operator/drivers', 'success', "Driver {$name} ({$recordId}) updated.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/drivers', 'error', 'Update failed: ' . $exception->getMessage());
        }
    }

    public function toggleDriver(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $recordType = isset($_POST['record_type']) && $_POST['record_type'] === 'owner' ? 'owner' : 'driver';
        $recordId = trim((string) ($_POST['record_id'] ?? ''));
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($recordId === '') {
            $this->redirect('/operator/drivers', 'error', 'Invalid record selected.');
        }

        try {
            if ($recordType === 'owner') {
                $updated = Owner::setActiveState($recordId, $targetActive);
                if (!$updated) {
                    $this->redirect(
                        '/operator/drivers',
                        'info',
                        'Run database/migrations/001_add_driver_owner_activestate.sql in MySQL Workbench to save Owner active/inactive status.'
                    );
                }
                Security::auditLog('owner_status_changed', [
                    'operator' => $operator['username'] ?? 'operator',
                    'ownerID' => $recordId,
                    'active' => $targetActive,
                ]);
                $this->redirect('/operator/drivers', 'success', "Owner {$recordId} has been {$stateLabel}.");
            }

            $directUpdated = Driver::setActiveState($recordId, $targetActive);
            $vehiclesUpdated = Vehicle::setActiveStateByDriverId($recordId, $targetActive);

            Security::auditLog('driver_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'driverID' => $recordId,
                'active' => $targetActive,
            ]);

            if (!$directUpdated && $vehiclesUpdated === 0) {
                $this->redirect(
                    '/operator/drivers',
                    'info',
                    'Run database/migrations/001_add_driver_owner_activestate.sql in MySQL Workbench to toggle drivers without an assigned vehicle.'
                );
            }

            $this->redirect('/operator/drivers', 'success', "Driver {$recordId} has been {$stateLabel}.");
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
        $dbError = null;

        try {
            $vehiclesRaw = Vehicle::allVehicles();
            $driversRaw = Driver::allDrivers();
            $ownersRaw = Owner::allOwners();
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database is unavailable. Check your .env settings and MySQL service.';
        }

        $driverMap = [];
        $driverOptions = [];
        foreach ($driversRaw as $d) {
            $dId = (string) ($d['driverID'] ?? '');
            $dName = (string) ($d['name'] ?? '');
            $driverMap[$dId] = $dName;
            $driverOptions[$dId] = $dName . ' (' . $dId . ')';
        }

        $ownerMap = [];
        $ownersList = [];
        $ownerOptions = [];
        foreach ($ownersRaw as $o) {
            $oId = (string) ($o['ownerID'] ?? '');
            $oName = (string) ($o['name'] ?? '');
            $oNic = (string) ($o['IDNumber'] ?? '');
            $ownerMap[$oId] = $oName;
            $ownerOptions[$oId] = $oName . ' (' . $oId . ')';
            $ownersList[] = ['id' => $oId, 'name' => $oName, 'nic' => $oNic];
        }

        $vehicles = [];
        $activeCount = 0;
        $inactiveCount = 0;
        $acCount = 0;

        foreach ($vehiclesRaw as $v) {
            $isSuspended = (int) ($v['suspendState'] ?? 0) === 1;
            $isActive = (int) ($v['activestate'] ?? 0) === 1 && !$isSuspended;
            $acType = strtoupper(trim((string) ($v['actype'] ?? 'AC')));

            if ($isActive) {
                $activeCount++;
            } else {
                $inactiveCount++;
            }
            if ($acType === 'AC') {
                $acCount++;
            }

            $dId = (string) ($v['driverID'] ?? '');
            $oId = (string) ($v['ownerID'] ?? '');

            $vehicles[] = [
                'turn' => (int) ($v['turn'] ?? 0),
                'turn_name' => (string) ($v['turnName'] ?? ('T-' . (int) ($v['turn'] ?? 0))),
                'plate' => (string) ($v['Vnumber'] ?? ''),
                'type' => (string) ($v['Vtype'] ?? ''),
                'actype' => $acType,
                'capacity' => (string) ($v['capasity'] ?? ''),
                'driver_id' => $dId,
                'driver_name' => $driverMap[$dId] ?? $dId,
                'owner_id' => $oId,
                'owner_name' => $ownerMap[$oId] ?? $oId,
                'year' => (string) ($v['mnfDate'] ?? ''),
                'exp_date' => (string) ($v['ExpDate'] ?? ''),
                'remark' => (string) ($v['Remark'] ?? ''),
                'active' => $isActive,
                'status_label' => $isActive ? 'Active' : ($isSuspended ? 'Suspended' : 'Inactive'),
            ];
        }

        $this->render('operator/vehicles', array_merge($meta, [
            'title' => 'Vehicles Management',
            'vehicles' => $vehicles,
            'owners' => $ownersList,
            'ownerOptions' => $ownerOptions,
            'driverOptions' => $driverOptions,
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

        $plate = strtoupper(trim((string) ($_POST['plate'] ?? '')));
        $vType = trim((string) ($_POST['vehicle_type'] ?? ''));
        $make = trim((string) ($_POST['make'] ?? ''));
        $model = trim((string) ($_POST['model'] ?? ''));
        $year = trim((string) ($_POST['year'] ?? ''));
        $seats = trim((string) ($_POST['seats'] ?? '4'));
        $ownerId = trim((string) ($_POST['owner_id'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerNic = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST['owner_nic'] ?? ''))) ?? '');
        $ownerPhone = $this->formatSriLankaPhone((string) ($_POST['owner_phone'] ?? ''));
        $driverRef = trim((string) ($_POST['driver_ref'] ?? ''));
        $statusStr = strtolower(trim((string) ($_POST['vehicle_status'] ?? 'active')));
        $expDate = trim((string) ($_POST['rev_expiry'] ?? ''));
        $revLicence = trim((string) ($_POST['rev_licence'] ?? ''));

        if ($plate === '' || $vType === '') {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Registration Plate Number and Vehicle Type are required.');
        }

        try {
            // Create new owner on the fly if manual owner info was provided without selecting an existing owner
            if ($ownerId === '') {
                if ($ownerName !== '') {
                    $ownerId = Owner::nextOwnerId();
                    Owner::createOwner([
                        'ownerID' => $ownerId,
                        'name' => substr($ownerName, 0, 50),
                        'contact' => substr($ownerPhone !== '' ? $ownerPhone : '+94 00 000 0000', 0, 50),
                        'address1' => 'Sri Lanka',
                        'address2' => 'Sri Lanka',
                        'IDNumber' => substr($ownerNic, 0, 50),
                        'contact2' => null,
                        'activestate' => 1,
                    ]);
                } else {
                    $owners = Owner::allOwners();
                    $ownerId = $owners !== [] ? (string) ($owners[0]['ownerID'] ?? 'OWN001') : 'OWN001';
                }
            }

            // Resolve assigned driver if provided
            $driverId = '';
            if ($driverRef !== '') {
                $foundDriver = Driver::findByIdentifier($driverRef);
                if ($foundDriver !== null) {
                    $driverId = (string) ($foundDriver['driverID'] ?? '');
                }
            }
            if ($driverId === '') {
                $drivers = Driver::allDrivers();
                $driverId = $drivers !== [] ? (string) ($drivers[0]['driverID'] ?? 'DRV001') : 'DRV001';
            }

            $turn = Vehicle::nextTurnNumber();
            $turnName = 'T-' . $turn;
            $isActive = $statusStr === 'active' ? 1 : 0;
            $remarkParts = array_filter([
                trim($make . ' ' . $model),
                $revLicence !== '' ? 'RL: ' . $revLicence : '',
            ]);

            Vehicle::create([
                'Vnumber' => substr($plate, 0, 50),
                'actype' => 'AC',
                'capasity' => substr(($seats !== '' ? $seats : '4') . ' Pax', 0, 50),
                'driverID' => substr($driverId, 0, 50),
                'ownerID' => substr($ownerId, 0, 50),
                'activestate' => $isActive,
                'activeDate' => date('Y-m-d'),
                'activeTime' => date('H:i:s'),
                'suspendState' => $isActive === 1 ? 0 : 1,
                'turn' => $turn,
                'Vtype' => substr($vType, 0, 50),
                'Area' => 'WP',
                'turnName' => $turnName,
                'mnfDate' => $year !== '' ? $year : date('Y'),
                'IssueDate' => date('Y-m-d'),
                'ExpDate' => $expDate !== '' ? $expDate : date('Y-m-d', strtotime('+1 year')),
                'Remark' => implode(' · ', $remarkParts) ?: 'Registered via Operator Portal',
                'Pagged' => 'No',
                'RegDate' => date('Y-m-d'),
                'currentDriver' => substr($driverId, 0, 50),
                'TaxiGroupID' => 1,
            ]);

            Security::auditLog('vehicle_created', [
                'operator' => $operator['username'] ?? 'operator',
                'turn' => $turn,
                'plate' => $plate,
            ]);

            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} ({$turnName}) registered successfully.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Could not register vehicle: ' . $exception->getMessage());
        }
    }

    public function updateVehicle(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $turn = isset($_POST['turn']) && is_numeric($_POST['turn']) ? (int) $_POST['turn'] : 0;
        $plate = strtoupper(trim((string) ($_POST['plate'] ?? '')));
        $vType = trim((string) ($_POST['vtype'] ?? ''));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? 'AC')));
        $capacity = trim((string) ($_POST['capacity'] ?? ''));
        $driverId = trim((string) ($_POST['driver_id'] ?? ''));
        $ownerId = trim((string) ($_POST['owner_id'] ?? ''));
        $year = trim((string) ($_POST['year'] ?? ''));
        $expDate = trim((string) ($_POST['exp_date'] ?? ''));
        $remark = trim((string) ($_POST['remark'] ?? ''));

        if ($turn <= 0 || $plate === '' || $vType === '') {
            $this->redirect('/operator/vehicles', 'error', 'Valid Turn, Plate Number, and Vehicle Type are required.');
        }

        try {
            $payload = [
                'Vnumber' => substr($plate, 0, 50),
                'Vtype' => substr($vType, 0, 50),
                'actype' => in_array($acType, ['AC', 'NON-AC'], true) ? $acType : 'AC',
                'capasity' => substr($capacity !== '' ? $capacity : '4 Pax', 0, 50),
                'mnfDate' => $year,
                'ExpDate' => substr($expDate, 0, 50),
                'Remark' => $remark,
            ];
            if ($driverId !== '') {
                $payload['driverID'] = substr($driverId, 0, 50);
                $payload['currentDriver'] = substr($driverId, 0, 50);
            }
            if ($ownerId !== '') {
                $payload['ownerID'] = substr($ownerId, 0, 50);
            }

            Vehicle::updateVehicle($turn, $payload);
            Security::auditLog('vehicle_updated', [
                'operator' => $operator['username'] ?? 'operator',
                'turn' => $turn,
                'plate' => $plate,
            ]);
            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} (T-{$turn}) updated.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/vehicles', 'error', 'Vehicle update failed: ' . $exception->getMessage());
        }
    }

    public function toggleVehicle(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $turn = isset($_POST['turn']) && is_numeric($_POST['turn']) ? (int) $_POST['turn'] : 0;
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;

        if ($turn <= 0) {
            $this->redirect('/operator/vehicles', 'error', 'Invalid vehicle selected.');
        }

        try {
            Vehicle::setActiveState($turn, $targetActive);
            Security::auditLog('vehicle_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'turn' => $turn,
                'active' => $targetActive,
            ]);
            $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';
            $this->redirect('/operator/vehicles', 'success', "Vehicle T-{$turn} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/vehicles', 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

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

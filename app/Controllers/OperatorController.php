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
            $isSuspended = (int) ($d['is_suspended'] ?? 0) === 1;
            $isActiveRow = (int) ($d['is_active'] ?? 1) === 1;
            $isActive = $isActiveRow && !$isSuspended;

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
                'is_suspended' => $isSuspended,
                'status_key' => $isSuspended ? 'suspended' : ($isActive ? 'active' : 'inactive'),
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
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
            $isSuspended = (int) ($o['is_suspended'] ?? 0) === 1;
            $isActiveRow = (int) ($o['is_active'] ?? 1) === 1;
            $isActive = $isActiveRow && !$isSuspended;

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
                'is_suspended' => $isSuspended,
                'status_key' => $isSuspended ? 'suspended' : ($isActive ? 'active' : 'inactive'),
                'status_label' => $isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive'),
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
            if (UserAccount::usernameExists($nic)) {
                $this->redirect('/operator/owners?modal=create', 'error', "A user account with username {$nic} already exists.");
            }

            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection unavailable.');
            }

            $pdo->beginTransaction();
            try {
                $ownerId = Owner::createOwner([
                    'name' => substr($fullName, 0, 150),
                    'nic_number' => substr($nic, 0, 20),
                    'address1' => substr($address1, 0, 255),
                    'address2' => $address2 !== '' ? substr($address2, 0, 255) : null,
                    'contact' => substr($contact, 0, 20),
                    'contact2' => $contact2 !== '' ? substr($contact2, 0, 20) : null,
                    'is_active' => $isActive,
                ]);

                // Automatically create OWNER login account using NIC as initial username & password
                $userId = UserAccount::create([
                    'username' => substr($nic, 0, 100),
                    'password' => Security::hashPassword($nic),
                    'access_level' => 'OWNER',
                    'owner_id' => $ownerId,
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

            Security::auditLog('owner_created', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'user_id' => $userId,
            ]);
            $this->redirect(
                '/operator/owners',
                'success',
                "Owner {$fullName} (#{$ownerId}) registered. Initial username & password set to NIC ({$nic}) — must be changed on first sign-in."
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

                // Automatically create DRIVER login account using NIC as initial username & password
                $userId = UserAccount::create([
                    'username' => substr($nic, 0, 100),
                    'password' => Security::hashPassword($nic),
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

            $this->redirect(
                '/operator/drivers',
                'success',
                "Driver {$fullName} (#{$driverId}) registered. Initial username & password set to NIC ({$nic}) — must be changed on first sign-in."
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
            if ($targetActive === 1) {
                $existing = Owner::findById($ownerId);
                if ($existing !== null && (int) ($existing['is_suspended'] ?? 0) === 1) {
                    $this->redirect('/operator/owners', 'error', "Owner #{$ownerId} is suspended. Unsuspend this owner first before activating.");
                }
            }
            Owner::setActiveState($ownerId, $targetActive);
            UserAccount::setActiveByOwnerId($ownerId, $targetActive);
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

    public function suspendOwner(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/owners', 'error', 'Session expired. Please try again.');
        }

        $ownerId = (int) ($_POST['record_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($ownerId <= 0) {
            $this->redirect('/operator/owners', 'error', 'Invalid owner selected.');
        }

        try {
            Owner::setSuspendedState($ownerId, $targetSuspend);
            if ($targetSuspend === 1) {
                UserAccount::setActiveByOwnerId($ownerId, 0);
            }
            Security::auditLog('owner_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'owner_id' => $ownerId,
                'is_suspended' => $targetSuspend,
            ]);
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
        $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';

        if ($driverId <= 0) {
            $this->redirect('/operator/drivers', 'error', 'Invalid driver selected.');
        }

        try {
            if ($targetActive === 1) {
                $existing = Driver::findById($driverId);
                if ($existing !== null && (int) ($existing['is_suspended'] ?? 0) === 1) {
                    $this->redirect('/operator/drivers', 'error', "Driver #{$driverId} is suspended. Unsuspend this driver first before activating.");
                }
            }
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

    public function suspendDriver(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/drivers', 'error', 'Session expired. Please try again.');
        }

        $driverId = (int) ($_POST['record_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($driverId <= 0) {
            $this->redirect('/operator/drivers', 'error', 'Invalid driver selected.');
        }

        try {
            Driver::setSuspendedState($driverId, $targetSuspend);
            if ($targetSuspend === 1) {
                UserAccount::setActiveByDriverId($driverId, 0);
            }
            Security::auditLog('driver_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'driver_id' => $driverId,
                'is_suspended' => $targetSuspend,
            ]);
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
        $driversRaw = [];
        $ownersRaw = [];
        $turnsRaw = [];
        $groupsRaw = [];
        $nextTurnNo = 101;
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
            $gId = isset($v['taxi_group_id']) && $v['taxi_group_id'] !== null ? (int) $v['taxi_group_id'] : 0;
            $turnInfo = $tId > 0 ? ($turnMap[$tId] ?? ['turn_no' => $tId, 'turn_name' => 'Turn #' . $tId]) : ['turn_no' => 0, 'turn_name' => '—'];
            $vehicles[] = [
                'id' => $vId,
                'turn_id' => $tId,
                'turn_no' => $turnInfo['turn_no'],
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
            'taxiGroupOptions' => $taxiGroupOptions,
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

        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $driverId = (int) ($_POST['driver_id'] ?? 0);
        $plate = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        $acType = strtoupper(trim((string) ($_POST['actype'] ?? '')));
        $capacity = strtoupper(trim((string) ($_POST['capacity'] ?? '')));
        $vType = trim((string) ($_POST['vehicle_type'] ?? ''));
        $regDate = trim((string) ($_POST['registration_date'] ?? ''));
        $area = strtoupper(trim((string) ($_POST['area'] ?? '')));

        if ($ownerId <= 0 || $driverId <= 0 || $plate === '' || $vType === '' || $regDate === '') {
            $this->redirect(
                '/operator/vehicles?modal=create',
                'error',
                'Owner, Assigned Driver, Registration Number, Vehicle Type, and Registration Date are required.'
            );
        }

        if (!in_array($acType, ['AC', 'NON-AC'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'AC Type must be AC or NON-AC.');
        }

        if (!in_array($capacity, ['F0', 'F1', 'F2', 'F3'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Capacity must be F0, F1, F2, or F3.');
        }

        if (!in_array($area, ['R', 'D'], true)) {
            $this->redirect('/operator/vehicles?modal=create', 'error', 'Area must be R or D.');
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

            $vehicleId = Vehicle::createVehicle([
                'owner_id' => $ownerId,
                'driver_id' => $driverId,
                'current_driver' => (string) $driverId,
                'registration_no' => substr($plate, 0, 50),
                'actype' => $acType,
                'capacity' => $capacity,
                'vehicle_type' => substr($vType, 0, 50),
                'registration_date' => $regDate,
                'area' => $area,
                'is_active' => 1,
                'is_suspended' => 0,
            ]);

            Security::auditLog('vehicle_created', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'registration_no' => $plate,
            ]);

            $this->redirect('/operator/vehicles', 'success', "Vehicle {$plate} registered successfully.");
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
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;

        if ($vehicleId <= 0) {
            $this->redirect('/operator/vehicles', 'error', 'Invalid vehicle selected.');
        }

        try {
            if ($targetActive === 1) {
                $existing = Vehicle::findById($vehicleId);
                if ($existing !== null && (int) ($existing['is_suspended'] ?? 0) === 1) {
                    $this->redirect('/operator/vehicles', 'error', "Vehicle #{$vehicleId} is suspended. Unsuspend this vehicle first before activating.");
                }
            }
            Vehicle::setActiveState($vehicleId, $targetActive);
            Security::auditLog('vehicle_status_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'is_active' => $targetActive,
            ]);
            $stateLabel = $targetActive === 1 ? 'activated' : 'deactivated';
            $this->redirect('/operator/vehicles', 'success', "Vehicle #{$vehicleId} has been {$stateLabel}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/vehicles', 'error', 'Status update failed: ' . $exception->getMessage());
        }
    }

    public function suspendVehicle(): void
    {
        $operator = $this->requireRole('operator');
        if (!$this->verifyPostCsrf()) {
            $this->redirect('/operator/vehicles', 'error', 'Session expired. Please try again.');
        }

        $vehicleId = (int) ($_POST['vehicle_id'] ?? 0);
        $targetSuspend = isset($_POST['target_suspended']) && (string) $_POST['target_suspended'] === '1' ? 1 : 0;
        $label = $targetSuspend === 1 ? 'suspended' : 'unsuspended';

        if ($vehicleId <= 0) {
            $this->redirect('/operator/vehicles', 'error', 'Invalid vehicle selected.');
        }

        try {
            Vehicle::setSuspendedState($vehicleId, $targetSuspend);
            Security::auditLog('vehicle_suspension_changed', [
                'operator' => $operator['username'] ?? 'operator',
                'vehicle_id' => $vehicleId,
                'is_suspended' => $targetSuspend,
            ]);
            $this->redirect('/operator/vehicles', 'success', "Vehicle #{$vehicleId} has been {$label}.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/operator/vehicles', 'error', 'Suspension update failed: ' . $exception->getMessage());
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

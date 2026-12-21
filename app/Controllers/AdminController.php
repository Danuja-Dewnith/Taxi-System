<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\AdminUserAccount;
use App\Models\BillDetail;
use App\Models\MonthIncome;
use App\Models\MonthlyIncomeLimit;
use App\Models\ShiftOperator;
use App\Models\ShiftSale;
use App\Models\ShiftType;
use App\Models\UserActivityLog;
use App\Services\ShiftSaleService;
use Core\Controller;
use Core\Security;
use DomainException;
use PDOException;
use RuntimeException;

class AdminController extends Controller
{
    /** Access levels allowed to manage counter operator accounts (`ADMIN` can manage all staff levels). */
    private const OPERATOR_MANAGERS = ['ADMIN', 'ASA_SUP'];

    /** Access levels allowed to change the monthly income benchmark. */
    private const BENCHMARK_EDITORS = ['ADMIN'];

    /** Counter operator level manageable by Supervisors. */
    private const MANAGED_LEVELS = ['ASA_USER'];

    /** All staff account levels manageable by System Admin (`ADMIN`). */
    private const ALL_STAFF_LEVELS = ['ASA_USER', 'ASA_SUP', 'DUTY_MANAGER', 'SYNC', 'ADMIN'];

    // ------------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------------

    public function dashboard(): void
    {
        $admin = $this->requireRole('admin');
        if (strtoupper(trim((string) ($admin['access_level'] ?? ''))) === 'DUTY_MANAGER') {
            $this->redirect('/duty/approvals');
        }
        $shell = $this->shell($admin);

        $operatorsActive = 0;
        $operatorsInactive = 0;
        $monthlyCap = null;
        $cappedVehicleCount = 0;
        $today = ['count' => 0, 'total' => 0.0];
        $waiting = [];
        $inApprovalCount = 0;
        $activity = [];

        try {
            foreach (AdminUserAccount::listByLevels(self::MANAGED_LEVELS) as $row) {
                ((int) ($row['is_active'] ?? 0) === 1) ? $operatorsActive++ : $operatorsInactive++;
            }
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
            if ($monthlyCap !== null) {
                $cappedVehicleCount = MonthIncome::countActiveAtCap($monthlyCap);
            }
            $today = BillDetail::daySummary();

            $svc = new ShiftSaleService();
            $step = ShiftSaleService::APPROVAL_STEPS[$shell['accessLevel']] ?? null;
            if ($step !== null) {
                $waiting = $svc->enrichShifts(ShiftSale::listByStatus($step['from'], 5));
            } else {
                $merged = [];
                foreach (['closed', 'sup_approved', 'manager_approved'] as $st) {
                    $inApprovalCount += ShiftSale::countByStatus($st);
                    $merged = array_merge($merged, ShiftSale::listByStatus($st, 5));
                }
                usort($merged, static fn(array $a, array $b): int => (int) $b['shift_sale_id'] <=> (int) $a['shift_sale_id']);
                $waiting = $svc->enrichShifts(array_slice($merged, 0, 5));
            }
            $activity = UserActivityLog::recent(6, ['settings', 'shift_sales', 'operators']);
        } catch (PDOException|RuntimeException $exception) {
            // Dashboard still renders when optional operational tables are unavailable.
        }

        $this->render('admin/dashboard', array_merge($shell, [
            'pageTitle' => 'Admin Dashboard',
            'operatorsActive' => $operatorsActive,
            'operatorsInactive' => $operatorsInactive,
            'monthlyCap' => $monthlyCap,
            'cappedVehicleCount' => $cappedVehicleCount,
            'today' => $today,
            'waiting' => $waiting,
            'inApprovalCount' => $inApprovalCount,
            'activity' => $activity,
        ]), null);
    }

    // ------------------------------------------------------------------
    // Monthly income benchmark ("Monthly Fee" page)
    // ------------------------------------------------------------------

    public function monthlyFee(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $shell = $this->shell($admin);

        $monthlyCap = null;
        $cappedVehicleCount = 0;
        $history = [];
        $dbError = null;

        try {
            $monthlyCap = MonthlyIncomeLimit::currentLimit();
            if ($monthlyCap !== null) {
                $cappedVehicleCount = MonthIncome::countActiveAtCap($monthlyCap);
            }
            $history = UserActivityLog::recent(20, ['settings'], 'monthlyincome');
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Monthly income benchmark could not be loaded: ' . $exception->getMessage();
        }

        $this->render('admin/monthly_fee', array_merge($shell, [
            'pageTitle' => 'Monthly Income Benchmark',
            'monthlyCap' => $monthlyCap,
            'cappedVehicleCount' => $cappedVehicleCount,
            'history' => $history,
            'canEdit' => in_array($shell['accessLevel'], self::BENCHMARK_EDITORS, true),
            'dbError' => $dbError,
        ]), null);
    }

    /**
     * Update the global per-vehicle monthly income benchmark in `monthlyincome`.
     * Restricted to `ADMIN` and `DUTY_MANAGER`.
     */
    public function updateMonthlyIncomeLimit(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $accessLevel = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        $back = '/admin/monthly-fee';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }

        if (!in_array($accessLevel, self::BENCHMARK_EDITORS, true)) {
            $this->redirect($back, 'error', 'Only System Admin can update the monthly income benchmark.');
        }

        $raw = str_replace([',', ' '], '', trim((string) ($_POST['monthly_limit'] ?? '')));
        if ($raw === '' || !is_numeric($raw)) {
            $this->redirect($back, 'error', 'Enter a valid numeric monthly income benchmark (LKR).');
        }
        $amount = round((float) $raw, 2);
        if ($amount < 0.0 || $amount > 999999999.99) {
            $this->redirect($back, 'error', 'Monthly income benchmark must be between LKR 0.00 and LKR 999,999,999.99.');
        }

        try {
            $before = MonthlyIncomeLimit::currentLimit();
            MonthlyIncomeLimit::setLimit($amount);

            Security::auditLog('monthly_income_limit_updated', [
                'actor' => $admin['username'] ?? 'admin',
                'access_level' => $accessLevel,
                'old_value' => $before,
                'new_value' => $amount,
            ]);
            $this->logAdminActivity(
                $admin,
                'UPDATE',
                'settings',
                'monthlyincome',
                1,
                $amount > 0
                    ? sprintf('Updated monthly income benchmark to LKR %s', number_format($amount, 2))
                    : 'Disabled monthly income benchmark cap (set to LKR 0.00)',
                ['value' => $before],
                ['value' => $amount]
            );

            $msg = $amount > 0
                ? 'Monthly income benchmark updated to LKR ' . number_format($amount, 2) . '.'
                : 'Monthly income benchmark cap disabled (set to LKR 0.00).';
            $this->redirect($back, 'success', $msg);
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Could not update monthly income benchmark: ' . $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Operators
    // ------------------------------------------------------------------

    public function operators(): void
    {
        $this->renderOperators($this->requireNonDutyAdmin());
    }

    public function createOperator(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $level = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        if (!in_array($level, self::OPERATOR_MANAGERS, true)) {
            $this->redirect('/admin/operators', 'error', 'You are not allowed to manage operator accounts.');
        }
        $this->renderOperators($admin, true);
    }

    public function storeOperator(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $level = strtoupper(trim((string) ($admin['access_level'] ?? '')));

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect('/admin/operators', 'error', 'Session expired. Please try again.');
        }
        $allowedLevels = $this->manageableLevels($level);
        if ($allowedLevels === []) {
            $this->redirect('/admin/operators', 'error', 'You are not allowed to manage user accounts.');
        }

        $form = [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'service_no' => trim((string) ($_POST['service_no'] ?? '')),
            'level' => strtoupper(trim((string) ($_POST['level'] ?? 'ASA_USER'))),
        ];

        $error = '';
        if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 150) {
            $error = 'Enter the full name (up to 150 characters).';
        } elseif (preg_match('/^[A-Za-z0-9._-]{4,50}$/', $form['service_no']) !== 1) {
            $error = 'Service number must be 4 to 50 letters, digits, or . _ -';
        } elseif (!in_array($form['level'], $allowedLevels, true)) {
            $error = 'Choose a valid user role level.';
        }

        if ($error === '') {
            try {
                if (AdminUserAccount::serviceNoExists($form['service_no'])) {
                    $error = 'Service number ' . $form['service_no'] . ' is already assigned to another account.';
                } elseif (AdminUserAccount::usernameExists($form['service_no'])) {
                    $error = 'Username ' . $form['service_no'] . ' is already taken.';
                } else {
                    $serviceNo = $form['service_no'];
                    $newId = AdminUserAccount::create([
                        'service_no' => $serviceNo,
                        'name' => $form['full_name'],
                        'username' => $serviceNo,
                        'password' => Security::hashPassword($serviceNo),
                        'access_level' => $form['level'],
                        'is_active' => 1,
                        'must_change_credentials' => 1,
                    ]);

                    Security::auditLog('staff_user_created', [
                        'actor' => $admin['username'] ?? 'admin',
                        'service_no' => $serviceNo,
                        'username' => $serviceNo,
                        'access_level' => $form['level'],
                    ]);
                    $this->logAdminActivity(
                        $admin,
                        'CREATE',
                        'operators',
                        'admin_user_account',
                        $newId,
                        sprintf('User %s (Service No: %s) added as %s', $form['full_name'], $serviceNo, $form['level']),
                        null,
                        ['service_no' => $serviceNo, 'username' => $serviceNo, 'access_level' => $form['level']]
                    );

                    $_SESSION['_operator_created'] = [
                        'name' => $form['full_name'],
                        'service_no' => $serviceNo,
                        'level' => $form['level'],
                    ];
                    $this->redirect('/admin/operators');
                }
            } catch (PDOException|RuntimeException $exception) {
                $error = 'Could not create the user: ' . $exception->getMessage();
            }
        }

        $this->renderOperators($admin, true, $form, $error);
    }

    /** Activate or deactivate a manageable staff account. */
    public function operatorAction(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $level = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        $allowedLevels = $this->manageableLevels($level);
        $back = '/admin/operators';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }
        if ($allowedLevels === []) {
            $this->redirect($back, 'error', 'You are not allowed to manage user accounts.');
        }

        $userId = isset($_POST['user_id']) && ctype_digit((string) $_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $action = (string) ($_POST['action'] ?? '');
        if ($userId <= 0 || !in_array($action, ['activate', 'deactivate'], true)) {
            $this->redirect($back, 'error', 'Invalid account action.');
        }
        if ($userId === (int) ($admin['user_id'] ?? 0) && $action === 'deactivate') {
            $this->redirect($back, 'error', 'You cannot deactivate your own currently signed-in account.');
        }

        try {
            $target = AdminUserAccount::findById($userId);
            $targetLevel = strtoupper(trim((string) ($target['access_level'] ?? '')));
            if ($target === null || !in_array($targetLevel, $allowedLevels, true)) {
                $this->redirect($back, 'error', 'You do not have permission to manage that account.');
            }
            $uname = (string) $target['username'];

            if ($action === 'deactivate') {
                AdminUserAccount::setActive($userId, 0);
                $desc = "User {$uname} ({$targetLevel}) deactivated";
            } else {
                AdminUserAccount::setActive($userId, 1);
                $desc = "User {$uname} ({$targetLevel}) activated";
            }

            Security::auditLog('staff_' . $action, [
                'actor' => $admin['username'] ?? 'admin',
                'target' => $uname,
                'target_level' => $targetLevel,
            ]);
            $this->logAdminActivity($admin, 'UPDATE', 'operators', 'admin_user_account', $userId, $desc);

            $this->redirect($back, 'success', $desc . '.');
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Account action failed: ' . $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Password resets (dedicated page)
    // ------------------------------------------------------------------

    public function passwordResets(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $shell = $this->shell($admin);
        $allowedLevels = $this->manageableLevels($shell['accessLevel']);
        if ($allowedLevels === []) {
            $this->redirect('/admin/dashboard', 'error', 'You do not have permission to reset user passwords.');
        }

        $operators = [];
        $recentResets = [];
        $dbError = null;

        try {
            $operators = AdminUserAccount::listByLevels($allowedLevels);
            $recentResets = UserActivityLog::recent(10, ['operators'], 'admin_user_account', 'RESET_PASSWORD');
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'User accounts could not be loaded: ' . $exception->getMessage();
        }

        $this->render('admin/password_resets', array_merge($shell, [
            'pageTitle' => 'Reset Passwords',
            'operators' => $operators,
            'recentResets' => $recentResets,
            'isFullUserAdmin' => $shell['accessLevel'] === 'ADMIN',
            'currentUserId' => (int) ($admin['user_id'] ?? 0),
            'dbError' => $dbError,
        ]), null);
    }

    /** Reset a staff user's password back to their Service Number and require change on next login. */
    public function resetOperatorPassword(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $level = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        $allowedLevels = $this->manageableLevels($level);
        $back = '/admin/password-resets';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }
        if ($allowedLevels === []) {
            $this->redirect('/admin/dashboard', 'error', 'You do not have permission to reset user passwords.');
        }

        $userId = isset($_POST['user_id']) && ctype_digit((string) $_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        if ($userId <= 0) {
            $this->redirect($back, 'error', 'Invalid user selected.');
        }
        if ($userId === (int) ($admin['user_id'] ?? 0)) {
            $this->redirect($back, 'error', 'You cannot reset your own currently signed-in account from this page.');
        }

        try {
            $target = AdminUserAccount::findById($userId);
            $targetLevel = strtoupper(trim((string) ($target['access_level'] ?? '')));
            if ($target === null || !in_array($targetLevel, $allowedLevels, true)) {
                $this->redirect($back, 'error', 'You do not have permission to reset that account\'s password.');
            }

            $serviceNo = trim((string) ($target['service_no'] ?? ''));
            if ($serviceNo === '') {
                $this->redirect($back, 'error', 'Assign a Service Number to ' . (string) $target['username'] . ' before resetting their password.');
            }

            AdminUserAccount::resetPasswordToServiceNo($userId, Security::hashPassword($serviceNo));

            $uname = (string) $target['username'];
            $desc = sprintf('Password reset to Service No (%s) for %s (%s)', $serviceNo, $uname, $targetLevel);

            Security::auditLog('staff_password_reset_to_service_no', [
                'actor' => $admin['username'] ?? 'admin',
                'target_user_id' => $userId,
                'target_username' => $uname,
                'target_level' => $targetLevel,
                'service_no' => $serviceNo,
            ]);
            $this->logAdminActivity(
                $admin,
                'RESET_PASSWORD',
                'operators',
                'admin_user_account',
                $userId,
                $desc,
                null,
                ['username' => $uname, 'access_level' => $targetLevel, 'service_no' => $serviceNo, 'must_change_credentials' => 1]
            );

            $this->redirect(
                $back,
                'success',
                "Password for {$uname} was reset to their Service Number ({$serviceNo}). They must set a new password on next sign-in."
            );
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Password reset failed: ' . $exception->getMessage());
        }
    }

    /** Assign a Service Number to an existing staff account that does not have one yet. */
    public function setOperatorServiceNo(): void
    {
        $admin = $this->requireNonDutyAdmin();
        $level = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        $allowedLevels = $this->manageableLevels($level);
        $back = '/admin/password-resets';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }
        if ($allowedLevels === []) {
            $this->redirect('/admin/dashboard', 'error', 'You do not have permission to update user accounts.');
        }

        $userId = isset($_POST['user_id']) && ctype_digit((string) $_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $serviceNo = trim((string) ($_POST['service_no'] ?? ''));

        if ($userId <= 0) {
            $this->redirect($back, 'error', 'Invalid user selected.');
        }
        if (preg_match('/^[A-Za-z0-9._-]{4,50}$/', $serviceNo) !== 1) {
            $this->redirect($back, 'error', 'Service number must be 4 to 50 letters, digits, or . _ -');
        }

        try {
            $target = AdminUserAccount::findById($userId);
            $targetLevel = strtoupper(trim((string) ($target['access_level'] ?? '')));
            if ($target === null || !in_array($targetLevel, $allowedLevels, true)) {
                $this->redirect($back, 'error', 'You do not have permission to update that account.');
            }
            if (AdminUserAccount::serviceNoExists($serviceNo, $userId)) {
                $this->redirect($back, 'error', "Service number {$serviceNo} is already assigned to another account.");
            }
            if (AdminUserAccount::usernameExists($serviceNo, $userId)) {
                $this->redirect($back, 'error', "Service number {$serviceNo} conflicts with another user's username.");
            }

            $oldServiceNo = (string) ($target['service_no'] ?? '');
            AdminUserAccount::updateServiceNo($userId, $serviceNo);

            $uname = (string) $target['username'];
            Security::auditLog('staff_service_no_updated', [
                'actor' => $admin['username'] ?? 'admin',
                'target_user_id' => $userId,
                'target_username' => $uname,
                'target_level' => $targetLevel,
                'service_no' => $serviceNo,
            ]);
            $this->logAdminActivity(
                $admin,
                'UPDATE',
                'operators',
                'admin_user_account',
                $userId,
                sprintf('Assigned Service No %s to %s (%s)', $serviceNo, $uname, $targetLevel),
                ['service_no' => $oldServiceNo !== '' ? $oldServiceNo : null],
                ['service_no' => $serviceNo]
            );

            $this->redirect($back, 'success', "Service Number {$serviceNo} saved for {$uname}. You can now reset their password.");
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Could not save Service Number: ' . $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Shift sale approvals
    // ------------------------------------------------------------------

    /** Legacy URL kept for bookmarks. */
    public function sales(): void
    {
        $this->requireRole('admin');
        $this->redirect('/admin/sale-approvals');
    }

    public function saleApprovals(): void
    {
        $admin = $this->requireRole('admin');
        if (strtoupper(trim((string) ($admin['access_level'] ?? ''))) === 'DUTY_MANAGER') {
            $this->redirect('/duty/approvals');
        }
        $shell = $this->shell($admin);
        $level = $shell['accessLevel'];
        $stepConfig = ShiftSaleService::APPROVAL_STEPS[$level] ?? null;

        $tabs = $this->approvalTabs($stepConfig);
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) && isset($tabs[$_GET['tab']])
            ? $_GET['tab']
            : (string) array_key_first($tabs);

        $svc = new ShiftSaleService();
        $rows = [];
        $tabCounts = [];
        $shiftTypes = [];
        $suggestedFirstType = null;
        $hasAnyShift = true;
        $dbError = null;

        try {
            foreach ($tabs as $key => [$label, $statuses]) {
                $n = 0;
                foreach ($statuses as $st) {
                    $n += ShiftSale::countByStatus($st);
                }
                $tabCounts[$key] = $n;
            }

            $merged = [];
            foreach ($tabs[$tab][1] as $st) {
                $merged = array_merge($merged, ShiftSale::listByStatus($st, 100));
            }
            usort($merged, static fn(array $a, array $b): int => (int) $b['shift_sale_id'] <=> (int) $a['shift_sale_id']);
            $rows = $svc->enrichShifts(array_slice($merged, 0, 100));

            $hasAnyShift = $svc->hasAnyShift();
            if (!$hasAnyShift) {
                $shiftTypes = ShiftType::activeTypes();
                $suggestedFirstType = $svc->suggestShiftTypeForTime(date('H:i:s'));
            }
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Shift sales could not be loaded (verify migration 009_shift_sales.sql has been applied): ' . $exception->getMessage();
        }

        $this->render('admin/sale_approvals', array_merge($shell, [
            'pageTitle' => 'Sale Approvals',
            'stepConfig' => $stepConfig,
            'tabs' => $tabs,
            'tab' => $tab,
            'tabCounts' => $tabCounts,
            'rows' => $rows,
            'canStartFirst' => !$hasAnyShift && in_array($level, ['ASA_SUP', 'DUTY_MANAGER', 'ADMIN'], true),
            'shiftTypes' => $shiftTypes,
            'suggestedFirstType' => $suggestedFirstType,
            'dbError' => $dbError,
        ]), null);
    }

    public function saleDetail(string $id): void
    {
        $admin = $this->requireRole('admin');
        $shell = $this->shell($admin);
        $shiftId = ctype_digit($id) ? (int) $id : 0;

        $shift = null;
        $operators = [];
        try {
            $row = ShiftSale::findById($shiftId);
            if ($row !== null) {
                $enriched = (new ShiftSaleService())->enrichShifts([$row]);
                $shift = $enriched[0] ?? $row;
                $operators = ShiftOperator::forShift($shiftId);
            }
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect('/admin/sale-approvals', 'error', 'Shift sale could not be loaded: ' . $exception->getMessage());
        }

        if ($shift === null) {
            $this->redirect('/admin/sale-approvals', 'error', 'Shift sale not found.');
        }

        $stepConfig = ShiftSaleService::APPROVAL_STEPS[$shell['accessLevel']] ?? null;
        $userId = (int) ($admin['user_id'] ?? 0);
        $isOwn = $userId > 0 && in_array($userId, [
            (int) ($shift['closed_by'] ?? 0),
            (int) ($shift['entered_by'] ?? 0),
            (int) ($shift['sup_approved_by'] ?? 0),
            (int) ($shift['mgr_approved_by'] ?? 0),
        ], true);
        $canApprove = $stepConfig !== null
            && (string) ($shift['status'] ?? '') === $stepConfig['from']
            && !$isOwn;

        $this->render('admin/sale_detail', array_merge($shell, [
            'pageTitle' => 'Sale Detail',
            'shift' => $shift,
            'operators' => $operators,
            'stepConfig' => $stepConfig,
            'isOwn' => $isOwn,
            'canApprove' => $canApprove,
        ]), null);
    }

    /**
     * One-time bootstrap from Admin portal (`ASA_SUP`, `DUTY_MANAGER`, `ADMIN`) when zero shifts exist.
     */
    public function startFirstShift(): void
    {
        $admin = $this->requireRole('admin');
        $accessLevel = strtoupper(trim((string) ($admin['access_level'] ?? '')));
        $back = '/admin/sale-approvals';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }

        if (!in_array($accessLevel, ['ASA_SUP', 'DUTY_MANAGER', 'ADMIN'], true)) {
            $this->redirect($back, 'error', 'Only ASA Supervisor, Duty Manager, or Admin can start the first shift from this page.');
        }

        $typeId = isset($_POST['shift_type_id']) && is_numeric($_POST['shift_type_id'])
            ? (int) $_POST['shift_type_id']
            : null;

        try {
            $opened = (new ShiftSaleService())->startFirst($admin, $typeId);
            $label = trim(((string) ($opened['type_code'] ?? '')) . ' · ' . ((string) ($opened['type_name'] ?? 'Shift')), ' ·');
            $shiftId = (int) ($opened['shift_sale_id'] ?? 0);

            Security::auditLog('shift_started_first', [
                'actor' => $admin['username'] ?? 'admin',
                'access_level' => $accessLevel,
                'shift_sale_id' => $shiftId,
                'shift_type' => $label,
            ]);
            $this->logAdminActivity(
                $admin,
                'CREATE',
                'shift_sales',
                'shift_sale',
                $shiftId,
                "Started first shift #{$shiftId} ({$label})",
                null,
                ['shift_sale_id' => $shiftId, 'shift_type' => $label, 'started_at' => $opened['started_at'] ?? null]
            );

            $this->redirect($back, 'success', "First shift #{$shiftId} ({$label}) is now open. Operators can begin issuing PAX bills.");
        } catch (DomainException $exception) {
            $this->redirect($back, 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Could not start first shift: ' . $exception->getMessage());
        }
    }

    /**
     * Advance a shift sale to the next approval stage for the signed-in approver's access level.
     */
    public function approveSale(string $id): void
    {
        $admin = $this->requireRole('admin');
        $shiftId = ctype_digit($id) ? (int) $id : 0;
        $back = '/admin/sale-approvals';

        if (!$this->verifyCsrf($this->postToken())) {
            $this->redirect($back, 'error', 'Session expired. Please try again.');
        }

        if ($shiftId <= 0) {
            $this->redirect($back, 'error', 'Invalid shift sale selected.');
        }

        $remark = trim((string) ($_POST['remark'] ?? ''));

        try {
            $res = (new ShiftSaleService())->approve($shiftId, $admin, $remark);
            $shift = $res['shift'];
            $label = trim(((string) ($shift['type_code'] ?? '')) . ' ' . ((string) ($shift['type_name'] ?? '')), ' ');

            Security::auditLog('shift_sale_approved', [
                'actor' => $admin['username'] ?? 'admin',
                'access_level' => $admin['access_level'] ?? '',
                'shift_sale_id' => $shiftId,
                'from' => $res['from'],
                'to' => $res['to'],
            ]);
            $this->logAdminActivity(
                $admin,
                'APPROVE',
                'shift_sales',
                'shift_sale',
                $shiftId,
                sprintf('%s on shift #%d (%s): %s → %s', $res['label'], $shiftId, $label, $res['from'], $res['to']),
                ['status' => $res['from']],
                ['status' => $res['to'], 'remark' => $remark !== '' ? $remark : null]
            );

            $this->redirect(
                $back,
                'success',
                "Shift #{$shiftId} ({$label}) updated to " . (ShiftSaleService::STATUS_LABELS[$res['to']] ?? $res['to']) . '.'
            );
        } catch (DomainException $exception) {
            $this->redirect('/admin/sale-approvals/' . $shiftId, 'error', $exception->getMessage());
        } catch (PDOException|RuntimeException $exception) {
            $this->redirect($back, 'error', 'Approval failed: ' . $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Enforce admin portal authentication and redirect Duty Managers to their dedicated `/duty/approvals` workspace.
     *
     * @return array<string, mixed>
     */
    private function requireNonDutyAdmin(): array
    {
        $admin = $this->requireRole('admin');
        if (strtoupper(trim((string) ($admin['access_level'] ?? ''))) === 'DUTY_MANAGER') {
            $this->redirect('/duty/approvals');
        }
        return $admin;
    }

    /**
     * Variables shared by every admin page (sidebar badge, signed-in user, role).
     *
     * @param array<string, mixed> $admin
     * @return array{admin: array<string, mixed>, accessLevel: string, pendingApprovals: int}
     */
    private function shell(array $admin): array
    {
        $level = strtoupper(trim((string) ($admin['access_level'] ?? 'ADMIN')));
        $pending = 0;
        try {
            $pending = (new ShiftSaleService())->pendingCountForAccessLevel($level);
        } catch (PDOException|RuntimeException $exception) {
            // Badge is optional.
        }

        return ['admin' => $admin, 'accessLevel' => $level, 'pendingApprovals' => $pending];
    }

    /**
     * @param array<string, mixed>|null $stepConfig
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    private function approvalTabs(?array $stepConfig): array
    {
        if ($stepConfig === null) {
            return [
                'waiting' => ['In approval', ['closed', 'sup_approved', 'manager_approved']],
                'open' => ['Open', ['open']],
                'done' => ['Synced', ['synced']],
            ];
        }

        $order = ShiftSale::STATUSES;
        $tabs = ['waiting' => ['Waiting for me', [$stepConfig['from']]]];
        if ($stepConfig['to'] !== 'synced') {
            $tabs['next'] = ['With next approver', [$stepConfig['to']]];
            $doneFrom = (int) array_search($stepConfig['to'], $order, true) + 1;
        } else {
            $doneFrom = (int) array_search('synced', $order, true);
        }
        $tabs['done'] = ['Completed', array_slice($order, $doneFrom)];

        return $tabs;
    }

    /**
     * Staff levels the signed-in admin is allowed to create/manage.
     *
     * @return array<int, string>
     */
    private function manageableLevels(string $accessLevel): array
    {
        if ($accessLevel === 'ADMIN') {
            return self::ALL_STAFF_LEVELS;
        }
        if (in_array($accessLevel, self::OPERATOR_MANAGERS, true)) {
            return self::MANAGED_LEVELS;
        }
        return [];
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, string>|null $form
     */
    private function renderOperators(array $admin, bool $showModal = false, ?array $form = null, string $formError = ''): void
    {
        $shell = $this->shell($admin);
        $isFullUserAdmin = $shell['accessLevel'] === 'ADMIN';
        $allowedLevels = $this->manageableLevels($shell['accessLevel']);
        $visibleLevels = $isFullUserAdmin ? self::ALL_STAFF_LEVELS : self::MANAGED_LEVELS;

        $created = null;
        if (isset($_SESSION['_operator_created']) && is_array($_SESSION['_operator_created'])) {
            $created = $_SESSION['_operator_created'];
            unset($_SESSION['_operator_created']);
        }

        $operators = [];
        $dbError = null;
        try {
            $operators = AdminUserAccount::listByLevels($visibleLevels);
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'User accounts could not be loaded: ' . $exception->getMessage();
        }

        $this->render('admin/operators', array_merge($shell, [
            'pageTitle' => $isFullUserAdmin ? 'Users' : 'Operators',
            'operators' => $operators,
            'created' => $created,
            'showModal' => $showModal,
            'form' => $form ?? ['full_name' => '', 'service_no' => '', 'level' => 'ASA_USER'],
            'formError' => $formError,
            'canManage' => $allowedLevels !== [],
            'allowedLevels' => $allowedLevels,
            'isFullUserAdmin' => $isFullUserAdmin,
            'currentUserId' => (int) ($admin['user_id'] ?? 0),
            'dbError' => $dbError,
        ]), null);
    }

    private function postToken(): ?string
    {
        return isset($_POST['_token']) && is_string($_POST['_token']) ? $_POST['_token'] : null;
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    private function logAdminActivity(
        array $admin,
        string $actionType,
        string $module,
        string $targetTable,
        int|string $recordId,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        UserActivityLog::record([
            'actor_type' => strtoupper((string) ($admin['access_level'] ?? 'ADMIN')),
            'actor_user_id' => isset($admin['user_id']) ? (int) $admin['user_id'] : null,
            'actor_username' => (string) ($admin['username'] ?? 'admin'),
            'actor_name' => (string) ($admin['name'] ?? 'Administrator'),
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
}

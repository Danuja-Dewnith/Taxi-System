<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\CycleSimulatorService;
use Core\Controller;
use Core\Security;
use DomainException;
use PDOException;
use RuntimeException;

/**
 * Live DB Turn Cycle Simulator (`/simulator`).
 *
 * Protected behind existing Admin / Operator login and CSRF verification.
 * Executes real `CycleService` cycle-only operations against `taxi_f`
 * (`vehicle_run_cycle`, `turn.is_active`, `month_income`, `activation_log`,
 * `monthlyincome`) without inserting `billdetail` / shift records.
 */
class SimulatorController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAnyRole(['admin', 'operator']);
        $role = (string) ($user['role'] ?? 'admin');
        $accessLevel = strtoupper(trim((string) ($user['access_level'] ?? '')));

        $backUrl = '/admin/dashboard';
        if ($role === 'operator') {
            $backUrl = '/operator/dashboard';
        } elseif ($accessLevel === 'DUTY_MANAGER') {
            $backUrl = '/duty/approvals';
        }

        $dbConfig = require dirname(__DIR__, 2) . '/config/database.php';
        $dbName = (string) ($dbConfig['database'] ?? 'taxi_f');

        $initialState = null;
        $initialPreview = null;
        $dbError = null;

        try {
            $svc = new CycleSimulatorService();
            $initialState = $svc->snapshot($this->sessionDispatches());
            $initialPreview = $svc->previewDispatch('F0', 'AC', false, 4800.0);
        } catch (PDOException|RuntimeException $exception) {
            $dbError = 'Database connection error: ' . $exception->getMessage();
        }

        $this->render('simulator/index', [
            'pageTitle'      => 'Turn Cycle DB Simulator',
            'user'           => $user,
            'backUrl'        => $backUrl,
            'dbName'         => $dbName,
            'initialState'   => $initialState,
            'initialPreview' => $initialPreview,
            'dbError'        => $dbError,
        ], null);
    }

    /**
     * GET /simulator/api/state
     */
    public function state(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }

        try {
            $svc = new CycleSimulatorService();
            $opts = $this->extractPreviewOpts($_GET);
            $this->json([
                'ok'      => true,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Could not load database state: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * GET /simulator/api/preview
     */
    public function preview(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }

        try {
            $svc = new CycleSimulatorService();
            $opts = $this->extractPreviewOpts($_GET);
            $this->json([
                'ok'      => true,
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Preview failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/dispatch
     */
    public function dispatch(): void
    {
        $user = $this->requireStaffJsonAuth();
        if ($user === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->dispatchCycleOnly(
                $opts['capacity'],
                $opts['actype'],
                $opts['special_request'],
                $opts['fare']
            );

            $vehId = (int) ($result['vehicle']['vehicle_id'] ?? 0);
            if ($vehId > 0) {
                $this->recordSessionDispatch($vehId, [
                    'run_cycle_id' => (int) ($result['runCycleId'] ?? 0),
                    'fare'         => (float) ($result['fare'] ?? 0.0),
                    'month'        => (string) ($result['month'] ?? date('Y-m-01')),
                    'special'      => !empty($result['special']),
                ]);
            }

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 409);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Dispatch failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/check-in
     */
    public function checkIn(): void
    {
        $user = $this->requireStaffJsonAuth();
        if ($user === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $opts = $this->extractPreviewOpts($body);
        $actor = (string) ($user['username'] ?? 'simulator');

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->checkInByVehicleId($vehicleId, $actor);
            $this->clearSessionDispatch($vehicleId);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Check-in failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/check-in-all
     */
    public function checkInAll(): void
    {
        $user = $this->requireStaffJsonAuth();
        if ($user === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $opts = $this->extractPreviewOpts($body);
        $actor = (string) ($user['username'] ?? 'simulator');

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->checkInAll($actor);

            // Clear session rollback tracking only for turns that actually returned to queue
            foreach ($result['activated'] ?? [] as $item) {
                $vid = (int) ($item['vehicle_id'] ?? 0);
                if ($vid > 0) {
                    $this->clearSessionDispatch($vid);
                }
            }

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Bulk check-in failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/cancel
     */
    public function cancel(): void
    {
        $user = $this->requireStaffJsonAuth();
        if ($user === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $opts = $this->extractPreviewOpts($body);
        $actor = (string) ($user['username'] ?? 'simulator');

        $tracked = $this->sessionDispatches()[$vehicleId] ?? null;
        $refundFare = is_array($tracked) ? (float) ($tracked['fare'] ?? 0.0) : 0.0;
        $refundMonth = is_array($tracked) && !empty($tracked['month']) ? (string) $tracked['month'] : null;
        $expectedRunCycleId = is_array($tracked) && !empty($tracked['run_cycle_id'])
            ? (int) $tracked['run_cycle_id']
            : null;

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->rollbackTrip($vehicleId, $actor, $refundFare, $refundMonth, $expectedRunCycleId);
            $this->clearSessionDispatch($vehicleId);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Rollback failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/register
     */
    public function register(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->registerAndSeedVehicle($body);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Registration failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/vehicle-status
     */
    public function vehicleStatus(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $status = (string) ($body['status'] ?? '');
        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->setVehicleStatus($vehicleId, $status);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Status update failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/driver-status
     */
    public function driverStatus(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $status = (string) ($body['status'] ?? 'active');
        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->setDriverStatus($vehicleId, $status);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Driver update failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/permit
     */
    public function permit(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $expired = filter_var($body['expired'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->setPermitState($vehicleId, $expired);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Permit update failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/reset-income
     */
    public function resetIncome(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $vehicleId = (int) ($body['vehicle_id'] ?? 0);
        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->resetVehicleIncome($vehicleId);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Income reset failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/benchmark
     */
    public function benchmark(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $rawAmount = $body['amount'] ?? 0;
        $amount = is_numeric($rawAmount) ? max(0.0, round((float) $rawAmount, 2)) : 0.0;
        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->setBenchmark($amount);

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Benchmark update failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * POST /simulator/api/cleanup
     */
    public function cleanup(): void
    {
        if ($this->requireStaffJsonAuth() === null) {
            return;
        }
        $body = $this->readJsonBody();
        if (!$this->verifyJsonCsrf($body)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please refresh the page.'], 419);
            return;
        }

        $opts = $this->extractPreviewOpts($body);

        try {
            $svc = new CycleSimulatorService();
            $result = $svc->cleanupSimulatedVehicles();

            $this->json([
                'ok'      => true,
                'result'  => $result,
                'state'   => $svc->snapshot($this->sessionDispatches()),
                'preview' => $svc->previewDispatch(
                    $opts['capacity'],
                    $opts['actype'],
                    $opts['special_request'],
                    $opts['fare']
                ),
            ]);
        } catch (DomainException $exception) {
            $this->json(['ok' => false, 'error' => $exception->getMessage()], 409);
        } catch (PDOException|RuntimeException $exception) {
            $this->json(['ok' => false, 'error' => 'Cleanup failed: ' . $exception->getMessage()], 500);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requireStaffJsonAuth(): ?array
    {
        Security::sendNoCacheHeaders();
        $user = Security::currentAuthUser();
        $role = (string) ($user['role'] ?? '');
        if ($user === null || !in_array($role, ['admin', 'operator'], true)) {
            $this->json(['ok' => false, 'error' => 'Session expired. Please sign in as Admin or Operator.'], 401);
            return null;
        }
        if (!empty($user['must_change_credentials'])) {
            $this->json(['ok' => false, 'error' => 'Please complete first-login password setup first.'], 403);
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

    /**
     * @param array<string, mixed> $source
     * @return array{capacity: string, actype: string, special_request: bool, fare: float}
     */
    private function extractPreviewOpts(array $source): array
    {
        $opts = isset($source['preview_opts']) && is_array($source['preview_opts'])
            ? $source['preview_opts']
            : $source;

        $rawCap = strtoupper(trim((string) ($opts['capacity'] ?? 'F0')));
        $capacity = in_array($rawCap, ['F0', 'F1', 'F2', 'F3'], true) ? $rawCap : 'F0';

        $rawAc = strtoupper(trim((string) ($opts['actype'] ?? 'AC')));
        $actype = in_array($rawAc, ['AC', 'NON-AC'], true) ? $rawAc : 'AC';

        $special = filter_var($opts['special_request'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rawFare = $opts['fare'] ?? 0;
        $fare = is_numeric($rawFare) ? max(0.0, round((float) $rawFare, 2)) : 0.0;

        return [
            'capacity'        => $capacity,
            'actype'          => $actype,
            'special_request' => $special,
            'fare'            => $fare,
        ];
    }

    /**
     * @return array<int, array{run_cycle_id: int, fare: float, month: string, special: bool}>
     */
    private function sessionDispatches(): array
    {
        $map = $_SESSION['_sim_dispatches'] ?? [];
        return is_array($map) ? $map : [];
    }

    /**
     * @param array{run_cycle_id: int, fare: float, month: string, special: bool} $info
     */
    private function recordSessionDispatch(int $vehicleId, array $info): void
    {
        if (!isset($_SESSION['_sim_dispatches']) || !is_array($_SESSION['_sim_dispatches'])) {
            $_SESSION['_sim_dispatches'] = [];
        }
        $_SESSION['_sim_dispatches'][$vehicleId] = $info;
    }

    private function clearSessionDispatch(int $vehicleId): void
    {
        if (isset($_SESSION['_sim_dispatches']) && is_array($_SESSION['_sim_dispatches'])) {
            unset($_SESSION['_sim_dispatches'][$vehicleId]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DriverPayment;
use Core\Controller;
<<<<<<< Updated upstream
=======
use Core\Database;
use Core\RateLimiter;
use Core\Security;
use PDOException;
>>>>>>> Stashed changes
use RuntimeException;

/**
 * Public driver revenue licence payment flow (no login required; verifies driver by NIC).
 */
class PaymentController extends Controller
{
    private const LOOKUP_MAX_ATTEMPTS = 20;
    private const START_MAX_ATTEMPTS = 10;
    private const RATE_WINDOW_SECONDS = 900; // 15 minutes
    private const SESSION_REF_TTL = 7200;    // 2 hours

    private DriverPayment $paymentModel;
    private RateLimiter $rateLimiter;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        parent::__construct($appConfig, $basePath);
        $this->paymentModel = new DriverPayment();
        $this->rateLimiter = new RateLimiter();
    }

    public function index(): void
    {
        $this->renderForDevice('payment/index', 'payment/mobile/index', [
            'csrf' => $this->csrfToken(),
            'demoDrivers' => $this->paymentModel->sampleDriverList(),
        ], null);
    }

    public function verify(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        if (!$this->checkRateLimit('pay_lookup_ip', self::LOOKUP_MAX_ATTEMPTS)) {
            return;
        }

        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));

        if (!$this->paymentModel->isValidNic($nic)) {
            $this->json(['error' => 'Enter a valid NIC: 9 digits + V/X, or 12 digits.'], 422);
            return;
        }

        $driver = $this->paymentModel->findDriverByNic($nic);
        if ($driver === null) {
            $this->json(['error' => 'No driver found for NIC ' . $nic . '.'], 404);
            return;
        }

<<<<<<< Updated upstream
        $this->json(['driver' => $driver]);
    }

    public function months(): void
    {
        $nic = $this->paymentModel->normalizeNic((string) ($_GET['nic'] ?? ''));
        $year = isset($_GET['year']) && is_numeric($_GET['year'])
            ? (int) $_GET['year']
            : (int) date('Y');

        if (!$this->paymentModel->isValidNic($nic)) {
            $this->json(['error' => 'Invalid NIC number.'], 422);
            return;
        }

        $driver = $this->paymentModel->findDriverByNic($nic);
        if ($driver === null) {
            $this->json(['error' => 'Driver not found.'], 404);
            return;
        }

        $this->json($this->paymentModel->getMonthGrid($driver, $year));
=======
        $this->json(['driver' => $this->sanitizePublicPayer($payer)]);
>>>>>>> Stashed changes
    }

    public function summary(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

<<<<<<< Updated upstream
        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $months = isset($body['months']) && is_array($body['months']) ? $body['months'] : [];

        $driver = $this->paymentModel->findDriverByNic($nic);
        if ($driver === null) {
            $this->json(['error' => 'Driver not found. Please verify your NIC again.'], 404);
            return;
        }

        $quote = $this->paymentModel->buildQuote($driver, $months);
        if ($quote['months'] === []) {
            $this->json(['error' => 'Please select at least one payable month.'], 422);
            return;
        }

        $this->json($quote);
    }

    public function confirm(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
=======
        if (!$this->checkRateLimit('pay_lookup_ip', self::LOOKUP_MAX_ATTEMPTS)) {
>>>>>>> Stashed changes
            return;
        }

        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $months = isset($body['months']) && is_array($body['months']) ? $body['months'] : [];

        $driver = $this->paymentModel->findDriverByNic($nic);
        if ($driver === null) {
            $this->json(['error' => 'Driver not found. Please verify your NIC again.'], 404);
            return;
        }

<<<<<<< Updated upstream
        $quote = $this->paymentModel->buildQuote($driver, $months);
        if ($quote['months'] === []) {
            $this->json(['error' => 'Selected months are already paid or unavailable.'], 422);
            return;
        }

        try {
            $receipt = $this->paymentModel->recordPayment($quote);
            $this->json($receipt);
        } catch (RuntimeException $exception) {
            $this->json(['error' => $exception->getMessage()], 409);
=======
        $quote = $this->paymentModel->buildCycleQuote($payer, $vehicleId);
        if (isset($quote['driver']) && is_array($quote['driver'])) {
            $quote['driver'] = $this->sanitizePublicPayer($quote['driver']);
>>>>>>> Stashed changes
        }

        $this->json($quote);
    }

<<<<<<< Updated upstream
=======
    public function start(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh and try again.'], 419);
            return;
        }

        if (!$this->checkRateLimit('pay_start_ip', self::START_MAX_ATTEMPTS)) {
            return;
        }

        $payHere = new PaymentGateway($this->appConfig);
        if (!$payHere->isConfigured()) {
            $this->json(['error' => 'Online payment is not configured yet. Please contact system administration.'], 503);
            return;
        }

        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $vehicleId = isset($body['vehicle_id']) && is_numeric($body['vehicle_id']) ? (int) $body['vehicle_id'] : 0;

        $payer = $this->paymentModel->findDriverByNic($nic, $vehicleId);
        if ($payer === null) {
            $this->json(['error' => 'Account not found. Please verify your NIC again.'], 404);
            return;
        }

        $quote = $this->paymentModel->buildCycleQuote($payer, $vehicleId);
        $d = $quote['driver'];
        $reference = 'MG-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));

        $order = [
            'reference'    => $reference,
            'account_role' => (string) ($d['account_role'] ?? 'driver'),
            'owner_id'     => !empty($d['owner_id']) ? (int) $d['owner_id'] : null,
            'vehicle_id'   => !empty($d['vehicle_id']) ? (int) $d['vehicle_id'] : null,
            'payer_nic'    => (string) ($d['nic'] ?? $nic),
            'payer_name'   => (string) ($d['name'] ?? ''),
            'vehicle_no'   => (string) ($d['vehicle_no'] ?? ''),
            'valid_from'   => (string) $quote['valid_from'],
            'valid_until'  => (string) $quote['valid_until'],
            'amount'       => (float) $quote['total'],
            'currency'     => 'LKR',
            'status'       => 'pending',
        ];

        try {
            VehiclePayments::create($order);
        } catch (PDOException|RuntimeException $e) {
            $this->json(['error' => 'Could not start the payment. Please try again later.'], 500);
            return;
        }

        $this->rememberSessionReference($reference);

        $checkoutPayer = $d;
        if (!$this->isAuthenticatedOwnerOfPayer($d)) {
            $checkoutPayer['phone'] = '';
        }

        $this->json([
            'reference'    => $reference,
            'checkout_url' => $payHere->checkoutUrl(),
            'fields'       => $payHere->buildCheckoutFields($order, $checkoutPayer),
        ]);
    }

    public function notify(): void
    {
        // Server-to-server webhook from PayHere (no CSRF token — verified via md5sig)
        $payHere = new PaymentGateway($this->appConfig);
        if (!$payHere->verifyNotifySignature($_POST)) {
            Security::auditLog('payhere_invalid_signature', [
                'order_id' => trim((string) ($_POST['order_id'] ?? '')),
                'status_code' => (string) ($_POST['status_code'] ?? ''),
            ]);
            http_response_code(400);
            echo 'Invalid signature';
            return;
        }

        $ref = trim((string) ($_POST['order_id'] ?? ''));
        $order = VehiclePayments::findByReference($ref);
        if ($order === null) {
            Security::auditLog('payhere_order_not_found', ['order_id' => $ref]);
            http_response_code(404);
            echo 'Order not found';
            return;
        }

        $rawAmount = $_POST['payhere_amount'] ?? '';
        $receivedCurrency = strtoupper(trim((string) ($_POST['payhere_currency'] ?? '')));
        $expectedAmount = number_format((float) ($order['amount'] ?? 0), 2, '.', '');
        $expectedCurrency = strtoupper(trim((string) ($order['currency'] ?? 'LKR')));

        if (
            !is_numeric($rawAmount)
            || !hash_equals($expectedAmount, number_format((float) $rawAmount, 2, '.', ''))
            || $receivedCurrency !== $expectedCurrency
        ) {
            Security::auditLog('payhere_amount_mismatch', [
                'order_id' => $ref,
                'expected_amount' => $expectedAmount,
                'received_amount' => (string) $rawAmount,
                'expected_currency' => $expectedCurrency,
                'received_currency' => $receivedCurrency,
            ]);
            http_response_code(400);
            echo 'Amount or currency mismatch';
            return;
        }

        $statusCode = (string) ($_POST['status_code'] ?? '');
        $status = $payHere->mapStatusCode($statusCode);
        $existingStatus = strtolower(trim((string) ($order['status'] ?? '')));

        // Idempotency: never downgrade or re-activate an already successful payment (except chargeback)
        if ($existingStatus === 'success') {
            if ($status === 'chargedback') {
                VehiclePayments::updateByReference($ref, [
                    'status'              => 'chargedback',
                    'payhere_status_code' => $statusCode,
                ]);
                Security::auditLog('payhere_chargeback', ['order_id' => $ref]);
            }
            http_response_code(200);
            echo 'OK';
            return;
        }

        $update = [
            'status'              => $status,
            'payhere_payment_id'  => (string) ($_POST['payment_id'] ?? ''),
            'payhere_status_code' => $statusCode,
            'payment_method'      => (string) ($_POST['method'] ?? ''),
        ];
        if ($status === 'success') {
            $update['paid_at'] = date('Y-m-d H:i:s');
        }

        $pdo = Database::connection();
        $inTransaction = false;
        try {
            if ($pdo !== null && !$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $inTransaction = true;
            }

            VehiclePayments::updateByReference($ref, $update);

            // Activate vehicle, driver, and owner for the 1-month rolling cycle on success (skip if vehicle is suspended)
            if ($status === 'success') {
                $this->paymentModel->activateAfterSuccess(
                    (int) ($order['vehicle_id'] ?? 0),
                    0,
                    (int) ($order['owner_id'] ?? 0),
                    (string) $order['valid_from'],
                    (string) $order['valid_until']
                );
            }

            if ($inTransaction && $pdo !== null) {
                $pdo->commit();
            }
        } catch (PDOException|RuntimeException $e) {
            if ($inTransaction && $pdo !== null && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Security::auditLog('payhere_webhook_error', [
                'order_id' => $ref,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
            http_response_code(500);
            echo 'Processing error';
            return;
        }

        Security::auditLog('payhere_webhook_processed', [
            'order_id' => $ref,
            'status' => $status,
            'amount' => $expectedAmount,
        ]);

        http_response_code(200);
        echo 'OK';
    }

    public function returnPage(): void
    {
        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';
        $this->redirect('/pay?returned=1&ref=' . rawurlencode($ref));
    }

    public function cancelPage(): void
    {
        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';
        if ($ref !== '' && $this->isSessionReference($ref)) {
            try {
                $order = VehiclePayments::findByReference($ref);
                if ($order !== null && ($order['status'] ?? '') === 'pending') {
                    VehiclePayments::updateByReference($ref, ['status' => 'cancelled']);
                }
            } catch (PDOException|RuntimeException $e) {
                // Ignore
            }
        }
        $this->redirect('/pay?cancelled=1&ref=' . rawurlencode($ref));
    }

    public function status(): void
    {
        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';
        try {
            $order = $ref !== '' ? VehiclePayments::findByReference($ref) : null;
        } catch (PDOException|RuntimeException $e) {
            $this->json(['error' => 'Could not check payment status.'], 500);
            return;
        }

        if ($order === null) {
            $this->json(['error' => 'Payment order not found.'], 404);
            return;
        }

        if (!$this->canAccessOrder($order)) {
            $this->json(['error' => 'You are not authorized to view this payment status.'], 403);
            return;
        }

        $from = (string) $order['valid_from'];
        $until = (string) $order['valid_until'];
        $paidAt = (string) ($order['paid_at'] ?? $order['updated_at'] ?? '');

        $this->json([
            'reference'     => (string) $order['reference'],
            'status'        => (string) $order['status'],
            'vehicle_no'    => (string) ($order['vehicle_no'] ?? ''),
            'valid_from'    => $from,
            'valid_until'   => $until,
            'period_label'  => date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($until)),
            'amount'        => (float) $order['amount'],
            'paid_at_label' => $paidAt !== '' ? date('d M Y, h:i A', strtotime($paidAt)) : date('d M Y, h:i A'),
        ]);
    }

>>>>>>> Stashed changes
    public function receipt(): void
    {
        Security::sendNoCacheHeaders();

        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';
        if ($ref === '') {
            $this->redirect('/pay');
        }

        $order = null;
        try {
            $order = VehiclePayments::findByReference($ref);
        } catch (PDOException|RuntimeException $e) {
            $order = null;
        }

        if ($order === null || !$this->canAccessOrder($order)) {
            $this->redirect('/pay', 'error', 'Receipt not found or access denied.');
        }

        $receipt = $this->paymentModel->findReceipt($ref);
        if ($receipt === null) {
            $this->redirect('/pay', 'error', 'Receipt is only available for completed payments.');
        }

        $this->render('payment/receipt', [
            'receipt' => $receipt,
            'print' => !empty($_GET['print']),
        ], null);
    }

    public function redirectToPay(): void
    {
        $this->redirect('/pay');
    }

    private function verifyRequestCsrf(): bool
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        return $this->verifyCsrf(is_string($token) ? $token : null);
    }

    private function checkRateLimit(string $bucket, int $maxAttempts): bool
    {
        $key = $bucket . ':' . Security::clientIp();
        $status = $this->rateLimiter->check($key, $maxAttempts, self::RATE_WINDOW_SECONDS);
        if (!$status['allowed']) {
            $minutes = (int) ceil($status['retryAfter'] / 60);
            Security::auditLog('payment_rate_limited', [
                'bucket' => $bucket,
                'retry_after' => $status['retryAfter'],
            ]);
            $this->json([
                'error' => 'Too many requests. Please wait ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' and try again.',
            ], 429);
            return false;
        }

        $this->rateLimiter->hit($key, self::RATE_WINDOW_SECONDS);
        return true;
    }

    private function rememberSessionReference(string $reference): void
    {
        $now = time();
        $refs = isset($_SESSION['_pay_refs']) && is_array($_SESSION['_pay_refs'])
            ? $_SESSION['_pay_refs']
            : [];

        // Prune expired references
        foreach ($refs as $k => $ts) {
            if (!is_int($ts) || ($now - $ts) > self::SESSION_REF_TTL) {
                unset($refs[$k]);
            }
        }

        $refs[$reference] = $now;
        if (count($refs) > 20) {
            $refs = array_slice($refs, -20, null, true);
        }
        $_SESSION['_pay_refs'] = $refs;
    }

    private function isSessionReference(string $reference): bool
    {
        if ($reference === '' || !isset($_SESSION['_pay_refs']) || !is_array($_SESSION['_pay_refs'])) {
            return false;
        }
        $ts = $_SESSION['_pay_refs'][$reference] ?? null;
        return is_int($ts) && (time() - $ts) <= self::SESSION_REF_TTL;
    }

    /**
     * @param array<string, mixed> $order
     */
    private function canAccessOrder(array $order): bool
    {
        $ref = (string) ($order['reference'] ?? '');
        if ($ref !== '' && $this->isSessionReference($ref)) {
            return true;
        }

        $user = $this->authUser();
        if (!is_array($user)) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if ($role === 'admin' || $role === 'operator') {
            return true;
        }

        $userNic = $this->paymentModel->normalizeNic((string) ($user['nic'] ?? ''));
        $orderNic = $this->paymentModel->normalizeNic((string) ($order['payer_nic'] ?? ''));

        if ($role === 'owner') {
            $userOwnerId = (int) ($user['owner_id'] ?? 0);
            $orderOwnerId = (int) ($order['owner_id'] ?? 0);
            if ($userOwnerId > 0 && $orderOwnerId > 0 && $userOwnerId === $orderOwnerId) {
                return true;
            }
            return $userNic !== '' && $orderNic !== '' && hash_equals($userNic, $orderNic);
        }

        if ($role === 'driver') {
            return $userNic !== '' && $orderNic !== '' && hash_equals($userNic, $orderNic);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $payer
     */
    private function isAuthenticatedOwnerOfPayer(array $payer): bool
    {
        $user = $this->authUser();
        if (!is_array($user)) {
            return false;
        }
        $role = (string) ($user['role'] ?? '');
        if ($role === 'admin' || $role === 'operator') {
            return true;
        }
        $userNic = $this->paymentModel->normalizeNic((string) ($user['nic'] ?? ''));
        $payerNic = $this->paymentModel->normalizeNic((string) ($payer['nic'] ?? ''));
        return $userNic !== '' && $payerNic !== '' && hash_equals($userNic, $payerNic);
    }

    /**
     * Mask sensitive PII (phone number) on unauthenticated public lookup responses.
     *
     * @param array<string, mixed> $payer
     * @return array<string, mixed>
     */
    private function sanitizePublicPayer(array $payer): array
    {
        if ($this->isAuthenticatedOwnerOfPayer($payer)) {
            return $payer;
        }

        $payer['phone'] = $this->maskPhone((string) ($payer['phone'] ?? ''));
        return $payer;
    }

    private function maskPhone(string $phone): string
    {
        $clean = preg_replace('/\s+/', '', trim($phone)) ?? '';
        $len = strlen($clean);
        if ($len === 0) {
            return '';
        }
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        $prefix = substr($clean, 0, min(3, $len - 3));
        $suffix = substr($clean, -3);
        $middle = str_repeat('*', max(2, $len - strlen($prefix) - strlen($suffix)));
        return $prefix . $middle . $suffix;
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
}

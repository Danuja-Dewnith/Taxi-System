<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DriverPayment;
use App\Models\VehiclePayments;
use App\Services\PaymentGateway;
use Core\Controller;
use Core\RateLimiter;
use Core\Security;
use PDOException;
use RuntimeException;

/**
 * Public Driver & Owner revenue licence payment flow (no login required; verifies by NIC).
 * Rolling 1-month eligibility cycle starting on the payment date, with zero late/gateway fees.
 */
class PaymentController extends Controller
{
    private DriverPayment $paymentModel;

    public function __construct(array $appConfig = [], string $basePath = '')
    {
        parent::__construct($appConfig, $basePath);
        $this->paymentModel = new DriverPayment();
    }

    public function index(): void
    {
        $prefillVehicleId = isset($_GET['vehicle_id']) && is_numeric($_GET['vehicle_id'])
            ? max(0, (int) $_GET['vehicle_id'])
            : 0;

        $user = $this->authUser();
        $role = is_array($user) ? (string) ($user['role'] ?? '') : '';
        $returnPath = $role === 'owner'
            ? '/owner/dashboard'
            : ($role === 'driver' ? '/driver/dashboard' : '/');

        $this->renderForDevice('payment/index', 'payment/mobile/index', [
            'csrf' => $this->csrfToken(),
            'prefillVehicleId' => $prefillVehicleId,
            'returnPath' => $returnPath,
            'isLoggedInPayer' => in_array($role, ['driver', 'owner'], true),
        ], null);
    }

    public function verify(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        // Throttle lookups so NICs cannot be scraped / enumerated.
        $limiter = new RateLimiter();
        $limitKey = 'pay-verify:' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $gate = $limiter->check($limitKey, 10, 900);
        if (!$gate['allowed']) {
            $this->json(['error' => 'Too many attempts. Please try again in ' . (int) ceil($gate['retryAfter'] / 60) . ' minute(s).'], 429);
            return;
        }

        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $plateInput = $this->normalizePlate((string) ($body['vehicle_no'] ?? ''));
        $vehicleId = isset($body['vehicle_id']) && is_numeric($body['vehicle_id']) ? (int) $body['vehicle_id'] : 0;
        $wantSelf = !empty($body['self']) && $nic === '';

        $auth = Security::currentAuthUser();
        $authRole = is_array($auth) ? (string) ($auth['role'] ?? '') : '';
        $isSignedInPayer = in_array($authRole, ['driver', 'owner'], true);

        $payer = null;
        $ownAccount = false;
        $mode = 'nic';

        if ($wantSelf) {
            if (!$isSignedInPayer) {
                $this->json(['error' => 'Please enter your NIC and vehicle registration number to verify.'], 422);
                return;
            }
            $payer = $this->paymentModel->findPayerBySession(
                $authRole,
                (int) ($auth['owner_id'] ?? 0),
                (string) ($auth['driver_id'] ?? ''),
                $vehicleId
            );
            if ($payer === null) {
                $this->json(['error' => 'Could not load your account details. Please try entering your NIC number.'], 404);
                return;
            }
            $ownAccount = true;
            $mode = 'self';
            $vehicleId = (int) ($payer['vehicle_id'] ?? $vehicleId);
        } else {
            if (!$this->paymentModel->isValidNic($nic)) {
                $this->json(['error' => 'Enter a valid NIC: 9 digits + V/X, or 12 digits.'], 422);
                return;
            }

            if (!$isSignedInPayer && $plateInput === '') {
                $this->json(['error' => 'Enter your vehicle registration number to verify.'], 422);
                return;
            }

            $generic = 'No matching account found. Check your NIC and vehicle registration number.';
            $payer = $this->paymentModel->findDriverByNic($nic, $vehicleId);
            if ($payer === null) {
                $limiter->hit($limitKey, 900);
                $this->json(['error' => $generic], 404);
                return;
            }

            $ownAccount = $this->isOwnAccount($payer);
            if (!$ownAccount) {
                // Anonymous visitors must also prove they know the vehicle registration number.
                $matched = null;
                foreach ((array) ($payer['vehicles'] ?? []) as $v) {
                    if ($plateInput !== '' && $this->normalizePlate((string) ($v['registration_no'] ?? '')) === $plateInput) {
                        $matched = $v;
                        break;
                    }
                }
                if ($matched === null) {
                    $limiter->hit($limitKey, 900);
                    $this->json(['error' => $generic], 404);
                    return;
                }
                $vehicleId = (int) $matched['vehicle_id'];
                $payer = $this->paymentModel->findDriverByNic($nic, $vehicleId) ?? $payer;
            }
        }

        $monthlyFee = $this->paymentModel->resolveMonthlyFee($payer);
        if ($monthlyFee === null) {
            unset($_SESSION['_pay_verified']);
            $this->json(['error' => DriverPayment::MISSING_MONTHLY_FEE_ERROR], 422);
            return;
        }

        $_SESSION['_pay_verified'] = [
            'mode' => $mode,
            'account_role' => (string) ($payer['account_role'] ?? ''),
            'owner_id' => (int) ($payer['owner_id'] ?? 0),
            'driver_id' => (string) ($payer['driver_id'] ?? ''),
            'nic_hash' => (string) ($payer['nic_hash'] ?? ($nic !== '' ? Security::hashNic($nic) : '')),
            'vehicle_id' => (int) ($payer['vehicle_id'] ?? $vehicleId),
            'own' => $ownAccount,
            'expires' => time() + 900,
        ];

        $this->json([
            'driver' => $this->publicPayer($payer, $ownAccount),
            'months' => $this->paymentModel->buildMonthCalendar((int) ($payer['vehicle_id'] ?? 0)),
            'monthly_fee' => $monthlyFee,
        ]);
    }

    public function summary(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $body = $this->readJsonBody();
        $ctx = $this->verifiedContext((string) ($body['nic'] ?? ''), $body);
        if ($ctx === null) {
            $this->json(['error' => 'Please verify your NIC and vehicle number first.'], 403);
            return;
        }

        $payer = $this->resolveVerifiedPayer($ctx);
        if ($payer === null) {
            $this->json(['error' => 'Account not found. Please verify again.'], 404);
            return;
        }

        $quote = $this->paymentModel->buildCycleQuote($payer, $ctx['vehicle_id'], $this->requestedMonth($body));
        if (isset($quote['error'])) {
            $this->json(['error' => $quote['error']], (int) ($quote['status'] ?? 422));
            return;
        }
        $quote['driver'] = $this->publicPayer($quote['driver'], $ctx['own']);
        $this->json($quote);
    }

    public function start(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh and try again.'], 419);
            return;
        }

        $payHere = new PaymentGateway($this->appConfig);
        if (!$payHere->isConfigured()) {
            $this->json(['error' => 'Online payment is not configured yet. Please set APP_URL, PAYHERE_MERCHANT_ID, and PAYHERE_MERCHANT_SECRET in .env and restart PHP.'], 503);
            return;
        }

        $body = $this->readJsonBody();
        $ctx = $this->verifiedContext((string) ($body['nic'] ?? ''), $body);
        if ($ctx === null) {
            $this->json(['error' => 'Please verify your NIC and vehicle number first.'], 403);
            return;
        }
        $vehicleId = $ctx['vehicle_id'];

        $payer = $this->resolveVerifiedPayer($ctx);
        if ($payer === null) {
            $this->json(['error' => 'Account not found. Please verify again.'], 404);
            return;
        }

        $quote = $this->paymentModel->buildCycleQuote($payer, $vehicleId, $this->requestedMonth($body));
        if (isset($quote['error'])) {
            $this->json(['error' => $quote['error']], (int) ($quote['status'] ?? 422));
            return;
        }
        $d = $quote['driver'];
        $reference = 'MG-' . date('Ymd') . '-' . random_int(100000, 999999);

        $order = [
            'reference'        => $reference,
            'account_role'     => (string) ($d['account_role'] ?? 'driver'),
            'owner_id'         => !empty($d['owner_id']) ? (int) $d['owner_id'] : null,
            'vehicle_id'       => !empty($d['vehicle_id']) ? (int) $d['vehicle_id'] : null,
            'payer_nic'        => (string) ($d['nic_hash'] ?? $ctx['nic_hash'] ?? ''),
            'payer_name'       => (string) ($d['name'] ?? ''),
            'vehicle_no'       => (string) ($d['vehicle_no'] ?? ''),
            'valid_from'       => (string) $quote['valid_from'],
            'valid_until'      => (string) $quote['valid_until'],
            'amount'           => (float) $quote['total'],
            'currency'         => 'LKR',
            'status'           => 'pending',
        ];

        try {
            VehiclePayments::create($order);
        } catch (PDOException|RuntimeException $e) {
            $this->json(['error' => 'Could not start the payment. Verify MySQL is running and the payments table exists.'], 500);
            return;
        }

        $checkoutPayer = $ctx['own'] ? $d : $this->publicPayer($d, false);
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
            http_response_code(400);
            echo 'Invalid signature';
            return;
        }

        $ref = trim((string) ($_POST['order_id'] ?? ''));
        $order = VehiclePayments::findByReference($ref);
        if ($order === null) {
            http_response_code(404);
            echo 'Order not found';
            return;
        }

        $statusCode = (string) ($_POST['status_code'] ?? '');
        $status = $payHere->mapStatusCode($statusCode);

        $update = [
            'status'              => $status,
            'payhere_payment_id'  => (string) ($_POST['payment_id'] ?? ''),
            'payhere_status_code' => $statusCode,
            'payment_method'      => (string) ($_POST['method'] ?? ''),
        ];
        if ($status === 'success') {
            $update['paid_at'] = date('Y-m-d H:i:s');
        }
        VehiclePayments::updateByReference($ref, $update);

        // Activate vehicle, driver, and owner for the 1-month rolling cycle on success (skip if vehicle is suspended)
        if ($status === 'success') {
            try {
                $this->paymentModel->activateAfterSuccess(
                    (int) ($order['vehicle_id'] ?? 0),
                    0,
                    (int) ($order['owner_id'] ?? 0),
                    (string) $order['valid_from'],
                    (string) $order['valid_until']
                );
            } catch (PDOException|RuntimeException $e) {
                // Keep webhook 200 OK once payment record is updated
            }
        }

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
        if ($ref !== '') {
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

        $from = (string) $order['valid_from'];
        $until = (string) $order['valid_until'];
        $paidAt = (string) ($order['paid_at'] ?? $order['updated_at'] ?? '');

        $this->json([
            'reference'     => (string) $order['reference'],
            'status'        => (string) $order['status'],
            'vehicle_no'    => (string) ($order['vehicle_no'] ?? ''),
            'valid_from'    => $from,
            'valid_until'   => $until,
            'month_label'   => date('F Y', strtotime($from)),
            'period_label'  => date('d M Y', strtotime($from)) . ' – ' . date('d M Y', strtotime($until)),
            'amount'        => (float) $order['amount'],
            'paid_at_label' => $paidAt !== '' ? date('d M Y, h:i A', strtotime($paidAt)) : date('d M Y, h:i A'),
        ]);
    }

    public function receipt(): void
    {
        $ref = isset($_GET['ref']) && is_string($_GET['ref']) ? trim($_GET['ref']) : '';
        $receipt = $ref !== '' ? $this->paymentModel->findReceipt($ref) : null;

        if ($receipt === null) {
            $this->redirect('/pay');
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

    /**
     * Single calendar month (YYYY-MM) from the request; arrays / non-strings become '' (rejected as 422).
     *
     * @param array<string, mixed> $body
     */
    private function requestedMonth(array $body): string
    {
        return isset($body['month']) && is_string($body['month']) ? trim($body['month']) : '';
    }

    private function normalizePlate(string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate) ?? '');
    }

    /** True when the signed-in driver/owner is the account being looked up. */
    private function isOwnAccount(array $payer): bool
    {
        $user = Security::currentAuthUser();
        if (!is_array($user)) {
            return false;
        }
        $role = (string) ($user['role'] ?? '');
        if ($role === 'driver' && (string) ($payer['account_role'] ?? '') === 'driver') {
            return (string) ($user['driver_id'] ?? '') !== '' && (string) $user['driver_id'] === (string) ($payer['driver_id'] ?? '');
        }
        if ($role === 'owner' && (string) ($payer['account_role'] ?? '') === 'owner') {
            return (int) ($user['owner_id'] ?? 0) > 0 && (int) $user['owner_id'] === (int) ($payer['owner_id'] ?? 0);
        }
        return false;
    }

    /**
     * Returns the verified payer context for summary/start, or null when the visitor
     * has not passed /pay/verify (or the proof has expired).
     *
     * @param array<string, mixed> $body
     * @return array{
     *     mode: string,
     *     account_role: string,
     *     owner_id: int,
     *     driver_id: string,
     *     nic_hash: string,
     *     vehicle_id: int,
     *     own: bool
     * }|null
     */
    private function verifiedContext(string $rawNic, array $body): ?array
    {
        $proof = $_SESSION['_pay_verified'] ?? null;
        if (!is_array($proof) || (int) ($proof['expires'] ?? 0) < time()) {
            return null;
        }

        $mode = (string) ($proof['mode'] ?? 'nic');
        $proofRole = (string) ($proof['account_role'] ?? '');
        $proofOwnerId = (int) ($proof['owner_id'] ?? 0);
        $proofDriverId = (string) ($proof['driver_id'] ?? '');
        $proofNicHash = (string) ($proof['nic_hash'] ?? '');
        $own = !empty($proof['own']);

        if ($mode === 'self') {
            $auth = Security::currentAuthUser();
            if (!is_array($auth) || (string) ($auth['role'] ?? '') !== $proofRole) {
                return null;
            }
            if ($proofRole === 'owner' && (int) ($auth['owner_id'] ?? 0) !== $proofOwnerId) {
                return null;
            }
            if ($proofRole === 'driver' && (string) ($auth['driver_id'] ?? '') !== $proofDriverId) {
                return null;
            }
        } else {
            $nic = $this->paymentModel->normalizeNic($rawNic);
            if ($nic === '' || $proofNicHash === '' || !Security::verifyNic($nic, $proofNicHash)) {
                return null;
            }
        }

        $vehicleId = (int) ($proof['vehicle_id'] ?? 0);
        // A signed-in owner may switch between their own vehicles; anonymous visitors are pinned.
        if ($own && isset($body['vehicle_id']) && is_numeric($body['vehicle_id'])) {
            $vehicleId = (int) $body['vehicle_id'];
        }

        return [
            'mode' => $mode,
            'account_role' => $proofRole,
            'owner_id' => $proofOwnerId,
            'driver_id' => $proofDriverId,
            'nic_hash' => $proofNicHash,
            'vehicle_id' => $vehicleId,
            'own' => $own,
        ];
    }

    /**
     * @param array{mode: string, account_role: string, owner_id: int, driver_id: string, nic_hash: string, vehicle_id: int, own: bool} $ctx
     * @return array<string, mixed>|null
     */
    private function resolveVerifiedPayer(array $ctx): ?array
    {
        if ($ctx['account_role'] === 'owner' && $ctx['owner_id'] > 0) {
            $bySession = $this->paymentModel->findPayerBySession('owner', $ctx['owner_id'], '', $ctx['vehicle_id']);
            if ($bySession !== null) {
                return $bySession;
            }
        }
        if ($ctx['account_role'] === 'driver' && $ctx['driver_id'] !== '') {
            $bySession = $this->paymentModel->findPayerBySession('driver', 0, $ctx['driver_id'], $ctx['vehicle_id']);
            if ($bySession !== null) {
                return $bySession;
            }
        }

        return $ctx['nic_hash'] !== ''
            ? $this->paymentModel->findDriverByNic($ctx['nic_hash'], $ctx['vehicle_id'])
            : null;
    }

    /**
     * Strip internal IDs and NIC hashes, and for anonymous visitors mask the name and drop the phone number.
     *
     * @param array<string, mixed> $payer
     * @return array<string, mixed>
     */
    private function publicPayer(array $payer, bool $own): array
    {
        unset($payer['driver_id'], $payer['owner_id'], $payer['nic_hash']);
        $payer['nic'] = Security::displayNic((string) ($payer['nic'] ?? ''), 'Protected');
        if (!$own) {
            $payer['name'] = $this->maskName((string) ($payer['name'] ?? ''));
            $payer['phone'] = '';
            $payer['vehicles'] = [];
        }
        return $payer;
    }

    private function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $masked = array_map(static function (string $w): string {
            $len = mb_strlen($w);
            return $len <= 1 ? $w : mb_substr($w, 0, 1) . str_repeat('*', min(5, $len - 1));
        }, $parts);
        return implode(' ', $masked);
    }

    private function verifyRequestCsrf(): bool
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        return $this->verifyCsrf(is_string($token) ? $token : null);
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

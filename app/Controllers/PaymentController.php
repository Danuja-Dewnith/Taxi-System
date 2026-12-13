<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DriverPayment;
use App\Models\VehiclePayments;
use App\Services\PaymentGateway;
use Core\Controller;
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
        $prefillNic = isset($_GET['nic']) && is_string($_GET['nic'])
            ? $this->paymentModel->normalizeNic($_GET['nic'])
            : '';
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
            'demoDrivers' => $this->paymentModel->sampleDriverList(),
            'prefillNic' => $prefillNic,
            'prefillVehicleId' => $prefillVehicleId,
            'returnPath' => $returnPath,
        ], null);
    }

    public function verify(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
            return;
        }

        $body = $this->readJsonBody();
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $vehicleId = isset($body['vehicle_id']) && is_numeric($body['vehicle_id']) ? (int) $body['vehicle_id'] : 0;

        if (!$this->paymentModel->isValidNic($nic)) {
            $this->json(['error' => 'Enter a valid NIC: 9 digits + V/X, or 12 digits.'], 422);
            return;
        }

        $payer = $this->paymentModel->findDriverByNic($nic, $vehicleId);
        if ($payer === null) {
            $this->json(['error' => 'No driver or owner found for NIC ' . $nic . '.'], 404);
            return;
        }

        $this->json(['driver' => $payer]);
    }

    public function summary(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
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

        $this->json($this->paymentModel->buildCycleQuote($payer, $vehicleId));
    }

    public function confirm(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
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

        try {
            $receipt = $this->paymentModel->recordPayment($quote);
            $this->json($receipt);
        } catch (RuntimeException $exception) {
            $this->json(['error' => $exception->getMessage()], 409);
        }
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
        $nic = $this->paymentModel->normalizeNic((string) ($body['nic'] ?? ''));
        $vehicleId = isset($body['vehicle_id']) && is_numeric($body['vehicle_id']) ? (int) $body['vehicle_id'] : 0;

        $payer = $this->paymentModel->findDriverByNic($nic, $vehicleId);
        if ($payer === null) {
            $this->json(['error' => 'Account not found. Please verify your NIC again.'], 404);
            return;
        }

        $quote = $this->paymentModel->buildCycleQuote($payer, $vehicleId);
        $d = $quote['driver'];
        $reference = 'MG-' . date('Ymd') . '-' . random_int(100000, 999999);

        $order = [
            'reference'    => $reference,
            'account_role' => (string) ($d['account_role'] ?? 'driver'),
            'driver_id'    => !empty($d['driver_id']) && ctype_digit((string) $d['driver_id']) ? (int) $d['driver_id'] : null,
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
            $this->json(['error' => 'Could not start the payment. Verify MySQL is running and the payments table exists.'], 500);
            return;
        }

        $this->json([
            'reference'    => $reference,
            'checkout_url' => $payHere->checkoutUrl(),
            'fields'       => $payHere->buildCheckoutFields($order, $d),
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
                    (int) ($order['driver_id'] ?? 0),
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

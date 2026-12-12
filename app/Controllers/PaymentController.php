<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DriverPayment;
use Core\Controller;
use RuntimeException;

/**
 * Public driver revenue licence payment flow (no login required; verifies driver by NIC).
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
    }

    public function summary(): void
    {
        if (!$this->verifyRequestCsrf()) {
            $this->json(['error' => 'Session expired. Please refresh the page and try again.'], 419);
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
        }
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

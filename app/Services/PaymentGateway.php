<?php

declare(strict_types=1);

namespace App\Services;

/**
 * PayHere payment gateway helper (Checkout hash generation + notify_url md5sig verification).
 */
final class PaymentGateway
{
    private bool $sandbox;
    private string $merchantId;
    private string $merchantSecret;
    private string $appUrl;

    /**
     * @param array<string, mixed> $appConfig
     */
    public function __construct(array $appConfig)
    {
        $cfg = is_array($appConfig['payhere'] ?? null) ? $appConfig['payhere'] : [];
        $this->sandbox = !isset($cfg['sandbox']) || (bool) $cfg['sandbox'];
        $this->merchantId = trim((string) ($cfg['merchant_id'] ?? ''));
        $this->merchantSecret = trim((string) ($cfg['merchant_secret'] ?? ''));
        $this->appUrl = rtrim((string) ($appConfig['url'] ?? ''), '/');
    }

    public function isConfigured(): bool
    {
        return $this->merchantId !== '' && $this->merchantSecret !== '' && $this->appUrl !== '';
    }

    public function checkoutUrl(): string
    {
        return $this->sandbox
            ? 'https://sandbox.payhere.lk/pay/checkout'
            : 'https://www.payhere.lk/pay/checkout';
    }

    public function checkoutHash(string $orderId, float $amount, string $currency = 'LKR'): string
    {
        $amountFmt = number_format($amount, 2, '.', '');
        $secretHash = strtoupper(md5($this->merchantSecret));
        return strtoupper(md5($this->merchantId . $orderId . $amountFmt . $currency . $secretHash));
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $payer
     * @return array<string, string>
     */
    public function buildCheckoutFields(array $order, array $payer): array
    {
        $nameParts = preg_split('/\s+/', trim((string) ($payer['name'] ?? 'User')), 2) ?: ['User'];
        $firstName = $nameParts[0] ?? 'User';
        $lastName = ($nameParts[1] ?? '') !== '' ? $nameParts[1] : 'AASL';
        $amount = (float) ($order['amount'] ?? 0);
        $currency = (string) ($order['currency'] ?? 'LKR');
        $ref = (string) ($order['reference'] ?? '');
        $vehLabel = (string) ($order['vehicle_no'] ?? $payer['nic'] ?? 'Vehicle');
        $phone = trim((string) ($payer['phone'] ?? ''));

        return [
            'merchant_id' => $this->merchantId,
            'return_url'  => $this->appUrl . '/pay/return?ref=' . rawurlencode($ref),
            'cancel_url'  => $this->appUrl . '/pay/cancel?ref=' . rawurlencode($ref),
            'notify_url'  => $this->appUrl . '/pay/notify',
            'order_id'    => $ref,
            'items'       => "AASL Taxi Go 1-Month Cycle ({$vehLabel}: {$order['valid_from']} to {$order['valid_until']})",
            'currency'    => $currency,
            'amount'      => number_format($amount, 2, '.', ''),
            'first_name'  => $firstName,
            'last_name'   => $lastName,
            'email'       => 'noreply@aasltaxigo.lk',
            'phone'       => $phone !== '' ? $phone : '0770000000',
            'address'     => 'Katunayake Airport',
            'city'        => 'Katunayake',
            'country'     => 'Sri Lanka',
            'hash'        => $this->checkoutHash($ref, $amount, $currency),
        ];
    }

    /**
     * @param array<string, mixed> $post
     */
    public function verifyNotifySignature(array $post): bool
    {
        $merchantId = (string) ($post['merchant_id'] ?? '');
        $orderId = (string) ($post['order_id'] ?? '');
        $amount = (string) ($post['payhere_amount'] ?? '');
        $currency = (string) ($post['payhere_currency'] ?? '');
        $statusCode = (string) ($post['status_code'] ?? '');
        $receivedSig = strtoupper((string) ($post['md5sig'] ?? ''));

        if ($merchantId === '' || $orderId === '' || $receivedSig === '' || $merchantId !== $this->merchantId) {
            return false;
        }

        $localSig = strtoupper(md5(
            $merchantId . $orderId . $amount . $currency . $statusCode . strtoupper(md5($this->merchantSecret))
        ));

        return hash_equals($localSig, $receivedSig);
    }

    public function mapStatusCode(string $code): string
    {
        switch ($code) {
            case '2':
                return 'success';
            case '0':
                return 'pending';
            case '-1':
                return 'cancelled';
            case '-3':
                return 'chargedback';
            default:
                return 'failed';
        }
    }
}

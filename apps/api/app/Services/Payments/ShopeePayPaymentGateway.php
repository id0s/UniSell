<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * ShopeePay Partner / AirPay OpenAPI Driver (Dynamic QRIS & Merchant Host).
 * Auth headers:
 * - X-Airpay-ClientId: <client_id>
 * - X-Airpay-Req-H: base64(hmac_sha256(raw_json_body, client_secret))
 */
class ShopeePayPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'shopeepay';
    }

    private function baseUrl(): string
    {
        $custom = trim((string) (($this->gateway->credentials ?? [])['base_url'] ?? ''));
        if ($custom !== '') {
            return rtrim($custom, '/');
        }

        return $this->gateway->is_sandbox
            ? 'https://api.uat.wallet.airpay.co.id'
            : 'https://api.wallet.airpay.co.id';
    }

    private function sign(string $rawBody, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $creds = $this->gateway->credentials ?? [];
        $clientId = trim((string) ($creds['client_id'] ?? ''));
        $clientSecret = trim((string) ($creds['client_secret'] ?? ''));
        $merchantExtId = trim((string) ($creds['merchant_ext_id'] ?? ''));
        $storeExtId = trim((string) ($creds['store_ext_id'] ?? ''));

        if ($clientId === '' || $clientSecret === '' || $merchantExtId === '' || $storeExtId === '') {
            throw new DomainException('Kredensial ShopeePay Partner (Client ID, Client Secret, Merchant Ext ID, Store Ext ID) belum lengkap.');
        }

        $amount = (int) $order->total;
        $requestId = 'SP-'.Str::uuid()->toString();
        $payload = [
            'request_id' => $requestId,
            'payment_reference_id' => $order->order_no,
            'merchant_ext_id' => $merchantExtId,
            'store_ext_id' => $storeExtId,
            'amount' => $amount * 100, // ShopeePay IDR minor unit (x100)
            'currency' => 'IDR',
            'return_url' => url('/orders/'.$order->order_no),
            'additional_info' => 'Pesanan UniSell '.$order->order_no,
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = $this->sign($rawBody, $clientSecret);

        $response = Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Airpay-ClientId' => $clientId,
                'X-Airpay-Req-H' => $signature,
            ])
            ->timeout(20)
            ->withBody($rawBody, 'application/json')
            ->post('/v3/merchant-host/order/create');

        $errCode = $response->json('errcode');
        if (! $response->successful() || ($errCode !== null && (int) $errCode !== 0)) {
            $msg = (string) ($response->json('debug_msg') ?? "HTTP {$response->status()}");
            throw new DomainException("ShopeePay Partner error: {$msg}");
        }

        $qrContent = $response->json('qr_content');
        $qrUrl = $response->json('qr_url');
        $redirectUrl = (string) ($response->json('redirect_url_http') ?? $qrUrl ?? '');

        return [
            'ref' => $order->order_no,
            'method' => 'qris',
            'amount' => $amount,
            'fee' => 0,
            'payment_url' => $redirectUrl,
            'instructions' => [
                'method' => 'SHOPEEPAY_QRIS',
                'ref' => $order->order_no,
                'qr_content' => $qrContent,
                'qr_url' => $qrUrl,
                'checkout_url' => $redirectUrl,
                'note' => 'Scan QRIS ShopeePay Partner menggunakan ShopeePay, GoPay, DANA, OVO, atau m-banking.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $clientSecret = trim((string) (($this->gateway->credentials ?? [])['client_secret'] ?? ''));
        if ($clientSecret === '') {
            return false;
        }

        return hash_equals($this->sign($rawBody, $clientSecret), $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $txStatus = (int) ($payload['transaction_status'] ?? $payload['status'] ?? 0);
        // ShopeePay OpenAPI: 3 = SUCCESS/PAID, 4 = FAILED/CANCELLED
        $status = match ($txStatus) {
            3 => 'paid',
            4 => 'failed',
            default => 'pending',
        };

        $amountMinor = (int) ($payload['amount'] ?? 0);

        return [
            'event_id' => 'shopeepay-'.($payload['reference_id'] ?? $payload['payment_reference_id'] ?? uniqid()).'-'.$txStatus,
            'payment_ref' => (string) ($payload['payment_reference_id'] ?? $payload['reference_id'] ?? ''),
            'status' => $status,
            'amount' => $amountMinor >= 100 ? (int) round($amountMinor / 100) : $amountMinor,
            'fee' => 0,
        ];
    }

    public function testConnection(): array
    {
        $creds = $this->gateway->credentials ?? [];
        $clientId = trim((string) ($creds['client_id'] ?? ''));
        $clientSecret = trim((string) ($creds['client_secret'] ?? ''));
        $merchantExtId = trim((string) ($creds['merchant_ext_id'] ?? ''));
        $storeExtId = trim((string) ($creds['store_ext_id'] ?? ''));

        if ($clientId === '' || $clientSecret === '' || $merchantExtId === '' || $storeExtId === '') {
            return ['status' => 'degraded', 'message' => 'Lengkapi Client ID, Client Secret, Merchant Ext ID, & Store Ext ID ShopeePay Partner.'];
        }

        $body = json_encode([
            'request_id' => 'PING-'.Str::random(10),
            'merchant_ext_id' => $merchantExtId,
            'store_ext_id' => $storeExtId,
            'payment_reference_id' => 'HEALTH-CHECK-000',
        ], JSON_THROW_ON_ERROR);

        $resp = Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'Content-Type' => 'application/json',
                'X-Airpay-ClientId' => $clientId,
                'X-Airpay-Req-H' => $this->sign($body, $clientSecret),
            ])
            ->timeout(12)
            ->withBody($body, 'application/json')
            ->post('/v3/merchant-host/transaction/check');

        $errCode = (int) ($resp->json('errcode') ?? -1);
        // errcode 0 or 103 (order not found) proves signature & client credentials passed auth
        if ($resp->successful() && in_array($errCode, [0, 103, 105], true)) {
            return ['status' => 'healthy', 'message' => 'Kredensial ShopeePay Partner valid & terhubung.'];
        }

        $msg = (string) ($resp->json('debug_msg') ?? "HTTP {$resp->status()}");
        return ['status' => 'degraded', 'message' => "ShopeePay Partner: {$msg}"];
    }
}

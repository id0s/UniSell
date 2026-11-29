<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;

class MidtransPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'midtrans';
    }

    private function snapBaseUrl(): string
    {
        return $this->gateway->is_sandbox
            ? 'https://app.sandbox.midtrans.com'
            : 'https://app.midtrans.com';
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $serverKey = trim((string) (($this->gateway->credentials ?? [])['server_key'] ?? ''));
        if ($serverKey === '') {
            throw new DomainException('Server Key Midtrans belum diisi.');
        }

        $amount = (int) $order->total;
        $enabledPayments = match ($method) {
            'va' => ['bca_va', 'bni_va', 'bri_va', 'echannel'],
            'ewallet' => ['gopay', 'shopeepay'],
            default => ['other_qris', 'gopay'],
        };

        $response = Http::baseUrl($this->snapBaseUrl())
            ->withBasicAuth($serverKey, '')
            ->timeout(20)
            ->acceptJson()
            ->post('/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $order->order_no,
                    'gross_amount' => $amount,
                ],
                'enabled_payments' => $enabledPayments,
                'customer_details' => [
                    'first_name' => $order->customer_name ?: 'Pelanggan UniSell',
                    'email' => $order->customer_email ?: 'customer@unisell.local',
                ],
            ]);

        if (! $response->successful() || ! $response->json('token')) {
            $msg = (string) ($response->json('error_messages.0') ?? "HTTP {$response->status()}");
            throw new DomainException("Midtrans error: {$msg}");
        }

        $redirectUrl = (string) ($response->json('redirect_url') ?? '');

        return [
            'ref' => $order->order_no,
            'method' => $method,
            'amount' => $amount,
            'fee' => 0,
            'payment_url' => $redirectUrl,
            'instructions' => [
                'method' => strtoupper($method),
                'ref' => $order->order_no,
                'snap_token' => (string) $response->json('token'),
                'checkout_url' => $redirectUrl,
                'note' => 'Selesaikan pembayaran via halaman Midtrans Snap.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $serverKey = trim((string) (($this->gateway->credentials ?? [])['server_key'] ?? ''));
        $payload = json_decode($rawBody, true) ?? [];
        if ($serverKey === '' || empty($payload['order_id'])) {
            return false;
        }
        $expected = hash('sha512', ($payload['order_id'] ?? '').($payload['status_code'] ?? '').($payload['gross_amount'] ?? '').$serverKey);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $txStatus = strtolower((string) ($payload['transaction_status'] ?? 'pending'));
        $status = match ($txStatus) {
            'settlement', 'capture' => 'paid',
            'expire' => 'expired',
            'deny', 'cancel', 'failure' => 'failed',
            default => 'pending',
        };

        return [
            'event_id' => 'midtrans-'.($payload['transaction_id'] ?? uniqid()).'-'.$txStatus,
            'payment_ref' => (string) ($payload['order_id'] ?? ''),
            'status' => $status,
            'amount' => (int) round((float) ($payload['gross_amount'] ?? 0)),
            'fee' => 0,
        ];
    }

    public function testConnection(): array
    {
        $serverKey = trim((string) (($this->gateway->credentials ?? [])['server_key'] ?? ''));
        if ($serverKey === '') {
            return ['status' => 'degraded', 'message' => 'Server Key Midtrans belum diisi.'];
        }

        $apiUrl = $this->gateway->is_sandbox ? 'https://api.sandbox.midtrans.com' : 'https://api.midtrans.com';
        $resp = Http::baseUrl($apiUrl)
            ->withBasicAuth($serverKey, '')
            ->timeout(12)
            ->acceptJson()
            ->get('/v2/non-existent-health-check-000/status');

        if ($resp->status() === 404 || $resp->successful()) {
            return ['status' => 'healthy', 'message' => 'Kredensial Midtrans valid & terhubung.'];
        }

        return ['status' => 'degraded', 'message' => (string) ($resp->json('status_message') ?? "HTTP {$resp->status()}")];
    }
}

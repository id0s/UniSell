<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;

class TripayPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'tripay';
    }

    private function baseUrl(): string
    {
        return $this->gateway->is_sandbox
            ? 'https://tripay.co.id/api-sandbox'
            : 'https://tripay.co.id/api';
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $creds = $this->gateway->credentials ?? [];
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        $privateKey = trim((string) ($creds['private_key'] ?? ''));
        $merchantCode = trim((string) ($creds['merchant_code'] ?? ''));

        if ($apiKey === '' || $privateKey === '' || $merchantCode === '') {
            throw new DomainException('Kredensial Tripay (API Key, Private Key, Merchant Code) belum lengkap.');
        }

        $channel = match ($method) {
            'va' => (string) ($creds['va_channel'] ?? 'BRIVA'),
            'ewallet' => (string) ($creds['ewallet_channel'] ?? 'OVO'),
            default => (string) ($creds['qris_channel'] ?? 'QRIS'),
        };

        $amount = (int) $order->total;
        $signature = hash_hmac('sha256', $merchantCode.$order->order_no.$amount, $privateKey);

        $response = Http::baseUrl($this->baseUrl())
            ->withToken($apiKey)
            ->timeout(20)
            ->acceptJson()
            ->post('/transaction/create', [
                'method' => $channel,
                'merchant_ref' => $order->order_no,
                'amount' => $amount,
                'customer_name' => $order->customer_name ?: 'Pelanggan UniSell',
                'customer_email' => $order->customer_email ?: 'customer@unisell.local',
                'customer_phone' => '081234567890',
                'order_items' => [
                    [
                        'name' => 'Pesanan '.$order->order_no,
                        'price' => $amount,
                        'quantity' => 1,
                    ],
                ],
                'callback_url' => url('/api/v1/payments/webhook'),
                'return_url' => url('/orders/'.$order->order_no),
                'expired_time' => now()->addMinutes(30)->timestamp,
                'signature' => $signature,
            ]);

        if (! $response->successful() || ! $response->json('success')) {
            $msg = (string) ($response->json('message') ?? 'Gagal membuat transaksi Tripay.');
            throw new DomainException("Tripay error: {$msg}");
        }

        $data = $response->json('data') ?? [];

        return [
            'ref' => (string) ($data['reference'] ?? 'TRP-'.$order->order_no),
            'method' => $method,
            'amount' => (int) ($data['amount'] ?? $amount),
            'fee' => (int) ($data['total_fee'] ?? 0),
            'payment_url' => (string) ($data['checkout_url'] ?? ''),
            'instructions' => [
                'method' => $channel,
                'ref' => (string) ($data['reference'] ?? ''),
                'pay_code' => $data['pay_code'] ?? null,
                'qr_url' => $data['qr_url'] ?? null,
                'checkout_url' => $data['checkout_url'] ?? null,
                'note' => 'Selesaikan pembayaran melalui halaman checkout Tripay.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $privateKey = trim((string) (($this->gateway->credentials ?? [])['private_key'] ?? ''));
        if ($privateKey === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $privateKey);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $rawStatus = strtoupper((string) ($payload['status'] ?? 'UNPAID'));
        $status = match ($rawStatus) {
            'PAID' => 'paid',
            'EXPIRED' => 'expired',
            'FAILED', 'REFUND' => 'failed',
            default => 'pending',
        };

        return [
            'event_id' => 'tripay-'.($payload['reference'] ?? uniqid()).'-'.$rawStatus,
            'payment_ref' => (string) ($payload['reference'] ?? ''),
            'status' => $status,
            'amount' => (int) ($payload['total_amount'] ?? $payload['amount_received'] ?? 0),
            'fee' => (int) ($payload['total_fee'] ?? 0),
        ];
    }

    public function testConnection(): array
    {
        $apiKey = trim((string) (($this->gateway->credentials ?? [])['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['status' => 'degraded', 'message' => 'API Key Tripay belum diisi.'];
        }

        $resp = Http::baseUrl($this->baseUrl())
            ->withToken($apiKey)
            ->timeout(12)
            ->acceptJson()
            ->get('/merchant/payment-channel');

        if ($resp->successful() && $resp->json('success')) {
            $count = count($resp->json('data') ?? []);
            return ['status' => 'healthy', 'message' => "Terhubung ke Tripay ({$count} channel aktif)."];
        }

        return ['status' => 'degraded', 'message' => (string) ($resp->json('message') ?? "HTTP {$resp->status()}")];
    }
}

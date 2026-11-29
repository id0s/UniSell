<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;

class XenditPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'xendit';
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $secretKey = trim((string) (($this->gateway->credentials ?? [])['secret_key'] ?? ''));
        if ($secretKey === '') {
            throw new DomainException('Secret API Key Xendit belum diisi.');
        }

        $amount = (int) $order->total;
        $response = Http::baseUrl('https://api.xendit.co')
            ->withBasicAuth($secretKey, '')
            ->timeout(20)
            ->acceptJson()
            ->post('/v2/invoices', [
                'external_id' => $order->order_no,
                'amount' => $amount,
                'currency' => 'IDR',
                'description' => 'Pesanan UniSell '.$order->order_no,
                'invoice_duration' => 1800,
                'success_redirect_url' => url('/orders/'.$order->order_no),
            ]);

        if (! $response->successful() || ! $response->json('id')) {
            $msg = (string) ($response->json('message') ?? "HTTP {$response->status()}");
            throw new DomainException("Xendit error: {$msg}");
        }

        $invoiceUrl = (string) ($response->json('invoice_url') ?? '');

        return [
            'ref' => (string) $response->json('id'),
            'method' => $method,
            'amount' => $amount,
            'fee' => 0,
            'payment_url' => $invoiceUrl,
            'instructions' => [
                'method' => strtoupper($method),
                'ref' => (string) $response->json('id'),
                'checkout_url' => $invoiceUrl,
                'note' => 'Selesaikan pembayaran via halaman Xendit Invoice.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $callbackToken = trim((string) (($this->gateway->credentials ?? [])['callback_token'] ?? ''));
        if ($callbackToken === '') {
            return false;
        }

        return hash_equals($callbackToken, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $rawStatus = strtoupper((string) ($payload['status'] ?? 'PENDING'));
        $status = match ($rawStatus) {
            'PAID', 'SETTLED' => 'paid',
            'EXPIRED' => 'expired',
            default => 'pending',
        };

        return [
            'event_id' => 'xendit-'.($payload['id'] ?? uniqid()).'-'.$rawStatus,
            'payment_ref' => (string) ($payload['id'] ?? ''),
            'status' => $status,
            'amount' => (int) ($payload['paid_amount'] ?? $payload['amount'] ?? 0),
            'fee' => 0,
        ];
    }

    public function testConnection(): array
    {
        $secretKey = trim((string) (($this->gateway->credentials ?? [])['secret_key'] ?? ''));
        if ($secretKey === '') {
            return ['status' => 'degraded', 'message' => 'Secret API Key Xendit belum diisi.'];
        }

        $resp = Http::baseUrl('https://api.xendit.co')
            ->withBasicAuth($secretKey, '')
            ->timeout(12)
            ->acceptJson()
            ->get('/balance');

        if ($resp->successful()) {
            return ['status' => 'healthy', 'message' => 'Terhubung ke Xendit API.'];
        }

        return ['status' => 'degraded', 'message' => (string) ($resp->json('message') ?? "HTTP {$resp->status()}")];
    }
}

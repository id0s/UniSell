<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;

class DuitkuPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'duitku';
    }

    private function baseUrl(): string
    {
        return $this->gateway->is_sandbox
            ? 'https://sandbox.duitku.com/webapi'
            : 'https://passport.duitku.com/webapi';
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $creds = $this->gateway->credentials ?? [];
        $merchantCode = trim((string) ($creds['merchant_code'] ?? ''));
        $apiKey = trim((string) ($creds['api_key'] ?? ''));

        if ($merchantCode === '' || $apiKey === '') {
            throw new DomainException('Kredensial Duitku (Merchant Code & API Key) belum lengkap.');
        }

        $paymentMethod = match ($method) {
            'va' => (string) ($creds['va_channel'] ?? 'BR'),
            'ewallet' => (string) ($creds['ewallet_channel'] ?? 'OV'),
            default => (string) ($creds['qris_channel'] ?? 'SP'),
        };

        $amount = (int) $order->total;
        $signature = md5($merchantCode.$order->order_no.$amount.$apiKey);

        $response = Http::baseUrl($this->baseUrl())
            ->timeout(20)
            ->acceptJson()
            ->post('/api/merchant/v2/inquiry', [
                'merchantCode' => $merchantCode,
                'paymentAmount' => $amount,
                'paymentMethod' => $paymentMethod,
                'merchantOrderId' => $order->order_no,
                'productDetails' => 'Pesanan '.$order->order_no,
                'email' => $order->customer_email ?: 'customer@unisell.local',
                'customerVaName' => $order->customer_name ?: 'Pelanggan UniSell',
                'callbackUrl' => url('/api/v1/payments/webhook'),
                'returnUrl' => url('/orders/'.$order->order_no),
                'signature' => $signature,
                'expiryPeriod' => 30,
            ]);

        if (! $response->successful() || ($response->json('statusCode') !== '00')) {
            $msg = (string) ($response->json('statusMessage') ?? "HTTP {$response->status()}");
            throw new DomainException("Duitku error: {$msg}");
        }

        $data = $response->json() ?? [];

        return [
            'ref' => (string) ($data['reference'] ?? 'DTK-'.$order->order_no),
            'method' => $method,
            'amount' => $amount,
            'fee' => 0,
            'payment_url' => (string) ($data['paymentUrl'] ?? ''),
            'instructions' => [
                'method' => $paymentMethod,
                'ref' => (string) ($data['reference'] ?? ''),
                'va_number' => $data['vaNumber'] ?? null,
                'qr_string' => $data['qrString'] ?? null,
                'checkout_url' => $data['paymentUrl'] ?? null,
                'note' => 'Selesaikan pembayaran melalui halaman Duitku.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $creds = $this->gateway->credentials ?? [];
        $merchantCode = trim((string) ($creds['merchant_code'] ?? ''));
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        $payload = json_decode($rawBody, true) ?? [];
        if ($merchantCode === '' || $apiKey === '' || empty($payload['merchantOrderId'])) {
            return false;
        }
        $expected = md5($merchantCode.($payload['amount'] ?? '').($payload['merchantOrderId'] ?? '').$apiKey);

        return hash_equals($expected, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        $code = (string) ($payload['resultCode'] ?? '01');
        $status = $code === '00' ? 'paid' : 'failed';

        return [
            'event_id' => 'duitku-'.($payload['reference'] ?? uniqid()).'-'.$code,
            'payment_ref' => (string) ($payload['reference'] ?? ''),
            'status' => $status,
            'amount' => (int) ($payload['amount'] ?? 0),
            'fee' => 0,
        ];
    }

    public function testConnection(): array
    {
        $creds = $this->gateway->credentials ?? [];
        $merchantCode = trim((string) ($creds['merchant_code'] ?? ''));
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        if ($merchantCode === '' || $apiKey === '') {
            return ['status' => 'degraded', 'message' => 'Merchant Code & API Key Duitku belum diisi.'];
        }

        $datetime = now()->format('Y-m-d H:i:s');
        $sig = hash('sha256', $merchantCode.'10000'.$datetime.$apiKey);

        $resp = Http::baseUrl($this->baseUrl())
            ->timeout(12)
            ->acceptJson()
            ->post('/api/merchant/paymentmethod/getpaymentmethod', [
                'merchantcode' => $merchantCode,
                'amount' => 10000,
                'datetime' => $datetime,
                'signature' => $sig,
            ]);

        if ($resp->successful() && is_array($resp->json('paymentFee'))) {
            $count = count($resp->json('paymentFee'));
            return ['status' => 'healthy', 'message' => "Terhubung ke Duitku ({$count} metode tersedia)."];
        }

        return ['status' => 'degraded', 'message' => (string) ($resp->json('responseMessage') ?? "HTTP {$resp->status()}")];
    }
}

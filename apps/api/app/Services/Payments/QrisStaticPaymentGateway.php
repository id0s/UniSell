<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\Order;
use App\Models\PaymentGateway;
use App\Models\PaymentTransaction;
use DomainException;
use Illuminate\Support\Str;

/**
 * QRIS Statis (Shopee Partner / QRIS Pribadi) + Kode Unik + Notification Forwarder Webhook.
 * Fee 0%, tanpa scraping cookie â€” deteksi pembayaran otomatis via teks notifikasi HP Android.
 */
class QrisStaticPaymentGateway implements PaymentGatewayInterface
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    public function gatewayName(): string
    {
        return 'qris_static';
    }

    public function createPayment(Order $order, string $method = 'qris'): array
    {
        $creds = $this->gateway->credentials ?? [];
        $secret = trim((string) ($creds['forwarder_secret'] ?? ''));
        $qrisUrl = trim((string) ($creds['qris_image_url'] ?? ''));
        $qrisRaw = trim((string) ($creds['qris_raw_string'] ?? ''));
        $merchantName = trim((string) ($creds['merchant_name'] ?? 'UniSell Digital'));

        if ($secret === '' && $qrisUrl === '' && $qrisRaw === '') {
            throw new DomainException('Kredensial QRIS Statis belum dikonfigurasi di Admin Payment Gateways.');
        }

        $baseAmount = (int) $order->total;
        $uniqueCode = $this->pickUniqueCode($baseAmount);
        $exactAmount = $baseAmount + $uniqueCode;
        $ref = 'QRIS-'.strtoupper(Str::random(10));

        return [
            'ref' => $ref,
            'method' => 'qris',
            'amount' => $exactAmount,
            'fee' => 0,
            'payment_url' => '',
            'instructions' => [
                'method' => 'QRIS_STATIC',
                'ref' => $ref,
                'merchant_name' => $merchantName,
                'qris_image_url' => $qrisUrl !== '' ? $qrisUrl : null,
                'qris_raw_string' => $qrisRaw !== '' ? $qrisRaw : null,
                'base_amount' => $baseAmount,
                'unique_code' => $uniqueCode,
                'exact_amount' => $exactAmount,
                'note' => 'Scan QRIS dan masukkan nominal TEPAT Rp '.number_format($exactAmount, 0, ',', '.').' agar terverifikasi otomatis.',
            ],
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        if (! $signature) {
            return false;
        }
        $secret = trim((string) (($this->gateway->credentials ?? [])['forwarder_secret'] ?? ''));
        if ($secret === '') {
            return false;
        }

        // Accept either direct forwarder_secret or HMAC-SHA256(rawBody, forwarder_secret)
        if (hash_equals($secret, $signature)) {
            return true;
        }

        $hmac = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($hmac, $signature);
    }

    public function parseWebhook(array $payload): array
    {
        return [
            'event_id' => (string) ($payload['event_id'] ?? ('qris-static-'.Str::uuid()->toString())),
            'payment_ref' => (string) ($payload['payment_ref'] ?? ''),
            'status' => (string) ($payload['status'] ?? 'paid'),
            'amount' => (int) ($payload['amount'] ?? 0),
            'fee' => 0,
        ];
    }

    public function testConnection(): array
    {
        $creds = $this->gateway->credentials ?? [];
        $secret = trim((string) ($creds['forwarder_secret'] ?? ''));
        if ($secret === '') {
            return ['status' => 'degraded', 'message' => 'Isi Forwarder Secret Token agar notifikasi HP bisa diverifikasi.'];
        }

        return [
            'status' => 'healthy',
            'message' => 'Siap menerima notifikasi mutasi di POST /api/v1/payments/notification-forwarder.',
        ];
    }

    private function pickUniqueCode(int $baseAmount): int
    {
        $activeAmounts = PaymentTransaction::where('gateway', 'qris_static')
            ->where('status', PaymentTransaction::STATUS_PENDING)
            ->where('expires_at', '>', now())
            ->pluck('amount')
            ->all();

        for ($i = 0; $i < 40; $i++) {
            $code = random_int(1, 299);
            if (! in_array($baseAmount + $code, $activeAmounts, true)) {
                return $code;
            }
        }

        return random_int(300, 999);
    }

    /**
     * Extract integer IDR amount from Indonesian notification text (e.g. "Rp 26.237" or "Rp26,237.00").
     */
    public static function extractAmountFromText(string $text): ?int
    {
        // Match Rp / IDR followed by formatted digits
        if (preg_match('/(?:Rp\.?|IDR)\s*([0-9][0-9.,]*)/i', $text, $m)) {
            $raw = $m[1];
            // Strip trailing ,00 or .00 decimals if present
            $raw = preg_replace('/[,.]00$/', '', $raw);
            $digits = preg_replace('/[^0-9]/', '', (string) $raw);
            if ($digits !== '' && (int) $digits > 0) {
                return (int) $digits;
            }
        }

        return null;
    }
}

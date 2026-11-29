<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Models\PaymentGateway;
use Illuminate\Support\Facades\Schema;
use Throwable;

class PaymentGatewayManager
{
    public const CATALOG = [
        PaymentGateway::CODE_MOCK => [
            'name' => 'UniSell Sandbox (Lokal)',
            'description' => 'Mode simulasi pembayaran lokal tanpa uang asli untuk testing end-to-end.',
            'docs_url' => null,
            'fields' => [],
        ],
        PaymentGateway::CODE_TRIPAY => [
            'name' => 'Tripay',
            'description' => 'Populer untuk toko topup & PPOB Indonesia. Mendukung QRIS (0.7%), VA bank besar, dan e-wallet.',
            'docs_url' => 'https://tripay.co.id/developer',
            'fields' => [
                ['key' => 'merchant_code', 'label' => 'Merchant Code', 'secret' => false, 'placeholder' => 'T12345'],
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'DEV-... atau Production Key'],
                ['key' => 'private_key', 'label' => 'Private Key', 'secret' => true, 'placeholder' => 'Private Key untuk HMAC Signature'],
            ],
        ],
        PaymentGateway::CODE_DUITKU => [
            'name' => 'Duitku',
            'description' => 'Payment gateway perorangan & bisnis dengan dukungan QRIS, VA, dan e-wallet.',
            'docs_url' => 'https://docs.duitku.com',
            'fields' => [
                ['key' => 'merchant_code', 'label' => 'Merchant Code', 'secret' => false, 'placeholder' => 'D12345'],
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'Merchant API Key Duitku'],
            ],
        ],
        PaymentGateway::CODE_MIDTRANS => [
            'name' => 'Midtrans (Snap)',
            'description' => 'Gateway berskala besar dengan halaman checkout Snap (QRIS, GoPay, ShopeePay, VA).',
            'docs_url' => 'https://docs.midtrans.com',
            'fields' => [
                ['key' => 'server_key', 'label' => 'Server Key', 'secret' => true, 'placeholder' => 'SB-Mid-server-... atau Mid-server-...'],
                ['key' => 'client_key', 'label' => 'Client Key', 'secret' => false, 'placeholder' => 'SB-Mid-client-... atau Mid-client-...'],
            ],
        ],
        PaymentGateway::CODE_XENDIT => [
            'name' => 'Xendit (Invoice)',
            'description' => 'Invoice API modern dengan dukungan QRIS, VA, OVO, DANA, LinkAja, dan ShopeePay.',
            'docs_url' => 'https://developers.xendit.co',
            'fields' => [
                ['key' => 'secret_key', 'label' => 'Secret API Key', 'secret' => true, 'placeholder' => 'xnd_development_... atau xnd_production_...'],
                ['key' => 'callback_token', 'label' => 'Callback Verification Token', 'secret' => true, 'placeholder' => 'Token dari menu Webhooks Xendit'],
            ],
        ],
        PaymentGateway::CODE_SHOPEEPAY => [
            'name' => 'ShopeePay Partner (QRIS / OpenAPI)',
            'description' => 'Integrasi langsung ShopeePay Merchant / Partner OpenAPI untuk QRIS dinamis lintas bank & e-wallet.',
            'docs_url' => 'https://partner.shopeepay.co.id',
            'fields' => [
                ['key' => 'client_id', 'label' => 'Client ID (X-Airpay-ClientId)', 'secret' => false, 'placeholder' => 'Client ID dari ShopeePay Partner'],
                ['key' => 'client_secret', 'label' => 'Client Secret (HMAC Key)', 'secret' => true, 'placeholder' => 'Client Secret untuk signature X-Airpay-Req-H'],
                ['key' => 'merchant_ext_id', 'label' => 'Merchant Ext ID', 'secret' => false, 'placeholder' => 'ID Merchant eksternal'],
                ['key' => 'store_ext_id', 'label' => 'Store Ext ID', 'secret' => false, 'placeholder' => 'ID Cabang/Store eksternal'],
                ['key' => 'base_url', 'label' => 'Custom Base URL (Opsional)', 'secret' => false, 'placeholder' => 'Default: api.uat.wallet.airpay.co.id / api.wallet.airpay.co.id'],
            ],
        ],
        PaymentGateway::CODE_QRIS_STATIC => [
            'name' => 'QRIS Statis (Shopee Partner / Pribadi + Kode Unik)',
            'description' => 'Fee 0%! Gunakan QRIS Statis Shopee Partner milikmu + kode unik otomatis. Deteksi lunas otomatis lewat Notification Forwarder (MacroDroid/Tasker) ke POST /api/v1/payments/notification-forwarder.',
            'docs_url' => null,
            'fields' => [
                ['key' => 'merchant_name', 'label' => 'Nama Merchant di QRIS', 'secret' => false, 'placeholder' => 'UniSell Digital'],
                ['key' => 'qris_image_url', 'label' => 'URL Gambar QRIS Statis (opsional)', 'secret' => false, 'placeholder' => 'https://.../qris-shopee-partner.png'],
                ['key' => 'qris_raw_string', 'label' => 'String QRIS Statis EMVCo (opsional)', 'secret' => false, 'placeholder' => '00020101021126...'],
                ['key' => 'forwarder_secret', 'label' => 'Forwarder Secret Token (Header: X-Forwarder-Secret)', 'secret' => true, 'placeholder' => 'Buat token rahasia untuk MacroDroid / Tasker di HP'],
            ],
        ],
    ];

    public function ensureDefaultsExist(): void
    {
        foreach (self::CATALOG as $code => $meta) {
            PaymentGateway::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $meta['name'],
                    'is_active' => $code === PaymentGateway::CODE_MOCK && ! PaymentGateway::where('is_active', true)->exists(),
                    'is_sandbox' => true,
                    'fee_customer_va' => true,
                    'health_status' => $code === PaymentGateway::CODE_MOCK ? 'healthy' : 'unknown',
                    'health_message' => $code === PaymentGateway::CODE_MOCK ? 'Sandbox lokal siap digunakan.' : 'Belum dikonfigurasi.',
                ]
            );
        }
    }

    public function resolveActive(): PaymentGatewayInterface
    {
        try {
            if (! Schema::hasTable('payment_gateways')) {
                return new MockPaymentGateway();
            }

            $active = PaymentGateway::where('is_active', true)->first();
            if (! $active) {
                return new MockPaymentGateway();
            }

            return $this->driverFor($active);
        } catch (Throwable) {
            return new MockPaymentGateway();
        }
    }

    public function driverFor(PaymentGateway $gateway): PaymentGatewayInterface
    {
        return match ($gateway->code) {
            PaymentGateway::CODE_TRIPAY => new TripayPaymentGateway($gateway),
            PaymentGateway::CODE_DUITKU => new DuitkuPaymentGateway($gateway),
            PaymentGateway::CODE_MIDTRANS => new MidtransPaymentGateway($gateway),
            PaymentGateway::CODE_XENDIT => new XenditPaymentGateway($gateway),
            PaymentGateway::CODE_SHOPEEPAY => new ShopeePayPaymentGateway($gateway),
            PaymentGateway::CODE_QRIS_STATIC => new QrisStaticPaymentGateway($gateway),
            default => new MockPaymentGateway(),
        };
    }

    public function testConnection(PaymentGateway $gateway): array
    {
        if ($gateway->code === PaymentGateway::CODE_MOCK) {
            return ['status' => 'healthy', 'message' => 'Sandbox lokal aktif & siap digunakan.'];
        }

        $driver = $this->driverFor($gateway);
        if (method_exists($driver, 'testConnection')) {
            try {
                return $driver->testConnection();
            } catch (Throwable $e) {
                return ['status' => 'down', 'message' => 'Gagal menghubungi gateway: '.$e->getMessage()];
            }
        }

        return ['status' => 'unknown', 'message' => 'Driver tidak mendukung tes koneksi.'];
    }
}

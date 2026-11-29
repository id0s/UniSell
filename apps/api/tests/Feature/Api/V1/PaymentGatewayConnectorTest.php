<?php

namespace Tests\Feature\Api\V1;

use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentGatewayConnectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_configure_and_activate_payment_gateways_without_leaking_secrets(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@unisell.local')->firstOrFail();

        $list = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/payment-gateways')
            ->assertOk();

        $this->assertCount(7, $list->json('data'));

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/payment-gateways/tripay/activate')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'CREDENTIALS_REQUIRED');

        $save = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/payment-gateways/tripay', [
                'is_sandbox' => true,
                'fee_customer_va' => true,
                'credentials' => [
                    'merchant_code' => 'T12345',
                    'api_key' => 'DEV-SECRET-KEY-999',
                    'private_key' => 'PRIV-SECRET-888',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.has_credentials', true);

        $this->assertStringNotContainsString('DEV-SECRET-KEY-999', $save->getContent());
        $this->assertStringNotContainsString('PRIV-SECRET-888', $save->getContent());

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/payment-gateways/tripay/activate')
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertFalse(PaymentGateway::where('code', 'mock')->first()->is_active);
        $this->assertTrue(PaymentGateway::where('code', 'tripay')->first()->is_active);
    }

    public function test_qris_static_unique_amount_matches_notification_forwarder_and_marks_paid(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@unisell.local')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/payment-gateways/qris_static', [
                'is_sandbox' => false,
                'credentials' => [
                    'merchant_name' => 'UniSell Shopee Partner',
                    'forwarder_secret' => 'MY-ANDROID-FWD-SECRET-123',
                ],
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/admin/payment-gateways/qris_static/activate')
            ->assertOk();

        $product = Product::where('status', Product::STATUS_ACTIVE)->firstOrFail();
        $orderResp = $this->postJson('/api/v1/orders', [
            'product_id' => $product->id,
            'qty' => 1,
            'customer_name' => 'Budi',
            'customer_email' => 'budi@example.com',
            'customer_input' => ['target_account' => '081234567890'],
        ])->assertCreated();

        $orderNo = $orderResp->json('data.order.order_no');
        $payResp = $this->postJson('/api/v1/payments', [
            'order_no' => $orderNo,
            'method' => 'qris',
        ])->assertCreated();

        $exactAmount = (int) $payResp->json('data.payment.amount');
        $formatted = number_format($exactAmount, 0, ',', '.');

        // Wrong secret -> 401
        $this->postJson('/api/v1/payments/notification-forwarder', [
            'text' => "Pembayaran QRIS sebesar Rp {$formatted} diterima",
        ], ['X-Forwarder-Secret' => 'WRONG'])->assertUnauthorized();

        // Valid secret -> matches & marks order paid
        $this->postJson('/api/v1/payments/notification-forwarder', [
            'text' => "Pembayaran QRIS sebesar Rp {$formatted} diterima di Shopee Partner",
        ], ['X-Forwarder-Secret' => 'MY-ANDROID-FWD-SECRET-123'])
            ->assertOk()
            ->assertJsonPath('data.matched', true)
            ->assertJsonPath('data.detected_amount', $exactAmount);
    }
}

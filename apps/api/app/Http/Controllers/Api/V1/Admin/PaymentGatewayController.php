<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class PaymentGatewayController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayManager $manager,
    ) {}

    public function index(): JsonResponse
    {
        $this->manager->ensureDefaultsExist();
        $gateways = PaymentGateway::orderBy('id')->get();

        return response()->json([
            'data' => $gateways->map(fn (PaymentGateway $g) => $this->serialize($g)),
        ]);
    }

    public function update(Request $request, string $code): JsonResponse
    {
        $this->manager->ensureDefaultsExist();
        $gateway = PaymentGateway::where('code', $code)->firstOrFail();

        $validated = $request->validate([
            'is_sandbox' => ['sometimes', 'boolean'],
            'fee_customer_va' => ['sometimes', 'boolean'],
            'credentials' => ['nullable', 'array'],
        ]);

        $updates = [];
        if (array_key_exists('is_sandbox', $validated)) {
            $updates['is_sandbox'] = $validated['is_sandbox'];
        }
        if (array_key_exists('fee_customer_va', $validated)) {
            $updates['fee_customer_va'] = $validated['fee_customer_va'];
        }
        if (isset($validated['credentials']) && is_array($validated['credentials'])) {
            $existing = is_array($gateway->credentials) ? $gateway->credentials : [];
            foreach ($validated['credentials'] as $k => $v) {
                if (is_string($v) && trim($v) !== '') {
                    $existing[$k] = trim($v);
                }
            }
            $updates['credentials'] = $existing;
        }

        $gateway->update($updates);

        AuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'payment_gateway.updated',
            'subject_type' => PaymentGateway::class,
            'subject_id' => $gateway->id,
            'diff' => [
                'code' => $gateway->code,
                'is_sandbox' => $gateway->is_sandbox,
                'fee_customer_va' => $gateway->fee_customer_va,
                'credentials_updated' => ! empty($validated['credentials']),
            ],
        ]);

        return response()->json(['data' => $this->serialize($gateway->fresh())]);
    }

    public function activate(Request $request, string $code): JsonResponse
    {
        $this->manager->ensureDefaultsExist();
        $gateway = PaymentGateway::where('code', $code)->firstOrFail();

        if ($gateway->code !== PaymentGateway::CODE_MOCK && ! $gateway->hasCredentials()) {
            return response()->json([
                'error' => [
                    'code' => 'CREDENTIALS_REQUIRED',
                    'message' => "Simpan kredensial API {$gateway->name} terlebih dahulu sebelum mengaktifkan.",
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($gateway, $request) {
            PaymentGateway::query()->update(['is_active' => false]);
            $gateway->update(['is_active' => true]);

            AuditLog::create([
                'user_id' => $request->user()?->id,
                'action' => 'payment_gateway.activated',
                'subject_type' => PaymentGateway::class,
                'subject_id' => $gateway->id,
                'diff' => ['code' => $gateway->code, 'is_sandbox' => $gateway->is_sandbox],
            ]);
        });

        return response()->json(['data' => $this->serialize($gateway->fresh())]);
    }

    public function test(string $code): JsonResponse
    {
        $this->manager->ensureDefaultsExist();
        $gateway = PaymentGateway::where('code', $code)->firstOrFail();

        $res = $this->manager->testConnection($gateway);
        $gateway->update([
            'health_status' => $res['status'],
            'health_message' => $res['message'],
            'last_tested_at' => now(),
        ]);

        return response()->json(['data' => $this->serialize($gateway->fresh())]);
    }

    private function serialize(PaymentGateway $g): array
    {
        $meta = PaymentGatewayManager::CATALOG[$g->code] ?? [
            'name' => $g->name,
            'description' => '',
            'docs_url' => null,
            'fields' => [],
        ];

        $creds = is_array($g->credentials) ? $g->credentials : [];
        $configuredKeys = [];
        foreach ($creds as $k => $v) {
            if (is_string($v) && trim($v) !== '') {
                $configuredKeys[] = $k;
            }
        }

        return [
            'id' => $g->id,
            'code' => $g->code,
            'name' => $g->name,
            'description' => $meta['description'],
            'docs_url' => $meta['docs_url'],
            'fields' => $meta['fields'],
            'is_active' => (bool) $g->is_active,
            'is_sandbox' => (bool) $g->is_sandbox,
            'fee_customer_va' => (bool) $g->fee_customer_va,
            'has_credentials' => $g->hasCredentials(),
            'configured_fields' => $configuredKeys,
            'webhook_url' => url('/api/v1/payments/webhook'),
            'health_status' => $g->health_status,
            'health_message' => $g->health_message,
            'last_tested_at' => $g->last_tested_at?->toIso8601String(),
        ];
    }
}

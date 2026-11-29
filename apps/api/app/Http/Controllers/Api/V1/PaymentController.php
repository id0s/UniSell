<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGatewayInterface;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PaymentGateway;
use App\Services\Payments\MockPaymentGateway;
use App\Services\Payments\QrisStaticPaymentGateway;
use App\Services\Payments\PaymentWebhookService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly PaymentWebhookService $webhookService,
    ) {}

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_no' => ['required', 'string', 'exists:orders,order_no'],
            'method' => ['sometimes', 'in:qris,va,ewallet'],
        ]);

        $order = Order::where('order_no', $validated['order_no'])->firstOrFail();

        if ($order->status !== Order::STATUS_PENDING_PAYMENT) {
            return response()->json([
                'error' => [
                    'code' => 'ORDER_NOT_PAYABLE',
                    'message' => 'Pesanan tidak dalam status menunggu pembayaran.',
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $resp = $this->paymentGateway->createPayment($order, $validated['method'] ?? 'qris');

        $payment = PaymentTransaction::create([
            'order_id' => $order->id,
            'gateway' => $this->paymentGateway->gatewayName(),
            'ref' => $resp['ref'],
            'status' => PaymentTransaction::STATUS_PENDING,
            'amount' => $resp['amount'],
            'fee' => $resp['fee'],
            'expires_at' => $resp['expires_at'],
        ]);

        return response()->json([
            'data' => [
                'payment' => $payment,
                'instructions' => $resp['instructions'],
            ],
        ], Response::HTTP_CREATED);
    }

    public function webhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Webhook-Signature') ?? $request->header('X-Callback-Signature') ?? $request->header('x-callback-token') ?? $request->header('X-Airpay-Req-H') ?? (is_string($request->input('signature_key')) ? $request->input('signature_key') : (is_string($request->input('signature')) ? $request->input('signature') : null));
        $payload = $request->all();

        try {
            $result = $this->webhookService->handleWebhook($rawBody, $payload, $signature);
        } catch (DomainException $e) {
            return response()->json([
                'error' => [
                    'code' => 'WEBHOOK_REJECTED',
                    'message' => $e->getMessage(),
                ],
            ], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json(['data' => $result]);
    }

    /**
     * Local/testing sandbox helper so storefront users can simulate a signed payment webhook end-to-end.
     */
    public function simulateLocalPaid(Request $request): JsonResponse
    {
        if (! app()->environment(['local', 'testing'])) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Simulation endpoint is only available in local/testing environments.',
                ],
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'payment_ref' => ['required', 'string', 'exists:payment_transactions,ref'],
        ]);

        $payment = PaymentTransaction::where('ref', $validated['payment_ref'])->firstOrFail();

        $payload = [
            'event_id' => 'evt-sim-'.Str::uuid()->toString(),
            'payment_ref' => $payment->ref,
            'status' => 'paid',
            'amount' => (int) $payment->amount,
            'fee' => (int) $payment->fee,
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = MockPaymentGateway::signPayload($rawBody);

        $result = $this->webhookService->handleWebhook($rawBody, $payload, $signature);

        return response()->json(['data' => $result]);
    }

    /**
     * Endpoint for Android Notification Forwarder (MacroDroid / Tasker) to auto-confirm
     * QRIS Statis (Shopee Partner / personal QRIS) payments via unique amount matching.
     */
    public function notificationForwarder(Request $request): JsonResponse
    {
        $gateway = PaymentGateway::where('code', PaymentGateway::CODE_QRIS_STATIC)->first();
        $expectedSecret = trim((string) (($gateway?->credentials ?? [])['forwarder_secret'] ?? ''));

        $providedSecret = trim((string) (
            $request->header('X-Forwarder-Secret')
            ?? $request->input('secret')
            ?? ''
        ));

        if ($expectedSecret === '' || $providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHORIZED_FORWARDER',
                    'message' => 'X-Forwarder-Secret tidak valid atau belum dikonfigurasi.',
                ],
            ], Response::HTTP_UNAUTHORIZED);
        }

        $amount = $request->filled('amount')
            ? (int) preg_replace('/[^0-9]/', '', (string) $request->input('amount'))
            : null;

        if (! $amount || $amount <= 0) {
            $rawText = (string) ($request->input('text') ?? $request->input('message') ?? $request->input('body') ?? '');
            $amount = QrisStaticPaymentGateway::extractAmountFromText($rawText);
        }

        if (! $amount || $amount <= 0) {
            return response()->json([
                'error' => [
                    'code' => 'AMOUNT_NOT_FOUND',
                    'message' => 'Nominal Rp tidak ditemukan pada teks notifikasi.',
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $payment = PaymentTransaction::where('gateway', 'qris_static')
            ->where('status', PaymentTransaction::STATUS_PENDING)
            ->where('amount', $amount)
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        if (! $payment) {
            return response()->json([
                'data' => [
                    'matched' => false,
                    'detected_amount' => $amount,
                    'message' => 'Tidak ada pesanan pending dengan nominal tersebut.',
                ],
            ]);
        }

        $payload = [
            'event_id' => 'notif-'.$payment->ref.'-'.$amount,
            'payment_ref' => $payment->ref,
            'status' => 'paid',
            'amount' => $amount,
            'fee' => 0,
        ];
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

        $result = $this->webhookService->handleWebhook($rawBody, $payload, $expectedSecret);

        return response()->json([
            'data' => [
                'matched' => true,
                'detected_amount' => $amount,
                'payment_ref' => $payment->ref,
                'result' => $result,
            ],
        ]);
    }
}

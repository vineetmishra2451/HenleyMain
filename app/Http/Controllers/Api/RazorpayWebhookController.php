<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        private readonly RazorpayService $razorpay,
        private readonly CheckoutController $checkout,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if (! $this->razorpay->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('Razorpay webhook rejected due to invalid signature.');

            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        $data = json_decode($rawPayload, true);
        if (! is_array($data)) {
            return response()->json(['success' => false, 'message' => 'Invalid JSON payload.'], 400);
        }

        $event = (string) ($data['event'] ?? '');
        $paymentEntity = $data['payload']['payment']['entity'] ?? null;

        if (! is_array($paymentEntity)) {
            return response()->json(['success' => true, 'event' => $event, 'handled' => false]);
        }

        $gatewayOrderId = (string) ($paymentEntity['order_id'] ?? '');
        $gatewayPaymentId = (string) ($paymentEntity['id'] ?? '');

        if ($gatewayOrderId === '') {
            return response()->json(['success' => true, 'event' => $event, 'handled' => false]);
        }

        $payment = Payment::where('gateway_order_id', $gatewayOrderId)->first();
        if (! $payment) {
            return response()->json(['success' => true, 'event' => $event, 'handled' => false]);
        }

        $order = Order::withoutGlobalScopes()->find($payment->order_id);
        if (! $order) {
            return response()->json(['success' => true, 'event' => $event, 'handled' => false]);
        }

        if ($event === 'payment.captured' || $event === 'order.paid') {
            $this->checkout->settleVerifiedPayment(
                $order,
                $payment,
                $gatewayPaymentId,
                null,
                $paymentEntity
            );
        } elseif ($event === 'payment.failed') {
            if ($payment->status === PaymentStatus::PENDING) {
                $payment->update([
                    'gateway_payment_id' => $gatewayPaymentId ?: $payment->gateway_payment_id,
                    'status' => PaymentStatus::FAILED,
                    'payload' => array_merge($payment->payload ?? [], ['webhook_failed' => $paymentEntity]),
                ]);
                $order->update(['payment_status' => PaymentStatus::FAILED]);
            }
        } elseif ($event === 'refund.processed') {
            $payment->update([
                'status' => PaymentStatus::REFUNDED,
                'payload' => array_merge($payment->payload ?? [], ['webhook_refund' => $data['payload']['refund']['entity'] ?? []]),
            ]);
            $order->update(['payment_status' => PaymentStatus::REFUNDED]);
        }

        return response()->json([
            'success' => true,
            'event' => $event,
            'handled' => true,
        ]);
    }
}

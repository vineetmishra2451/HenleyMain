<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Razorpay\Api\Api;
use RuntimeException;

class RazorpayService
{
    private function getSettingValue(string $key): ?string
    {
        try {
            $value = Setting::query()->where('key', $key)->value('value');

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function sanitizeCredential(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $lower = strtolower($trimmed);
        if (str_contains($lower, 'placeholder') || str_contains($lower, 'your_key')) {
            return null;
        }

        return $trimmed;
    }

    public function getKeyId(): ?string
    {
        $fromDb = $this->sanitizeCredential($this->getSettingValue('razorpay_key_id'));
        if ($fromDb !== null) {
            return $fromDb;
        }

        return $this->sanitizeCredential((string) config('services.razorpay.key_id', ''));
    }

    public function getKeySecret(): ?string
    {
        $fromDb = $this->sanitizeCredential($this->getSettingValue('razorpay_key_secret'));
        if ($fromDb !== null) {
            return $fromDb;
        }

        return $this->sanitizeCredential((string) config('services.razorpay.key_secret', ''));
    }

    public function getWebhookSecret(): ?string
    {
        $fromDb = $this->sanitizeCredential($this->getSettingValue('razorpay_webhook_secret'));
        if ($fromDb !== null) {
            return $fromDb;
        }

        return $this->sanitizeCredential((string) config('services.razorpay.webhook_secret', ''));
    }

    public function isConfigured(): bool
    {
        return $this->getKeyId() !== null && $this->getKeySecret() !== null;
    }

    public function isCodEnabled(): bool
    {
        $raw = $this->getSettingValue('cod_enabled');
        if ($raw === null) {
            return true;
        }

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public function getMode(): string
    {
        $keyId = $this->getKeyId();
        if ($keyId === null) {
            return 'unconfigured';
        }

        if (str_starts_with($keyId, 'rzp_live_')) {
            return 'live';
        }

        if (str_starts_with($keyId, 'rzp_test_')) {
            return 'test';
        }

        return 'custom';
    }

    /**
     * Safe public configuration exposed to storefront clients (never exposes secrets).
     *
     * @return array{
     *     configured: bool,
     *     mode: string,
     *     key_id: string|null,
     *     cod_enabled: bool,
     *     currency: string,
     *     store_name: string
     * }
     */
    public function getPublicConfig(): array
    {
        return [
            'configured' => $this->isConfigured(),
            'mode' => $this->getMode(),
            'key_id' => $this->isConfigured() ? $this->getKeyId() : null,
            'cod_enabled' => $this->isCodEnabled(),
            'currency' => $this->getSettingValue('currency_code') ?? (string) config('app.currency', 'INR'),
            'store_name' => $this->getSettingValue('store_name') ?? (string) config('app.name', 'Henley'),
        ];
    }

    /**
     * Create a Razorpay order via the official Razorpay PHP SDK.
     *
     * @return array{
     *     id: string,
     *     amount: int,
     *     currency: string,
     *     receipt: string,
     *     status: string
     * }
     */
    public function createGatewayOrder(Order $order): array
    {
        $keyId = $this->getKeyId();
        $keySecret = $this->getKeySecret();

        if (! $keyId || ! $keySecret) {
            throw new RuntimeException(
                'Razorpay API credentials are not configured. Add your Razorpay Key ID and Key Secret in Admin Panel → Platform Settings → Payment (or .env).'
            );
        }

        $amountPaise = (int) round((float) $order->grand_total * 100);
        if ($amountPaise < 100) {
            throw new RuntimeException('Minimum payable amount for Razorpay checkout is ₹1.00 (100 paise).');
        }

        $api = new Api($keyId, $keySecret);
        $razorpayOrder = $api->order->create([
            'receipt' => $order->order_number,
            'amount' => $amountPaise,
            'currency' => $order->currency ?: 'INR',
            'payment_capture' => 1,
            'notes' => [
                'order_number' => $order->order_number,
                'order_id' => (string) $order->id,
                'customer_email' => (string) ($order->customer_snapshot['email'] ?? ''),
            ],
        ]);

        return [
            'id' => (string) $razorpayOrder['id'],
            'amount' => (int) $razorpayOrder['amount'],
            'currency' => (string) $razorpayOrder['currency'],
            'receipt' => (string) ($razorpayOrder['receipt'] ?? $order->order_number),
            'status' => (string) ($razorpayOrder['status'] ?? 'created'),
        ];
    }

    /**
     * Verify Checkout payment callback signature using Razorpay HMAC-SHA256 specification.
     */
    public function verifyPaymentSignature(
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $razorpaySignature
    ): bool {
        $secret = $this->getKeySecret();
        if (! $secret || $razorpayOrderId === '' || $razorpayPaymentId === '' || $razorpaySignature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', "{$razorpayOrderId}|{$razorpayPaymentId}", $secret);

        return hash_equals($expected, $razorpaySignature);
    }

    /**
     * Verify Razorpay Webhook X-Razorpay-Signature header against raw JSON payload.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $webhookSecret = $this->getWebhookSecret();
        if (! $webhookSecret || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * Optionally fetch payment details (method: upi/card/netbanking, status) from Razorpay API.
     *
     * @return array<string, mixed>|null
     */
    public function fetchPayment(string $paymentId): ?array
    {
        $keyId = $this->getKeyId();
        $keySecret = $this->getKeySecret();

        if (! $keyId || ! $keySecret || $paymentId === '') {
            return null;
        }

        try {
            $api = new Api($keyId, $keySecret);
            $payment = $api->payment->fetch($paymentId);

            return $payment->toArray();
        } catch (\Throwable) {
            return null;
        }
    }
}

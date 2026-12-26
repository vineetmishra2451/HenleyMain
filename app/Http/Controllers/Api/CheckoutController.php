<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AddressType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementReason;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PostalLocationService;
use App\Services\RazorpayService;
use App\Services\ReferralProgramService;
use App\Services\RewardProgramService;
use App\Support\IndianStates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly RazorpayService $razorpay,
        private readonly PostalLocationService $locationService,
        private readonly ReferralProgramService $referralService,
    ) {}

    private function settingFloat(string $key, float $default): float
    {
        try {
            $val = Setting::query()->where('key', $key)->value('value');

            return $val !== null && is_numeric($val) ? (float) $val : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    private function settingString(string $key, string $default): string
    {
        try {
            $val = Setting::query()->where('key', $key)->value('value');

            return is_string($val) && trim($val) !== '' ? trim($val) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    public function config(): JsonResponse
    {
        $freeThresholdPaise = $this->settingFloat('free_shipping_threshold_paise', 150000);
        $standardShippingPaise = $this->settingFloat('standard_shipping_rate_paise', 9000);
        $gstRatePercent = $this->settingFloat('default_gst_rate_percent', 5.0);

        return response()->json([
            'store' => [
                'name' => $this->settingString('store_name', 'Henley Botanical Reserve'),
                'tagline' => $this->settingString('brand_tagline', 'Pure leaf. Pure intent.'),
                'support_email' => $this->settingString('contact_email', 'concierge@henleytea.com'),
                'support_phone' => $this->settingString('contact_phone', '+91 800 436539'),
                'currency' => $this->settingString('currency_code', 'INR'),
                'currency_symbol' => $this->settingString('currency_symbol', '₹'),
            ],
            'shipping' => [
                'free_threshold_inr' => round($freeThresholdPaise / 100, 2),
                'standard_rate_inr' => round($standardShippingPaise / 100, 2),
            ],
            'tax' => [
                'gst_rate_percent' => $gstRatePercent,
                'mode' => $this->settingString('tax_calculation_mode', 'exclusive'),
            ],
            'razorpay' => $this->razorpay->getPublicConfig(),
        ]);
    }

    public function createOrder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer.name' => ['required', 'string', 'min:2', 'max:120'],
            'customer.email' => ['required', 'email:rfc', 'max:190'],
            'customer.phone' => ['required', 'string', 'min:7', 'max:25'],
            'shipping.line_1' => ['required', 'string', 'min:4', 'max:255'],
            'shipping.line_2' => ['nullable', 'string', 'max:255'],
            'shipping.city' => ['required', 'string', 'min:2', 'max:100'],
            'shipping.state' => ['nullable', 'string', 'max:100'],
            'shipping.pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            'payment_method' => ['required', 'in:razorpay,upi,card,netbanking,cod'],
            'referral_code' => ['nullable', 'string', 'max:40'],
            'use_wallet_credit' => ['nullable', 'boolean'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'b2b.is_b2b' => ['nullable', 'boolean'],
            'b2b.business_name' => ['nullable', 'required_if:b2b.is_b2b,true', 'string', 'min:2', 'max:180'],
            'b2b.gstin' => [
                'nullable',
                'required_if:b2b.is_b2b,true',
                'string',
                'size:15',
                'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/i',
            ],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'string', 'max:120'],
            'items.*.name' => ['required', 'string', 'max:180'],
            'items.*.variant' => ['nullable', 'string', 'max:120'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.unit_price' => ['required', 'numeric', 'min:1'],
        ]);

        // 1. Cross-check delivery PIN against live PostalLocationService & Admin blocklist
        $pincodeCheck = $this->locationService->checkPincode($validated['shipping']['pincode']);
        if (! $pincodeCheck['serviceable']) {
            return response()->json([
                'success' => false,
                'message' => $pincodeCheck['message'],
            ], 422);
        }

        $requestedMethod = $validated['payment_method'];
        $isCod = $requestedMethod === 'cod';

        if ($isCod) {
            if (! $this->razorpay->isCodEnabled()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cash on Delivery is currently disabled. Please complete payment online via Razorpay.',
                ], 422);
            }
            if (! $pincodeCheck['cod_available']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cash on Delivery is unavailable for this PIN code. Please use online payment via Razorpay.',
                ], 422);
            }
        }

        // Resolve authenticated user if Bearer token present
        $authUser = null;
        if ($bearer = $request->bearerToken()) {
            $authUser = User::findByApiToken($bearer);
        }

        // 2. Resolve authoritative line items against PostgreSQL catalog where matched
        $resolvedLines = [];
        $subtotal = 0.0;

        foreach ($validated['items'] as $rawItem) {
            $qty = (int) $rawItem['quantity'];
            $slugOrId = (string) $rawItem['id'];
            $variantLabel = trim((string) ($rawItem['variant'] ?? 'Standard'));

            $product = Product::withoutGlobalScopes()
                ->with('variants')
                ->where('slug', $slugOrId)
                ->orWhereRaw('LOWER(name) = ?', [strtolower($rawItem['name'])])
                ->first();

            $variant = null;
            if ($product) {
                $variant = $product->variants->first(
                    fn ($v): bool => strtolower((string) $v->option_label) === strtolower($variantLabel)
                ) ?? $product->variants->first();
            }

            // Use authoritative DB variant/product price when found, otherwise validated storefront price
            $unitPrice = $variant && (float) $variant->price > 0
                ? (float) $variant->price
                : ($product && (float) $product->base_price > 0
                    ? (float) $product->base_price
                    : (float) $rawItem['unit_price']);

            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;

            $resolvedLines[] = [
                'product_id' => $product?->id,
                'product_variant_id' => $variant?->id,
                'vendor_id' => $product?->vendor_id,
                'product_name' => $product?->name ?? $rawItem['name'],
                'variant_label' => $variant?->option_label ?? $variantLabel,
                'sku' => $variant?->sku ?? ('HNL-' . strtoupper(Str::slug($slugOrId))),
                'unit_price' => $unitPrice,
                'quantity' => $qty,
                'line_total' => $lineTotal,
                'gst_rate' => ($product && $product->tax_rate_percent !== null) ? (float) $product->tax_rate_percent : null,
            ];
        }

        $subtotal = round($subtotal, 2);

        // 3. Validate optional referral code server-side
        $referralDiscount = 0.0;
        $appliedReferralCode = null;
        $referralInput = trim((string) ($validated['referral_code'] ?? ''));

        if ($referralInput !== '') {
            $refValidation = $this->referralService->validateCode($referralInput, $subtotal, $authUser?->id);
            if (! $refValidation['valid']) {
                return response()->json([
                    'success' => false,
                    'message' => $refValidation['message'],
                ], 422);
            }
            $referralDiscount = (float) $refValidation['discount_amount'];
            $appliedReferralCode = $refValidation['code'];
        }

        // 4. Compute shipping & product-wise GST using Admin Platform Settings
        $freeThresholdInr = round($this->settingFloat('free_shipping_threshold_paise', 150000) / 100, 2);
        $standardShippingInr = round($this->settingFloat('standard_shipping_rate_paise', 9000) / 100, 2);
        $defaultGstPercent = $this->settingFloat('default_gst_rate_percent', 5.0);
        $taxMode = $this->settingString('tax_calculation_mode', 'exclusive');

        $discountedSubtotal = max(0.0, round($subtotal - $referralDiscount, 2));
        $shippingAmount = ($discountedSubtotal >= $freeThresholdInr || $discountedSubtotal <= 0)
            ? 0.0
            : $standardShippingInr;

        $taxAmount = 0.0;
        $safeSubtotal = max(0.01, $subtotal);
        foreach ($resolvedLines as &$line) {
            $rate = $line['gst_rate'] ?? $defaultGstPercent;
            $lineShareDiscount = round($referralDiscount * ($line['line_total'] / $safeSubtotal), 2);
            $netLine = max(0.0, round($line['line_total'] - $lineShareDiscount, 2));
            if ($taxMode === 'inclusive' && $rate > 0) {
                $base = round($netLine / (1 + ($rate / 100)), 2);
                $lineTax = round($netLine - $base, 2);
            } else {
                $lineTax = round($netLine * ($rate / 100), 2);
            }
            $line['line_tax'] = $lineTax;
            $taxAmount = round($taxAmount + $lineTax, 2);
        }
        unset($line);

        $preWalletTotal = $taxMode === 'inclusive'
            ? round($discountedSubtotal + $shippingAmount, 2)
            : round($discountedSubtotal + $shippingAmount + $taxAmount, 2);

        $buyerGstin = strtoupper(trim((string) ($validated['b2b']['gstin'] ?? '')));
        $buyerBusinessName = trim((string) ($validated['b2b']['business_name'] ?? ''));
        $isB2b = (bool) ($validated['b2b']['is_b2b'] ?? false) && $buyerGstin !== '' && IndianStates::isValidGstin($buyerGstin);

        $useWallet = (bool) ($validated['use_wallet_credit'] ?? false);

        // Check Razorpay readiness BEFORE creating DB order if online payment is required
        $estimatedWalletCredit = ($useWallet && $authUser)
            ? min((float) $authUser->wallet_balance, $preWalletTotal)
            : 0.0;
        $estimatedPayable = max(0.0, round($preWalletTotal - $estimatedWalletCredit, 2));

        if (! $isCod && $estimatedPayable > 0 && ! $this->razorpay->isConfigured()) {
            return response()->json([
                'success' => false,
                'code' => 'RAZORPAY_NOT_CONFIGURED',
                'message' => 'Razorpay payment gateway credentials are not yet configured. Please add your Razorpay Key ID & Key Secret in Admin Panel → Platform Settings → Payment (or choose Cash on Delivery).',
            ], 503);
        }

        // 5. Persist Order, OrderItems, Payment inside transaction with pessimistic locking
        try {
            $result = DB::transaction(function () use (
                $validated,
                $pincodeCheck,
                $authUser,
                $resolvedLines,
                $subtotal,
                $referralDiscount,
                $appliedReferralCode,
                $shippingAmount,
                $taxAmount,
                $preWalletTotal,
                $useWallet,
                $isCod,
                $requestedMethod,
                $buyerBusinessName,
                $buyerGstin,
                $isB2b
            ): array {
                $customerId = null;
                $walletCreditApplied = 0.0;

                if ($authUser) {
                    $lockedUser = User::where('id', $authUser->id)->lockForUpdate()->first();
                    $customer = Customer::firstOrCreate(['user_id' => $authUser->id]);
                    $customerId = $customer->id;

                    if ($useWallet && $lockedUser && (float) $lockedUser->wallet_balance > 0) {
                        $walletCreditApplied = min((float) $lockedUser->wallet_balance, $preWalletTotal);
                    }
                }

                $totalDiscount = round($referralDiscount + $walletCreditApplied, 2);
                $grandTotal = max(0.0, round($preWalletTotal - $walletCreditApplied, 2));

                $orderNumber = 'HNL-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
                while (Order::withoutGlobalScopes()->where('order_number', $orderNumber)->exists()) {
                    $orderNumber = 'HNL-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
                }

                $shippingSnapshot = [
                    'recipient_name' => trim($validated['customer']['name']),
                    'phone' => trim($validated['customer']['phone']),
                    'line_1' => trim($validated['shipping']['line_1']),
                    'line_2' => trim((string) ($validated['shipping']['line_2'] ?? '')),
                    'city' => trim($validated['shipping']['city']),
                    'state' => trim((string) ($validated['shipping']['state'] ?? $pincodeCheck['state'] ?? 'India')),
                    'pincode' => $validated['shipping']['pincode'],
                    'country' => 'IN',
                    'delivery_estimate' => $pincodeCheck['delivery_estimate'],
                ];

                $customerSnapshot = [
                    'name' => trim($validated['customer']['name']),
                    'email' => strtolower(trim($validated['customer']['email'])),
                    'phone' => trim($validated['customer']['phone']),
                    'buyer_business_name' => $buyerBusinessName ?: null,
                    'buyer_gstin' => $isB2b ? $buyerGstin : null,
                    'is_b2b' => $isB2b,
                    'referral_code_applied' => $appliedReferralCode,
                    'wallet_credit_applied' => $walletCreditApplied,
                ];

                $fullyPaidByWallet = ! $isCod && $grandTotal <= 0;

                $order = Order::create([
                    'order_number' => $orderNumber,
                    'user_id' => $authUser?->id,
                    'customer_id' => $customerId,
                    'customer_snapshot' => $customerSnapshot,
                    'buyer_business_name' => $buyerBusinessName ?: null,
                    'buyer_gstin' => $isB2b ? $buyerGstin : null,
                    'is_b2b' => $isB2b,
                    'shipping_address' => $shippingSnapshot,
                    'billing_address' => $shippingSnapshot,
                    'subtotal' => $subtotal,
                    'discount_amount' => $totalDiscount,
                    'tax_amount' => $taxAmount,
                    'shipping_amount' => $shippingAmount,
                    'grand_total' => $grandTotal,
                    'status' => ($isCod || $fullyPaidByWallet) ? OrderStatus::CONFIRMED : OrderStatus::PENDING,
                    'payment_status' => $fullyPaidByWallet ? PaymentStatus::CAPTURED : PaymentStatus::PENDING,
                    'currency' => 'INR',
                    'placed_at' => now(),
                    'customer_notes' => $validated['customer_notes'] ?? null,
                ]);

                foreach ($resolvedLines as $line) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $line['product_id'],
                        'product_variant_id' => $line['product_variant_id'],
                        'vendor_id' => $line['vendor_id'],
                        'product_name' => $line['product_name'],
                        'variant_label' => $line['variant_label'],
                        'sku' => $line['sku'],
                        'unit_price' => $line['unit_price'],
                        'quantity' => $line['quantity'],
                        'line_tax' => $line['line_tax'] ?? 0.00,
                        'line_discount' => 0.00,
                        'line_total' => $line['line_total'],
                    ]);
                }

                // Save shipping address to authenticated customer's address book if none exists
                if ($authUser && $customerId && ! Address::where('user_id', $authUser->id)->exists()) {
                    Address::create([
                        'user_id' => $authUser->id,
                        'customer_id' => $customerId,
                        'recipient_name' => $shippingSnapshot['recipient_name'],
                        'phone' => $shippingSnapshot['phone'],
                        'line_1' => $shippingSnapshot['line_1'],
                        'line_2' => $shippingSnapshot['line_2'] ?: null,
                        'city' => $shippingSnapshot['city'],
                        'state' => $shippingSnapshot['state'],
                        'pincode' => $shippingSnapshot['pincode'],
                        'country' => 'IN',
                        'type' => AddressType::HOME,
                        'is_default_shipping' => true,
                        'is_default_billing' => true,
                    ]);
                }

                $paymentNumber = 'PAY-' . now()->format('Y') . '-' . strtoupper(Str::random(6));

                if ($isCod || $fullyPaidByWallet) {
                    if ($walletCreditApplied > 0 && $authUser) {
                        $authUser->fresh()->debitWallet(
                            $walletCreditApplied,
                            "Store credit applied to Order {$order->order_number}",
                            $order->order_number
                        );
                    }

                    $this->deductInventoryForOrder($order, $authUser?->id);

                    $payment = Payment::create([
                        'order_id' => $order->id,
                        'payment_number' => $paymentNumber,
                        'gateway' => $fullyPaidByWallet ? 'wallet' : 'cod',
                        'amount' => $grandTotal,
                        'currency' => 'INR',
                        'status' => $fullyPaidByWallet ? PaymentStatus::CAPTURED : PaymentStatus::PENDING,
                        'payment_method' => $fullyPaidByWallet ? 'wallet' : 'cod',
                        'captured_at' => $fullyPaidByWallet ? now() : null,
                    ]);

                    if ($appliedReferralCode) {
                        try {
                            $this->referralService->recordReferralOrder(
                                $appliedReferralCode,
                                $subtotal,
                                $order->id,
                                $authUser?->id
                            );
                        } catch (\Throwable) {
                            // Referral recording should not roll back a valid order
                        }
                    }

                    return [
                        'order' => $order,
                        'payment' => $payment,
                        'razorpay' => null,
                    ];
                }

                // Online Razorpay payment: create Razorpay gateway order
                $rzpOrder = $this->razorpay->createGatewayOrder($order);

                $payment = Payment::create([
                    'order_id' => $order->id,
                    'payment_number' => $paymentNumber,
                    'gateway' => 'razorpay',
                    'gateway_order_id' => $rzpOrder['id'],
                    'amount' => $grandTotal,
                    'currency' => $rzpOrder['currency'],
                    'status' => PaymentStatus::PENDING,
                    'payment_method' => $requestedMethod === 'razorpay' ? null : $requestedMethod,
                    'payload' => ['razorpay_order' => $rzpOrder],
                ]);

                return [
                    'order' => $order,
                    'payment' => $payment,
                    'razorpay' => [
                        'key_id' => $this->razorpay->getKeyId(),
                        'mode' => $this->razorpay->getMode(),
                        'order_id' => $rzpOrder['id'],
                        'amount' => $rzpOrder['amount'],
                        'currency' => $rzpOrder['currency'],
                        'name' => $this->settingString('store_name', 'Henley Botanical Reserve'),
                        'description' => "Order {$order->order_number}",
                        'prefill' => [
                            'name' => $customerSnapshot['name'],
                            'email' => $customerSnapshot['email'],
                            'contact' => $customerSnapshot['phone'],
                        ],
                        'preferred_method' => $requestedMethod === 'razorpay' ? null : $requestedMethod,
                    ],
                ];
            });
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 502);
        }

        /** @var Order $order */
        $order = $result['order'];

        $generatedInvoices = [];
        if ($result['razorpay'] === null) {
            $generatedInvoices = $this->tryAutoGenerateInvoices($order);
            try {
                app(RewardProgramService::class)->awardForCustomerOrder($order);
            } catch (\Throwable $e) {
                Log::warning('Customer reward points award skipped on COD/wallet order', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success' => true,
            'requires_payment' => $result['razorpay'] !== null,
            'order' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'paymentStatus' => $order->payment_status->value,
                'isB2b' => (bool) $order->is_b2b,
                'buyerBusinessName' => $order->buyer_business_name,
                'buyerGstin' => $order->buyer_gstin,
                'subtotal' => (float) $order->subtotal,
                'discountAmount' => (float) $order->discount_amount,
                'shippingAmount' => (float) $order->shipping_amount,
                'taxAmount' => (float) $order->tax_amount,
                'grandTotal' => (float) $order->grand_total,
                'invoices' => $generatedInvoices,
            ],
            'razorpay' => $result['razorpay'],
        ], 201);
    }

    public function verifyPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        if (! $this->razorpay->verifyPaymentSignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        )) {
            return response()->json([
                'success' => false,
                'message' => 'Payment signature verification failed. Please contact support if funds were debited.',
            ], 422);
        }

        $order = Order::withoutGlobalScopes()
            ->where('order_number', $validated['order_number'])
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order record not found.',
            ], 404);
        }

        $payment = Payment::where('order_id', $order->id)
            ->where('gateway_order_id', $validated['razorpay_order_id'])
            ->first();

        if (! $payment) {
            return response()->json([
                'success' => false,
                'message' => 'Matching Razorpay payment session not found for this order.',
            ], 404);
        }

        $gatewayPaymentData = $this->razorpay->fetchPayment($validated['razorpay_payment_id']);
        $this->settleVerifiedPayment(
            $order,
            $payment,
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature'],
            $gatewayPaymentData
        );

        $order->refresh()->load('invoices');

        return response()->json([
            'success' => true,
            'message' => 'Payment verified and order confirmed.',
            'order' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'paymentStatus' => $order->payment_status->value,
                'paymentId' => $validated['razorpay_payment_id'],
                'grandTotal' => (float) $order->grand_total,
                'invoices' => $order->invoices->map(fn ($inv): array => [
                    'id' => $inv->id,
                    'invoiceNumber' => $inv->invoice_number,
                    'invoiceType' => $inv->invoice_type->value,
                    'grandTotal' => (float) $inv->grand_total,
                    'pdfPath' => "/api/account/invoices/{$inv->id}/pdf",
                    'printPath' => "/api/account/invoices/{$inv->id}/print",
                ])->values()->all(),
            ],
        ]);
    }

    public function paymentFailed(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string'],
            'razorpay_order_id' => ['nullable', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $order = Order::withoutGlobalScopes()
            ->where('order_number', $validated['order_number'])
            ->first();

        if ($order && $order->payment_status === PaymentStatus::PENDING) {
            $payment = Payment::where('order_id', $order->id)
                ->when($validated['razorpay_order_id'] ?? null, fn ($q, $id) => $q->where('gateway_order_id', $id))
                ->latest('id')
                ->first();

            if ($payment && $payment->status === PaymentStatus::PENDING) {
                $payment->update([
                    'status' => PaymentStatus::FAILED,
                    'payload' => array_merge($payment->payload ?? [], [
                        'failure_reason' => $validated['reason'] ?? 'Checkout dismissed or failed',
                    ]),
                ]);
            }

            $order->update([
                'payment_status' => PaymentStatus::FAILED,
            ]);
        }

        return response()->json(['success' => true]);
    }

    public function trackOrder(Request $request): JsonResponse
    {
        $orderNumber = strtoupper(trim((string) $request->query('order_number', '')));
        $contact = strtolower(trim((string) $request->query('contact', '')));

        if ($orderNumber === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please enter an order number to track.',
            ], 422);
        }

        $order = Order::withoutGlobalScopes()
            ->with(['items', 'shipments', 'payments'])
            ->whereRaw('UPPER(order_number) = ?', [$orderNumber])
            ->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => "No consignment found with order number {$orderNumber}.",
            ], 404);
        }

        // If contact info provided, verify match against email or phone digits
        if ($contact !== '') {
            $snapEmail = strtolower((string) ($order->customer_snapshot['email'] ?? ''));
            $snapPhoneDigits = preg_replace('/\D/', '', (string) ($order->customer_snapshot['phone'] ?? '')) ?: '';
            $queryDigits = preg_replace('/\D/', '', $contact) ?: '';

            $emailMatch = $snapEmail !== '' && $snapEmail === $contact;
            $phoneMatch = $queryDigits !== '' && $snapPhoneDigits !== '' && str_ends_with($snapPhoneDigits, $queryDigits);

            if (! $emailMatch && ! $phoneMatch) {
                return response()->json([
                    'success' => false,
                    'message' => 'The mobile number or email does not match this order record.',
                ], 404);
            }
        }

        $shipment = $order->shipments->first();
        $payment = $order->payments->first();
        $shipping = $order->shipping_address ?? [];

        return response()->json([
            'success' => true,
            'order' => [
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'paymentStatus' => $order->payment_status->value,
                'paymentStatusLabel' => $order->payment_status->label(),
                'paymentGateway' => $payment?->gateway,
                'placedAt' => $order->placed_at?->format('F j, Y · g:i A'),
                'subtotal' => (float) $order->subtotal,
                'discountAmount' => (float) $order->discount_amount,
                'shippingAmount' => (float) $order->shipping_amount,
                'taxAmount' => (float) $order->tax_amount,
                'grandTotal' => (float) $order->grand_total,
                'shippingAddress' => $shipping,
                'shipment' => $shipment ? [
                    'shipmentNumber' => $shipment->shipment_number,
                    'courierName' => $shipment->courier_name,
                    'trackingNumber' => $shipment->tracking_number,
                    'trackingUrl' => $shipment->tracking_url,
                    'status' => $shipment->status->value,
                    'shippedAt' => $shipment->shipped_at?->format('F j, Y · g:i A'),
                    'deliveredAt' => $shipment->delivered_at?->format('F j, Y · g:i A'),
                ] : null,
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'id' => (string) $item->id,
                    'name' => $item->product_name,
                    'variant' => $item->variant_label,
                    'quantity' => $item->quantity,
                    'unitPrice' => (float) $item->unit_price,
                    'lineTotal' => (float) $item->line_total,
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * Atomically settle a verified Razorpay payment (shared with webhook handler for idempotency).
     *
     * @param  array<string, mixed>|null  $gatewayPaymentData
     */
    public function settleVerifiedPayment(
        Order $order,
        Payment $payment,
        string $razorpayPaymentId,
        ?string $razorpaySignature = null,
        ?array $gatewayPaymentData = null
    ): void {
        DB::transaction(function () use ($order, $payment, $razorpayPaymentId, $razorpaySignature, $gatewayPaymentData): void {
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->status === PaymentStatus::CAPTURED) {
                return;
            }

            $lockedOrder = Order::withoutGlobalScopes()->where('id', $order->id)->lockForUpdate()->firstOrFail();

            $method = is_array($gatewayPaymentData) && ! empty($gatewayPaymentData['method'])
                ? (string) $gatewayPaymentData['method']
                : ($lockedPayment->payment_method ?? 'razorpay');

            $lockedPayment->update([
                'gateway_payment_id' => $razorpayPaymentId,
                'gateway_signature' => $razorpaySignature ?? $lockedPayment->gateway_signature,
                'status' => PaymentStatus::CAPTURED,
                'payment_method' => $method,
                'captured_at' => now(),
                'payload' => array_merge($lockedPayment->payload ?? [], [
                    'verified_payment' => $gatewayPaymentData,
                ]),
            ]);

            $lockedOrder->update([
                'status' => OrderStatus::CONFIRMED,
                'payment_status' => PaymentStatus::CAPTURED,
            ]);

            // Debit wallet credit if applied at checkout
            $walletCredit = (float) ($lockedOrder->customer_snapshot['wallet_credit_applied'] ?? 0);
            if ($walletCredit > 0 && $lockedOrder->user_id) {
                $user = User::where('id', $lockedOrder->user_id)->lockForUpdate()->first();
                if ($user && (float) $user->wallet_balance > 0) {
                    $user->debitWallet(
                        $walletCredit,
                        "Store credit applied to Order {$lockedOrder->order_number}",
                        $lockedOrder->order_number
                    );
                }
            }

            $this->deductInventoryForOrder($lockedOrder, $lockedOrder->user_id);

            // Award 20% referral credit to referrer upon successful payment capture
            $appliedRefCode = (string) ($lockedOrder->customer_snapshot['referral_code_applied'] ?? '');
            if ($appliedRefCode !== '') {
                try {
                    $this->referralService->recordReferralOrder(
                        $appliedRefCode,
                        (float) $lockedOrder->subtotal,
                        $lockedOrder->id,
                        $lockedOrder->user_id
                    );
                } catch (\Throwable) {
                    // Do not fail payment settlement if referral already recorded
                }
            }
        });

        // Automatically issue GST Tax Invoice(s) and award Family Reward Points after verified payment settlement
        $freshOrder = $order->fresh();
        $this->tryAutoGenerateInvoices($freshOrder);
        if ($freshOrder) {
            try {
                app(RewardProgramService::class)->awardForCustomerOrder($freshOrder);
            } catch (\Throwable $e) {
                Log::warning('Customer reward points award skipped on Razorpay settlement', ['order' => $freshOrder->order_number, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tryAutoGenerateInvoices(?Order $order): array
    {
        if (! $order) {
            return [];
        }

        try {
            $invoiceService = app(InvoiceService::class);
            $profile = $invoiceService->getCompanyBillingProfile();
            if (! $profile['auto_generate_invoice']) {
                return [];
            }

            $invoices = $invoiceService->generateForOrder($order, sendEmail: true);

            return $invoices->map(fn ($inv): array => [
                'id' => $inv->id,
                'invoiceNumber' => $inv->invoice_number,
                'invoiceType' => $inv->invoice_type->value,
                'grandTotal' => (float) $inv->grand_total,
                'pdfPath' => "/api/account/invoices/{$inv->id}/pdf",
                'printPath' => "/api/account/invoices/{$inv->id}/print",
            ])->values()->all();
        } catch (\Throwable $e) {
            Log::error('Automatic GST invoice generation failed for order', [
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    private function deductInventoryForOrder(Order $order, ?int $actorId = null): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            $inventory = Inventory::where('product_variant_id', $item->product_variant_id)
                ->lockForUpdate()
                ->first();

            if (! $inventory) {
                continue;
            }

            $newQty = max(0, $inventory->quantity_on_hand - $item->quantity);
            $inventory->update(['quantity_on_hand' => $newQty]);

            StockMovement::create([
                'product_variant_id' => $item->product_variant_id,
                'reason' => StockMovementReason::ORDER_PLACED,
                'quantity_delta' => -$item->quantity,
                'balance_after' => $newQty,
                'actor_id' => $actorId,
                'reference_type' => Order::class,
                'reference_id' => $order->order_number,
                'notes' => "Order {$order->order_number} confirmed",
            ]);
        }
    }
}

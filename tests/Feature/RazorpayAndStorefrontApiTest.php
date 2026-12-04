<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('storefront config exposes public razorpay status without leaking secrets', function (): void {
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_id', 'value' => 'rzp_test_ABC123456', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_secret', 'value' => 'super_secret_key_xyz', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'cod_enabled', 'value' => '1', 'type' => 'boolean']);

    $response = $this->getJson('/api/storefront/config');

    $response->assertOk()
        ->assertJsonPath('razorpay.configured', true)
        ->assertJsonPath('razorpay.mode', 'test')
        ->assertJsonPath('razorpay.key_id', 'rzp_test_ABC123456')
        ->assertJsonPath('razorpay.cod_enabled', true);

    expect($response->getContent())->not->toContain('super_secret_key_xyz');
});

test('razorpay service verifies payment and webhook HMAC-SHA256 signatures accurately', function (): void {
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_id', 'value' => 'rzp_test_key123', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_secret', 'value' => 'test_secret_789', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'razorpay_webhook_secret', 'value' => 'whsec_test_999', 'type' => 'string']);

    $service = app(RazorpayService::class);

    $orderId = 'order_TestOrder001';
    $paymentId = 'pay_TestPayment001';
    $validSig = hash_hmac('sha256', "{$orderId}|{$paymentId}", 'test_secret_789');

    expect($service->verifyPaymentSignature($orderId, $paymentId, $validSig))->toBeTrue();
    expect($service->verifyPaymentSignature($orderId, $paymentId, 'tampered_sig'))->toBeFalse();

    $payload = '{"event":"payment.captured"}';
    $validWebhookSig = hash_hmac('sha256', $payload, 'whsec_test_999');

    expect($service->verifyWebhookSignature($payload, $validWebhookSig))->toBeTrue();
    expect($service->verifyWebhookSignature($payload, 'wrong_sig'))->toBeFalse();
});

test('customer registration, login, dashboard, referral, COD checkout, and order tracking work end-to-end', function (): void {
    // 1. Register referrer
    $referrerRes = $this->postJson('/api/auth/register', [
        'name' => 'Meera Patel',
        'email' => 'meera@example.com',
        'password' => 'StrongPass123!',
        'phone' => '+919820012345',
    ])->assertCreated();

    $referrerCode = $referrerRes->json('user.referralCode');
    expect($referrerCode)->not->toBeEmpty();

    // 2. Register referee and validate referral code
    $refereeRes = $this->postJson('/api/auth/register', [
        'name' => 'Kabir Rao',
        'email' => 'kabir@example.com',
        'password' => 'StrongPass123!',
        'phone' => '+919820099999',
    ])->assertCreated();

    $refereeToken = $refereeRes->json('token');

    $this->withToken($refereeToken)
        ->getJson("/api/referral/validate?code={$referrerCode}&amount=2000")
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('discount_amount', 200)
        ->assertJsonPath('referrer_credit_amount', 400);

    // 3. Place real COD order with referral code
    $orderRes = $this->withToken($refereeToken)->postJson('/api/checkout/create-order', [
        'customer' => [
            'name' => 'Kabir Rao',
            'email' => 'kabir@example.com',
            'phone' => '+919820099999',
        ],
        'shipping' => [
            'line_1' => '14 Marine Drive, Nariman Point',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'pincode' => '400050',
        ],
        'payment_method' => 'cod',
        'referral_code' => $referrerCode,
        'items' => [
            [
                'id' => 'spice-saffron',
                'name' => 'Saffron',
                'variant' => '5g Jar',
                'quantity' => 1,
                'unit_price' => 2000,
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('requires_payment', false);

    $orderNumber = $orderRes->json('order.orderNumber');
    $authoritativeSubtotal = (float) $orderRes->json('order.subtotal');
    expect($orderNumber)->toStartWith('HNL-');
    expect($authoritativeSubtotal)->toBeGreaterThanOrEqual(2000.0);

    // 4. Verify referrer earned 20% of authoritative server-side subtotal in PostgreSQL wallet
    $referrerUser = User::where('email', 'meera@example.com')->first();
    expect((float) $referrerUser->wallet_balance)->toBe(round($authoritativeSubtotal * 0.20, 2));

    // 5. Verify live order tracking lookup
    $this->getJson("/api/orders/track?order_number={$orderNumber}&contact=kabir@example.com")
        ->assertOk()
        ->assertJsonPath('order.orderNumber', $orderNumber)
        ->assertJsonPath('order.status', 'confirmed');

    // 6. Verify dashboard returns real order
    $this->withToken($refereeToken)
        ->getJson('/api/account/dashboard')
        ->assertOk()
        ->assertJsonPath('metrics.totalOrdersCount', 1);
});

test('razorpay webhook settles pending order with valid signature and rejects invalid signatures', function (): void {
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_id', 'value' => 'rzp_test_key123', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'razorpay_key_secret', 'value' => 'test_secret_789', 'type' => 'string']);
    Setting::create(['group' => 'payment', 'key' => 'razorpay_webhook_secret', 'value' => 'whsec_live_123', 'type' => 'string']);

    $order = Order::create([
        'order_number' => 'HNL-2026-WHTEST',
        'customer_snapshot' => ['name' => 'Test Buyer', 'email' => 'buyer@example.com', 'phone' => '+919999999999'],
        'shipping_address' => ['line_1' => 'Test St', 'city' => 'Mumbai', 'pincode' => '400050'],
        'billing_address' => ['line_1' => 'Test St', 'city' => 'Mumbai', 'pincode' => '400050'],
        'subtotal' => 1500,
        'discount_amount' => 0,
        'tax_amount' => 75,
        'shipping_amount' => 0,
        'grand_total' => 1575,
        'status' => OrderStatus::PENDING,
        'payment_status' => PaymentStatus::PENDING,
        'currency' => 'INR',
    ]);

    $payment = Payment::create([
        'order_id' => $order->id,
        'payment_number' => 'PAY-2026-WHTEST',
        'gateway' => 'razorpay',
        'gateway_order_id' => 'order_RzpWebhook01',
        'amount' => 1575,
        'currency' => 'INR',
        'status' => PaymentStatus::PENDING,
    ]);

    $rawBody = json_encode([
        'event' => 'payment.captured',
        'payload' => [
            'payment' => [
                'entity' => [
                    'id' => 'pay_RzpCaptured01',
                    'order_id' => 'order_RzpWebhook01',
                    'method' => 'upi',
                    'status' => 'captured',
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    // Reject invalid signature
    $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_RAZORPAY_SIGNATURE' => 'invalid_sig',
    ], $rawBody)->assertStatus(401);

    // Accept valid HMAC-SHA256 signature and settle order
    $validSig = hash_hmac('sha256', $rawBody, 'whsec_live_123');
    $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_RAZORPAY_SIGNATURE' => $validSig,
    ], $rawBody)->assertOk()->assertJsonPath('handled', true);

    expect($order->fresh()->status)->toBe(OrderStatus::CONFIRMED);
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::CAPTURED);
    expect($payment->fresh()->gateway_payment_id)->toBe('pay_RzpCaptured01');
    expect($payment->fresh()->payment_method)->toBe('upi');
});

test('contact and newsletter endpoints persist real client submissions', function (): void {
    $this->postJson('/api/contact', [
        'name' => 'Aarav Sen',
        'email' => 'aarav@example.com',
        'subject' => 'Wholesale Inquiry',
        'message' => 'We would like to carry Henley single-estate Darjeeling teas.',
    ])->assertCreated()->assertJsonPath('success', true);

    $this->postJson('/api/newsletter', [
        'email' => 'aarav@example.com',
        'source' => 'footer',
    ])->assertCreated()->assertJsonPath('success', true);

    $this->assertDatabaseHas('contact_inquiries', ['email' => 'aarav@example.com']);
    $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'aarav@example.com']);
});

test('clean-test-data command wipes all fake vendors and demo records while keeping admin panel healthy', function (): void {
    $this->artisan('henley:clean-test-data', ['--force' => true])->assertSuccessful();

    expect(User::count())->toBe(1);
    expect(User::first()->email)->toBe('admin@henleytea.com');
    expect(User::first()->name)->toBe('Henley Admin');
    expect(\App\Models\Vendor::count())->toBe(0);
    expect(Order::count())->toBe(0);
    expect(\App\Models\Review::count())->toBe(0);
    expect(\App\Models\JournalPost::count())->toBe(0);
    expect(\App\Models\Banner::count())->toBe(0);

    $admin = User::where('email', 'admin@henleytea.com')->firstOrFail();
    $this->actingAs($admin)
        ->get('http://admin.henley.com/')
        ->assertSuccessful();
    $this->actingAs($admin)
        ->get('http://admin.henley.com/vendors')
        ->assertSuccessful();
    $this->actingAs($admin)
        ->get('http://admin.henley.com/products')
        ->assertSuccessful();
});

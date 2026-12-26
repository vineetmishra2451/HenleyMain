<?php

declare(strict_types=1);

use App\Enums\DistributorStatus;
use App\Enums\DistributorType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RewardAudience;
use App\Enums\RewardRedemptionStatus;
use App\Enums\UserRole;
use App\Models\Distributor;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\RewardGift;
use App\Models\RewardPackRule;
use App\Models\User;
use App\Services\DistributorInventoryService;
use App\Services\ProductUnitService;
use App\Services\RewardProgramService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('official Henley Family Rewards pack rules and 11 premium gifts are seeded by migration', function (): void {
    expect(RewardPackRule::count())->toBe(6);

    $rule100 = RewardPackRule::where('weight_grams', 100)->firstOrFail();
    $rule1kg = RewardPackRule::where('weight_grams', 1000)->firstOrFail();

    expect($rule100->customer_points)->toBe(3)
        ->and($rule100->distributor_purchase_points)->toBe(3)
        ->and($rule100->distributor_sale_points)->toBe(2);

    expect($rule1kg->customer_points)->toBe(60)
        ->and($rule1kg->distributor_purchase_points)->toBe(60)
        ->and($rule1kg->distributor_sale_points)->toBe(40);

    expect(RewardGift::where('audience', RewardAudience::CUSTOMER->value)->count())->toBe(5);
    expect(RewardGift::where('audience', RewardAudience::DISTRIBUTOR->value)->count())->toBe(6);

    $this->getJson('/api/rewards/catalog')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(6, 'packRules')
        ->assertJsonCount(5, 'customerGifts')
        ->assertJsonCount(6, 'distributorGifts');
});

test('customer earns points from online order and single-claim QR scan, and redeems gift via API', function (): void {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
    $token = $customer->issueApiToken();

    $product = Product::create([
        'name' => 'Henley Assam Gold',
        'slug' => 'henley-assam-gold',
        'description' => 'Premium Assam tea',
        'base_price' => 800.00,
    ]);
    $variant1kg = ProductVariant::create([
        'product_id' => $product->id,
        'sku' => 'HNL-AG-1KG',
        'option_label' => '1kg Pack',
        'price' => 800.00,
        'weight_grams' => 1000,
    ]);

    // 1. Online Order (2 x 1kg -> 120 pts)
    $order = Order::create([
        'order_number' => 'HNL-2026-RWD01',
        'user_id' => $customer->id,
        'customer_snapshot' => ['name' => $customer->name, 'email' => $customer->email],
        'shipping_address' => ['city' => 'Kolkata', 'pincode' => '700001'],
        'billing_address' => ['city' => 'Kolkata', 'pincode' => '700001'],
        'subtotal' => 1600.00,
        'discount_amount' => 0.00,
        'tax_amount' => 80.00,
        'shipping_amount' => 0.00,
        'grand_total' => 1680.00,
        'status' => OrderStatus::CONFIRMED,
        'payment_status' => PaymentStatus::CAPTURED,
        'placed_at' => now(),
    ]);
    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_variant_id' => $variant1kg->id,
        'product_name' => $product->name,
        'variant_label' => '1kg Pack',
        'sku' => 'HNL-AG-1KG',
        'unit_price' => 800.00,
        'quantity' => 2,
        'line_total' => 1600.00,
    ]);

    $rewards = app(RewardProgramService::class);
    expect($rewards->awardForCustomerOrder($order))->toBe(120);
    // Idempotent second call awards 0
    expect($rewards->awardForCustomerOrder($order))->toBe(0);
    expect($customer->fresh()->reward_points_balance)->toBe(120);

    // 2. QR Code Scan & Earn (+60 pts for 1kg pack)
    $batch = app(ProductUnitService::class)->generateBatch($variant1kg, 1, $admin);
    /** @var ProductUnit $unit */
    $unit = $batch->units()->firstOrFail();

    $this->withToken($token)
        ->postJson('/api/account/rewards/claim-qr', ['code' => $unit->unit_code])
        ->assertOk()
        ->assertJsonPath('claim.points', 60)
        ->assertJsonPath('claim.balance', 180);

    // Second claim on same QR pack must fail with 422
    $this->withToken($token)
        ->postJson('/api/account/rewards/claim-qr', ['code' => $unit->unit_code])
        ->assertStatus(422);

    // Top up to 900 pts and redeem Premium Tea Cup Set via API
    $rewards->adjustPoints(RewardAudience::CUSTOMER, 'credit', 720, 'Festival Bonus', $admin, customer: $customer);
    $cupSet = RewardGift::where('audience', RewardAudience::CUSTOMER->value)->where('points_required', 900)->firstOrFail();

    $this->withToken($token)
        ->postJson('/api/account/rewards/redeem', [
            'gift_id' => $cupSet->id,
            'recipient_name' => 'Aarav Sen',
            'recipient_phone' => '9876543210',
            'line_1' => '24 Park Street',
            'city' => 'Kolkata',
            'state' => 'West Bengal',
            'pincode' => '700016',
        ])
        ->assertCreated()
        ->assertJsonPath('newBalance', 0);

    $this->withToken($token)
        ->getJson('/api/account/rewards')
        ->assertOk()
        ->assertJsonPath('wallet.pointsBalance', 0)
        ->assertJsonCount(1, 'redemptions');
});

test('distributor earns purchase + sale points automatically, reverses on recall/void, and refunds points on rejected redemption', function (): void {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $distributor = Distributor::create([
        'code' => 'DST-RWD',
        'name' => 'Bengal Tea Mart',
        'type' => DistributorType::DISTRIBUTOR,
        'email' => 'mart@test.in',
        'phone' => '9876500000',
        'status' => DistributorStatus::ACTIVE,
    ]);
    $distUser = User::factory()->create(['role' => UserRole::DISTRIBUTOR, 'distributor_id' => $distributor->id]);

    $product = Product::create([
        'name' => 'Henley Classic 1kg',
        'slug' => 'henley-classic-1kg',
        'description' => '1kg tea pack',
        'base_price' => 600.00,
    ]);
    $variant = ProductVariant::create([
        'product_id' => $product->id,
        'sku' => 'HNL-CL-1KG',
        'option_label' => '1kg',
        'price' => 600.00,
        'weight_grams' => 1000,
    ]);
    Inventory::create(['product_variant_id' => $variant->id, 'quantity_on_hand' => 500, 'quantity_reserved' => 0]);

    $invService = app(DistributorInventoryService::class);

    // 1. Assign 100 x 1kg -> 100 * 60 = 6,000 Purchase Points!
    $invService->assignStock($distributor, $variant, 100, $admin);
    expect($distributor->fresh()->reward_points_balance)->toBe(6000);

    // 2. Sell 10 x 1kg -> 10 * 40 = +400 Sale Points -> 6,400 pts!
    $sale = $invService->recordSale($distributor, $distUser, ['payment_mode' => 'cash'], [
        ['product_variant_id' => $variant->id, 'quantity' => 10, 'unit_price' => 600.00],
    ]);
    expect($distributor->fresh()->reward_points_balance)->toBe(6400);

    // 3. Void sale -> reverses 400 Sale Points -> 6,000 pts!
    $invService->approveVoid($sale, $admin, 'Entered twice');
    expect($distributor->fresh()->reward_points_balance)->toBe(6000);

    // 4. Redeem Bicycle (6,000 pts) -> balance drops to 0; Reject by Admin -> auto-refunds 6,000 pts!
    $bicycle = RewardGift::where('audience', RewardAudience::DISTRIBUTOR->value)->where('points_required', 6000)->firstOrFail();
    $rewards = app(RewardProgramService::class);

    $redemption = $rewards->redeemGift(
        audience: RewardAudience::DISTRIBUTOR,
        gift: $bicycle,
        delivery: ['recipient_name' => 'Bengal Tea Mart', 'recipient_phone' => '9876500000', 'line_1' => 'MG Road', 'city' => 'Siliguri', 'state' => 'West Bengal', 'pincode' => '734001'],
        distributor: $distributor,
        actor: $distUser,
    );
    expect($distributor->fresh()->reward_points_balance)->toBe(0);

    $rewards->updateRedemptionStatus($redemption, RewardRedemptionStatus::REJECTED, $admin, ['admin_notes' => 'Color unavailable, please re-apply']);
    expect($distributor->fresh()->reward_points_balance)->toBe(6000);
});

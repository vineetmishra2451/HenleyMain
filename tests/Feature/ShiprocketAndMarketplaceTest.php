<?php

declare(strict_types=1);

use App\Enums\MarketplaceChannel;
use App\Enums\MarketplaceConnectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Enums\UserRole;
use App\Models\Distributor;
use App\Models\MarketplaceOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductUnit;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\MarketplaceIntegrationService;
use App\Services\ShiprocketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('distribution policies allow admins regardless of enum vs Spatie role casing', function (): void {
    Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);

    $spatieSuperAdmin = User::factory()->create(['role' => UserRole::CUSTOMER]);
    $spatieSuperAdmin->assignRole('Super Admin');

    $spatieAdmin = User::factory()->create(['role' => UserRole::CUSTOMER]);
    $spatieAdmin->assignRole('Admin');

    expect($spatieSuperAdmin->can('viewAny', Distributor::class))->toBeTrue()
        ->and($spatieSuperAdmin->can('viewAny', ProductUnit::class))->toBeTrue()
        ->and($spatieAdmin->can('viewAny', Distributor::class))->toBeTrue()
        ->and($spatieAdmin->can('viewAny', Shipment::class))->toBeTrue();
});

test('Shiprocket service creates shipment, assigns AWB, schedules pickup, generates label, tracks, and processes webhook', function (): void {
    Setting::updateOrCreate(['key' => 'shiprocket_email'], ['group' => 'shipping', 'value' => 'api@henleytea.com', 'type' => 'string']);
    Setting::updateOrCreate(['key' => 'shiprocket_password'], ['group' => 'shipping', 'value' => 'secret123', 'type' => 'string']);
    Setting::updateOrCreate(['key' => 'shiprocket_webhook_token'], ['group' => 'shipping', 'value' => 'sr-hook-secret', 'type' => 'string']);

    Http::fake([
        'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'sr-jwt-token-123'], 200),
        'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => Http::response([
            'order_id' => 991001,
            'shipment_id' => 882002,
            'status' => 'NEW',
        ], 200),
        'https://apiv2.shiprocket.in/v1/external/courier/assign/awb' => Http::response([
            'response' => [
                'data' => [
                    'awb_code' => 'AWB77889900',
                    'courier_name' => 'Delhivery Surface',
                    'courier_company_id' => 43,
                ],
            ],
        ], 200),
        'https://apiv2.shiprocket.in/v1/external/courier/generate/pickup' => Http::response([
            'response' => ['pickup_token_number' => 'PKP-5544'],
        ], 200),
        'https://apiv2.shiprocket.in/v1/external/courier/generate/label' => Http::response([
            'label_url' => 'https://shiprocket.co/labels/882002.pdf',
        ], 200),
        'https://apiv2.shiprocket.in/v1/external/courier/track/awb/*' => Http::response([
            'tracking_data' => [
                'shipment_status' => 6,
                'etd' => '2026-12-22',
                'track_url' => 'https://shiprocket.co/tracking/AWB77889900',
                'shipment_track' => [['current_status' => 'In Transit', 'destination' => 'Mumbai']],
                'shipment_track_activities' => [['activity' => 'Arrived at Kolkata Hub', 'location' => 'Kolkata']],
            ],
        ], 200),
    ]);

    $order = Order::create([
        'order_number' => 'HNL-2026-SR001',
        'customer_snapshot' => ['name' => 'Priya Sharma', 'email' => 'priya@test.in', 'phone' => '9876543210'],
        'shipping_address' => ['recipient_name' => 'Priya Sharma', 'phone' => '9876543210', 'line_1' => '12 Marine Drive', 'city' => 'Mumbai', 'state' => 'Maharashtra', 'pincode' => '400020'],
        'billing_address' => ['recipient_name' => 'Priya Sharma', 'phone' => '9876543210', 'line_1' => '12 Marine Drive', 'city' => 'Mumbai', 'state' => 'Maharashtra', 'pincode' => '400020'],
        'subtotal' => 1500.00,
        'discount_amount' => 0.00,
        'tax_amount' => 75.00,
        'shipping_amount' => 0.00,
        'grand_total' => 1575.00,
        'status' => OrderStatus::CONFIRMED,
        'payment_status' => PaymentStatus::CAPTURED,
        'placed_at' => now(),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_name' => 'Darjeeling First Flush',
        'variant_label' => '100g Tin',
        'sku' => 'HNL-DFF-100',
        'unit_price' => 1500.00,
        'quantity' => 1,
        'line_total' => 1500.00,
    ]);

    $service = app(ShiprocketService::class);
    $shipment = $service->createOrderShipment($order, ['auto_assign_awb' => true]);

    expect($shipment->shiprocket_shipment_id)->toBe('882002')
        ->and($shipment->awb_code)->toBe('AWB77889900')
        ->and($shipment->courier_name)->toBe('Delhivery Surface')
        ->and($shipment->status)->toBe(ShipmentStatus::LABEL_CREATED);

    $shipment = $service->schedulePickup($shipment);
    expect($shipment->pickup_token_number)->toBe('PKP-5544');

    $shipment = $service->generateLabel($shipment);
    expect($shipment->label_url)->toBe('https://shiprocket.co/labels/882002.pdf');

    $shipment = $service->trackShipment($shipment);
    expect($shipment->status)->toBe(ShipmentStatus::IN_TRANSIT)
        ->and($shipment->current_location)->toBe('Kolkata')
        ->and($order->fresh()->status)->toBe(OrderStatus::SHIPPED);

    // Webhook rejects bad token
    $this->postJson('/api/webhooks/shiprocket', ['awb' => 'AWB77889900'], ['x-api-key' => 'wrong'])
        ->assertUnauthorized();

    // Webhook accepts valid token and marks Delivered
    $this->postJson('/api/webhooks/shiprocket', [
        'awb' => 'AWB77889900',
        'current_status_id' => 7,
        'current_status' => 'Delivered',
        'scans' => [['activity' => 'Delivered to recipient', 'location' => 'Mumbai']],
    ], ['x-api-key' => 'sr-hook-secret'])
        ->assertOk()
        ->assertJson(['matched' => true, 'status' => 'delivered']);

    expect($shipment->fresh()->status)->toBe(ShipmentStatus::DELIVERED)
        ->and($order->fresh()->status)->toBe(OrderStatus::DELIVERED);
});

test('Amazon SP-API and Flipkart Seller Hub connect, sync real orders, and update dashboard metrics', function (): void {
    Http::fake([
        'https://api.amazon.com/auth/o2/token' => Http::response(['access_token' => 'Atza|amazon-live-token'], 200),
        'https://sellingpartnerapi-eu.amazon.com/orders/v0/orders*' => Http::response([
            'payload' => [
                'Orders' => [
                    [
                        'AmazonOrderId' => '408-1234567-8901234',
                        'OrderStatus' => 'Unshipped',
                        'FulfillmentChannel' => 'MFN',
                        'PurchaseDate' => now()->subHours(2)->toIso8601String(),
                        'OrderTotal' => ['Amount' => '1850.00', 'CurrencyCode' => 'INR'],
                        'NumberOfItemsUnshipped' => 2,
                        'ShippingAddress' => ['Name' => 'Rohan Verma', 'City' => 'Bengaluru', 'StateOrRegion' => 'Karnataka', 'PostalCode' => '560001'],
                    ],
                ],
            ],
        ], 200),
        'https://api.flipkart.net/oauth-service/oauth/token*' => Http::response(['access_token' => 'fk-live-token-99'], 200),
        'https://api.flipkart.net/sellers/v3/orders/search' => Http::response([
            'orderItems' => [
                [
                    'orderId' => 'OD43210987654321',
                    'status' => 'APPROVED',
                    'dispatchServiceTier' => 'FBF',
                    'buyerName' => 'Ananya Sen',
                    'quantity' => 1,
                    'orderDate' => now()->subHour()->toIso8601String(),
                    'priceComponents' => ['totalPrice' => 990.00],
                    'deliveryAddress' => ['city' => 'Kolkata', 'state' => 'West Bengal', 'pincode' => '700016'],
                ],
            ],
        ], 200),
    ]);

    $service = app(MarketplaceIntegrationService::class);

    $amz = $service->connectAmazon([
        'seller_id' => 'A1HENLEYINDIA',
        'client_id' => 'amzn1.app.client',
        'client_secret' => 'secret',
        'refresh_token' => 'Atzr|refresh',
    ]);
    expect($amz->status)->toBe(MarketplaceConnectionStatus::CONNECTED);

    $amzSync = $service->syncChannel(MarketplaceChannel::AMAZON);
    expect($amzSync['synced'])->toBe(1)
        ->and($amzSync['pending'])->toBe(1)
        ->and($amzSync['revenue'])->toBe(1850.0);

    $fk = $service->connectFlipkart([
        'seller_id' => 'FK-HENLEY-01',
        'app_id' => 'fk-app',
        'app_secret' => 'fk-secret',
    ]);
    expect($fk->status)->toBe(MarketplaceConnectionStatus::CONNECTED);

    $fkSync = $service->syncChannel(MarketplaceChannel::FLIPKART);
    expect($fkSync['synced'])->toBe(1)
        ->and($fkSync['pending'])->toBe(1)
        ->and($fkSync['revenue'])->toBe(990.0);

    expect(MarketplaceOrder::count())->toBe(2);

    $disconnected = $service->disconnect(MarketplaceChannel::FLIPKART);
    expect($disconnected->status)->toBe(MarketplaceConnectionStatus::DISCONNECTED);
});

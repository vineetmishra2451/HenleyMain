<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorStatus;
use App\Enums\DistributorType;
use App\Enums\ProductStatus;
use App\Enums\ProductUnitEventType;
use App\Enums\ProductUnitStatus;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Distributors\DistributorResource;
use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\DistributorInventoryService;
use App\Services\ProductUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductUnitTrackingTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Product $product;

    private ProductVariant $variant;

    private Inventory $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'distributor', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'QR Test Admin',
            'email' => 'qr-admin-' . uniqid() . '@henleytea.com',
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
        $this->admin->syncRoles(['super_admin']);

        $this->product = Product::create([
            'name' => 'Kashmiri Mogra Saffron ' . uniqid(),
            'slug' => 'saffron-qr-' . uniqid(),
            'status' => ProductStatus::PUBLISHED,
            'published_at' => now(),
            'base_price' => 1800.00,
            'requires_unit_serialization' => true,
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'sku' => 'HNL-QR-' . uniqid(),
            'option_label' => '5g Glass Jar',
            'price' => 1800.00,
            'weight_grams' => 5,
            'is_active' => true,
        ]);

        $this->warehouse = Inventory::create([
            'product_variant_id' => $this->variant->id,
            'quantity_on_hand' => 50,
            'quantity_reserved' => 0,
            'low_stock_threshold' => 5,
        ]);
    }

    public function test_code_normalization_and_batch_generation_assignment_sale_void_and_alerts(): void
    {
        $unitService = app(ProductUnitService::class);
        $distService = app(DistributorInventoryService::class);

        $this->assertSame('HNL-A7K9-M2P4', ProductUnit::normalizeCode('https://henley-backend.onrender.com/u/hnl-a7k9-m2p4'));
        $this->assertSame('HNL-A7K9-M2P4', ProductUnit::normalizeCode('hnla7k9m2p4'));

        $distA = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Bandra Store',
            'type' => DistributorType::STORE,
            'email' => 'bandra-' . uniqid() . '@store.test',
            'status' => DistributorStatus::ACTIVE,
        ]);
        $distB = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Juhu Store',
            'type' => DistributorType::STORE,
            'email' => 'juhu-' . uniqid() . '@store.test',
            'status' => DistributorStatus::ACTIVE,
        ]);

        $credsA = DistributorResource::provisionDistributorLogin($distA);
        $userA = User::where('email', $credsA['email'])->firstOrFail();

        // 1. Pre-print warehouse batch (5 pieces) & assign 3 specific codes to Dist A
        $batch = $unitService->generateBatch($this->variant, 5, $this->admin);
        $this->assertCount(5, $batch->units);
        $this->assertTrue($batch->units->every(fn (ProductUnit $u): bool => $u->status === ProductUnitStatus::IN_WAREHOUSE));

        $codesForA = $batch->units->take(3)->pluck('unit_code')->all();
        $unitService->assignUnitsToDistributor($distA, $codesForA, $this->admin, true);

        $this->assertSame(47, $this->warehouse->fresh()->quantity_on_hand);
        $invA = DistributorInventory::withoutGlobalScopes()
            ->where('distributor_id', $distA->id)
            ->where('product_variant_id', $this->variant->id)
            ->firstOrFail();
        $this->assertSame(3, $invA->quantity_on_hand);

        // 2. Hybrid guard: serialized product rejects bulk quantity-only sale
        $bulkBlocked = false;
        try {
            $distService->recordSale($distA, $userA, ['payment_mode' => 'cash'], [
                ['product_variant_id' => $this->variant->id, 'quantity' => 1, 'unit_price' => 1800],
            ]);
        } catch (InvalidArgumentException) {
            $bulkBlocked = true;
        }
        $this->assertTrue($bulkBlocked);

        // 3. Cross-distributor check: Dist B cannot sell Dist A's piece
        $crossBlocked = false;
        try {
            $unitService->validateUnitForSale($codesForA[0], $distB);
        } catch (InvalidArgumentException) {
            $crossBlocked = true;
        }
        $this->assertTrue($crossBlocked);

        // 4. Dist A scans & sells 2 pieces at custom prices (₹1700 + ₹1750 - ₹150 discount = ₹3300)
        $sale = $unitService->recordSerializedSale(
            distributor: $distA,
            actor: $userA,
            saleMeta: [
                'payment_mode' => DistributorPaymentMode::UPI->value,
                'discount_amount' => 150.00,
                'buyer_name' => 'Ananya Roy',
            ],
            scannedLines: [
                ['unit_code' => $codesForA[0], 'unit_price' => 1700.00],
                ['unit_code' => $codesForA[1], 'unit_price' => 1750.00],
            ],
        );

        $this->assertSame(3300.00, (float) $sale->total_amount);
        $this->assertSame(1, $invA->fresh()->quantity_on_hand);
        $this->assertSame(ProductUnitStatus::SOLD, ProductUnit::withoutGlobalScopes()->where('unit_code', $codesForA[0])->first()->status);

        // 5. Duplicate scan is blocked
        $duplicateBlocked = false;
        try {
            $unitService->validateUnitForSale($codesForA[0], $distA);
        } catch (InvalidArgumentException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked);

        // 6. Customer scans unsold assigned piece ($codesForA[2]) -> triggers Admin Unlogged Sale Alert!
        $unsoldPiece = ProductUnit::withoutGlobalScopes()->where('unit_code', $codesForA[2])->firstOrFail();
        $alertTriggered = $unitService->recordCustomerScan($unsoldPiece, '10.0.0.1', 'Mobile Safari');
        $this->assertTrue($alertTriggered);
        $this->assertNotNull($unsoldPiece->fresh()->unlogged_sale_flagged_at);
        $this->assertDatabaseHas('product_unit_events', [
            'product_unit_id' => $unsoldPiece->id,
            'event_type' => ProductUnitEventType::UNLOGGED_SALE_ALERT->value,
        ]);

        // Public /u/{code} returns lightweight popup 200 OK
        $this->get('/u/' . $codesForA[0])
            ->assertSuccessful()
            ->assertSee('Verified Genuine Henley Product');

        // 7. Admin approves void -> both sold pieces revert cleanly to ASSIGNED (qty_on_hand 1 -> 3)
        $distService->approveVoid($sale, $this->admin, 'Customer exchanged');
        $this->assertSame(3, $invA->fresh()->quantity_on_hand);
        $this->assertSame(ProductUnitStatus::ASSIGNED, ProductUnit::withoutGlobalScopes()->where('unit_code', $codesForA[0])->first()->status);
        $this->assertNull(ProductUnit::withoutGlobalScopes()->where('unit_code', $codesForA[0])->first()->distributor_sale_id);
    }

    public function test_generate_and_assign_batch_and_label_print_authorization(): void
    {
        $unitService = app(ProductUnitService::class);

        $dist = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Delhi Flagship',
            'type' => DistributorType::DISTRIBUTOR,
            'email' => 'delhi-' . uniqid() . '@dist.test',
            'status' => DistributorStatus::ACTIVE,
        ]);
        $creds = DistributorResource::provisionDistributorLogin($dist);
        $distUser = User::where('email', $creds['email'])->firstOrFail();

        $batch = $unitService->generateAndAssignBatch($dist, $this->variant, 4, $this->admin, [], true);
        $this->assertCount(4, $batch->units);
        $this->assertSame(46, $this->warehouse->fresh()->quantity_on_hand);
        $this->assertTrue($batch->units->every(fn (ProductUnit $u): bool => $u->status === ProductUnitStatus::ASSIGNED && $u->distributor_id === $dist->id));

        // Non-admin blocked from printing QR labels
        $this->actingAs($distUser)
            ->get(route('admin.unit-labels.print', ['batch' => $batch->id]))
            ->assertForbidden();

        // Admin can render printable A4 & thermal sticker sheets
        $this->actingAs($this->admin)
            ->get(route('admin.unit-labels.print', ['batch' => $batch->id, 'layout' => 'thermal-50x25']))
            ->assertSuccessful()
            ->assertSee($batch->units->first()->unit_code);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DistributorMovementType;
use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Enums\DistributorStatus;
use App\Enums\DistributorType;
use App\Enums\ProductStatus;
use App\Enums\RestockRequestStatus;
use App\Enums\StockMovementReason;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Distributors\DistributorResource;
use App\Filament\Distributor\Resources\AssignedInventory\AssignedInventoryResource;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\DistributorRestockRequest;
use App\Models\DistributorSale;
use App\Models\DistributorStockMovement;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DistributorPortalTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private ProductVariant $variant;

    private Inventory $warehouseInventory;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'distributor', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'dist-test-admin-' . uniqid() . '@henleytea.com',
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
        $this->admin->syncRoles(['super_admin']);

        $product = Product::create([
            'name' => 'Darjeeling First Flush Tin ' . uniqid(),
            'slug' => 'darjeeling-dist-test-' . uniqid(),
            'status' => ProductStatus::PUBLISHED,
            'published_at' => now(),
            'base_price' => 1200.00,
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'HNL-DST-' . uniqid(),
            'option_label' => '100g Caddy',
            'price' => 1200.00,
            'weight_grams' => 100,
            'is_active' => true,
        ]);

        $this->warehouseInventory = Inventory::create([
            'product_variant_id' => $this->variant->id,
            'quantity_on_hand' => 100,
            'quantity_reserved' => 0,
            'low_stock_threshold' => 10,
        ]);
    }

    public function test_admin_can_provision_distributor_login_and_suspended_distributor_is_blocked(): void
    {
        $distributor = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Colaba Tea Boutique',
            'type' => DistributorType::STORE,
            'email' => 'colaba-' . uniqid() . '@store.test',
            'territory' => 'South Mumbai',
            'status' => DistributorStatus::ACTIVE,
        ]);

        $creds = DistributorResource::provisionDistributorLogin($distributor);

        $this->assertSame(strtolower($distributor->email), $creds['email']);
        $this->assertStringStartsWith('DST-', $creds['password']);

        $user = User::where('email', $creds['email'])->firstOrFail();
        $this->assertSame(UserRole::DISTRIBUTOR, $user->role);
        $this->assertSame($distributor->id, $user->distributor_id);
        $this->assertTrue(Hash::check($creds['password'], $user->password));
        $this->assertTrue($user->canAccessPanel(Filament::getPanel('distributor')));
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse($user->canAccessPanel(Filament::getPanel('vendor')));

        // Suspending distributor immediately revokes portal access
        $distributor->update(['status' => DistributorStatus::SUSPENDED]);
        $this->assertFalse($user->fresh()->canAccessPanel(Filament::getPanel('distributor')));
    }

    public function test_stock_assignment_deducts_warehouse_and_manual_sale_with_custom_price_and_discount_updates_stock(): void
    {
        $service = app(DistributorInventoryService::class);

        $distributor = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Rohan Field Sales',
            'type' => DistributorType::SALESPERSON,
            'email' => 'rohan-' . uniqid() . '@sales.test',
            'territory' => 'Pune',
            'status' => DistributorStatus::ACTIVE,
        ]);

        $creds = DistributorResource::provisionDistributorLogin($distributor);
        $distUser = User::where('email', $creds['email'])->firstOrFail();

        // 1. Admin assigns 25 units (deducts from central warehouse: 100 -> 75)
        $assigned = $service->assignStock($distributor, $this->variant, 25, $this->admin, 'Initial beat allocation', true);

        $this->assertSame(25, $assigned->quantity_assigned);
        $this->assertSame(25, $assigned->quantity_on_hand);
        $this->assertSame(75, $this->warehouseInventory->fresh()->quantity_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $this->variant->id,
            'reason' => StockMovementReason::DISTRIBUTOR_ALLOCATION->value,
            'quantity_delta' => -25,
            'balance_after' => 75,
        ]);

        // 2. Enforce strictly read-only policy on DistributorInventory for distributor user
        $this->assertTrue($distUser->can('view', $assigned));
        $this->assertFalse($distUser->can('create', DistributorInventory::class));
        $this->assertFalse($distUser->can('update', $assigned));
        $this->assertFalse($distUser->can('delete', $assigned));
        $this->assertFalse(AssignedInventoryResource::canCreate());
        $this->assertFalse(AssignedInventoryResource::canEdit($assigned));
        $this->assertFalse(AssignedInventoryResource::canDelete($assigned));

        // 3. Distributor logs sale of 4 units at custom price ₹1,100 each + ₹200 bill discount = ₹4,200
        $sale = $service->recordSale(
            distributor: $distributor,
            actor: $distUser,
            saleMeta: [
                'buyer_name' => 'Meera Kapoor',
                'buyer_phone' => '9876543210',
                'payment_mode' => DistributorPaymentMode::UPI->value,
                'payment_reference' => 'UTR-998877',
                'discount_amount' => 200.00,
            ],
            items: [
                [
                    'product_variant_id' => $this->variant->id,
                    'quantity' => 4,
                    'unit_price' => 1100.00,
                ],
            ],
        );

        $this->assertSame(4400.00, (float) $sale->subtotal);
        $this->assertSame(200.00, (float) $sale->discount_amount);
        $this->assertSame(4200.00, (float) $sale->total_amount);
        $this->assertSame(21, $assigned->fresh()->quantity_on_hand);
        $this->assertSame(4, $assigned->fresh()->quantity_sold);

        // Cannot edit or delete logged sale
        $this->assertFalse($distUser->can('update', $sale));
        $this->assertFalse($distUser->can('delete', $sale));
        $this->assertFalse(SaleResource::canEdit($sale));
        $this->assertFalse(SaleResource::canDelete($sale));

        // 4. Oversell protection rejects selling 22 when only 21 remain
        $oversellRejected = false;
        try {
            $service->recordSale($distributor, $distUser, ['payment_mode' => 'cash'], [
                ['product_variant_id' => $this->variant->id, 'quantity' => 22, 'unit_price' => 1200],
            ]);
        } catch (InvalidArgumentException) {
            $oversellRejected = true;
        }
        $this->assertTrue($oversellRejected);
        $this->assertSame(21, $assigned->fresh()->quantity_on_hand);

        // 5. Void request -> Admin approval restores 4 units back to 25
        $service->requestVoid($sale, $distUser, 'Wrong quantity entered');
        $this->assertSame(DistributorSaleStatus::VOID_REQUESTED, $sale->fresh()->status);

        $service->approveVoid($sale->fresh(), $this->admin, 'Approved duplicate void');
        $this->assertSame(DistributorSaleStatus::VOIDED, $sale->fresh()->status);
        $this->assertSame(25, $assigned->fresh()->quantity_on_hand);
        $this->assertSame(0, $assigned->fresh()->quantity_sold);
        $this->assertDatabaseHas('distributor_stock_movements', [
            'distributor_id' => $distributor->id,
            'type' => DistributorMovementType::SALE_VOIDED->value,
            'quantity_delta' => 4,
            'balance_after' => 25,
        ]);

        // 6. Restock request -> Admin 1-click approval assigns +10 units (warehouse 75 -> 65, distributor 25 -> 35)
        $restock = DistributorRestockRequest::create([
            'distributor_id' => $distributor->id,
            'product_variant_id' => $this->variant->id,
            'requested_by_user_id' => $distUser->id,
            'requested_quantity' => 10,
            'status' => RestockRequestStatus::PENDING,
        ]);

        $service->approveRestockRequest($restock, $this->admin, 10, true, 'Dispatched via courier');
        $this->assertSame(RestockRequestStatus::APPROVED, $restock->fresh()->status);
        $this->assertSame(35, $assigned->fresh()->quantity_on_hand);
        $this->assertSame(65, $this->warehouseInventory->fresh()->quantity_on_hand);
    }

    public function test_distributor_scope_strictly_isolates_two_distributors(): void
    {
        $service = app(DistributorInventoryService::class);

        $distA = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Distributor Alpha',
            'type' => DistributorType::DISTRIBUTOR,
            'email' => 'alpha-' . uniqid() . '@dist.test',
            'status' => DistributorStatus::ACTIVE,
        ]);
        $distB = Distributor::create([
            'code' => Distributor::generateNextCode(),
            'name' => 'Distributor Beta',
            'type' => DistributorType::STORE,
            'email' => 'beta-' . uniqid() . '@dist.test',
            'status' => DistributorStatus::ACTIVE,
        ]);

        $credsA = DistributorResource::provisionDistributorLogin($distA);
        $userA = User::where('email', $credsA['email'])->firstOrFail();

        $service->assignStock($distA, $this->variant, 10, $this->admin);
        $service->assignStock($distB, $this->variant, 15, $this->admin);

        $this->actingAs($userA);

        $visibleInventories = DistributorInventory::all();
        $this->assertCount(1, $visibleInventories);
        $this->assertSame($distA->id, $visibleInventories->first()->distributor_id);
        $this->assertSame(10, $visibleInventories->first()->quantity_on_hand);

        $visibleMovements = DistributorStockMovement::all();
        $this->assertTrue($visibleMovements->every(fn (DistributorStockMovement $m): bool => $m->distributor_id === $distA->id));
    }
}

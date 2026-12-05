<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Filament\Admin\Resources\Vendors\Pages\CreateVendor;
use App\Filament\Admin\Resources\Vendors\VendorResource;
use App\Models\User;
use App\Models\Vendor;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VendorLoginProvisioningTest extends TestCase
{
    use DatabaseTransactions;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->adminUser = User::factory()->create([
            'name' => 'Test Super Admin',
            'email' => 'test-superadmin-' . uniqid() . '@henleytea.com',
            'role' => UserRole::SUPER_ADMIN,
            'is_active' => true,
        ]);
        $this->adminUser->syncRoles(['super_admin']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_provision_vendor_login_creates_and_resets_vendor_portal_account(): void
    {
        $vendor = Vendor::create([
            'business_name' => 'Makaibari Partner Estate',
            'slug' => 'makaibari-partner-' . uniqid(),
            'email' => 'partner-' . uniqid() . '@makaibari.test',
            'commission_rate' => 15.00,
            'status' => VendorStatus::APPROVED,
        ]);

        $creds = VendorResource::provisionVendorLogin($vendor);

        $this->assertSame(strtolower($vendor->email), $creds['email']);
        $this->assertStringStartsWith('HNL-', $creds['password']);
        $this->assertNotEmpty($creds['portal_url']);

        $vendorUser = User::where('email', $creds['email'])->first();
        $this->assertNotNull($vendorUser);
        $this->assertSame(UserRole::VENDOR, $vendorUser->role);
        $this->assertSame($vendor->id, $vendorUser->vendor_id);
        $this->assertTrue($vendorUser->is_active);
        $this->assertTrue(Hash::check($creds['password'], $vendorUser->password));
        $this->assertTrue($vendorUser->hasRole('vendor'));
        $this->assertTrue($vendorUser->canAccessPanel(Filament::getPanel('vendor')));
        $this->assertFalse($vendorUser->canAccessPanel(Filament::getPanel('admin')));

        // Resetting credentials updates the same user rather than creating a duplicate
        $resetCreds = VendorResource::provisionVendorLogin($vendor, $vendor->email, 'NewVendorPass#2026');
        $this->assertSame('NewVendorPass#2026', $resetCreds['password']);
        $this->assertSame(1, User::where('vendor_id', $vendor->id)->count());
        $this->assertTrue(Hash::check('NewVendorPass#2026', $vendorUser->fresh()->password));
    }

    public function test_provision_vendor_login_blocks_overwriting_admin_account(): void
    {
        $vendor = Vendor::create([
            'business_name' => 'Conflict Estate',
            'slug' => 'conflict-estate-' . uniqid(),
            'email' => 'conflict-' . uniqid() . '@estate.test',
            'commission_rate' => 12.00,
            'status' => VendorStatus::APPROVED,
        ]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            VendorResource::provisionVendorLogin($vendor, $this->adminUser->email);
        } finally {
            $this->assertSame(UserRole::SUPER_ADMIN, $this->adminUser->fresh()->role);
            $this->assertNull($this->adminUser->fresh()->vendor_id);
        }
    }

    public function test_admin_can_create_vendor_with_auto_provisioned_login_and_render_vendor_and_user_pages(): void
    {
        $this->actingAs($this->adminUser);

        $this->get(VendorResource::getUrl('index'))->assertSuccessful();
        $this->get(VendorResource::getUrl('create'))->assertSuccessful();
        $this->get(UserResource::getUrl('create'))->assertSuccessful();

        $email = 'nilgiri-' . uniqid() . '@estate.test';
        $slug = 'nilgiri-estate-' . uniqid();

        Livewire::test(CreateVendor::class)
            ->fillForm([
                'business_name' => 'Nilgiri Heritage Estate',
                'slug' => $slug,
                'commission_rate' => 15.00,
                'email' => $email,
                'create_login_account' => true,
                'login_password' => 'EstatePass#99',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Vendor Created & Portal Login Provisioned');

        $vendor = Vendor::where('slug', $slug)->firstOrFail();
        $vendorUser = User::where('email', $email)->firstOrFail();

        $this->assertSame(UserRole::VENDOR, $vendorUser->role);
        $this->assertSame($vendor->id, $vendorUser->vendor_id);
        $this->assertTrue(Hash::check('EstatePass#99', $vendorUser->password));

        $this->get(VendorResource::getUrl('edit', ['record' => $vendor]))->assertSuccessful();
    }
}

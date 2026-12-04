<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CleanTestDataCommand extends Command
{
    protected $signature = 'henley:clean-test-data {--force : Skip confirmation prompt}';

    protected $description = 'Remove all seeded fake/demo data, fake vendors, fake users, AI reviews, and demo content while preserving roles, a single clean Super Admin, settings, categories, and catalog products.';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('This will permanently delete all fake/test orders, payments, customers, vendors, reviews, coupons, journal posts, banners, and demo accounts. Continue?')) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        DB::transaction(function (): void {
            // 1. Transactional commerce tables (orders, payments, refunds, shipments, redemptions)
            DB::table('coupon_redemptions')->delete();
            DB::table('refunds')->delete();
            DB::table('payments')->delete();
            DB::table('shipments')->delete();
            DB::table('order_items')->delete();
            DB::table('orders')->delete();
            DB::table('coupons')->delete();

            // 2. Carts, wishlists, referrals, wallets, OTPs
            DB::table('cart_items')->delete();
            DB::table('carts')->delete();
            DB::table('wishlist_items')->delete();
            DB::table('wishlists')->delete();
            DB::table('wallet_transactions')->delete();
            DB::table('customer_referrals')->delete();
            DB::table('otp_codes')->delete();

            // 3. AI-generated reviews, fake journal articles, demo banners & promotional content
            DB::table('reviews')->delete();
            DB::table('journal_posts')->delete();
            DB::table('banners')->delete();
            DB::table('promotional_contents')->delete();

            DB::table('products')->update([
                'vendor_id' => null,
                'rating_average' => 0.00,
                'rating_count' => 0,
            ]);

            // 4. Reset demo inventory reservations & stock movement logs
            DB::table('stock_movements')->delete();
            DB::table('inventories')->update([
                'quantity_reserved' => 0,
            ]);

            // 5. Remove all fake/seeded vendors
            DB::table('users')->update(['vendor_id' => null]);
            DB::table('vendors')->delete();

            // 6. Remove all fake customers, vendor logins, curator, and duplicate test admins
            //    Keep ONLY the primary Super Admin account (admin@henleytea.com)
            $removeUserIds = DB::table('users')
                ->where('email', '!=', 'admin@henleytea.com')
                ->where(function ($q): void {
                    $q->where('role', UserRole::CUSTOMER->value)
                        ->orWhere('role', UserRole::VENDOR->value)
                        ->orWhereIn('email', [
                            'admin@henley.com',
                            'curator@henleytea.com',
                            'estates@henleytea.com',
                            'kerala.spices@henleytea.com',
                            'nilgiri@henleytea.com',
                            'vendor@henley.com',
                            'vendor2@henley.com',
                        ]);
                })
                ->pluck('id')
                ->all();

            DB::table('addresses')->delete();
            DB::table('customers')->delete();

            if (! empty($removeUserIds)) {
                DB::table('model_has_roles')
                    ->whereIn('model_id', $removeUserIds)
                    ->delete();
                DB::table('model_has_permissions')
                    ->whereIn('model_id', $removeUserIds)
                    ->delete();
                DB::table('users')
                    ->whereIn('id', $removeUserIds)
                    ->delete();
            }

            // Rename fictional "Alistair Henley" super admin to clean "Henley Admin"
            DB::table('users')
                ->where('email', 'admin@henleytea.com')
                ->update([
                    'name' => 'Henley Admin',
                    'wallet_balance' => 0.00,
                ]);

            // 7. Clean seeded activity logs
            DB::table('activity_log')->delete();

            // 8. Ensure clean payment settings exist (no fake placeholder Razorpay keys)
            $cleanSettings = [
                ['key' => 'store_name', 'value' => 'Henley Botanical Reserve', 'type' => 'string', 'group' => 'general'],
                ['key' => 'gateway', 'value' => 'razorpay', 'type' => 'string', 'group' => 'payment'],
                ['key' => 'cod_enabled', 'value' => '1', 'type' => 'boolean', 'group' => 'payment'],
            ];

            foreach ($cleanSettings as $setting) {
                Setting::firstOrCreate(
                    ['key' => $setting['key']],
                    ['value' => $setting['value'], 'type' => $setting['type'], 'group' => $setting['group']]
                );
            }

            // Strip any placeholder Razorpay keys in DB settings
            DB::table('settings')
                ->whereIn('key', ['razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret'])
                ->where(function ($q): void {
                    $q->where('value', 'like', '%placeholder%')
                        ->orWhere('value', 'like', '%demo%')
                        ->orWhere('value', 'like', '%fake%');
                })
                ->update(['value' => '']);

            // Mark one-time production cleanup complete so real client data is never touched on future restarts
            Setting::updateOrCreate(
                ['key' => 'initial_demo_cleanup_v2'],
                ['value' => '1', 'type' => 'boolean', 'group' => 'system']
            );
        });

        try {
            Cache::flush();
        } catch (\Throwable) {
            // Ignore cache flush error in environments without cache store
        }

        $this->info('✓ All fake/demo data and fake vendors removed successfully.');
        $this->table(
            ['Table', 'Remaining Rows'],
            [
                ['users (Super Admin only)', DB::table('users')->count()],
                ['customers', DB::table('customers')->count()],
                ['vendors', DB::table('vendors')->count()],
                ['categories', DB::table('categories')->count()],
                ['products', DB::table('products')->count()],
                ['orders', DB::table('orders')->count()],
                ['payments', DB::table('payments')->count()],
                ['reviews', DB::table('reviews')->count()],
                ['coupons', DB::table('coupons')->count()],
                ['journal_posts', DB::table('journal_posts')->count()],
                ['banners', DB::table('banners')->count()],
            ]
        );

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'reward_points_balance')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->unsignedBigInteger('reward_points_balance')->default(0)->after('wallet_balance');
            });
        }

        if (! Schema::hasColumn('distributors', 'reward_points_balance')) {
            Schema::table('distributors', function (Blueprint $table): void {
                $table->unsignedBigInteger('reward_points_balance')->default(0)->after('commission_rate');
            });
        }

        Schema::table('product_units', function (Blueprint $table): void {
            if (! Schema::hasColumn('product_units', 'reward_claimed_by_user_id')) {
                $table->foreignId('reward_claimed_by_user_id')->nullable()->after('unlogged_sale_flagged_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('product_units', 'reward_claimed_at')) {
                $table->timestampTz('reward_claimed_at')->nullable()->after('reward_claimed_by_user_id');
            }
            if (! Schema::hasColumn('product_units', 'reward_points_awarded')) {
                $table->unsignedInteger('reward_points_awarded')->default(0)->after('reward_claimed_at');
            }
        });

        if (! Schema::hasTable('reward_pack_rules')) {
            Schema::create('reward_pack_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('pack_label', 40); // e.g. 100g, 200g, 1kg
                $table->unsignedInteger('weight_grams')->unique();
                $table->unsignedInteger('customer_points')->default(0);
                $table->unsignedInteger('distributor_purchase_points')->default(0);
                $table->unsignedInteger('distributor_sale_points')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestampsTz();
            });
        }

        if (! Schema::hasTable('reward_gifts')) {
            Schema::create('reward_gifts', function (Blueprint $table): void {
                $table->id();
                $table->string('audience', 24)->index(); // customer | distributor
                $table->string('title', 160);
                $table->string('subtitle', 255)->nullable();
                $table->string('category', 64)->nullable();
                $table->string('icon_emoji', 16)->nullable();
                $table->string('image_url', 255)->nullable();
                $table->unsignedBigInteger('points_required');
                $table->decimal('estimated_value_inr', 14, 2)->default(0.00);
                $table->unsignedInteger('stock_quantity')->nullable(); // null = unlimited
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestampsTz();
            });
        }

        if (! Schema::hasTable('reward_transactions')) {
            Schema::create('reward_transactions', function (Blueprint $table): void {
                $table->id();
                $table->string('audience', 24)->index(); // customer | distributor
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->foreignId('distributor_id')->nullable()->constrained('distributors')->cascadeOnDelete();
                $table->string('type', 16)->index(); // credit | debit
                $table->string('source', 40)->index(); // qr_scan | online_order | distributor_purchase | distributor_sale | gift_redemption | ...
                $table->unsignedBigInteger('points');
                $table->unsignedBigInteger('balance_after')->default(0);
                $table->unsignedInteger('pack_weight_grams')->nullable();
                $table->unsignedInteger('quantity')->default(1);
                $table->string('reference_type', 120)->nullable();
                $table->string('reference_id', 120)->nullable();
                $table->string('description', 255);
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampTz('created_at')->useCurrent();

                $table->index(['audience', 'user_id']);
                $table->index(['audience', 'distributor_id']);
                $table->index(['reference_type', 'reference_id']);
            });
        }

        if (! Schema::hasTable('reward_redemptions')) {
            Schema::create('reward_redemptions', function (Blueprint $table): void {
                $table->id();
                $table->string('redemption_number', 40)->unique();
                $table->string('audience', 24)->index(); // customer | distributor
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('distributor_id')->nullable()->constrained('distributors')->nullOnDelete();
                $table->foreignId('reward_gift_id')->nullable()->constrained('reward_gifts')->nullOnDelete();
                $table->string('gift_title_snapshot', 160);
                $table->unsignedBigInteger('points_spent');
                $table->decimal('estimated_value_inr', 14, 2)->default(0.00);
                $table->string('status', 32)->default('pending')->index();
                $table->string('recipient_name', 160);
                $table->string('recipient_phone', 40);
                $table->json('delivery_address')->nullable();
                $table->string('courier_name', 120)->nullable();
                $table->string('tracking_number', 120)->nullable();
                $table->string('tracking_url', 255)->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestampTz('approved_at')->nullable();
                $table->timestampTz('dispatched_at')->nullable();
                $table->timestampTz('delivered_at')->nullable();
                $table->timestampTz('rejected_at')->nullable();
                $table->foreignId('processed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();
            });
        }

        // Seed official Henley Family Rewards pack-weight rules (exact values from brand specification)
        if (DB::table('reward_pack_rules')->count() === 0) {
            $now = now();
            DB::table('reward_pack_rules')->insert([
                ['pack_label' => '100g', 'weight_grams' => 100, 'customer_points' => 3, 'distributor_purchase_points' => 3, 'distributor_sale_points' => 2, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['pack_label' => '200g', 'weight_grams' => 200, 'customer_points' => 9, 'distributor_purchase_points' => 15, 'distributor_sale_points' => 10, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['pack_label' => '300g', 'weight_grams' => 300, 'customer_points' => 15, 'distributor_purchase_points' => 15, 'distributor_sale_points' => 10, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
                ['pack_label' => '400g', 'weight_grams' => 400, 'customer_points' => 21, 'distributor_purchase_points' => 27, 'distributor_sale_points' => 18, 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
                ['pack_label' => '600g', 'weight_grams' => 600, 'customer_points' => 33, 'distributor_purchase_points' => 39, 'distributor_sale_points' => 26, 'is_active' => true, 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],
                ['pack_label' => '1kg', 'weight_grams' => 1000, 'customer_points' => 60, 'distributor_purchase_points' => 60, 'distributor_sale_points' => 40, 'is_active' => true, 'sort_order' => 6, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // Seed official Henley Family Rewards Gift Catalog (Customer & Distributor tiers)
        if (DB::table('reward_gifts')->count() === 0) {
            $now = now();
            DB::table('reward_gifts')->insert([
                // Retail Customer Premium Gifts (3 Points = ₹1 Reward Value)
                ['audience' => 'customer', 'title' => 'Premium Tea Cup Set', 'subtitle' => 'Fine porcelain gold-rimmed tea cup & saucer set', 'category' => 'Tableware', 'icon_emoji' => '☕', 'points_required' => 900, 'estimated_value_inr' => 300.00, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'customer', 'title' => 'Electric Kettle', 'subtitle' => 'Stainless steel rapid-boil electric tea kettle', 'category' => 'Appliances', 'icon_emoji' => '🫖', 'points_required' => 1800, 'estimated_value_inr' => 600.00, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'customer', 'title' => 'Non-Stick Cookware Set', 'subtitle' => 'Multi-piece premium non-stick kitchen cookware set', 'category' => 'Kitchen', 'icon_emoji' => '🍳', 'points_required' => 3000, 'estimated_value_inr' => 1000.00, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'customer', 'title' => 'Pressure Cooker', 'subtitle' => 'Heavy-base stainless steel family pressure cooker', 'category' => 'Kitchen', 'icon_emoji' => '🍲', 'points_required' => 4500, 'estimated_value_inr' => 1500.00, 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'customer', 'title' => 'Luxury Dinner Set', 'subtitle' => 'Complete gold-accented fine ceramic dinnerware set', 'category' => 'Tableware', 'icon_emoji' => '🍽️', 'points_required' => 6000, 'estimated_value_inr' => 2000.00, 'is_active' => true, 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],

                // Distributor / Direct Retailer Milestone Rewards (1 Point = ₹0.06 Reward Value)
                ['audience' => 'distributor', 'title' => 'Bicycle', 'subtitle' => 'Premium geared city & leisure bicycle', 'category' => 'Mobility', 'icon_emoji' => '🚲', 'points_required' => 6000, 'estimated_value_inr' => 6000.00, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'distributor', 'title' => 'Smart LED TV', 'subtitle' => 'Full HD / 4K Smart LED Television', 'category' => 'Electronics', 'icon_emoji' => '📺', 'points_required' => 12000, 'estimated_value_inr' => 12000.00, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'distributor', 'title' => 'Double Door Refrigerator', 'subtitle' => 'Frost-free inverter double door refrigerator', 'category' => 'Appliances', 'icon_emoji' => '🧊', 'points_required' => 20000, 'estimated_value_inr' => 20000.00, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'distributor', 'title' => 'Electric Scooter', 'subtitle' => 'Eco-friendly electric two-wheeler scooter', 'category' => 'Vehicles', 'icon_emoji' => '🛵', 'points_required' => 40000, 'estimated_value_inr' => 40000.00, 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'distributor', 'title' => 'Hero Splendor', 'subtitle' => 'Brand new Hero Splendor motorcycle', 'category' => 'Vehicles', 'icon_emoji' => '🏍️', 'points_required' => 100000, 'estimated_value_inr' => 60000.00, 'is_active' => true, 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],
                ['audience' => 'distributor', 'title' => 'Hyundai Creta', 'subtitle' => 'Grand milestone award — Hyundai Creta SUV', 'category' => 'Grand Prizes', 'icon_emoji' => '🚙', 'points_required' => 2500000, 'estimated_value_inr' => 1500000.00, 'is_active' => true, 'sort_order' => 6, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('reward_transactions');
        Schema::dropIfExists('reward_gifts');
        Schema::dropIfExists('reward_pack_rules');

        Schema::table('product_units', function (Blueprint $table): void {
            if (Schema::hasColumn('product_units', 'reward_claimed_by_user_id')) {
                $table->dropConstrainedForeignId('reward_claimed_by_user_id');
            }
            foreach (['reward_claimed_at', 'reward_points_awarded'] as $col) {
                if (Schema::hasColumn('product_units', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        if (Schema::hasColumn('distributors', 'reward_points_balance')) {
            Schema::table('distributors', fn (Blueprint $t) => $t->dropColumn('reward_points_balance'));
        }
        if (Schema::hasColumn('users', 'reward_points_balance')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('reward_points_balance'));
        }
    }
};

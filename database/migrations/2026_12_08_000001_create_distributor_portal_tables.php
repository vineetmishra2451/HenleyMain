<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributors', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('type', 32)->default('distributor')->index();
            $table->string('contact_person')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('territory')->nullable()->index();
            $table->jsonb('address')->nullable();
            $table->string('gstin', 32)->nullable();
            $table->decimal('commission_rate', 5, 2)->default(0.00);
            $table->string('status', 32)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['type', 'status']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('distributor_id')->nullable()->after('vendor_id')->constrained('distributors')->nullOnDelete();
            $table->index('distributor_id');
        });

        Schema::create('distributor_inventories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained('distributors')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->integer('quantity_assigned')->default(0);
            $table->integer('quantity_sold')->default(0);
            $table->integer('quantity_returned')->default(0);
            $table->integer('quantity_on_hand')->default(0);
            $table->integer('low_stock_threshold')->default(5);
            $table->timestampTz('last_assigned_at')->nullable();
            $table->timestampTz('last_sold_at')->nullable();
            $table->timestampsTz();

            $table->unique(['distributor_id', 'product_variant_id'], 'dist_inv_unique');
            $table->index(['distributor_id', 'quantity_on_hand']);
        });

        Schema::create('distributor_sales', function (Blueprint $table): void {
            $table->id();
            $table->string('sale_number', 40)->unique();
            $table->foreignId('distributor_id')->constrained('distributors')->cascadeOnDelete();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sold_at');
            $table->string('buyer_name')->nullable();
            $table->string('buyer_phone', 32)->nullable();
            $table->string('payment_mode', 32)->default('cash')->index();
            $table->string('payment_reference')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0.00);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->string('status', 32)->default('completed')->index();
            $table->text('notes')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->timestampsTz();

            $table->index(['distributor_id', 'sold_at']);
            $table->index(['distributor_id', 'status']);
        });

        Schema::create('distributor_sale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_sale_id')->constrained('distributor_sales')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('product_name');
            $table->string('variant_label')->nullable();
            $table->string('sku')->nullable();
            $table->integer('quantity');
            $table->decimal('mrp_price', 12, 2)->default(0.00);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestampsTz();

            $table->index('distributor_sale_id');
        });

        Schema::create('distributor_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained('distributors')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32)->index();
            $table->integer('quantity_delta');
            $table->integer('balance_after');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['distributor_id', 'created_at']);
            $table->index(['distributor_id', 'product_variant_id']);
        });

        Schema::create('distributor_restock_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('distributor_id')->constrained('distributors')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('requested_quantity');
            $table->string('status', 32)->default('pending')->index();
            $table->text('notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();

            $table->index(['distributor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distributor_restock_requests');
        Schema::dropIfExists('distributor_stock_movements');
        Schema::dropIfExists('distributor_sale_items');
        Schema::dropIfExists('distributor_sales');
        Schema::dropIfExists('distributor_inventories');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['distributor_id']);
            $table->dropColumn('distributor_id');
        });

        Schema::dropIfExists('distributors');
    }
};

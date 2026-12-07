<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('requires_unit_serialization')->default(false)->after('is_bestseller');
        });

        Schema::create('product_unit_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_code', 40)->unique();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->integer('quantity');
            $table->date('manufactured_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->string('unit_code', 24)->unique();
            $table->foreignId('batch_id')->nullable()->constrained('product_unit_batches')->nullOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('status', 32)->default('in_warehouse')->index();
            $table->foreignId('distributor_id')->nullable()->constrained('distributors')->nullOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->nullable();
            $table->foreignId('distributor_sale_id')->nullable()->constrained('distributor_sales')->nullOnDelete();
            $table->foreignId('distributor_sale_item_id')->nullable()->constrained('distributor_sale_items')->nullOnDelete();
            $table->foreignId('sold_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sold_at')->nullable();
            $table->decimal('sold_price', 12, 2)->nullable();
            $table->unsignedInteger('customer_scan_count')->default(0);
            $table->timestampTz('first_customer_scanned_at')->nullable();
            $table->timestampTz('unlogged_sale_flagged_at')->nullable()->index();
            $table->timestampsTz();

            $table->index(['distributor_id', 'status']);
            $table->index(['product_variant_id', 'status']);
            $table->index(['status', 'assigned_at']);
            $table->index('distributor_sale_id');
        });

        Schema::create('product_unit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_unit_id')->constrained('product_units')->cascadeOnDelete();
            $table->string('event_type', 40)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('distributor_id')->nullable()->constrained('distributors')->nullOnDelete();
            $table->foreignId('distributor_sale_id')->nullable()->constrained('distributor_sales')->nullOnDelete();
            $table->jsonb('metadata')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['product_unit_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_events');
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('product_unit_batches');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('requires_unit_serialization');
        });
    }
};

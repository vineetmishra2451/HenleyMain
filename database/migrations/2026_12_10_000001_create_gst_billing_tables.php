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
            $table->string('hsn_code', 16)->nullable()->after('tax_rate_percent');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('buyer_business_name')->nullable()->after('customer_snapshot');
            $table->string('buyer_gstin', 20)->nullable()->after('buyer_business_name')->index();
            $table->boolean('is_b2b')->default(false)->after('buyer_gstin')->index();
        });

        Schema::table('vendors', function (Blueprint $table): void {
            $table->string('billing_state', 64)->nullable()->after('gstin');
            $table->string('invoice_prefix', 16)->nullable()->after('billing_state');
        });

        Schema::create('invoice_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 64);
            $table->string('financial_year', 16);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestampsTz();

            $table->unique(['scope_key', 'financial_year'], 'inv_seq_scope_fy_unique');
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_number', 48)->unique();
            $table->string('financial_year', 16)->index();
            $table->unsignedInteger('sequence_number');
            $table->string('invoice_type', 16)->default('b2c')->index();
            $table->string('status', 32)->default('issued')->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('distributor_sale_id')->nullable()->constrained('distributor_sales')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at')->index();

            // Seller snapshot
            $table->string('seller_name');
            $table->string('seller_gstin', 20)->nullable();
            $table->string('seller_pan', 16)->nullable();
            $table->string('seller_state', 64)->nullable();
            $table->string('seller_state_code', 4)->nullable();
            $table->text('seller_address')->nullable();

            // Buyer snapshot
            $table->string('buyer_name');
            $table->string('buyer_business_name')->nullable();
            $table->string('buyer_gstin', 20)->nullable()->index();
            $table->string('buyer_email')->nullable();
            $table->string('buyer_phone', 32)->nullable();
            $table->string('buyer_state', 64)->nullable();
            $table->string('buyer_state_code', 4)->nullable();
            $table->text('buyer_address')->nullable();

            $table->string('place_of_supply', 80)->nullable();
            $table->boolean('is_interstate')->default(false);
            $table->string('tax_mode', 16)->default('exclusive');

            // Financial breakdown
            $table->decimal('taxable_amount', 12, 2)->default(0.00);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->decimal('shipping_amount', 12, 2)->default(0.00);
            $table->decimal('cgst_amount', 12, 2)->default(0.00);
            $table->decimal('sgst_amount', 12, 2)->default(0.00);
            $table->decimal('igst_amount', 12, 2)->default(0.00);
            $table->decimal('total_tax_amount', 12, 2)->default(0.00);
            $table->decimal('round_off', 8, 2)->default(0.00);
            $table->decimal('grand_total', 12, 2)->default(0.00);
            $table->string('currency', 8)->default('INR');

            $table->timestampTz('emailed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['financial_year', 'invoice_type']);
            $table->index(['order_id', 'vendor_id']);
            $table->index(['vendor_id', 'issued_at']);
        });

        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('description');
            $table->string('variant_label')->nullable();
            $table->string('sku')->nullable();
            $table->string('hsn_code', 16)->default('0902');
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->decimal('taxable_value', 12, 2);
            $table->decimal('gst_rate', 5, 2)->default(5.00);
            $table->decimal('cgst_rate', 5, 2)->default(0.00);
            $table->decimal('cgst_amount', 12, 2)->default(0.00);
            $table->decimal('sgst_rate', 5, 2)->default(0.00);
            $table->decimal('sgst_amount', 12, 2)->default(0.00);
            $table->decimal('igst_rate', 5, 2)->default(0.00);
            $table->decimal('igst_amount', 12, 2)->default(0.00);
            $table->decimal('line_total', 12, 2);
            $table->timestampsTz();

            $table->index('hsn_code');
        });

        Schema::create('credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('credit_note_number', 48)->unique();
            $table->string('financial_year', 16)->index();
            $table->unsignedInteger('sequence_number');
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at')->index();
            $table->string('reason', 32)->default('return');
            $table->text('reason_notes')->nullable();
            $table->decimal('taxable_amount', 12, 2)->default(0.00);
            $table->decimal('cgst_amount', 12, 2)->default(0.00);
            $table->decimal('sgst_amount', 12, 2)->default(0.00);
            $table->decimal('igst_amount', 12, 2)->default(0.00);
            $table->decimal('total_tax_amount', 12, 2)->default(0.00);
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->string('status', 32)->default('issued')->index();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('emailed_at')->nullable();
            $table->timestampsTz();

            $table->index(['financial_year', 'issued_at']);
            $table->index(['user_id', 'issued_at']);
        });

        Schema::create('credit_note_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('credit_notes')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->nullOnDelete();
            $table->string('description');
            $table->string('hsn_code', 16)->default('0902');
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('taxable_value', 12, 2);
            $table->decimal('gst_rate', 5, 2)->default(5.00);
            $table->decimal('cgst_amount', 12, 2)->default(0.00);
            $table->decimal('sgst_amount', 12, 2)->default(0.00);
            $table->decimal('igst_amount', 12, 2)->default(0.00);
            $table->decimal('line_total', 12, 2);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');

        Schema::table('vendors', function (Blueprint $table): void {
            $table->dropColumn(['billing_state', 'invoice_prefix']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['buyer_business_name', 'buyer_gstin', 'is_b2b']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('hsn_code');
        });
    }
};

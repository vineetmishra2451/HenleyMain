<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('courier_name')->nullable()->change();
            $table->string('tracking_number')->nullable()->change();

            if (! Schema::hasColumn('shipments', 'provider')) {
                $table->string('provider', 30)->default('shiprocket')->index()->after('shipment_number');
            }
            if (! Schema::hasColumn('shipments', 'shiprocket_order_id')) {
                $table->string('shiprocket_order_id', 64)->nullable()->index()->after('provider');
            }
            if (! Schema::hasColumn('shipments', 'shiprocket_shipment_id')) {
                $table->string('shiprocket_shipment_id', 64)->nullable()->index()->after('shiprocket_order_id');
            }
            if (! Schema::hasColumn('shipments', 'shiprocket_channel_id')) {
                $table->string('shiprocket_channel_id', 64)->nullable()->after('shiprocket_shipment_id');
            }
            if (! Schema::hasColumn('shipments', 'shiprocket_courier_id')) {
                $table->unsignedInteger('shiprocket_courier_id')->nullable()->after('shiprocket_channel_id');
            }
            if (! Schema::hasColumn('shipments', 'awb_code')) {
                $table->string('awb_code', 64)->nullable()->index()->after('tracking_number');
            }
            if (! Schema::hasColumn('shipments', 'label_url')) {
                $table->text('label_url')->nullable()->after('tracking_url');
            }
            if (! Schema::hasColumn('shipments', 'manifest_url')) {
                $table->text('manifest_url')->nullable()->after('label_url');
            }
            if (! Schema::hasColumn('shipments', 'invoice_url')) {
                $table->text('invoice_url')->nullable()->after('manifest_url');
            }
            if (! Schema::hasColumn('shipments', 'pickup_location')) {
                $table->string('pickup_location', 120)->nullable()->after('invoice_url');
            }
            if (! Schema::hasColumn('shipments', 'pickup_scheduled_at')) {
                $table->timestampTz('pickup_scheduled_at')->nullable()->after('pickup_location');
            }
            if (! Schema::hasColumn('shipments', 'pickup_token_number')) {
                $table->string('pickup_token_number', 80)->nullable()->after('pickup_scheduled_at');
            }
            if (! Schema::hasColumn('shipments', 'etd')) {
                $table->string('etd', 64)->nullable()->after('pickup_token_number');
            }
            if (! Schema::hasColumn('shipments', 'weight_kg')) {
                $table->decimal('weight_kg', 8, 3)->default(0.500)->after('etd');
            }
            if (! Schema::hasColumn('shipments', 'length_cm')) {
                $table->decimal('length_cm', 6, 2)->default(15.00)->after('weight_kg');
            }
            if (! Schema::hasColumn('shipments', 'breadth_cm')) {
                $table->decimal('breadth_cm', 6, 2)->default(15.00)->after('length_cm');
            }
            if (! Schema::hasColumn('shipments', 'height_cm')) {
                $table->decimal('height_cm', 6, 2)->default(10.00)->after('breadth_cm');
            }
            if (! Schema::hasColumn('shipments', 'shipping_charges')) {
                $table->decimal('shipping_charges', 10, 2)->default(0.00)->after('height_cm');
            }
            if (! Schema::hasColumn('shipments', 'cod_amount')) {
                $table->decimal('cod_amount', 10, 2)->default(0.00)->after('shipping_charges');
            }
            if (! Schema::hasColumn('shipments', 'current_location')) {
                $table->string('current_location', 255)->nullable()->after('status');
            }
            if (! Schema::hasColumn('shipments', 'last_tracking_event')) {
                $table->string('last_tracking_event', 255)->nullable()->after('current_location');
            }
            if (! Schema::hasColumn('shipments', 'tracking_history')) {
                $table->json('tracking_history')->nullable()->after('last_tracking_event');
            }
            if (! Schema::hasColumn('shipments', 'raw_payload')) {
                $table->json('raw_payload')->nullable()->after('tracking_history');
            }
            if (! Schema::hasColumn('shipments', 'last_synced_at')) {
                $table->timestampTz('last_synced_at')->nullable()->after('delivered_at');
            }
        });

        if (! Schema::hasTable('marketplace_connections')) {
            Schema::create('marketplace_connections', function (Blueprint $table): void {
                $table->id();
                $table->string('channel', 32)->unique(); // amazon | flipkart
                $table->string('display_name', 120);
                $table->string('seller_id', 120)->nullable();
                $table->string('marketplace_id', 64)->nullable();
                $table->string('status', 32)->default('disconnected')->index();
                $table->boolean('is_enabled')->default(false);
                $table->text('credentials')->nullable(); // encrypted JSON
                $table->unsignedInteger('orders_synced_count')->default(0);
                $table->unsignedInteger('active_listings_count')->default(0);
                $table->unsignedInteger('pending_dispatch_count')->default(0);
                $table->decimal('revenue_synced', 14, 2)->default(0.00);
                $table->timestampTz('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->json('sync_summary')->nullable();
                $table->timestampsTz();
            });
        }

        if (! Schema::hasTable('marketplace_orders')) {
            Schema::create('marketplace_orders', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('marketplace_connection_id')
                    ->constrained('marketplace_connections')
                    ->cascadeOnDelete();
                $table->string('channel', 32)->index(); // amazon | flipkart
                $table->string('external_order_id', 120);
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->string('status', 64)->index();
                $table->string('fulfillment_channel', 32)->nullable(); // FBA, MFN, FBF, Seller
                $table->string('buyer_name', 160)->nullable();
                $table->string('buyer_city', 120)->nullable();
                $table->string('buyer_state', 120)->nullable();
                $table->string('buyer_pincode', 20)->nullable();
                $table->unsignedInteger('items_count')->default(1);
                $table->decimal('order_total', 12, 2)->default(0.00);
                $table->string('currency', 8)->default('INR');
                $table->timestampTz('ordered_at')->nullable()->index();
                $table->timestampTz('ship_by_date')->nullable();
                $table->string('awb_code', 80)->nullable();
                $table->json('raw_payload')->nullable();
                $table->timestampsTz();

                $table->unique(['channel', 'external_order_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_orders');
        Schema::dropIfExists('marketplace_connections');

        Schema::table('shipments', function (Blueprint $table): void {
            $cols = [
                'provider', 'shiprocket_order_id', 'shiprocket_shipment_id', 'shiprocket_channel_id',
                'shiprocket_courier_id', 'awb_code', 'label_url', 'manifest_url', 'invoice_url',
                'pickup_location', 'pickup_scheduled_at', 'pickup_token_number', 'etd',
                'weight_kg', 'length_cm', 'breadth_cm', 'height_cm', 'shipping_charges',
                'cod_amount', 'current_location', 'last_tracking_event', 'tracking_history',
                'raw_payload', 'last_synced_at',
            ];
            $existing = array_filter($cols, fn (string $c): bool => Schema::hasColumn('shipments', $c));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};

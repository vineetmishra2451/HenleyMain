<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ShipmentStatus;
use App\Models\Scopes\VendorScope;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $vendor_id
 * @property string $shipment_number
 * @property string $provider
 * @property string|null $shiprocket_order_id
 * @property string|null $shiprocket_shipment_id
 * @property string|null $shiprocket_channel_id
 * @property int|null $shiprocket_courier_id
 * @property string|null $courier_name
 * @property string|null $tracking_number
 * @property string|null $awb_code
 * @property string|null $tracking_url
 * @property string|null $label_url
 * @property string|null $manifest_url
 * @property string|null $invoice_url
 * @property string|null $pickup_location
 * @property \Carbon\Carbon|null $pickup_scheduled_at
 * @property string|null $pickup_token_number
 * @property string|null $etd
 * @property float $weight_kg
 * @property float $length_cm
 * @property float $breadth_cm
 * @property float $height_cm
 * @property float $shipping_charges
 * @property float $cod_amount
 * @property ShipmentStatus $status
 * @property string|null $current_location
 * @property string|null $last_tracking_event
 * @property array<int, array<string, mixed>>|null $tracking_history
 * @property array<string, mixed>|null $raw_payload
 * @property \Carbon\Carbon|null $shipped_at
 * @property \Carbon\Carbon|null $delivered_at
 * @property \Carbon\Carbon|null $last_synced_at
 */
#[ScopedBy([VendorScope::class])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use HasFactory, LogsActivity;

    protected $fillable = [
        'order_id',
        'vendor_id',
        'shipment_number',
        'provider',
        'shiprocket_order_id',
        'shiprocket_shipment_id',
        'shiprocket_channel_id',
        'shiprocket_courier_id',
        'courier_name',
        'tracking_number',
        'awb_code',
        'tracking_url',
        'label_url',
        'manifest_url',
        'invoice_url',
        'pickup_location',
        'pickup_scheduled_at',
        'pickup_token_number',
        'etd',
        'weight_kg',
        'length_cm',
        'breadth_cm',
        'height_cm',
        'shipping_charges',
        'cod_amount',
        'status',
        'current_location',
        'last_tracking_event',
        'tracking_history',
        'raw_payload',
        'shipped_at',
        'delivered_at',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'shiprocket_courier_id' => 'integer',
            'weight_kg' => 'decimal:3',
            'length_cm' => 'decimal:2',
            'breadth_cm' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'shipping_charges' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'tracking_history' => 'array',
            'raw_payload' => 'array',
            'pickup_scheduled_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function isShiprocket(): bool
    {
        return ($this->provider ?? 'shiprocket') === 'shiprocket' && filled($this->shiprocket_shipment_id);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['shipment_number', 'provider', 'courier_name', 'awb_code', 'tracking_number', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketplaceChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $marketplace_connection_id
 * @property MarketplaceChannel $channel
 * @property string $external_order_id
 * @property int|null $order_id
 * @property string $status
 * @property string|null $fulfillment_channel
 * @property string|null $buyer_name
 * @property string|null $buyer_city
 * @property string|null $buyer_state
 * @property string|null $buyer_pincode
 * @property int $items_count
 * @property float $order_total
 * @property string $currency
 * @property \Carbon\Carbon|null $ordered_at
 * @property \Carbon\Carbon|null $ship_by_date
 * @property string|null $awb_code
 * @property array<string, mixed>|null $raw_payload
 */
class MarketplaceOrder extends Model
{
    protected $fillable = [
        'marketplace_connection_id',
        'channel',
        'external_order_id',
        'order_id',
        'status',
        'fulfillment_channel',
        'buyer_name',
        'buyer_city',
        'buyer_state',
        'buyer_pincode',
        'items_count',
        'order_total',
        'currency',
        'ordered_at',
        'ship_by_date',
        'awb_code',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MarketplaceChannel::class,
            'items_count' => 'integer',
            'order_total' => 'decimal:2',
            'ordered_at' => 'datetime',
            'ship_by_date' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<MarketplaceConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketplaceConnection::class, 'marketplace_connection_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

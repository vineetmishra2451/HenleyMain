<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MarketplaceChannel;
use App\Enums\MarketplaceConnectionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property MarketplaceChannel $channel
 * @property string $display_name
 * @property string|null $seller_id
 * @property string|null $marketplace_id
 * @property MarketplaceConnectionStatus $status
 * @property bool $is_enabled
 * @property array<string, mixed>|null $credentials
 * @property int $orders_synced_count
 * @property int $active_listings_count
 * @property int $pending_dispatch_count
 * @property float $revenue_synced
 * @property \Carbon\Carbon|null $last_synced_at
 * @property string|null $last_error
 * @property array<string, mixed>|null $sync_summary
 */
class MarketplaceConnection extends Model
{
    protected $fillable = [
        'channel',
        'display_name',
        'seller_id',
        'marketplace_id',
        'status',
        'is_enabled',
        'credentials',
        'orders_synced_count',
        'active_listings_count',
        'pending_dispatch_count',
        'revenue_synced',
        'last_synced_at',
        'last_error',
        'sync_summary',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MarketplaceChannel::class,
            'status' => MarketplaceConnectionStatus::class,
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'orders_synced_count' => 'integer',
            'active_listings_count' => 'integer',
            'pending_dispatch_count' => 'integer',
            'revenue_synced' => 'decimal:2',
            'last_synced_at' => 'datetime',
            'sync_summary' => 'array',
        ];
    }

    /**
     * @return HasMany<MarketplaceOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(MarketplaceOrder::class);
    }

    public function isConnected(): bool
    {
        return $this->status === MarketplaceConnectionStatus::CONNECTED && $this->is_enabled;
    }
}

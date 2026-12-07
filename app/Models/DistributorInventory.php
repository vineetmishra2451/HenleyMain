<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\DistributorScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Admin-assigned inventory held by a Distributor, Retail Store, or Field Salesperson.
 * Strictly read-only for distributors — mutations happen only via DistributorInventoryService.
 *
 * @property int $id
 * @property int $distributor_id
 * @property int $product_variant_id
 * @property int $quantity_assigned
 * @property int $quantity_sold
 * @property int $quantity_returned
 * @property int $quantity_on_hand
 * @property int $low_stock_threshold
 */
#[ScopedBy([DistributorScope::class])]
class DistributorInventory extends Model
{
    protected $fillable = [
        'distributor_id',
        'product_variant_id',
        'quantity_assigned',
        'quantity_sold',
        'quantity_returned',
        'quantity_on_hand',
        'low_stock_threshold',
        'last_assigned_at',
        'last_sold_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity_assigned' => 'integer',
            'quantity_sold' => 'integer',
            'quantity_returned' => 'integer',
            'quantity_on_hand' => 'integer',
            'low_stock_threshold' => 'integer',
            'last_assigned_at' => 'datetime',
            'last_sold_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Distributor, $this>
     */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function isLowStock(): bool
    {
        return $this->quantity_on_hand > 0 && $this->quantity_on_hand <= $this->low_stock_threshold;
    }

    public function isOutOfStock(): bool
    {
        return $this->quantity_on_hand <= 0;
    }
}

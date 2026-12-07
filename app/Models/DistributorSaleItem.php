<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $distributor_sale_id
 * @property int $product_variant_id
 * @property string $product_name
 * @property string|null $variant_label
 * @property string|null $sku
 * @property int $quantity
 * @property float $mrp_price
 * @property float $unit_price
 * @property float $line_total
 */
class DistributorSaleItem extends Model
{
    protected $fillable = [
        'distributor_sale_id',
        'product_variant_id',
        'product_name',
        'variant_label',
        'sku',
        'quantity',
        'mrp_price',
        'unit_price',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'mrp_price' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<DistributorSale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(DistributorSale::class, 'distributor_sale_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}

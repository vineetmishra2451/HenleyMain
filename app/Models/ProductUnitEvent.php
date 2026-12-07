<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductUnitEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable birth-to-sale timeline entry for a serialized ProductUnit.
 */
class ProductUnitEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_unit_id',
        'event_type',
        'actor_id',
        'distributor_id',
        'distributor_sale_id',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => ProductUnitEventType::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ProductUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<Distributor, $this>
     */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /**
     * @return BelongsTo<DistributorSale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(DistributorSale::class, 'distributor_sale_id');
    }
}

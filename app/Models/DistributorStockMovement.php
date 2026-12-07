<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DistributorMovementType;
use App\Models\Scopes\DistributorScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit ledger for distributor stock assignments, sales, voids, and recalls.
 *
 * @property int $id
 * @property int $distributor_id
 * @property int $product_variant_id
 * @property int|null $actor_id
 * @property DistributorMovementType $type
 * @property int $quantity_delta
 * @property int $balance_after
 */
#[ScopedBy([DistributorScope::class])]
class DistributorStockMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'distributor_id',
        'product_variant_id',
        'actor_id',
        'type',
        'quantity_delta',
        'balance_after',
        'reference_type',
        'reference_id',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => DistributorMovementType::class,
            'quantity_delta' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

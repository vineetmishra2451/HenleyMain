<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RestockRequestStatus;
use App\Models\Scopes\DistributorScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $distributor_id
 * @property int $product_variant_id
 * @property int $requested_quantity
 * @property RestockRequestStatus $status
 */
#[ScopedBy([DistributorScope::class])]
class DistributorRestockRequest extends Model
{
    protected $fillable = [
        'distributor_id',
        'product_variant_id',
        'requested_by_user_id',
        'requested_quantity',
        'status',
        'notes',
        'admin_notes',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_quantity' => 'integer',
            'status' => RestockRequestStatus::class,
            'reviewed_at' => 'datetime',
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
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}

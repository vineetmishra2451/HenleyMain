<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Models\Scopes\DistributorScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Offline / In-Store / Field Sale logged manually by a Distributor, Store, or Salesperson.
 *
 * @property int $id
 * @property string $sale_number
 * @property int $distributor_id
 * @property int|null $recorded_by_user_id
 * @property DistributorPaymentMode $payment_mode
 * @property DistributorSaleStatus $status
 * @property float $subtotal
 * @property float $discount_amount
 * @property float $total_amount
 */
#[ScopedBy([DistributorScope::class])]
class DistributorSale extends Model
{
    protected $fillable = [
        'sale_number',
        'distributor_id',
        'recorded_by_user_id',
        'sold_at',
        'buyer_name',
        'buyer_phone',
        'payment_mode',
        'payment_reference',
        'subtotal',
        'discount_amount',
        'total_amount',
        'status',
        'notes',
        'void_reason',
        'voided_by_user_id',
        'voided_at',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'voided_at' => 'datetime',
            'payment_mode' => DistributorPaymentMode::class,
            'status' => DistributorSaleStatus::class,
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    public static function generateSaleNumber(): string
    {
        $year = now()->format('Y');

        do {
            $candidate = 'DS-' . $year . '-' . Str::upper(Str::random(6));
        } while (static::withoutGlobalScopes()->where('sale_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * @return BelongsTo<Distributor, $this>
     */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }

    /**
     * @return HasMany<DistributorSaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DistributorSaleItem::class);
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class, 'distributor_sale_id');
    }
}

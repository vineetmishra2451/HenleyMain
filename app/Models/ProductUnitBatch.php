<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $batch_code
 * @property int $product_variant_id
 * @property int $quantity
 */
class ProductUnitBatch extends Model
{
    protected $fillable = [
        'batch_code',
        'product_variant_id',
        'quantity',
        'manufactured_at',
        'expires_at',
        'created_by_user_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'manufactured_at' => 'date',
            'expires_at' => 'date',
        ];
    }

    public static function generateNextCode(): string
    {
        $prefix = 'BCH-' . now()->format('Ym') . '-';
        $next = (int) static::max('id') + 1;

        do {
            $code = $prefix . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('batch_code', $code)->exists());

        return $code;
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
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class, 'batch_id');
    }
}

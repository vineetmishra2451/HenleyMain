<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductUnitStatus;
use App\Models\Scopes\DistributorScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Individual serialized physical piece (tin / box / jar) tracked by unique code & QR.
 *
 * @property int $id
 * @property string $unit_code
 * @property int|null $batch_id
 * @property int $product_variant_id
 * @property ProductUnitStatus $status
 * @property int|null $distributor_id
 * @property int|null $distributor_sale_id
 * @property int|null $distributor_sale_item_id
 * @property float|null $sold_price
 * @property int $customer_scan_count
 */
#[ScopedBy([DistributorScope::class])]
class ProductUnit extends Model
{
    /**
     * Unambiguous Crockford-like alphabet (excludes 0, O, 1, I, L) so codes are easy to read/type.
     */
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'unit_code',
        'batch_id',
        'product_variant_id',
        'status',
        'distributor_id',
        'assigned_by_user_id',
        'assigned_at',
        'distributor_sale_id',
        'distributor_sale_item_id',
        'sold_by_user_id',
        'sold_at',
        'sold_price',
        'customer_scan_count',
        'first_customer_scanned_at',
        'unlogged_sale_flagged_at',
        'reward_claimed_by_user_id',
        'reward_claimed_at',
        'reward_points_awarded',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductUnitStatus::class,
            'assigned_at' => 'datetime',
            'sold_at' => 'datetime',
            'sold_price' => 'decimal:2',
            'customer_scan_count' => 'integer',
            'first_customer_scanned_at' => 'datetime',
            'unlogged_sale_flagged_at' => 'datetime',
            'reward_claimed_at' => 'datetime',
            'reward_points_awarded' => 'integer',
        ];
    }

    public static function generateRandomCode(): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;
        $part1 = '';
        $part2 = '';

        for ($i = 0; $i < 4; $i++) {
            $part1 .= $alphabet[random_int(0, $max)];
            $part2 .= $alphabet[random_int(0, $max)];
        }

        return "HNL-{$part1}-{$part2}";
    }

    /**
     * Extract and normalize a unit code from a scanned QR URL (e.g. https://.../u/HNL-A7K9-M2P4)
     * or raw typed/barcode-gun input (e.g. "hnla7k9m2p4" or "HNL-A7K9-M2P4").
     */
    public static function normalizeCode(string $raw): string
    {
        $trimmed = trim($raw);

        if (preg_match('#/u/([A-Za-z0-9\-]+)#i', $trimmed, $m)) {
            $trimmed = $m[1];
        }

        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $trimmed) ?? '');

        if (str_starts_with($clean, 'HNL') && strlen($clean) === 11) {
            return 'HNL-' . substr($clean, 3, 4) . '-' . substr($clean, 7, 4);
        }

        return strtoupper($trimmed);
    }

    public function qrUrl(): string
    {
        return url('/u/' . $this->unit_code);
    }

    /**
     * @return BelongsTo<ProductUnitBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductUnitBatch::class, 'batch_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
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
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /**
     * @return BelongsTo<DistributorSale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(DistributorSale::class, 'distributor_sale_id');
    }

    /**
     * @return BelongsTo<DistributorSaleItem, $this>
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(DistributorSaleItem::class, 'distributor_sale_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function soldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by_user_id');
    }

    /**
     * @return HasMany<ProductUnitEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ProductUnitEvent::class, 'product_unit_id')->latest('created_at');
    }
}

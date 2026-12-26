<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RewardAudience;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property RewardAudience $audience
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $category
 * @property string|null $icon_emoji
 * @property string|null $image_url
 * @property int $points_required
 * @property float $estimated_value_inr
 * @property int|null $stock_quantity
 * @property bool $is_active
 * @property int $sort_order
 */
class RewardGift extends Model
{
    protected $fillable = [
        'audience',
        'title',
        'subtitle',
        'category',
        'icon_emoji',
        'image_url',
        'points_required',
        'estimated_value_inr',
        'stock_quantity',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'audience' => RewardAudience::class,
            'points_required' => 'integer',
            'estimated_value_inr' => 'decimal:2',
            'stock_quantity' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<RewardRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    public function isInStock(): bool
    {
        return $this->stock_quantity === null || $this->stock_quantity > 0;
    }
}

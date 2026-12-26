<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $pack_label
 * @property int $weight_grams
 * @property int $customer_points
 * @property int $distributor_purchase_points
 * @property int $distributor_sale_points
 * @property bool $is_active
 * @property int $sort_order
 */
class RewardPackRule extends Model
{
    protected $fillable = [
        'pack_label',
        'weight_grams',
        'customer_points',
        'distributor_purchase_points',
        'distributor_sale_points',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'weight_grams' => 'integer',
            'customer_points' => 'integer',
            'distributor_purchase_points' => 'integer',
            'distributor_sale_points' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getDistributorTotalPointsAttribute(): int
    {
        return $this->distributor_purchase_points + $this->distributor_sale_points;
    }
}

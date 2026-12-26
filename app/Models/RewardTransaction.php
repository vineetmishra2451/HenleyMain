<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RewardAudience;
use App\Enums\RewardSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property RewardAudience $audience
 * @property int|null $user_id
 * @property int|null $distributor_id
 * @property string $type
 * @property RewardSource $source
 * @property int $points
 * @property int $balance_after
 * @property int|null $pack_weight_grams
 * @property int $quantity
 * @property string|null $reference_type
 * @property string|null $reference_id
 * @property string $description
 * @property int|null $actor_id
 */
class RewardTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'audience',
        'user_id',
        'distributor_id',
        'type',
        'source',
        'points',
        'balance_after',
        'pack_weight_grams',
        'quantity',
        'reference_type',
        'reference_id',
        'description',
        'actor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'audience' => RewardAudience::class,
            'source' => RewardSource::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'pack_weight_grams' => 'integer',
            'quantity' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

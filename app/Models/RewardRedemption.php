<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RewardAudience;
use App\Enums\RewardRedemptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $redemption_number
 * @property RewardAudience $audience
 * @property int|null $user_id
 * @property int|null $distributor_id
 * @property int|null $reward_gift_id
 * @property string $gift_title_snapshot
 * @property int $points_spent
 * @property float $estimated_value_inr
 * @property RewardRedemptionStatus $status
 * @property string $recipient_name
 * @property string $recipient_phone
 * @property array<string, mixed>|null $delivery_address
 * @property string|null $courier_name
 * @property string|null $tracking_number
 * @property string|null $tracking_url
 * @property string|null $admin_notes
 */
class RewardRedemption extends Model
{
    protected $fillable = [
        'redemption_number',
        'audience',
        'user_id',
        'distributor_id',
        'reward_gift_id',
        'gift_title_snapshot',
        'points_spent',
        'estimated_value_inr',
        'status',
        'recipient_name',
        'recipient_phone',
        'delivery_address',
        'courier_name',
        'tracking_number',
        'tracking_url',
        'admin_notes',
        'approved_at',
        'dispatched_at',
        'delivered_at',
        'rejected_at',
        'processed_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'audience' => RewardAudience::class,
            'status' => RewardRedemptionStatus::class,
            'points_spent' => 'integer',
            'estimated_value_inr' => 'decimal:2',
            'delivery_address' => 'array',
            'approved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public static function generateNumber(): string
    {
        do {
            $num = 'RWD-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
        } while (static::where('redemption_number', $num)->exists());

        return $num;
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
     * @return BelongsTo<RewardGift, $this>
     */
    public function gift(): BelongsTo
    {
        return $this->belongsTo(RewardGift::class, 'reward_gift_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }
}

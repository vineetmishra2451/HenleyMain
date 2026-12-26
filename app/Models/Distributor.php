<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DistributorStatus;
use App\Enums\DistributorType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property DistributorType $type
 * @property string|null $contact_person
 * @property string $email
 * @property string|null $phone
 * @property string|null $territory
 * @property array<string, mixed>|null $address
 * @property string|null $gstin
 * @property float $commission_rate
 * @property DistributorStatus $status
 * @property string|null $notes
 */
class Distributor extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'contact_person',
        'email',
        'phone',
        'territory',
        'address',
        'gstin',
        'commission_rate',
        'reward_points_balance',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => DistributorType::class,
            'status' => DistributorStatus::class,
            'address' => 'array',
            'commission_rate' => 'decimal:2',
            'reward_points_balance' => 'integer',
        ];
    }

    public static function generateNextCode(): string
    {
        $maxId = (int) static::withTrashed()->max('id') + 1;

        do {
            $code = 'DST-' . str_pad((string) $maxId, 3, '0', STR_PAD_LEFT);
            $maxId++;
        } while (static::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<DistributorInventory, $this>
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(DistributorInventory::class);
    }

    /**
     * @return HasMany<DistributorSale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(DistributorSale::class);
    }

    /**
     * @return HasMany<DistributorStockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(DistributorStockMovement::class);
    }

    /**
     * @return HasMany<DistributorRestockRequest, $this>
     */
    public function restockRequests(): HasMany
    {
        return $this->hasMany(DistributorRestockRequest::class);
    }

    /**
     * @return HasMany<ProductUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['code', 'name', 'type', 'email', 'phone', 'territory', 'commission_rate', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}

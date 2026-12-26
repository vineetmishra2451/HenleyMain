<?php

declare(strict_types=1);

namespace App\Enums;

enum RewardAudience: string
{
    case CUSTOMER = 'customer';
    case DISTRIBUTOR = 'distributor';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER => 'Retail Customer',
            self::DISTRIBUTOR => 'Distributor / Retailer',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CUSTOMER => 'primary',
            self::DISTRIBUTOR => 'success',
        };
    }
}

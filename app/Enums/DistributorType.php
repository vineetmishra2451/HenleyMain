<?php

declare(strict_types=1);

namespace App\Enums;

enum DistributorType: string
{
    case DISTRIBUTOR = 'distributor';
    case STORE = 'store';
    case SALESPERSON = 'salesperson';

    public function label(): string
    {
        return match ($this) {
            self::DISTRIBUTOR => 'Distributor',
            self::STORE => 'Retail Store',
            self::SALESPERSON => 'Field Salesperson',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::DISTRIBUTOR => 'primary',
            self::STORE => 'info',
            self::SALESPERSON => 'warning',
        };
    }
}

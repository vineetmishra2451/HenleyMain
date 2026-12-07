<?php

declare(strict_types=1);

namespace App\Enums;

enum ProductUnitStatus: string
{
    case IN_WAREHOUSE = 'in_warehouse';
    case ASSIGNED = 'assigned';
    case SOLD = 'sold';
    case DAMAGED = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::IN_WAREHOUSE => 'In Warehouse',
            self::ASSIGNED => 'Assigned to Partner',
            self::SOLD => 'Sold',
            self::DAMAGED => 'Damaged / Lost',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::IN_WAREHOUSE => 'info',
            self::ASSIGNED => 'warning',
            self::SOLD => 'success',
            self::DAMAGED => 'danger',
        };
    }
}

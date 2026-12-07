<?php

declare(strict_types=1);

namespace App\Enums;

enum DistributorMovementType: string
{
    case ASSIGNED = 'assigned';
    case SALE = 'sale';
    case SALE_VOIDED = 'sale_voided';
    case RECALLED = 'recalled';
    case DAMAGED = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::ASSIGNED => 'Assigned by Admin',
            self::SALE => 'Sale Logged',
            self::SALE_VOIDED => 'Sale Voided (Restored)',
            self::RECALLED => 'Recalled by Admin',
            self::DAMAGED => 'Damaged Write-Off',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ASSIGNED => 'success',
            self::SALE => 'primary',
            self::SALE_VOIDED => 'info',
            self::RECALLED => 'warning',
            self::DAMAGED => 'danger',
        };
    }
}

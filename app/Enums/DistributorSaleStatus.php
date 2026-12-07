<?php

declare(strict_types=1);

namespace App\Enums;

enum DistributorSaleStatus: string
{
    case COMPLETED = 'completed';
    case VOID_REQUESTED = 'void_requested';
    case VOIDED = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::COMPLETED => 'Completed',
            self::VOID_REQUESTED => 'Void Requested',
            self::VOIDED => 'Voided',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::COMPLETED => 'success',
            self::VOID_REQUESTED => 'warning',
            self::VOIDED => 'danger',
        };
    }
}

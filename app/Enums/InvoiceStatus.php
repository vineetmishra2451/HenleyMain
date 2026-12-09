<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceStatus: string
{
    case ISSUED = 'issued';
    case PAID = 'paid';
    case PARTIALLY_CREDITED = 'partially_credited';
    case CREDITED = 'credited';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ISSUED => 'Issued',
            self::PAID => 'Paid',
            self::PARTIALLY_CREDITED => 'Partially Credited',
            self::CREDITED => 'Credited',
            self::CANCELLED => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::ISSUED => 'warning',
            self::PAID => 'success',
            self::PARTIALLY_CREDITED => 'info',
            self::CREDITED => 'danger',
            self::CANCELLED => 'gray',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

enum InvoiceType: string
{
    case B2C = 'b2c';
    case B2B = 'b2b';

    public function label(): string
    {
        return match ($this) {
            self::B2C => 'B2C (Retail)',
            self::B2B => 'B2B (GSTIN)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::B2C => 'gray',
            self::B2B => 'info',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

enum CreditNoteReason: string
{
    case RETURN = 'return';
    case REFUND = 'refund';
    case DAMAGED = 'damaged';
    case PRICE_ADJUSTMENT = 'price_adjustment';
    case CANCELLATION = 'cancellation';

    public function label(): string
    {
        return match ($this) {
            self::RETURN => 'Sales Return',
            self::REFUND => 'Order Refund',
            self::DAMAGED => 'Damaged in Transit',
            self::PRICE_ADJUSTMENT => 'Price / Tax Adjustment',
            self::CANCELLATION => 'Order Cancellation',
        };
    }
}

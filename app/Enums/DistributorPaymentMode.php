<?php

declare(strict_types=1);

namespace App\Enums;

enum DistributorPaymentMode: string
{
    case CASH = 'cash';
    case UPI = 'upi';
    case CARD = 'card';
    case BANK_TRANSFER = 'bank_transfer';
    case CREDIT = 'credit';

    public function label(): string
    {
        return match ($this) {
            self::CASH => 'Cash',
            self::UPI => 'UPI',
            self::CARD => 'Card',
            self::BANK_TRANSFER => 'Bank Transfer',
            self::CREDIT => 'Credit / Pay Later',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CASH => 'success',
            self::UPI => 'info',
            self::CARD => 'primary',
            self::BANK_TRANSFER => 'gray',
            self::CREDIT => 'warning',
        };
    }
}

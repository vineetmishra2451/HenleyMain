<?php

declare(strict_types=1);

namespace App\Enums;

enum RewardRedemptionStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case DISPATCHED = 'dispatched';
    case DELIVERED = 'delivered';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending Review',
            self::APPROVED => 'Approved (Packing Gift)',
            self::DISPATCHED => 'Gift Dispatched',
            self::DELIVERED => 'Delivered',
            self::REJECTED => 'Rejected (Refunded)',
            self::CANCELLED => 'Cancelled (Refunded)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::APPROVED => 'info',
            self::DISPATCHED => 'primary',
            self::DELIVERED => 'success',
            self::REJECTED, self::CANCELLED => 'danger',
        };
    }
}

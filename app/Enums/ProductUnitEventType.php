<?php

declare(strict_types=1);

namespace App\Enums;

enum ProductUnitEventType: string
{
    case CREATED = 'created';
    case ASSIGNED = 'assigned';
    case RECALLED = 'recalled';
    case SOLD = 'sold';
    case SALE_VOIDED = 'sale_voided';
    case DAMAGED = 'damaged';
    case CUSTOMER_SCAN = 'customer_scan';
    case UNLOGGED_SALE_ALERT = 'unlogged_sale_alert';

    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'Unit Code Generated',
            self::ASSIGNED => 'Assigned to Distributor / Store',
            self::RECALLED => 'Recalled to Warehouse',
            self::SOLD => 'Sold (QR Scanned)',
            self::SALE_VOIDED => 'Sale Voided (Returned to Partner)',
            self::DAMAGED => 'Marked Damaged / Lost',
            self::CUSTOMER_SCAN => 'Scanned by Customer',
            self::UNLOGGED_SALE_ALERT => 'Alert: Customer Scanned Unsold Tin',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::CREATED => 'gray',
            self::ASSIGNED => 'info',
            self::RECALLED => 'warning',
            self::SOLD => 'success',
            self::SALE_VOIDED => 'warning',
            self::DAMAGED => 'danger',
            self::CUSTOMER_SCAN => 'info',
            self::UNLOGGED_SALE_ALERT => 'danger',
        };
    }
}

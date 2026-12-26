<?php

declare(strict_types=1);

namespace App\Enums;

enum RewardSource: string
{
    case QR_SCAN = 'qr_scan';
    case ONLINE_ORDER = 'online_order';
    case DISTRIBUTOR_PURCHASE = 'distributor_purchase';
    case DISTRIBUTOR_SALE = 'distributor_sale';
    case GIFT_REDEMPTION = 'gift_redemption';
    case REDEMPTION_REFUND = 'redemption_refund';
    case STOCK_RECALL_REVERSAL = 'stock_recall_reversal';
    case VOID_REVERSAL = 'void_reversal';
    case ADMIN_ADJUSTMENT = 'admin_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::QR_SCAN => 'QR Code Scan & Earn',
            self::ONLINE_ORDER => 'Online Store Purchase',
            self::DISTRIBUTOR_PURCHASE => 'Stock Purchase / Assignment',
            self::DISTRIBUTOR_SALE => 'Pack Sale Bonus',
            self::GIFT_REDEMPTION => 'Gift Redemption',
            self::REDEMPTION_REFUND => 'Redemption Refund',
            self::STOCK_RECALL_REVERSAL => 'Stock Recall Reversal',
            self::VOID_REVERSAL => 'Voided Sale Reversal',
            self::ADMIN_ADJUSTMENT => 'Admin Adjustment',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::QR_SCAN, self::ONLINE_ORDER, self::DISTRIBUTOR_PURCHASE, self::DISTRIBUTOR_SALE => 'success',
            self::GIFT_REDEMPTION => 'warning',
            self::REDEMPTION_REFUND => 'info',
            self::STOCK_RECALL_REVERSAL, self::VOID_REVERSAL => 'danger',
            self::ADMIN_ADJUSTMENT => 'gray',
        };
    }
}

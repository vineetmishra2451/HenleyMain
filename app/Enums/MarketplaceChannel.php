<?php

declare(strict_types=1);

namespace App\Enums;

enum MarketplaceChannel: string
{
    case AMAZON = 'amazon';
    case FLIPKART = 'flipkart';

    public function label(): string
    {
        return match ($this) {
            self::AMAZON => 'Amazon India',
            self::FLIPKART => 'Flipkart Seller Hub',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AMAZON => 'warning',
            self::FLIPKART => 'info',
        };
    }
}

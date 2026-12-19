<?php

declare(strict_types=1);

namespace App\Enums;

enum MarketplaceConnectionStatus: string
{
    case DISCONNECTED = 'disconnected';
    case CONNECTED = 'connected';
    case SYNCING = 'syncing';
    case ERROR = 'error';

    public function label(): string
    {
        return match ($this) {
            self::DISCONNECTED => 'Not Connected',
            self::CONNECTED => 'Connected',
            self::SYNCING => 'Syncing...',
            self::ERROR => 'Connection Error',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::DISCONNECTED => 'gray',
            self::CONNECTED => 'success',
            self::SYNCING => 'info',
            self::ERROR => 'danger',
        };
    }
}

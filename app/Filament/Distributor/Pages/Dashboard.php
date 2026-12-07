<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Pages;

use App\Filament\Distributor\Widgets\DistributorHeaderWidget;
use App\Filament\Distributor\Widgets\DistributorLowStockWidget;
use App\Filament\Distributor\Widgets\DistributorStatsWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Auth;

class Dashboard extends BaseDashboard
{
    protected static ?int $navigationSort = 1;

    public function getTitle(): string
    {
        $name = Auth::user()?->distributor?->name;

        return $name ? "{$name} — Sales Desk" : 'Distributor Sales Desk';
    }

    public function getSubheading(): ?string
    {
        return 'View Admin-assigned stock and log every offline or in-store sale to keep your inventory up to date.';
    }

    public function getWidgets(): array
    {
        return [
            DistributorHeaderWidget::class,
            DistributorStatsWidget::class,
            DistributorLowStockWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}

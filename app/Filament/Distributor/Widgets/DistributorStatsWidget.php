<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Widgets;

use App\Enums\DistributorSaleStatus;
use App\Models\DistributorInventory;
use App\Models\DistributorSale;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DistributorStatsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $unitsOnHand = (int) DistributorInventory::query()->sum('quantity_on_hand');
        $activeSkus = DistributorInventory::query()->where('quantity_on_hand', '>', 0)->count();
        $lowStockCount = DistributorInventory::query()
            ->whereColumn('quantity_on_hand', '<=', 'low_stock_threshold')
            ->count();

        $todayQuery = DistributorSale::query()
            ->where('status', DistributorSaleStatus::COMPLETED)
            ->whereDate('sold_at', today());
        $todayRevenue = (float) (clone $todayQuery)->sum('total_amount');
        $todayCount = (clone $todayQuery)->count();

        $monthQuery = DistributorSale::query()
            ->where('status', DistributorSaleStatus::COMPLETED)
            ->where('sold_at', '>=', now()->startOfMonth());
        $monthRevenue = (float) (clone $monthQuery)->sum('total_amount');
        $monthCount = (clone $monthQuery)->count();

        return [
            Stat::make('Assigned Stock On Hand', number_format($unitsOnHand) . ' units')
                ->description("{$activeSkus} active SKU(s) available to sell")
                ->color($unitsOnHand > 0 ? 'success' : 'gray')
                ->icon('heroicon-o-cube'),

            Stat::make("Today's Sales", '₹' . number_format($todayRevenue, 2))
                ->description("{$todayCount} sale(s) logged today")
                ->color('primary')
                ->icon('heroicon-o-banknotes'),

            Stat::make("This Month's Sales", '₹' . number_format($monthRevenue, 2))
                ->description("{$monthCount} completed sale(s) this month")
                ->color('info')
                ->icon('heroicon-o-chart-bar'),

            Stat::make('Low / Out of Stock', (string) $lowStockCount)
                ->description($lowStockCount > 0 ? 'SKUs need restock request' : 'All assigned SKUs healthy')
                ->color($lowStockCount > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-exclamation-triangle'),
        ];
    }
}

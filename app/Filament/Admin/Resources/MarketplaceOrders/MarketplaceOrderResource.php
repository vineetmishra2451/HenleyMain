<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\MarketplaceOrders;

use App\Enums\MarketplaceChannel;
use App\Filament\Admin\Resources\MarketplaceOrders\Pages\ListMarketplaceOrders;
use App\Models\MarketplaceOrder;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class MarketplaceOrderResource extends Resource
{
    protected static ?string $model = MarketplaceOrder::class;

    protected static string|UnitEnum|null $navigationGroup = 'Logistics & Delivery';

    protected static ?string $navigationLabel = 'Amazon & Flipkart Orders';

    protected static ?string $modelLabel = 'Marketplace Order';

    protected static ?string $pluralModelLabel = 'Amazon & Flipkart Orders';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAsiaAustralia;

    protected static ?string $recordTitleAttribute = 'external_order_id';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = MarketplaceOrder::count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordered_at', 'desc')
            ->columns([
                TextColumn::make('channel')
                    ->label('Marketplace')
                    ->badge()
                    ->color(fn (MarketplaceChannel $state): string => $state->color())
                    ->formatStateUsing(fn (MarketplaceChannel $state): string => $state->label()),
                TextColumn::make('external_order_id')
                    ->label('Channel Order ID')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (MarketplaceOrder $record): ?string => $record->fulfillment_channel ? 'Fulfillment: ' . $record->fulfillment_channel : null),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match (strtolower($state)) {
                        'shipped', 'delivered', 'dispatched', 'completed' => 'success',
                        'pending', 'unshipped', 'approved', 'ready_to_dispatch', 'packing_in_progress' => 'warning',
                        'canceled', 'cancelled', 'returned' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('buyer_name')
                    ->label('Buyer & Destination')
                    ->searchable(['buyer_name', 'buyer_city', 'buyer_pincode'])
                    ->placeholder('Marketplace Buyer')
                    ->description(fn (MarketplaceOrder $record): string => implode(', ', array_filter([$record->buyer_city, $record->buyer_state, $record->buyer_pincode])) ?: '—'),
                TextColumn::make('items_count')
                    ->label('Items')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('order_total')
                    ->label('Total')
                    ->money('INR')
                    ->sortable()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('awb_code')
                    ->label('AWB / Tracking')
                    ->placeholder('—')
                    ->copyable(),
                TextColumn::make('ship_by_date')
                    ->label('Ship By')
                    ->dateTime('d M Y, h:i A')
                    ->placeholder('—'),
                TextColumn::make('ordered_at')
                    ->label('Ordered At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('channel')
                    ->options([
                        MarketplaceChannel::AMAZON->value => 'Amazon India',
                        MarketplaceChannel::FLIPKART->value => 'Flipkart Seller Hub',
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarketplaceOrders::route('/'),
        ];
    }
}

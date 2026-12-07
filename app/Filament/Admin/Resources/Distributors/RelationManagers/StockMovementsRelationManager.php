<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\RelationManagers;

use App\Enums\DistributorMovementType;
use App\Models\DistributorStockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stock Ledger';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product', 'actor'])->latest('created_at'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Timestamp')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->weight('medium')
                    ->description(fn (DistributorStockMovement $record): string => ($record->variant?->option_label ?? 'Standard') . ' · ' . ($record->variant?->sku ?? '')),
                TextColumn::make('type')
                    ->label('Movement')
                    ->badge()
                    ->formatStateUsing(fn (DistributorMovementType $state): string => $state->label())
                    ->color(fn (DistributorMovementType $state): string => $state->color()),
                TextColumn::make('quantity_delta')
                    ->label('Delta')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : (string) $state)
                    ->badge()
                    ->color(fn (int $state): string => $state >= 0 ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label('Balance')
                    ->numeric()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('actor.name')
                    ->label('By')
                    ->placeholder('System'),
                TextColumn::make('notes')
                    ->label('Notes')
                    ->wrap(),
            ]);
    }
}

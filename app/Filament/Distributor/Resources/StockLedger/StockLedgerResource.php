<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\StockLedger;

use App\Enums\DistributorMovementType;
use App\Filament\Distributor\Resources\StockLedger\Pages\ListStockLedger;
use App\Models\DistributorStockMovement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StockLedgerResource extends Resource
{
    protected static ?string $model = DistributorStockMovement::class;

    protected static ?string $navigationLabel = 'Stock Ledger';

    protected static ?string $modelLabel = 'Stock Movement';

    protected static ?string $pluralModelLabel = 'Stock Ledger';

    protected static ?string $slug = 'stock-ledger';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product', 'actor'])->latest('created_at'))
            ->description('Complete immutable audit history of Admin stock assignments, logged sales, voids, and recalls.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date & Time')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (DistributorStockMovement $record): string => ($record->variant?->option_label ?? 'Standard') . ' · ' . ($record->variant?->sku ?? '')),
                TextColumn::make('type')
                    ->label('Event')
                    ->badge()
                    ->formatStateUsing(fn (DistributorMovementType $state): string => $state->label())
                    ->color(fn (DistributorMovementType $state): string => $state->color()),
                TextColumn::make('quantity_delta')
                    ->label('Change')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : (string) $state)
                    ->badge()
                    ->color(fn (int $state): string => $state >= 0 ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label('Balance After')
                    ->numeric()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('notes')
                    ->label('Details')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(collect(DistributorMovementType::cases())->mapWithKeys(fn (DistributorMovementType $t) => [$t->value => $t->label()])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockLedger::route('/'),
        ];
    }
}

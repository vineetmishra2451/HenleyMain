<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\AssignedPieces;

use App\Enums\ProductUnitStatus;
use App\Filament\Distributor\Pages\ScanSell;
use App\Filament\Distributor\Resources\AssignedPieces\Pages\ListAssignedPieces;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\ProductUnit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Strictly READ-ONLY list of individual serialized QR pieces assigned to the logged-in distributor.
 */
class AssignedPieceResource extends Resource
{
    protected static ?string $model = ProductUnit::class;

    protected static ?string $navigationLabel = 'My Tracked Pieces';

    protected static ?string $modelLabel = 'Tracked Piece';

    protected static ?string $pluralModelLabel = 'My Tracked Pieces';

    protected static ?string $slug = 'assigned-pieces';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product', 'batch', 'sale'])->latest('id'))
            ->description('Every individual QR-labeled piece assigned to you by Henley Admin. Click "Sell Piece" or scan its QR code when selling.')
            ->columns([
                TextColumn::make('unit_code')
                    ->label('Piece Code')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label('Product & Variant')
                    ->searchable()
                    ->description(fn (ProductUnit $record): string => ($record->variant?->option_label ?? 'Standard') . ' · MRP ₹' . number_format((float) ($record->variant?->price ?? 0), 0)),
                TextColumn::make('batch.batch_code')
                    ->label('Batch')
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ProductUnitStatus $state): string => $state->label())
                    ->color(fn (ProductUnitStatus $state): string => $state->color()),
                TextColumn::make('assigned_at')
                    ->label('Assigned')
                    ->dateTime('d M Y')
                    ->placeholder('—'),
                TextColumn::make('sale.sale_number')
                    ->label('Receipt')
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->url(fn (ProductUnit $record): ?string => $record->sale
                        ? SaleResource::getUrl('view', ['record' => $record->sale])
                        : null),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        ProductUnitStatus::ASSIGNED->value => 'Ready to Sell (Assigned)',
                        ProductUnitStatus::SOLD->value => 'Sold',
                    ])
                    ->default(ProductUnitStatus::ASSIGNED->value),
            ])
            ->recordActions([
                Action::make('sellPiece')
                    ->label('Sell Piece')
                    ->icon('heroicon-m-qr-code')
                    ->color('primary')
                    ->visible(fn (ProductUnit $record): bool => $record->status === ProductUnitStatus::ASSIGNED)
                    ->url(fn (ProductUnit $record): string => ScanSell::getUrl(['code' => $record->unit_code])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssignedPieces::route('/'),
        ];
    }
}

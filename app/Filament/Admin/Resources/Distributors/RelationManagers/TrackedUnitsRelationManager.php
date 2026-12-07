<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\RelationManagers;

use App\Enums\ProductUnitStatus;
use App\Filament\Admin\Resources\ProductUnits\ProductUnitResource;
use App\Models\ProductUnit;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TrackedUnitsRelationManager extends RelationManager
{
    protected static string $relationship = 'units';

    protected static ?string $title = 'Tracked QR Pieces';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product', 'batch', 'sale'])->latest('id'))
            ->columns([
                TextColumn::make('unit_code')
                    ->label('Piece Code')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->description(fn (ProductUnit $record): string => $record->variant?->option_label ?? 'Standard'),
                TextColumn::make('batch.batch_code')
                    ->label('Batch')
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ProductUnitStatus $state): string => $state->label())
                    ->color(fn (ProductUnitStatus $state): string => $state->color()),
                TextColumn::make('unlogged_sale_flagged_at')
                    ->label('Alert')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Unlogged Sale!' : 'Clean')
                    ->color(fn ($state): string => $state ? 'danger' : 'gray')
                    ->placeholder('Clean'),
                TextColumn::make('assigned_at')
                    ->label('Assigned')
                    ->since()
                    ->placeholder('—'),
                TextColumn::make('sold_at')
                    ->label('Sold')
                    ->dateTime('d M Y')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ProductUnitStatus::cases())->mapWithKeys(fn (ProductUnitStatus $s) => [$s->value => $s->label()])),
            ])
            ->recordActions([
                Action::make('trace')
                    ->label('Trace')
                    ->icon('heroicon-m-qr-code')
                    ->url(fn (ProductUnit $record): string => ProductUnitResource::getUrl('view', ['record' => $record])),
            ]);
    }
}

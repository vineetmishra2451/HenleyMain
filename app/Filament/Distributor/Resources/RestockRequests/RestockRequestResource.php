<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\RestockRequests;

use App\Enums\RestockRequestStatus;
use App\Filament\Distributor\Resources\RestockRequests\Pages\ListRestockRequests;
use App\Models\DistributorRestockRequest;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RestockRequestResource extends Resource
{
    protected static ?string $model = DistributorRestockRequest::class;

    protected static ?string $navigationLabel = 'Restock Requests';

    protected static ?string $modelLabel = 'Restock Request';

    protected static ?string $pluralModelLabel = 'Restock Requests';

    protected static ?string $slug = 'restock-requests';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product'])->latest())
            ->columns([
                TextColumn::make('created_at')
                    ->label('Requested At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label('Product & Variant')
                    ->weight('bold')
                    ->description(fn (DistributorRestockRequest $record): string => ($record->variant?->option_label ?? 'Standard') . ' · SKU: ' . ($record->variant?->sku ?? '—')),
                TextColumn::make('requested_quantity')
                    ->label('Qty Requested')
                    ->numeric()
                    ->badge()
                    ->color('primary')
                    ->alignEnd(),
                TextColumn::make('notes')
                    ->label('Your Note')
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (RestockRequestStatus $state): string => $state->label())
                    ->color(fn (RestockRequestStatus $state): string => $state->color()),
                TextColumn::make('admin_notes')
                    ->label('Admin Response')
                    ->placeholder('—')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(RestockRequestStatus::cases())->mapWithKeys(fn (RestockRequestStatus $s) => [$s->value => $s->label()])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRestockRequests::route('/'),
        ];
    }
}

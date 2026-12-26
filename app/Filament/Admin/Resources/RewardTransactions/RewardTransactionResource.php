<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardTransactions;

use App\Enums\RewardAudience;
use App\Enums\RewardSource;
use App\Filament\Admin\Resources\RewardTransactions\Pages\ListRewardTransactions;
use App\Models\RewardTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class RewardTransactionResource extends Resource
{
    protected static ?string $model = RewardTransaction::class;

    protected static string|UnitEnum|null $navigationGroup = 'Family Rewards';

    protected static ?string $navigationLabel = 'Points Ledger';

    protected static ?string $modelLabel = 'Reward Transaction';

    protected static ?string $pluralModelLabel = 'Points Ledger';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('audience')
                    ->label('Program')
                    ->badge()
                    ->color(fn (RewardAudience $state): string => $state->color())
                    ->formatStateUsing(fn (RewardAudience $state): string => $state->label()),
                TextColumn::make('member')
                    ->label('Member')
                    ->state(fn (RewardTransaction $record): string => $record->audience === RewardAudience::DISTRIBUTOR
                        ? ($record->distributor?->name ?? 'Distributor #' . $record->distributor_id)
                        : ($record->user?->name ?? 'User #' . $record->user_id))
                    ->description(fn (RewardTransaction $record): ?string => $record->audience === RewardAudience::DISTRIBUTOR
                        ? $record->distributor?->code
                        : $record->user?->email),
                TextColumn::make('source')
                    ->label('Source')
                    ->badge()
                    ->color(fn (RewardSource $state): string => $state->color())
                    ->formatStateUsing(fn (RewardSource $state): string => $state->label()),
                TextColumn::make('points')
                    ->label('Points')
                    ->formatStateUsing(fn (RewardTransaction $record): string => ($record->type === 'credit' ? '+' : '-') . number_format($record->points))
                    ->weight('bold')
                    ->color(fn (RewardTransaction $record): string => $record->type === 'credit' ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label('Balance')
                    ->numeric()
                    ->suffix(' pts')
                    ->alignEnd(),
                TextColumn::make('description')
                    ->label('Details')
                    ->searchable()
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('audience')
                    ->options([
                        RewardAudience::CUSTOMER->value => 'Retail Customer',
                        RewardAudience::DISTRIBUTOR->value => 'Distributor / Retailer',
                    ]),
                SelectFilter::make('source')
                    ->options(collect(RewardSource::cases())->mapWithKeys(fn (RewardSource $s): array => [$s->value => $s->label()])->all()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRewardTransactions::route('/'),
        ];
    }
}

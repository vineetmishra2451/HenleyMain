<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardPackRules;

use App\Filament\Admin\Resources\RewardPackRules\Pages\CreateRewardPackRule;
use App\Filament\Admin\Resources\RewardPackRules\Pages\EditRewardPackRule;
use App\Filament\Admin\Resources\RewardPackRules\Pages\ListRewardPackRules;
use App\Models\RewardPackRule;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RewardPackRuleResource extends Resource
{
    protected static ?string $model = RewardPackRule::class;

    protected static string|UnitEnum|null $navigationGroup = 'Family Rewards';

    protected static ?string $navigationLabel = 'Pack Point Rules';

    protected static ?string $modelLabel = 'Pack Rule';

    protected static ?string $pluralModelLabel = 'Pack Point Rules';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $recordTitleAttribute = 'pack_label';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tea Pack Points Configuration')
                    ->description('Points awarded per pack weight for Retail Customers (3 Pts = ₹1) and Distributors (Purchase + Sale Business Points).')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                TextInput::make('pack_label')
                                    ->label('Pack Size Label')
                                    ->placeholder('e.g. 100g, 200g, 1kg')
                                    ->required()
                                    ->maxLength(40),
                                TextInput::make('weight_grams')
                                    ->label('Pack Weight (Grams)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->unique(RewardPackRule::class, 'weight_grams', ignoreRecord: true)
                                    ->required(),
                                TextInput::make('sort_order')
                                    ->label('Sort Order')
                                    ->numeric()
                                    ->integer()
                                    ->default(10),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextInput::make('customer_points')
                                    ->label('Customer Points / Pack')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('distributor_purchase_points')
                                    ->label('Distributor Purchase Points / Pack')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->required(),
                                TextInput::make('distributor_sale_points')
                                    ->label('Distributor Sale Points / Pack')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->required(),
                            ]),
                        Toggle::make('is_active')
                            ->label('Active Rule')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('weight_grams')
            ->columns([
                TextColumn::make('pack_label')->label('Tea Pack')->weight('bold')->sortable(),
                TextColumn::make('weight_grams')->label('Weight')->suffix(' g')->sortable(),
                TextColumn::make('customer_points')
                    ->label('Customer Points')
                    ->badge()
                    ->color('primary')
                    ->formatStateUsing(fn (int $state): string => "{$state} pts (₹" . number_format($state / 3, 2) . ')'),
                TextColumn::make('distributor_purchase_points')
                    ->label('Dist. Purchase')
                    ->suffix(' pts')
                    ->alignEnd(),
                TextColumn::make('distributor_sale_points')
                    ->label('Dist. Sale')
                    ->suffix(' pts')
                    ->alignEnd(),
                TextColumn::make('distributor_total')
                    ->label('Dist. Total')
                    ->state(fn (RewardPackRule $record): string => ($record->distributor_purchase_points + $record->distributor_sale_points) . ' pts')
                    ->badge()
                    ->color('success'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRewardPackRules::route('/'),
            'create' => CreateRewardPackRule::route('/create'),
            'edit' => EditRewardPackRule::route('/{record}/edit'),
        ];
    }
}

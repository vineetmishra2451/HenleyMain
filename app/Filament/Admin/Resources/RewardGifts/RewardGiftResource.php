<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardGifts;

use App\Enums\RewardAudience;
use App\Filament\Admin\Resources\RewardGifts\Pages\CreateRewardGift;
use App\Filament\Admin\Resources\RewardGifts\Pages\EditRewardGift;
use App\Filament\Admin\Resources\RewardGifts\Pages\ListRewardGifts;
use App\Models\RewardGift;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class RewardGiftResource extends Resource
{
    protected static ?string $model = RewardGift::class;

    protected static string|UnitEnum|null $navigationGroup = 'Family Rewards';

    protected static ?string $navigationLabel = 'Premium Gift Catalog';

    protected static ?string $modelLabel = 'Reward Gift';

    protected static ?string $pluralModelLabel = 'Premium Gift Catalog';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Gift Details')
                    ->description('Configure Customer or Distributor milestone gifts (e.g., Tea Cup Set, Kettle, Bicycle, LED TV, Activa, Bullet, Hyundai Creta).')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Select::make('audience')
                                    ->label('Reward Program Tier')
                                    ->options([
                                        RewardAudience::CUSTOMER->value => 'Retail Customer (3 Pts = ₹1)',
                                        RewardAudience::DISTRIBUTOR->value => 'Distributor / Retailer (1 Pt = ₹0.06)',
                                    ])
                                    ->required(),
                                TextInput::make('title')
                                    ->label('Gift Name')
                                    ->placeholder('e.g. Electric Kettle, Hero Splendor, Activa')
                                    ->required()
                                    ->maxLength(160),
                                TextInput::make('subtitle')
                                    ->label('Short Description')
                                    ->maxLength(255),
                                TextInput::make('category')
                                    ->label('Category')
                                    ->placeholder('e.g. Tableware, Appliances, Vehicles'),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextInput::make('points_required')
                                    ->label('Points Required')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->required(),
                                TextInput::make('estimated_value_inr')
                                    ->label('Approx. Value (₹)')
                                    ->numeric()
                                    ->prefix('₹')
                                    ->required(),
                                TextInput::make('stock_quantity')
                                    ->label('Stock Limit (Blank = Unlimited)')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0),
                                TextInput::make('sort_order')
                                    ->label('Display Order')
                                    ->numeric()
                                    ->integer()
                                    ->default(10),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextInput::make('icon_emoji')
                                    ->label('Icon Emoji')
                                    ->placeholder('🎁')
                                    ->maxLength(16),
                                TextInput::make('image_url')
                                    ->label('Image URL (Optional)')
                                    ->url()
                                    ->maxLength(255),
                                Toggle::make('is_active')
                                    ->label('Visible for Redemption')
                                    ->default(true)
                                    ->inline(false),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('audience')
                    ->label('Program')
                    ->badge()
                    ->color(fn (RewardAudience $state): string => $state->color())
                    ->formatStateUsing(fn (RewardAudience $state): string => $state->label()),
                TextColumn::make('title')
                    ->label('Premium Gift')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->formatStateUsing(fn (RewardGift $record): string => trim(($record->icon_emoji ? $record->icon_emoji . ' ' : '') . $record->title))
                    ->description(fn (RewardGift $record): ?string => $record->subtitle),
                TextColumn::make('points_required')
                    ->label('Points Required')
                    ->numeric()
                    ->sortable()
                    ->weight('semibold')
                    ->suffix(' pts')
                    ->alignEnd(),
                TextColumn::make('estimated_value_inr')
                    ->label('Gift Value')
                    ->money('INR')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('stock_quantity')
                    ->label('Stock')
                    ->placeholder('Unlimited')
                    ->badge()
                    ->color('gray'),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('audience')
                    ->options([
                        RewardAudience::CUSTOMER->value => 'Retail Customer',
                        RewardAudience::DISTRIBUTOR->value => 'Distributor / Retailer',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRewardGifts::route('/'),
            'create' => CreateRewardGift::route('/create'),
            'edit' => EditRewardGift::route('/{record}/edit'),
        ];
    }
}

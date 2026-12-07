<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DistributorSales;

use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Filament\Admin\Resources\DistributorSales\Pages\ListDistributorSales;
use App\Filament\Admin\Resources\DistributorSales\Pages\ViewDistributorSale;
use App\Models\Distributor;
use App\Models\DistributorSale;
use App\Models\User;
use App\Services\DistributorInventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use UnitEnum;

class DistributorSaleResource extends Resource
{
    protected static ?string $model = DistributorSale::class;

    protected static string|UnitEnum|null $navigationGroup = 'Distribution';

    protected static ?string $navigationLabel = 'Offline & Field Sales';

    protected static ?string $modelLabel = 'Field Sale';

    protected static ?string $pluralModelLabel = 'Offline & Field Sales';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = DistributorSale::withoutGlobalScopes()
                ->where('status', DistributorSaleStatus::VOID_REQUESTED)
                ->count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sale Receipt Summary')
                    ->schema([
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('sale_number')
                                    ->label('Receipt #')
                                    ->fontFamily('mono')
                                    ->weight('bold'),
                                TextEntry::make('distributor.name')
                                    ->label('Distributor / Store')
                                    ->weight('semibold'),
                                TextEntry::make('sold_at')
                                    ->label('Sale Timestamp')
                                    ->dateTime('d M Y, h:i A'),
                                TextEntry::make('status')
                                    ->label('Status')
                                    ->badge()
                                    ->formatStateUsing(fn (DistributorSaleStatus $state): string => $state->label())
                                    ->color(fn (DistributorSaleStatus $state): string => $state->color()),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('buyer_name')
                                    ->label('Buyer Name')
                                    ->placeholder('Walk-in Customer'),
                                TextEntry::make('buyer_phone')
                                    ->label('Buyer Phone')
                                    ->placeholder('—'),
                                TextEntry::make('payment_mode')
                                    ->label('Payment Mode')
                                    ->badge()
                                    ->formatStateUsing(fn (DistributorPaymentMode $state): string => $state->label())
                                    ->color(fn (DistributorPaymentMode $state): string => $state->color()),
                                TextEntry::make('payment_reference')
                                    ->label('Payment Reference')
                                    ->placeholder('—'),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextEntry::make('subtotal')->label('Subtotal')->money('INR'),
                                TextEntry::make('discount_amount')->label('Bill Discount')->money('INR'),
                                TextEntry::make('total_amount')->label('Final Total')->money('INR')->weight('bold'),
                            ]),
                        TextEntry::make('notes')->label('Notes')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('void_reason')
                            ->label('Void Reason')
                            ->visible(fn (DistributorSale $record): bool => filled($record->void_reason))
                            ->columnSpanFull(),
                    ]),

                Section::make('Sold Line Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->schema([
                                TextEntry::make('product_name')->label('Product')->weight('bold'),
                                TextEntry::make('variant_label')->label('Variant')->placeholder('Standard'),
                                TextEntry::make('sku')->label('SKU')->fontFamily('mono'),
                                TextEntry::make('quantity')->label('Qty')->numeric(),
                                TextEntry::make('mrp_price')->label('MRP')->money('INR'),
                                TextEntry::make('unit_price')->label('Sold Price')->money('INR')->weight('semibold'),
                                TextEntry::make('line_total')->label('Line Total')->money('INR')->weight('bold'),
                            ])
                            ->columns(7),
                    ]),

                Section::make('Scanned QR Piece Codes')
                    ->visible(fn (DistributorSale $record): bool => $record->units()->exists())
                    ->schema([
                        RepeatableEntry::make('units')
                            ->label('')
                            ->schema([
                                TextEntry::make('unit_code')->label('Piece Code')->fontFamily('mono')->weight('bold')->copyable(),
                                TextEntry::make('variant.product.name')->label('Product'),
                                TextEntry::make('variant.option_label')->label('Variant'),
                                TextEntry::make('sold_price')->label('Sold Price')->money('INR'),
                            ])
                            ->columns(4),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['distributor', 'recordedBy'])
                ->withCount('items')
                ->latest('sold_at')
            )
            ->columns([
                TextColumn::make('sale_number')
                    ->label('Receipt #')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('distributor.name')
                    ->label('Distributor / Store')
                    ->searchable()
                    ->sortable()
                    ->description(fn (DistributorSale $record): string => ($record->distributor?->code ?? '') . ($record->distributor?->territory ? ' · ' . $record->distributor->territory : '')),
                TextColumn::make('sold_at')
                    ->label('Sold At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('buyer_name')
                    ->label('Customer')
                    ->placeholder('Walk-in')
                    ->searchable()
                    ->description(fn (DistributorSale $record): ?string => $record->buyer_phone),
                TextColumn::make('items_count')
                    ->label('Items')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
                TextColumn::make('discount_amount')
                    ->label('Discount')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('total_amount')
                    ->label('Total')
                    ->money('INR')
                    ->weight('bold')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('payment_mode')
                    ->label('Payment')
                    ->badge()
                    ->formatStateUsing(fn (DistributorPaymentMode $state): string => $state->label())
                    ->color(fn (DistributorPaymentMode $state): string => $state->color()),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (DistributorSaleStatus $state): string => $state->label())
                    ->color(fn (DistributorSaleStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('distributor_id')
                    ->label('Distributor / Store')
                    ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('payment_mode')
                    ->options(collect(DistributorPaymentMode::cases())->mapWithKeys(fn (DistributorPaymentMode $m) => [$m->value => $m->label()])),
                SelectFilter::make('status')
                    ->options(collect(DistributorSaleStatus::cases())->mapWithKeys(fn (DistributorSaleStatus $s) => [$s->value => $s->label()])),
            ])
            ->recordActions([
                ViewAction::make()->label('Receipt'),
                Action::make('approveVoid')
                    ->label('Approve Void')
                    ->icon('heroicon-m-check-circle')
                    ->color('danger')
                    ->visible(fn (DistributorSale $record): bool => $record->status !== DistributorSaleStatus::VOIDED)
                    ->form([
                        Textarea::make('reason')
                            ->label('Void Reason')
                            ->default(fn (DistributorSale $record): ?string => $record->void_reason)
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (DistributorSale $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        try {
                            app(DistributorInventoryService::class)->approveVoid($record, $admin, (string) $data['reason']);
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Void Failed')->body($e->getMessage())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Sale Voided & Assigned Stock Restored')->success()->send();
                    }),
                Action::make('rejectVoid')
                    ->label('Reject Void')
                    ->icon('heroicon-m-x-circle')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (DistributorSale $record): bool => $record->status === DistributorSaleStatus::VOID_REQUESTED)
                    ->action(function (DistributorSale $record): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(DistributorInventoryService::class)->rejectVoid($record, $admin);
                        Notification::make()->title('Void Request Rejected')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDistributorSales::route('/'),
            'view' => ViewDistributorSale::route('/{record}'),
        ];
    }
}

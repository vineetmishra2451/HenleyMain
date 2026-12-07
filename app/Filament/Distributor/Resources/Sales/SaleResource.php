<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\Sales;

use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Filament\Distributor\Resources\Sales\Pages\CreateSale;
use App\Filament\Distributor\Resources\Sales\Pages\ListSales;
use App\Filament\Distributor\Resources\Sales\Pages\ViewSale;
use App\Models\DistributorInventory;
use App\Models\DistributorSale;
use App\Models\User;
use App\Services\DistributorInventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class SaleResource extends Resource
{
    protected static ?string $model = DistributorSale::class;

    protected static ?string $navigationLabel = 'Sales & Log Sale';

    protected static ?string $modelLabel = 'Sale';

    protected static ?string $pluralModelLabel = 'Logged Sales';

    protected static ?string $slug = 'sales';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * @return array<int, string>
     */
    public static function getSellableVariantOptions(): array
    {
        return DistributorInventory::query()
            ->with(['variant.product'])
            ->where('quantity_on_hand', '>', 0)
            ->orderByDesc('quantity_on_hand')
            ->get()
            ->mapWithKeys(function (DistributorInventory $inv): array {
                $variant = $inv->variant;
                if (! $variant) {
                    return [];
                }
                $name = $variant->product?->name ?? 'Product';
                $mrp = number_format((float) $variant->price, 0);

                return [
                    $variant->id => "{$name} — {$variant->option_label} (On Hand: {$inv->quantity_on_hand} | MRP ₹{$mrp})",
                ];
            })
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Products Sold')
                    ->description('Select from your assigned in-stock items. Standard MRP fills automatically — you may enter a custom selling price or bill discount if needed.')
                    ->schema([
                        Repeater::make('items')
                            ->label('Sale Line Items')
                            ->schema([
                                Select::make('product_variant_id')
                                    ->label('Assigned Product & Variant')
                                    ->options(fn (): array => self::getSellableVariantOptions())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, callable $set): void {
                                        if (! $state) {
                                            return;
                                        }
                                        $inv = DistributorInventory::query()
                                            ->with('variant')
                                            ->where('product_variant_id', (int) $state)
                                            ->first();
                                        if ($inv?->variant) {
                                            $set('unit_price', (float) $inv->variant->price);
                                        }
                                    })
                                    ->columnSpan(2),
                                TextInput::make('quantity')
                                    ->label('Qty Sold')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(function (callable $get): ?int {
                                        $variantId = (int) ($get('product_variant_id') ?? 0);
                                        if ($variantId <= 0) {
                                            return null;
                                        }

                                        return (int) (DistributorInventory::query()
                                            ->where('product_variant_id', $variantId)
                                            ->value('quantity_on_hand') ?? 1);
                                    })
                                    ->default(1)
                                    ->required()
                                    ->live(onBlur: true),
                                TextInput::make('unit_price')
                                    ->label('Selling Price / Unit (₹)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->prefix('₹')
                                    ->required()
                                    ->helperText('Auto-filled from MRP; editable')
                                    ->live(onBlur: true),
                            ])
                            ->columns(4)
                            ->defaultItems(1)
                            ->addActionLabel('Add Another Item')
                            ->required(),
                    ]),

                Section::make('Payment, Discount & Customer Details')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Select::make('payment_mode')
                                    ->label('Payment Mode')
                                    ->options(collect(DistributorPaymentMode::cases())->mapWithKeys(fn (DistributorPaymentMode $m) => [$m->value => $m->label()]))
                                    ->default(DistributorPaymentMode::CASH->value)
                                    ->required(),
                                TextInput::make('discount_amount')
                                    ->label('Additional Bill Discount (₹)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->prefix('₹')
                                    ->live(onBlur: true),
                                TextInput::make('payment_reference')
                                    ->label('UPI / Card / Bill Ref (Optional)')
                                    ->placeholder('e.g. UTR or Receipt #')
                                    ->maxLength(255),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextInput::make('buyer_name')
                                    ->label('Customer / Buyer Name (Optional)')
                                    ->placeholder('Walk-in Customer')
                                    ->maxLength(255),
                                TextInput::make('buyer_phone')
                                    ->label('Customer Phone (Optional)')
                                    ->tel()
                                    ->maxLength(32),
                                DateTimePicker::make('sold_at')
                                    ->label('Sale Date & Time')
                                    ->default(now())
                                    ->required(),
                            ]),
                        TextEntry::make('live_total_preview')
                            ->label('Calculated Net Total')
                            ->state(function (callable $get): string {
                                $items = $get('items') ?? [];
                                $subtotal = 0.0;
                                foreach ($items as $row) {
                                    $qty = (int) ($row['quantity'] ?? 0);
                                    $price = (float) ($row['unit_price'] ?? 0);
                                    $subtotal += max(0, $qty) * max(0.0, $price);
                                }
                                $discount = min($subtotal, max(0.0, (float) ($get('discount_amount') ?? 0)));
                                $total = max(0.0, $subtotal - $discount);

                                return '₹' . number_format($total, 2) . ($discount > 0 ? ' (after ₹' . number_format($discount, 2) . ' discount)' : '');
                            }),
                        Textarea::make('notes')
                            ->label('Sale Notes (Optional)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Sale Receipt')
                    ->schema([
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('sale_number')->label('Receipt #')->fontFamily('mono')->weight('bold'),
                                TextEntry::make('sold_at')->label('Sold At')->dateTime('d M Y, h:i A'),
                                TextEntry::make('payment_mode')
                                    ->label('Payment Mode')
                                    ->badge()
                                    ->formatStateUsing(fn (DistributorPaymentMode $state): string => $state->label())
                                    ->color(fn (DistributorPaymentMode $state): string => $state->color()),
                                TextEntry::make('status')
                                    ->label('Status')
                                    ->badge()
                                    ->formatStateUsing(fn (DistributorSaleStatus $state): string => $state->label())
                                    ->color(fn (DistributorSaleStatus $state): string => $state->color()),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextEntry::make('buyer_name')->label('Customer')->placeholder('Walk-in Customer'),
                                TextEntry::make('buyer_phone')->label('Phone')->placeholder('—'),
                                TextEntry::make('payment_reference')->label('Payment Ref')->placeholder('—'),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextEntry::make('subtotal')->label('Subtotal')->money('INR'),
                                TextEntry::make('discount_amount')->label('Discount')->money('INR'),
                                TextEntry::make('total_amount')->label('Total Collected')->money('INR')->weight('bold'),
                            ]),
                        TextEntry::make('notes')->label('Notes')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('void_reason')
                            ->label('Void Reason')
                            ->visible(fn (DistributorSale $record): bool => filled($record->void_reason))
                            ->columnSpanFull(),
                    ]),

                Section::make('Sold Items')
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('items')->latest('sold_at'))
            ->description('Every logged sale automatically deducts from your assigned stock. Submitted sales are locked — request a void if an entry was made in error.')
            ->columns([
                TextColumn::make('sale_number')
                    ->label('Receipt #')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sold_at')
                    ->label('Date')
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
                SelectFilter::make('payment_mode')
                    ->options(collect(DistributorPaymentMode::cases())->mapWithKeys(fn (DistributorPaymentMode $m) => [$m->value => $m->label()])),
                SelectFilter::make('status')
                    ->options(collect(DistributorSaleStatus::cases())->mapWithKeys(fn (DistributorSaleStatus $s) => [$s->value => $s->label()])),
            ])
            ->recordActions([
                ViewAction::make()->label('Receipt'),
                Action::make('requestVoid')
                    ->label('Request Void')
                    ->icon('heroicon-m-flag')
                    ->color('warning')
                    ->visible(fn (DistributorSale $record): bool => $record->status === DistributorSaleStatus::COMPLETED)
                    ->modalHeading(fn (DistributorSale $record): string => "Request Void — {$record->sale_number}")
                    ->modalDescription('Submitted sales cannot be edited directly. Submit a void request and Henley Admin will review and restore your stock.')
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for Void Request')
                            ->placeholder('e.g. Entered 5 units instead of 1 by mistake')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (DistributorSale $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        try {
                            app(DistributorInventoryService::class)->requestVoid($record, $actor, (string) $data['reason']);
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Request Failed')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Void Request Submitted')
                            ->body('Henley Admin has been notified to review and restore stock.')
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSales::route('/'),
            'create' => CreateSale::route('/create'),
            'view' => ViewSale::route('/{record}'),
        ];
    }
}

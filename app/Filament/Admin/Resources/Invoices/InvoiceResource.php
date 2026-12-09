<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Invoices;

use App\Enums\CreditNoteReason;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Admin\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Admin\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Admin\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\InvoiceService;
use App\Support\IndianStates;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|UnitEnum|null $navigationGroup = 'Billing & GST';

    protected static ?string $navigationLabel = 'Tax Invoices';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'invoice_number';

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = static::getModel()::count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Seller & Invoice Settings')
                    ->description('Leave Seller blank to issue from Henley Botanicals, or choose an independent vendor.')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Select::make('vendor_id')
                                    ->label('Seller (Company or Independent Vendor)')
                                    ->options(fn (): array => Vendor::orderBy('business_name')->pluck('business_name', 'id')->all())
                                    ->placeholder('Henley Botanicals (Company Default)')
                                    ->searchable(),
                                Select::make('tax_mode')
                                    ->label('Tax Calculation Mode')
                                    ->options([
                                        'exclusive' => 'Tax Exclusive (GST added on top)',
                                        'inclusive' => 'Tax Inclusive (MRP includes GST)',
                                    ])
                                    ->default('exclusive')
                                    ->required(),
                                Select::make('status')
                                    ->label('Initial Status')
                                    ->options([
                                        InvoiceStatus::ISSUED->value => 'Issued (Unpaid)',
                                        InvoiceStatus::PAID->value => 'Paid',
                                    ])
                                    ->default(InvoiceStatus::PAID->value)
                                    ->required(),
                            ]),
                    ]),

                Section::make('Buyer Details (B2B / B2C)')
                    ->description('Enter a valid 15-character Indian GSTIN to automatically classify this invoice as B2B.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('buyer_name')
                                    ->label('Buyer / Contact Name')
                                    ->required()
                                    ->maxLength(255),
                                TextInput::make('buyer_business_name')
                                    ->label('Business / Company Legal Name (B2B)')
                                    ->placeholder('Optional — required for B2B Tax Invoices')
                                    ->maxLength(255),
                                TextInput::make('buyer_gstin')
                                    ->label('Buyer GSTIN (15 Characters)')
                                    ->placeholder('e.g. 27AABCU9603R1ZM')
                                    ->maxLength(15)
                                    ->regex('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/i')
                                    ->helperText('Valid GSTIN automatically marks this invoice as B2B and resolves Place of Supply.'),
                                Select::make('buyer_state')
                                    ->label('Buyer State (Place of Supply)')
                                    ->options(IndianStates::selectOptions())
                                    ->searchable()
                                    ->default('West Bengal')
                                    ->required(),
                                TextInput::make('buyer_email')
                                    ->label('Buyer Email')
                                    ->email()
                                    ->maxLength(255),
                                TextInput::make('buyer_phone')
                                    ->label('Buyer Phone')
                                    ->tel()
                                    ->maxLength(30),
                            ]),
                        Textarea::make('buyer_address')
                            ->label('Billing Address')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Invoice Line Items')
                    ->description('Select products to auto-fill HSN code, GST rate, and price, or type custom line items.')
                    ->schema([
                        Repeater::make('lines')
                            ->label('Line Items')
                            ->minItems(1)
                            ->defaultItems(1)
                            ->schema([
                                Grid::make(6)
                                    ->schema([
                                        Select::make('product_id')
                                            ->label('Product (Optional)')
                                            ->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())
                                            ->searchable()
                                            ->live()
                                            ->afterStateUpdated(function ($state, Set $set): void {
                                                if (! $state) {
                                                    return;
                                                }
                                                $product = Product::find((int) $state);
                                                if ($product) {
                                                    $set('description', $product->name);
                                                    $set('hsn_code', $product->hsn_code ?: '0902');
                                                    $set('gst_rate', (float) ($product->tax_rate_percent ?? 5.0));
                                                    $set('unit_price', (float) $product->base_price);
                                                }
                                            })
                                            ->columnSpan(2),
                                        TextInput::make('description')
                                            ->label('Description')
                                            ->required()
                                            ->columnSpan(2),
                                        TextInput::make('hsn_code')
                                            ->label('HSN Code')
                                            ->default('0902')
                                            ->maxLength(20),
                                        TextInput::make('gst_rate')
                                            ->label('GST %')
                                            ->numeric()
                                            ->default(5)
                                            ->suffix('%')
                                            ->required(),
                                    ]),
                                Grid::make(3)
                                    ->schema([
                                        TextInput::make('quantity')
                                            ->label('Quantity')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->default(1)
                                            ->required(),
                                        TextInput::make('unit_price')
                                            ->label('Unit Price (₹)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->prefix('₹')
                                            ->required(),
                                        TextInput::make('discount_amount')
                                            ->label('Line Discount (₹)')
                                            ->numeric()
                                            ->minValue(0)
                                            ->default(0)
                                            ->prefix('₹'),
                                    ]),
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make('Shipping, Notes & Delivery')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('shipping_amount')
                                    ->label('Shipping / Freight Charges (₹)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->prefix('₹'),
                                Toggle::make('send_email')
                                    ->label('Email PDF Invoice to Buyer on Creation')
                                    ->default(true)
                                    ->inline(false),
                            ]),
                        Textarea::make('notes')
                            ->label('Invoice Notes / Terms')
                            ->rows(2)
                            ->placeholder('Leave blank to use default company declaration'),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Tax Invoice Summary')
                    ->schema([
                        Grid::make(5)
                            ->schema([
                                TextEntry::make('invoice_number')
                                    ->label('Invoice #')
                                    ->weight('bold')
                                    ->copyable(),
                                TextEntry::make('financial_year')
                                    ->label('Financial Year')
                                    ->badge()
                                    ->color('gray'),
                                TextEntry::make('invoice_type')
                                    ->label('Type')
                                    ->badge()
                                    ->color(fn (InvoiceType $state): string => $state->color())
                                    ->formatStateUsing(fn (InvoiceType $state): string => $state->label()),
                                TextEntry::make('status')
                                    ->label('Status')
                                    ->badge()
                                    ->color(fn (InvoiceStatus $state): string => $state->color())
                                    ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label()),
                                TextEntry::make('grand_total')
                                    ->label('Grand Total')
                                    ->money('INR')
                                    ->weight('bold')
                                    ->color('success'),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('issued_at')
                                    ->label('Issued Date')
                                    ->dateTime('d M Y, H:i'),
                                TextEntry::make('place_of_supply')
                                    ->label('Place of Supply'),
                                TextEntry::make('is_interstate')
                                    ->label('Supply Mode')
                                    ->badge()
                                    ->formatStateUsing(fn (bool $state): string => $state ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)')
                                    ->color(fn (bool $state): string => $state ? 'info' : 'primary'),
                                TextEntry::make('order.order_number')
                                    ->label('Linked Order')
                                    ->placeholder('Manual Invoice'),
                            ]),
                    ]),

                Grid::make(2)
                    ->schema([
                        Section::make('Seller Details')
                            ->schema([
                                TextEntry::make('seller_name')->label('Legal Name')->weight('semibold'),
                                TextEntry::make('seller_gstin')->label('GSTIN')->placeholder('Unregistered'),
                                TextEntry::make('seller_state')->label('Origin State'),
                                TextEntry::make('seller_address')->label('Address'),
                            ]),
                        Section::make('Buyer Details')
                            ->schema([
                                TextEntry::make('buyer_business_name')->label('Business Name')->placeholder('—'),
                                TextEntry::make('buyer_name')->label('Recipient')->weight('semibold'),
                                TextEntry::make('buyer_gstin')->label('Buyer GSTIN')->placeholder('Unregistered (B2C)'),
                                TextEntry::make('buyer_email')->label('Email')->placeholder('—'),
                                TextEntry::make('buyer_address')->label('Address')->placeholder('—'),
                            ]),
                    ]),

                Section::make('Line Items & GST Breakdown')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->schema([
                                Grid::make(8)
                                    ->schema([
                                        TextEntry::make('description')->label('Item')->weight('medium')->columnSpan(2),
                                        TextEntry::make('hsn_code')->label('HSN')->badge()->color('gray'),
                                        TextEntry::make('quantity')->label('Qty'),
                                        TextEntry::make('taxable_value')->label('Taxable')->money('INR'),
                                        TextEntry::make('gst_rate')->label('GST %')->suffix('%'),
                                        TextEntry::make('cgst_amount')
                                            ->label('Tax Split')
                                            ->state(fn ($record): string => (float) $record->igst_amount > 0
                                                ? 'IGST ₹' . number_format((float) $record->igst_amount, 2)
                                                : 'C: ₹' . number_format((float) $record->cgst_amount, 2) . ' + S: ₹' . number_format((float) $record->sgst_amount, 2)),
                                        TextEntry::make('line_total')->label('Total')->money('INR')->weight('bold'),
                                    ]),
                            ]),
                    ]),

                Section::make('Tax Totals')
                    ->schema([
                        Grid::make(6)
                            ->schema([
                                TextEntry::make('taxable_amount')->label('Taxable Value')->money('INR'),
                                TextEntry::make('cgst_amount')->label('CGST')->money('INR'),
                                TextEntry::make('sgst_amount')->label('SGST')->money('INR'),
                                TextEntry::make('igst_amount')->label('IGST')->money('INR'),
                                TextEntry::make('shipping_amount')->label('Shipping')->money('INR'),
                                TextEntry::make('grand_total')->label('Grand Total')->money('INR')->weight('bold'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('invoice_number')
                    ->label('Invoice #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (Invoice $record): string => 'FY ' . $record->financial_year . ($record->order ? ' · ' . $record->order->order_number : ' · Manual')),
                TextColumn::make('invoice_type')
                    ->label('Type')
                    ->badge()
                    ->color(fn (InvoiceType $state): string => $state->color())
                    ->formatStateUsing(fn (InvoiceType $state): string => strtoupper($state->value)),
                TextColumn::make('buyer_name')
                    ->label('Buyer / Business')
                    ->searchable(['buyer_name', 'buyer_business_name', 'buyer_gstin'])
                    ->formatStateUsing(fn (Invoice $record): string => $record->buyer_business_name ?: $record->buyer_name)
                    ->description(fn (Invoice $record): ?string => $record->buyer_gstin ? 'GSTIN: ' . $record->buyer_gstin : $record->buyer_email),
                TextColumn::make('seller_name')
                    ->label('Seller')
                    ->searchable()
                    ->toggleable()
                    ->description(fn (Invoice $record): string => $record->vendor_id ? 'Independent Vendor' : 'Henley Company'),
                TextColumn::make('place_of_supply')
                    ->label('Supply')
                    ->description(fn (Invoice $record): string => $record->is_interstate ? 'IGST' : 'CGST + SGST')
                    ->toggleable(),
                TextColumn::make('taxable_amount')
                    ->label('Taxable')
                    ->money('INR')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('total_tax_amount')
                    ->label('GST')
                    ->money('INR')
                    ->sortable()
                    ->alignEnd()
                    ->description(fn (Invoice $record): string => $record->is_interstate
                        ? 'IGST ₹' . number_format((float) $record->igst_amount, 2)
                        : 'C+S ₹' . number_format((float) $record->cgst_amount, 2) . '×2'),
                TextColumn::make('grand_total')
                    ->label('Total')
                    ->money('INR')
                    ->sortable()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (InvoiceStatus $state): string => $state->color())
                    ->formatStateUsing(fn (InvoiceStatus $state): string => $state->label()),
                TextColumn::make('issued_at')
                    ->label('Date')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('financial_year')
                    ->label('Financial Year')
                    ->options(fn (): array => Invoice::query()->distinct()->orderByDesc('financial_year')->pluck('financial_year', 'financial_year')->all()),
                SelectFilter::make('invoice_type')
                    ->label('B2B / B2C')
                    ->options([
                        InvoiceType::B2B->value => 'B2B (Registered GSTIN)',
                        InvoiceType::B2C->value => 'B2C (Retail)',
                    ]),
                SelectFilter::make('status')
                    ->options([
                        InvoiceStatus::ISSUED->value => 'Issued',
                        InvoiceStatus::PAID->value => 'Paid',
                        InvoiceStatus::PARTIALLY_CREDITED->value => 'Partially Credited',
                        InvoiceStatus::CREDITED->value => 'Fully Credited',
                        InvoiceStatus::CANCELLED->value => 'Cancelled',
                    ]),
                SelectFilter::make('vendor_id')
                    ->label('Seller / Vendor')
                    ->relationship('vendor', 'business_name')
                    ->preload(),
                TernaryFilter::make('is_interstate')
                    ->label('Inter-State (IGST)'),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('print')
                    ->label('Print')
                    ->icon('heroicon-m-printer')
                    ->color('gray')
                    ->url(fn (Invoice $record): string => route('billing.invoices.print', $record), shouldOpenInNewTab: true),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('primary')
                    ->url(fn (Invoice $record): string => route('billing.invoices.pdf', $record), shouldOpenInNewTab: true),
                Action::make('email')
                    ->label('Email')
                    ->icon('heroicon-m-envelope')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading('Email GST Tax Invoice')
                    ->modalDescription(fn (Invoice $record): string => 'Send PDF invoice ' . $record->invoice_number . ' to ' . ($record->buyer_email ?: 'buyer (no email on file)') . '?')
                    ->action(function (Invoice $record): void {
                        if (! filled($record->buyer_email)) {
                            Notification::make()->title('No Buyer Email')->body('This invoice has no buyer email address on record.')->warning()->send();

                            return;
                        }
                        $sent = app(InvoiceService::class)->sendInvoiceEmail($record);
                        Notification::make()
                            ->title($sent ? 'Invoice Emailed' : 'Email Delivery Failed')
                            ->body($sent ? "PDF sent to {$record->buyer_email}." : 'SMTP mail server may not be configured. Check MAIL_* environment variables.')
                            ->{$sent ? 'success' : 'warning'}()
                            ->send();
                    }),
                static::makeIssueCreditNoteAction(),
            ]);
    }

    public static function makeIssueCreditNoteAction(): Action
    {
        return Action::make('issueCreditNote')
            ->label('Credit Note')
            ->icon('heroicon-m-receipt-refund')
            ->color('warning')
            ->visible(fn (Invoice $record): bool => $record->remainingCreditableAmount() > 0.05)
            ->modalHeading(fn (Invoice $record): string => "Issue GST Credit Note — {$record->invoice_number}")
            ->modalDescription(fn (Invoice $record): string => 'Remaining creditable balance: ₹' . number_format($record->remainingCreditableAmount(), 2))
            ->form([
                Select::make('reason')
                    ->label('Credit Note Reason')
                    ->options(collect(CreditNoteReason::cases())->mapWithKeys(fn (CreditNoteReason $r): array => [$r->value => $r->label()])->all())
                    ->default(CreditNoteReason::RETURN->value)
                    ->required(),
                Select::make('credit_scope')
                    ->label('Credit Scope')
                    ->options([
                        'full' => 'Full Credit Note (All Invoice Items)',
                        'partial' => 'Partial Credit Note (Custom Amount / Qty)',
                    ])
                    ->default('full')
                    ->live()
                    ->required(),
                TextInput::make('partial_description')
                    ->label('Return / Refund Item Description')
                    ->placeholder('e.g. Partial Return — 1 Tin Darjeeling First Flush')
                    ->visible(fn (Get $get): bool => $get('credit_scope') === 'partial')
                    ->required(fn (Get $get): bool => $get('credit_scope') === 'partial'),
                Grid::make(3)
                    ->visible(fn (Get $get): bool => $get('credit_scope') === 'partial')
                    ->schema([
                        TextInput::make('partial_qty')
                            ->label('Qty')
                            ->numeric()
                            ->integer()
                            ->default(1)
                            ->minValue(1)
                            ->required(fn (Get $get): bool => $get('credit_scope') === 'partial'),
                        TextInput::make('partial_unit_price')
                            ->label('Unit Price (₹)')
                            ->numeric()
                            ->prefix('₹')
                            ->required(fn (Get $get): bool => $get('credit_scope') === 'partial'),
                        TextInput::make('partial_gst_rate')
                            ->label('GST %')
                            ->numeric()
                            ->default(5)
                            ->suffix('%')
                            ->required(fn (Get $get): bool => $get('credit_scope') === 'partial'),
                    ]),
                Textarea::make('reason_notes')
                    ->label('Notes / Return Reference')
                    ->rows(2)
                    ->placeholder('Optional return authorization or refund reference...'),
                Toggle::make('send_email')
                    ->label('Email PDF Credit Note to Customer')
                    ->default(true),
            ])
            ->action(function (Invoice $record, array $data): void {
                /** @var User $actor */
                $actor = Auth::user();
                $lines = null;

                if (($data['credit_scope'] ?? 'full') === 'partial') {
                    $lines = [[
                        'description' => (string) $data['partial_description'],
                        'hsn_code' => $record->items->first()?->hsn_code ?? '0902',
                        'quantity' => (int) $data['partial_qty'],
                        'unit_price' => (float) $data['partial_unit_price'],
                        'gst_rate' => (float) $data['partial_gst_rate'],
                    ]];
                }

                try {
                    $cn = app(InvoiceService::class)->issueCreditNote(
                        invoice: $record,
                        reason: CreditNoteReason::from((string) $data['reason']),
                        actor: $actor,
                        lineInputs: $lines,
                        reasonNotes: $data['reason_notes'] ?? null,
                        sendEmail: (bool) ($data['send_email'] ?? true),
                    );

                    Notification::make()
                        ->title("Credit Note {$cn->credit_note_number} Issued")
                        ->body('Credited ₹' . number_format((float) $cn->total_amount, 2) . " against {$record->invoice_number}.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Could Not Issue Credit Note')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}

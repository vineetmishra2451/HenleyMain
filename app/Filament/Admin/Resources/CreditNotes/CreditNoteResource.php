<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CreditNotes;

use App\Enums\CreditNoteReason;
use App\Filament\Admin\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Admin\Resources\CreditNotes\Pages\ViewCreditNote;
use App\Models\CreditNote;
use App\Services\InvoiceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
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
use UnitEnum;

class CreditNoteResource extends Resource
{
    protected static ?string $model = CreditNote::class;

    protected static string|UnitEnum|null $navigationGroup = 'Billing & GST';

    protected static ?string $navigationLabel = 'Credit Notes';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static ?string $recordTitleAttribute = 'credit_note_number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = static::getModel()::count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('GST Credit Note Summary')
                    ->schema([
                        Grid::make(5)
                            ->schema([
                                TextEntry::make('credit_note_number')->label('Credit Note #')->weight('bold')->copyable(),
                                TextEntry::make('financial_year')->label('FY')->badge()->color('gray'),
                                TextEntry::make('invoice.invoice_number')->label('Original Invoice #')->weight('semibold'),
                                TextEntry::make('reason')
                                    ->label('Reason')
                                    ->badge()
                                    ->color(fn (CreditNoteReason $state): string => $state->color())
                                    ->formatStateUsing(fn (CreditNoteReason $state): string => $state->label()),
                                TextEntry::make('total_amount')->label('Total Credited')->money('INR')->weight('bold')->color('warning'),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('issued_at')->label('Issued At')->dateTime('d M Y, H:i'),
                                TextEntry::make('invoice.buyer_name')->label('Buyer'),
                                TextEntry::make('invoice.buyer_gstin')->label('Buyer GSTIN')->placeholder('B2C'),
                                TextEntry::make('reason_notes')->label('Notes')->placeholder('—'),
                            ]),
                    ]),

                Section::make('Credited Items & Tax Reversal')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->schema([
                                Grid::make(7)
                                    ->schema([
                                        TextEntry::make('description')->label('Item')->columnSpan(2),
                                        TextEntry::make('hsn_code')->label('HSN')->badge()->color('gray'),
                                        TextEntry::make('quantity')->label('Qty'),
                                        TextEntry::make('taxable_value')->label('Taxable')->money('INR'),
                                        TextEntry::make('gst_rate')->label('GST %')->suffix('%'),
                                        TextEntry::make('line_total')->label('Credited')->money('INR')->weight('bold'),
                                    ]),
                            ]),
                    ]),

                Section::make('GST Reversal Totals')
                    ->schema([
                        Grid::make(5)
                            ->schema([
                                TextEntry::make('taxable_amount')->label('Taxable Reversal')->money('INR'),
                                TextEntry::make('cgst_amount')->label('CGST Reversal')->money('INR'),
                                TextEntry::make('sgst_amount')->label('SGST Reversal')->money('INR'),
                                TextEntry::make('igst_amount')->label('IGST Reversal')->money('INR'),
                                TextEntry::make('total_amount')->label('Total Credit')->money('INR')->weight('bold'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('credit_note_number')
                    ->label('Credit Note #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (CreditNote $record): string => 'FY ' . $record->financial_year),
                TextColumn::make('invoice.invoice_number')
                    ->label('Against Invoice')
                    ->searchable()
                    ->sortable()
                    ->description(fn (CreditNote $record): ?string => $record->order?->order_number),
                TextColumn::make('reason')
                    ->label('Reason')
                    ->badge()
                    ->color(fn (CreditNoteReason $state): string => $state->color())
                    ->formatStateUsing(fn (CreditNoteReason $state): string => $state->label()),
                TextColumn::make('invoice.buyer_name')
                    ->label('Buyer')
                    ->formatStateUsing(fn (CreditNote $record): string => $record->invoice?->buyer_business_name ?: ($record->invoice?->buyer_name ?? '—'))
                    ->description(fn (CreditNote $record): ?string => $record->invoice?->buyer_gstin),
                TextColumn::make('taxable_amount')
                    ->label('Taxable')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('total_tax_amount')
                    ->label('GST Credit')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('total_amount')
                    ->label('Total Credit')
                    ->money('INR')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('issued_at')
                    ->label('Issued Date')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('financial_year')
                    ->label('Financial Year')
                    ->options(fn (): array => CreditNote::query()->distinct()->orderByDesc('financial_year')->pluck('financial_year', 'financial_year')->all()),
                SelectFilter::make('reason')
                    ->options(collect(CreditNoteReason::cases())->mapWithKeys(fn (CreditNoteReason $r): array => [$r->value => $r->label()])->all()),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('print')
                    ->label('Print')
                    ->icon('heroicon-m-printer')
                    ->color('gray')
                    ->url(fn (CreditNote $record): string => route('billing.credit-notes.print', $record), shouldOpenInNewTab: true),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('primary')
                    ->url(fn (CreditNote $record): string => route('billing.credit-notes.pdf', $record), shouldOpenInNewTab: true),
                Action::make('email')
                    ->label('Email')
                    ->icon('heroicon-m-envelope')
                    ->color('info')
                    ->requiresConfirmation()
                    ->action(function (CreditNote $record): void {
                        $sent = app(InvoiceService::class)->sendCreditNoteEmail($record);
                        Notification::make()
                            ->title($sent ? 'Credit Note Emailed' : 'Email Delivery Failed')
                            ->body($sent ? 'Credit Note PDF sent to buyer.' : 'Buyer email missing or SMTP not configured.')
                            ->{$sent ? 'success' : 'warning'}()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditNotes::route('/'),
            'view' => ViewCreditNote::route('/{record}'),
        ];
    }
}

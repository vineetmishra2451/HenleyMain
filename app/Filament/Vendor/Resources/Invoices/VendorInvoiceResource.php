<?php

declare(strict_types=1);

namespace App\Filament\Vendor\Resources\Invoices;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Vendor\Resources\Invoices\Pages\ListVendorInvoices;
use App\Models\Invoice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class VendorInvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'GST Invoices';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'invoice_number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $vendorId = Auth::user()?->vendor_id;

        return parent::getEloquentQuery()
            ->when($vendorId, fn (Builder $q) => $q->where('vendor_id', $vendorId), fn (Builder $q) => $q->whereRaw('1 = 0'));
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
                    ->description(fn (Invoice $record): string => 'FY ' . $record->financial_year . ($record->order ? ' · ' . $record->order->order_number : '')),
                TextColumn::make('invoice_type')
                    ->label('Type')
                    ->badge()
                    ->color(fn (InvoiceType $state): string => $state->color())
                    ->formatStateUsing(fn (InvoiceType $state): string => strtoupper($state->value)),
                TextColumn::make('buyer_name')
                    ->label('Buyer')
                    ->searchable(['buyer_name', 'buyer_business_name', 'buyer_gstin'])
                    ->formatStateUsing(fn (Invoice $record): string => $record->buyer_business_name ?: $record->buyer_name)
                    ->description(fn (Invoice $record): ?string => $record->buyer_gstin ? 'GSTIN: ' . $record->buyer_gstin : $record->place_of_supply),
                TextColumn::make('taxable_amount')
                    ->label('Taxable')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('total_tax_amount')
                    ->label('GST')
                    ->money('INR')
                    ->alignEnd()
                    ->description(fn (Invoice $record): string => $record->is_interstate ? 'IGST' : 'CGST+SGST'),
                TextColumn::make('grand_total')
                    ->label('Total')
                    ->money('INR')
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
                SelectFilter::make('invoice_type')
                    ->label('Type')
                    ->options([
                        InvoiceType::B2B->value => 'B2B',
                        InvoiceType::B2C->value => 'B2C',
                    ]),
            ])
            ->recordActions([
                Action::make('print')
                    ->label('Print')
                    ->icon('heroicon-m-printer')
                    ->color('gray')
                    ->url(fn (Invoice $record): string => route('billing.invoices.print', $record), shouldOpenInNewTab: true),
                Action::make('pdf')
                    ->label('Download PDF')
                    ->icon('heroicon-m-arrow-down-tray')
                    ->color('primary')
                    ->url(fn (Invoice $record): string => route('billing.invoices.pdf', $record), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendorInvoices::route('/'),
        ];
    }
}

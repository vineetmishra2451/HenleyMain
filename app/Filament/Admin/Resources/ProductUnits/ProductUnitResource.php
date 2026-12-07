<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ProductUnits;

use App\Enums\ProductUnitEventType;
use App\Enums\ProductUnitStatus;
use App\Filament\Admin\Resources\DistributorSales\DistributorSaleResource;
use App\Filament\Admin\Resources\ProductUnits\Pages\ListProductUnits;
use App\Filament\Admin\Resources\ProductUnits\Pages\ViewProductUnit;
use App\Models\Distributor;
use App\Models\ProductUnit;
use App\Models\ProductUnitBatch;
use App\Models\User;
use App\Services\ProductUnitService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class ProductUnitResource extends Resource
{
    protected static ?string $model = ProductUnit::class;

    protected static string|UnitEnum|null $navigationGroup = 'Distribution';

    protected static ?string $navigationLabel = 'Tracked Pieces (QR)';

    protected static ?string $modelLabel = 'Tracked Piece';

    protected static ?string $pluralModelLabel = 'Tracked Pieces (QR)';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $recordTitleAttribute = 'unit_code';

    public static function getNavigationBadge(): ?string
    {
        try {
            $alerts = ProductUnit::withoutGlobalScopes()
                ->where('status', ProductUnitStatus::ASSIGNED)
                ->whereNotNull('unlogged_sale_flagged_at')
                ->count();

            return $alerts > 0 ? "{$alerts} Alert" : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Piece Identity & QR Code')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                ViewEntry::make('qr_preview')
                                    ->label('Scannable QR Label')
                                    ->view('admin.unit-labels.qr-preview-entry'),
                                Grid::make(1)
                                    ->schema([
                                        TextEntry::make('unit_code')
                                            ->label('Unique Piece Code')
                                            ->fontFamily('mono')
                                            ->weight('bold')
                                            ->copyable(),
                                        TextEntry::make('status')
                                            ->label('Current Status')
                                            ->badge()
                                            ->formatStateUsing(fn (ProductUnitStatus $state): string => $state->label())
                                            ->color(fn (ProductUnitStatus $state): string => $state->color()),
                                        TextEntry::make('variant.product.name')
                                            ->label('Product')
                                            ->weight('semibold'),
                                        TextEntry::make('variant.option_label')
                                            ->label('Variant / Weight')
                                            ->placeholder('Standard'),
                                    ]),
                                Grid::make(1)
                                    ->schema([
                                        TextEntry::make('batch.batch_code')
                                            ->label('Batch Code')
                                            ->fontFamily('mono')
                                            ->placeholder('—'),
                                        TextEntry::make('distributor.name')
                                            ->label('Assigned Partner')
                                            ->placeholder('Central Warehouse'),
                                        TextEntry::make('sale.sale_number')
                                            ->label('Sale Receipt #')
                                            ->fontFamily('mono')
                                            ->placeholder('Not sold yet')
                                            ->url(fn (ProductUnit $record): ?string => $record->sale
                                                ? DistributorSaleResource::getUrl('view', ['record' => $record->sale])
                                                : null),
                                        TextEntry::make('sold_price')
                                            ->label('Sold Price')
                                            ->money('INR')
                                            ->placeholder('—'),
                                    ]),
                            ]),
                        Grid::make(3)
                            ->schema([
                                TextEntry::make('assigned_at')->label('Assigned At')->dateTime('d M Y, h:i A')->placeholder('—'),
                                TextEntry::make('sold_at')->label('Sold At')->dateTime('d M Y, h:i A')->placeholder('—'),
                                TextEntry::make('customer_scan_count')
                                    ->label('Customer QR Scans')
                                    ->badge()
                                    ->color(fn (ProductUnit $record): string => $record->unlogged_sale_flagged_at ? 'danger' : 'gray')
                                    ->formatStateUsing(fn (ProductUnit $record): string => $record->unlogged_sale_flagged_at
                                        ? "{$record->customer_scan_count} (UNLOGGED SALE ALERT!)"
                                        : (string) $record->customer_scan_count),
                            ]),
                    ]),

                Section::make('Birth-to-Sale Traceability Timeline')
                    ->schema([
                        RepeatableEntry::make('events')
                            ->label('')
                            ->schema([
                                TextEntry::make('created_at')->label('Timestamp')->dateTime('d M Y, h:i A'),
                                TextEntry::make('event_type')
                                    ->label('Event')
                                    ->badge()
                                    ->formatStateUsing(fn (ProductUnitEventType $state): string => $state->label())
                                    ->color(fn (ProductUnitEventType $state): string => $state->color()),
                                TextEntry::make('actor.name')->label('Actor')->placeholder('Public / System'),
                                TextEntry::make('distributor.name')->label('Partner')->placeholder('—'),
                                TextEntry::make('sale.sale_number')->label('Receipt')->fontFamily('mono')->placeholder('—'),
                            ])
                            ->columns(5),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['variant.product', 'batch', 'distributor', 'sale'])
                ->latest('id')
            )
            ->columns([
                TextColumn::make('unit_code')
                    ->label('Piece Code')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->copyable()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('variant.product.name')
                    ->label('Product & Variant')
                    ->searchable()
                    ->description(fn (ProductUnit $record): string => ($record->variant?->option_label ?? 'Standard') . ' · SKU: ' . ($record->variant?->sku ?? '—')),
                TextColumn::make('batch.batch_code')
                    ->label('Batch')
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('distributor.name')
                    ->label('Holder')
                    ->placeholder('Central Warehouse')
                    ->searchable()
                    ->description(fn (ProductUnit $record): ?string => $record->distributor?->code),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ProductUnitStatus $state): string => $state->label())
                    ->color(fn (ProductUnitStatus $state): string => $state->color()),
                TextColumn::make('unlogged_sale_flagged_at')
                    ->label('Audit Alert')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Unlogged Sale!' : 'Clean')
                    ->color(fn ($state): string => $state ? 'danger' : 'gray')
                    ->placeholder('Clean'),
                TextColumn::make('sale.sale_number')
                    ->label('Sale Receipt')
                    ->fontFamily('mono')
                    ->placeholder('—')
                    ->url(fn (ProductUnit $record): ?string => $record->sale
                        ? DistributorSaleResource::getUrl('view', ['record' => $record->sale])
                        : null),
                TextColumn::make('sold_price')
                    ->label('Sold Price')
                    ->money('INR')
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('sold_at')
                    ->label('Sold At')
                    ->dateTime('d M Y')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ProductUnitStatus::cases())->mapWithKeys(fn (ProductUnitStatus $s) => [$s->value => $s->label()])),
                SelectFilter::make('distributor_id')
                    ->label('Distributor / Store')
                    ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('batch_id')
                    ->label('Batch')
                    ->options(fn (): array => ProductUnitBatch::latest()->limit(50)->pluck('batch_code', 'id')->all())
                    ->searchable(),
                Filter::make('unlogged_sale_alert')
                    ->label('Unlogged Sale Alerts Only')
                    ->query(fn (Builder $query): Builder => $query
                        ->where('status', ProductUnitStatus::ASSIGNED)
                        ->whereNotNull('unlogged_sale_flagged_at')),
            ])
            ->recordActions([
                ViewAction::make()->label('Trace'),
                Action::make('printSingle')
                    ->label('Label')
                    ->icon('heroicon-m-printer')
                    ->color('gray')
                    ->url(fn (ProductUnit $record): string => route('admin.unit-labels.print', ['ids' => (string) $record->id]), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('printLabels')
                        ->label('Print QR Stickers')
                        ->icon('heroicon-o-printer')
                        ->color('primary')
                        ->action(function (Collection $records) {
                            $ids = $records->pluck('id')->implode(',');

                            return redirect()->to(route('admin.unit-labels.print', ['ids' => $ids]));
                        }),
                    BulkAction::make('exportCsv')
                        ->label('Export Labels CSV')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('gray')
                        ->action(function (Collection $records): StreamedResponse {
                            $records->load(['variant.product', 'batch', 'distributor']);
                            $filename = 'henley-qr-labels-' . now()->format('Y-m-d-His') . '.csv';

                            return response()->streamDownload(function () use ($records): void {
                                $out = fopen('php://output', 'w');
                                fputcsv($out, [
                                    'Unit Code',
                                    'QR URL',
                                    'SKU',
                                    'Product',
                                    'Variant',
                                    'MRP (INR)',
                                    'Batch Code',
                                    'Mfg Date',
                                    'Expiry Date',
                                    'Status',
                                    'Assigned Partner',
                                ]);

                                foreach ($records as $unit) {
                                    fputcsv($out, [
                                        $unit->unit_code,
                                        $unit->qrUrl(),
                                        $unit->variant?->sku,
                                        $unit->variant?->product?->name,
                                        $unit->variant?->option_label,
                                        $unit->variant?->price,
                                        $unit->batch?->batch_code,
                                        $unit->batch?->manufactured_at?->format('Y-m-d'),
                                        $unit->batch?->expires_at?->format('Y-m-d'),
                                        $unit->status?->label(),
                                        $unit->distributor?->name ?? 'Central Warehouse',
                                    ]);
                                }
                                fclose($out);
                            }, $filename, ['Content-Type' => 'text/csv']);
                        }),
                    BulkAction::make('assignToDistributor')
                        ->label('Assign Selected to Distributor')
                        ->icon('heroicon-o-truck')
                        ->color('success')
                        ->form([
                            Select::make('distributor_id')
                                ->label('Target Distributor / Store / Salesperson')
                                ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->required(),
                            Toggle::make('deduct_from_warehouse')
                                ->label('Deduct from Central Warehouse Stock')
                                ->default(true),
                            Textarea::make('notes')
                                ->label('Dispatch Note (Optional)')
                                ->rows(2),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $distributor = Distributor::findOrFail((int) $data['distributor_id']);
                            /** @var User $admin */
                            $admin = Auth::user();

                            try {
                                $assigned = app(ProductUnitService::class)->assignUnitsToDistributor(
                                    distributor: $distributor,
                                    unitIdsOrCodes: $records->pluck('id')->all(),
                                    admin: $admin,
                                    deductFromWarehouse: (bool) ($data['deduct_from_warehouse'] ?? true),
                                    notes: filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                                );
                            } catch (InvalidArgumentException $e) {
                                Notification::make()->title('Assignment Failed')->body($e->getMessage())->danger()->persistent()->send();

                                return;
                            }

                            Notification::make()
                                ->title('Pieces Assigned')
                                ->body("Assigned {$assigned->count()} QR piece(s) to {$distributor->name}.")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductUnits::route('/'),
            'view' => ViewProductUnit::route('/{record}'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ProductUnits\Pages;

use App\Filament\Admin\Resources\Distributors\DistributorResource;
use App\Filament\Admin\Resources\ProductUnits\ProductUnitResource;
use App\Models\Distributor;
use App\Models\ProductUnitBatch;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductUnitService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ListProductUnits extends ListRecords
{
    protected static string $resource = ProductUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateBatch')
                ->label('Generate QR Batch & Print')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->modalHeading('Generate Serialized QR Batch')
                ->modalDescription('Generate unique HNL-XXXX-YYYY piece codes in warehouse (or assign directly to a distributor) and open the printable sticker sheet.')
                ->modalWidth('xl')
                ->form([
                    Select::make('product_variant_id')
                        ->label('Product & Variant')
                        ->options(fn (): array => DistributorResource::getVariantOptionsWithWarehouseStock())
                        ->searchable()
                        ->required(),
                    Grid::make(2)
                        ->schema([
                            TextInput::make('quantity')
                                ->label('Number of Pieces')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(5000)
                                ->default(24)
                                ->required(),
                            TextInput::make('batch_code')
                                ->label('Batch Code')
                                ->default(fn (): string => ProductUnitBatch::generateNextCode())
                                ->maxLength(40)
                                ->required(),
                        ]),
                    Grid::make(2)
                        ->schema([
                            DatePicker::make('manufactured_at')
                                ->label('Packed / Mfg Date (Optional)')
                                ->default(today()),
                            DatePicker::make('expires_at')
                                ->label('Best Before / Expiry (Optional)'),
                        ]),
                    Select::make('assign_to_distributor_id')
                        ->label('Immediately Assign to Distributor / Store (Optional)')
                        ->placeholder('Leave blank to keep in Central Warehouse')
                        ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->live(),
                    Toggle::make('deduct_from_warehouse')
                        ->label('Deduct from Central Warehouse Stock')
                        ->default(true)
                        ->visible(fn (callable $get): bool => filled($get('assign_to_distributor_id'))),
                    Textarea::make('notes')
                        ->label('Batch Notes (Optional)')
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var User $admin */
                    $admin = Auth::user();
                    $variant = ProductVariant::withoutGlobalScopes()->with('product')->findOrFail((int) $data['product_variant_id']);
                    $qty = (int) $data['quantity'];
                    $meta = [
                        'batch_code' => $data['batch_code'] ?? null,
                        'manufactured_at' => $data['manufactured_at'] ?? null,
                        'expires_at' => $data['expires_at'] ?? null,
                        'notes' => $data['notes'] ?? null,
                    ];

                    try {
                        $service = app(ProductUnitService::class);
                        if (filled($data['assign_to_distributor_id'] ?? null)) {
                            $distributor = Distributor::findOrFail((int) $data['assign_to_distributor_id']);
                            $batch = $service->generateAndAssignBatch(
                                distributor: $distributor,
                                variant: $variant,
                                quantity: $qty,
                                admin: $admin,
                                meta: $meta,
                                deductFromWarehouse: (bool) ($data['deduct_from_warehouse'] ?? true),
                            );
                        } else {
                            $batch = $service->generateBatch($variant, $qty, $admin, $meta);
                        }
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Batch Generation Failed')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    $printUrl = route('admin.unit-labels.print', ['batch' => $batch->id]);
                    $csvUrl = route('admin.unit-labels.csv', ['batch' => $batch->id]);

                    Notification::make()
                        ->title("Batch {$batch->batch_code} Ready ({$batch->quantity} Pieces)")
                        ->body('Open the printable A4 / Thermal sticker sheet or download CSV for your label printer.')
                        ->success()
                        ->persistent()
                        ->actions([
                            Action::make('openPrintSheet')
                                ->label('Print QR Stickers')
                                ->url($printUrl, shouldOpenInNewTab: true)
                                ->button(),
                            Action::make('downloadBatchCsv')
                                ->label('Download CSV')
                                ->url($csvUrl, shouldOpenInNewTab: true),
                        ])
                        ->send();
                }),

            Action::make('scanAssignPieces')
                ->label('Scan / Paste & Assign')
                ->icon('heroicon-o-truck')
                ->color('success')
                ->modalHeading('Assign Specific QR Pieces to Distributor / Store')
                ->modalDescription('Scan with a USB barcode gun or paste piece codes (one per line or comma-separated) to assign them from warehouse.')
                ->form([
                    Select::make('distributor_id')
                        ->label('Target Distributor / Store / Salesperson')
                        ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required(),
                    Textarea::make('codes')
                        ->label('Piece Codes or QR URLs')
                        ->placeholder("HNL-A7K9-M2P4\nHNL-B3X8-Q5R2")
                        ->rows(5)
                        ->required(),
                    Toggle::make('deduct_from_warehouse')
                        ->label('Deduct from Central Warehouse Stock')
                        ->default(true),
                    Textarea::make('notes')
                        ->label('Dispatch Note (Optional)')
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    $raw = preg_split('/[\r\n,;\s]+/', (string) $data['codes'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $distributor = Distributor::findOrFail((int) $data['distributor_id']);
                    /** @var User $admin */
                    $admin = Auth::user();

                    try {
                        $assigned = app(ProductUnitService::class)->assignUnitsToDistributor(
                            distributor: $distributor,
                            unitIdsOrCodes: $raw,
                            admin: $admin,
                            deductFromWarehouse: (bool) ($data['deduct_from_warehouse'] ?? true),
                            notes: filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                        );
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Assignment Failed')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()
                        ->title('Pieces Assigned Successfully')
                        ->body("Assigned {$assigned->count()} serialized piece(s) to {$distributor->name}.")
                        ->success()
                        ->send();
                }),
        ];
    }
}

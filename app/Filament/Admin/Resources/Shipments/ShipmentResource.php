<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Shipments;

use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\Shipments\Pages\CreateShipment;
use App\Filament\Admin\Resources\Shipments\Pages\ListShipments;
use App\Filament\Admin\Resources\Shipments\Pages\ViewShipment;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\ShiprocketService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static string|UnitEnum|null $navigationGroup = 'Logistics & Delivery';

    protected static ?string $navigationLabel = 'Deliveries (Shiprocket)';

    protected static ?string $modelLabel = 'Delivery Shipment';

    protected static ?string $pluralModelLabel = 'Deliveries (Shiprocket)';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $recordTitleAttribute = 'shipment_number';

    public static function getNavigationBadge(): ?string
    {
        try {
            $active = Shipment::withoutGlobalScopes()
                ->whereIn('status', [
                    ShipmentStatus::PENDING->value,
                    ShipmentStatus::LABEL_CREATED->value,
                    ShipmentStatus::PICKED_UP->value,
                    ShipmentStatus::IN_TRANSIT->value,
                    ShipmentStatus::OUT_FOR_DELIVERY->value,
                ])
                ->count();

            return $active > 0 ? (string) $active : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Manual / Custom Shipment Details')
                    ->description('Create a manual courier record, or use "Dispatch via Shiprocket" from the Deliveries list to book automatically.')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                Select::make('order_id')
                                    ->label('Order')
                                    ->options(fn (): array => Order::withoutGlobalScopes()
                                        ->latest('id')
                                        ->limit(200)
                                        ->get()
                                        ->mapWithKeys(fn (Order $o): array => [$o->id => "{$o->order_number} — ₹" . number_format((float) $o->grand_total, 2)])
                                        ->all())
                                    ->searchable()
                                    ->required(),
                                Select::make('provider')
                                    ->label('Delivery Provider')
                                    ->options([
                                        'shiprocket' => 'Shiprocket',
                                        'manual' => 'Manual / Direct Courier',
                                    ])
                                    ->default('manual')
                                    ->required(),
                                TextInput::make('courier_name')
                                    ->label('Courier Partner')
                                    ->placeholder('e.g. Delhivery, BlueDart, DTDC')
                                    ->required(),
                                TextInput::make('awb_code')
                                    ->label('AWB / Tracking Number')
                                    ->required(),
                                TextInput::make('tracking_url')
                                    ->label('Tracking URL')
                                    ->url()
                                    ->placeholder('https://shiprocket.co/tracking/...'),
                                Select::make('status')
                                    ->label('Delivery Status')
                                    ->options(collect(ShipmentStatus::cases())->mapWithKeys(fn (ShipmentStatus $s): array => [$s->value => $s->label()])->all())
                                    ->default(ShipmentStatus::LABEL_CREATED->value)
                                    ->required(),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextInput::make('weight_kg')->label('Weight (kg)')->numeric()->default(0.5),
                                TextInput::make('length_cm')->label('Length (cm)')->numeric()->default(15),
                                TextInput::make('breadth_cm')->label('Breadth (cm)')->numeric()->default(15),
                                TextInput::make('height_cm')->label('Height (cm)')->numeric()->default(10),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Shipment & Shiprocket Summary')
                    ->schema([
                        Grid::make(5)
                            ->schema([
                                TextEntry::make('shipment_number')->label('Shipment #')->weight('bold')->copyable(),
                                TextEntry::make('order.order_number')->label('Order #')->weight('semibold'),
                                TextEntry::make('provider')->label('Provider')->badge()->formatStateUsing(fn (?string $state): string => strtoupper($state ?: 'shiprocket'))->color('info'),
                                TextEntry::make('status')
                                    ->label('Delivery Status')
                                    ->badge()
                                    ->color(fn (ShipmentStatus $state): string => $state->color())
                                    ->formatStateUsing(fn (ShipmentStatus $state): string => $state->label()),
                                TextEntry::make('etd')->label('Estimated Delivery')->placeholder('—'),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('courier_name')->label('Courier Partner')->placeholder('Unassigned'),
                                TextEntry::make('awb_code')->label('AWB Code')->copyable()->placeholder('Pending AWB'),
                                TextEntry::make('shiprocket_order_id')->label('Shiprocket Order ID')->placeholder('—'),
                                TextEntry::make('shiprocket_shipment_id')->label('Shiprocket Shipment ID')->placeholder('—'),
                            ]),
                        Grid::make(4)
                            ->schema([
                                TextEntry::make('pickup_location')->label('Pickup Warehouse')->placeholder('Primary'),
                                TextEntry::make('pickup_token_number')->label('Pickup Token')->placeholder('Not Scheduled'),
                                TextEntry::make('current_location')->label('Current Location')->placeholder('—'),
                                TextEntry::make('last_tracking_event')->label('Latest Scan Event')->placeholder('—'),
                            ]),
                    ]),

                Section::make('Parcel Dimensions & Charges')
                    ->schema([
                        Grid::make(5)
                            ->schema([
                                TextEntry::make('weight_kg')->label('Weight')->suffix(' kg'),
                                TextEntry::make('dimensions')
                                    ->label('Dimensions (L×B×H)')
                                    ->state(fn (Shipment $record): string => "{$record->length_cm} × {$record->breadth_cm} × {$record->height_cm} cm"),
                                TextEntry::make('shipping_charges')->label('Shipping')->money('INR'),
                                TextEntry::make('cod_amount')->label('COD Collectible')->money('INR'),
                                TextEntry::make('last_synced_at')->label('Last Synced')->dateTime('d M Y, h:i A')->placeholder('—'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('shipment_number')
                    ->label('Shipment #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (Shipment $record): string => 'Order: ' . ($record->order?->order_number ?? '—')),
                TextColumn::make('provider')
                    ->label('Provider')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => strtoupper($state ?: 'shiprocket'))
                    ->color(fn (?string $state): string => ($state ?: 'shiprocket') === 'shiprocket' ? 'info' : 'gray'),
                TextColumn::make('courier_name')
                    ->label('Courier & AWB')
                    ->searchable(['courier_name', 'awb_code', 'tracking_number'])
                    ->placeholder('Unassigned')
                    ->description(fn (Shipment $record): string => $record->awb_code ? 'AWB: ' . $record->awb_code : ($record->tracking_number ? 'TRK: ' . $record->tracking_number : 'AWB Pending')),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (ShipmentStatus $state): string => $state->color())
                    ->formatStateUsing(fn (ShipmentStatus $state): string => $state->label()),
                TextColumn::make('current_location')
                    ->label('Location / Latest Scan')
                    ->placeholder('—')
                    ->description(fn (Shipment $record): ?string => $record->last_tracking_event)
                    ->limit(36),
                TextColumn::make('cod_amount')
                    ->label('COD / Prepaid')
                    ->formatStateUsing(fn (Shipment $record): string => (float) $record->cod_amount > 0 ? 'COD ₹' . number_format((float) $record->cod_amount, 2) : 'Prepaid')
                    ->badge()
                    ->color(fn (Shipment $record): string => (float) $record->cod_amount > 0 ? 'warning' : 'success'),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(ShipmentStatus::cases())->mapWithKeys(fn (ShipmentStatus $s): array => [$s->value => $s->label()])->all()),
                SelectFilter::make('provider')
                    ->options([
                        'shiprocket' => 'Shiprocket',
                        'manual' => 'Manual',
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('assignAwb')
                    ->label('Assign AWB')
                    ->icon('heroicon-m-qr-code')
                    ->color('primary')
                    ->visible(fn (Shipment $record): bool => $record->isShiprocket() && empty($record->awb_code))
                    ->action(function (Shipment $record): void {
                        try {
                            $updated = app(ShiprocketService::class)->assignAwb($record);
                            Notification::make()->title("AWB Assigned: {$updated->awb_code}")->body("Courier: {$updated->courier_name}")->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('AWB Assignment Failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('schedulePickup')
                    ->label('Schedule Pickup')
                    ->icon('heroicon-m-calendar-days')
                    ->color('warning')
                    ->visible(fn (Shipment $record): bool => $record->isShiprocket() && filled($record->awb_code) && empty($record->pickup_scheduled_at))
                    ->action(function (Shipment $record): void {
                        try {
                            $updated = app(ShiprocketService::class)->schedulePickup($record);
                            Notification::make()->title('Courier Pickup Scheduled')->body($updated->pickup_token_number ? "Pickup Token: {$updated->pickup_token_number}" : 'Shiprocket pickup requested.')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Pickup Request Failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('label')
                    ->label('Label')
                    ->icon('heroicon-m-printer')
                    ->color('gray')
                    ->visible(fn (Shipment $record): bool => $record->isShiprocket() && filled($record->awb_code))
                    ->action(function (Shipment $record): void {
                        try {
                            $updated = filled($record->label_url) ? $record : app(ShiprocketService::class)->generateLabel($record);
                            Notification::make()
                                ->title('Shipping Label Ready')
                                ->body("Label URL generated for AWB {$updated->awb_code}.")
                                ->actions([
                                    Action::make('openLabel')->label('Open Label PDF')->url((string) $updated->label_url, shouldOpenInNewTab: true),
                                ])
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Label Generation Failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('syncTracking')
                    ->label('Sync Track')
                    ->icon('heroicon-m-arrow-path')
                    ->color('info')
                    ->visible(fn (Shipment $record): bool => $record->isShiprocket())
                    ->action(function (Shipment $record): void {
                        try {
                            $updated = app(ShiprocketService::class)->trackShipment($record);
                            Notification::make()
                                ->title('Tracking Synced')
                                ->body("Status: {$updated->status->label()}" . ($updated->current_location ? " · {$updated->current_location}" : ''))
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Tracking Sync Failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShipments::route('/'),
            'create' => CreateShipment::route('/create'),
            'view' => ViewShipment::route('/{record}'),
        ];
    }
}

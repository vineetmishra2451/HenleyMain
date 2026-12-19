<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Shipments\Pages;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Filament\Admin\Resources\Shipments\ShipmentResource;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\ShiprocketService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;

class ListShipments extends ListRecords
{
    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dispatchShiprocket')
                ->label('Dispatch Order via Shiprocket')
                ->icon('heroicon-m-truck')
                ->color('primary')
                ->modalHeading('Book Delivery via Shiprocket')
                ->modalDescription('Creates the shipment in Shiprocket and optionally auto-assigns the optimal courier & AWB.')
                ->form([
                    Select::make('order_id')
                        ->label('Select Order to Dispatch')
                        ->options(fn (): array => Order::withoutGlobalScopes()
                            ->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REFUNDED->value])
                            ->latest('id')
                            ->limit(200)
                            ->get()
                            ->mapWithKeys(fn (Order $o): array => [
                                $o->id => "{$o->order_number} · " . ($o->shipping_address['city'] ?? 'India') . ' · ₹' . number_format((float) $o->grand_total, 2),
                            ])
                            ->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('pickup_location')
                        ->label('Shiprocket Pickup Warehouse')
                        ->default(fn (): string => (string) (app(ShiprocketService::class)->getConfig()['pickup_location'] ?? 'Primary'))
                        ->required(),
                    Grid::make(4)
                        ->schema([
                            TextInput::make('weight_kg')->label('Weight (kg)')->numeric()->step('0.05')->default(fn (): float => (float) (app(ShiprocketService::class)->getConfig()['default_weight_kg'] ?? 0.5))->required(),
                            TextInput::make('length_cm')->label('Length (cm)')->numeric()->default(fn (): float => (float) (app(ShiprocketService::class)->getConfig()['default_length_cm'] ?? 15))->required(),
                            TextInput::make('breadth_cm')->label('Breadth (cm)')->numeric()->default(fn (): float => (float) (app(ShiprocketService::class)->getConfig()['default_breadth_cm'] ?? 15))->required(),
                            TextInput::make('height_cm')->label('Height (cm)')->numeric()->default(fn (): float => (float) (app(ShiprocketService::class)->getConfig()['default_height_cm'] ?? 10))->required(),
                        ]),
                    Toggle::make('auto_assign_awb')
                        ->label('Auto-Assign Courier & AWB Immediately')
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    $order = Order::withoutGlobalScopes()->findOrFail((int) $data['order_id']);
                    try {
                        $shipment = app(ShiprocketService::class)->createOrderShipment($order, $data);
                        Notification::make()
                            ->title("Shiprocket Shipment {$shipment->shipment_number} Created")
                            ->body($shipment->awb_code ? "AWB {$shipment->awb_code} ({$shipment->courier_name}) assigned." : "Shiprocket Shipment ID: {$shipment->shiprocket_shipment_id}")
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Shiprocket Dispatch Failed')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('checkServiceability')
                ->label('Check Courier Rates')
                ->icon('heroicon-m-calculator')
                ->color('gray')
                ->modalHeading('Shiprocket Live Courier Serviceability & Rates')
                ->form([
                    Grid::make(3)
                        ->schema([
                            TextInput::make('delivery_pincode')->label('Delivery PIN Code')->maxLength(6)->required(),
                            TextInput::make('weight_kg')->label('Weight (kg)')->numeric()->step('0.05')->default(0.5)->required(),
                            Toggle::make('is_cod')->label('Cash on Delivery (COD)')->default(false)->inline(false),
                        ]),
                ])
                ->action(function (array $data): void {
                    try {
                        $couriers = app(ShiprocketService::class)->checkServiceability(
                            deliveryPincode: (string) $data['delivery_pincode'],
                            weightKg: (float) $data['weight_kg'],
                            isCod: (bool) ($data['is_cod'] ?? false),
                        );

                        if ($couriers === []) {
                            Notification::make()->title('No Serviceable Couriers')->body("No Shiprocket couriers returned for PIN {$data['delivery_pincode']}.")->warning()->send();

                            return;
                        }

                        usort($couriers, fn (array $a, array $b): int => $a['rate'] <=> $b['rate']);
                        $top = array_slice($couriers, 0, 3);
                        $summary = implode(' | ', array_map(
                            fn (array $c): string => "{$c['courier_name']}: ₹" . number_format($c['rate'], 2) . ($c['estimated_delivery_days'] ? " ({$c['estimated_delivery_days']}d)" : ''),
                            $top
                        ));

                        Notification::make()
                            ->title(count($couriers) . " Couriers Available for PIN {$data['delivery_pincode']}")
                            ->body($summary)
                            ->success()
                            ->persistent()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Serviceability Check Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('syncAllTracking')
                ->label('Sync Active Tracking')
                ->icon('heroicon-m-arrow-path')
                ->color('info')
                ->action(function (): void {
                    $service = app(ShiprocketService::class);
                    $active = Shipment::withoutGlobalScopes()
                        ->where('provider', 'shiprocket')
                        ->whereNotNull('shiprocket_shipment_id')
                        ->whereNotIn('status', [ShipmentStatus::DELIVERED->value, ShipmentStatus::RETURNED->value, ShipmentStatus::FAILED->value])
                        ->limit(50)
                        ->get();

                    $synced = 0;
                    $failed = 0;
                    foreach ($active as $shipment) {
                        try {
                            $service->trackShipment($shipment);
                            $synced++;
                        } catch (\Throwable) {
                            $failed++;
                        }
                    }

                    Notification::make()
                        ->title('Tracking Sync Complete')
                        ->body("Updated {$synced} active shipment(s)" . ($failed > 0 ? " ({$failed} failed)." : '.'))
                        ->success()
                        ->send();
                }),
            CreateAction::make()
                ->label('Manual Shipment')
                ->color('gray'),
        ];
    }
}

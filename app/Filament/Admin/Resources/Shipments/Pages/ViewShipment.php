<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Shipments\Pages;

use App\Filament\Admin\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use App\Services\ShiprocketService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewShipment extends ViewRecord
{
    protected static string $resource = ShipmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('assignAwb')
                ->label('Assign AWB')
                ->icon('heroicon-m-qr-code')
                ->color('primary')
                ->visible(fn (Shipment $record): bool => $record->isShiprocket() && empty($record->awb_code))
                ->action(function (Shipment $record): void {
                    try {
                        $updated = app(ShiprocketService::class)->assignAwb($record);
                        Notification::make()->title("AWB {$updated->awb_code} Assigned")->success()->send();
                        $this->refreshFormData(['awb_code', 'courier_name', 'status']);
                    } catch (\Throwable $e) {
                        Notification::make()->title('AWB Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('schedulePickup')
                ->label('Schedule Pickup')
                ->icon('heroicon-m-calendar-days')
                ->color('warning')
                ->visible(fn (Shipment $record): bool => $record->isShiprocket() && filled($record->awb_code) && empty($record->pickup_scheduled_at))
                ->action(function (Shipment $record): void {
                    try {
                        app(ShiprocketService::class)->schedulePickup($record);
                        Notification::make()->title('Pickup Scheduled in Shiprocket')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Pickup Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('openLabel')
                ->label('Open Shipping Label')
                ->icon('heroicon-m-printer')
                ->color('success')
                ->visible(fn (Shipment $record): bool => filled($record->label_url))
                ->url(fn (Shipment $record): string => (string) $record->label_url, shouldOpenInNewTab: true),
            Action::make('generateLabel')
                ->label('Generate Label')
                ->icon('heroicon-m-printer')
                ->color('gray')
                ->visible(fn (Shipment $record): bool => $record->isShiprocket() && filled($record->awb_code) && empty($record->label_url))
                ->action(function (Shipment $record): void {
                    try {
                        $updated = app(ShiprocketService::class)->generateLabel($record);
                        Notification::make()
                            ->title('Label Generated')
                            ->actions([Action::make('open')->label('Open PDF')->url((string) $updated->label_url, shouldOpenInNewTab: true)])
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Label Generation Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('syncTracking')
                ->label('Sync Live Tracking')
                ->icon('heroicon-m-arrow-path')
                ->color('info')
                ->visible(fn (Shipment $record): bool => $record->isShiprocket())
                ->action(function (Shipment $record): void {
                    try {
                        $updated = app(ShiprocketService::class)->trackShipment($record);
                        Notification::make()->title("Status: {$updated->status->label()}")->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Tracking Sync Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('cancelShiprocket')
                ->label('Cancel in Shiprocket')
                ->icon('heroicon-m-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (Shipment $record): bool => $record->isShiprocket() && filled($record->shiprocket_order_id))
                ->action(function (Shipment $record): void {
                    try {
                        app(ShiprocketService::class)->cancelShipment($record);
                        Notification::make()->title('Shipment Cancelled in Shiprocket')->warning()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Cancellation Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}

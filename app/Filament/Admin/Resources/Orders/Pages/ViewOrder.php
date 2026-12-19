<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Admin\Resources\Orders\OrderResource;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\InvoiceService;
use App\Services\ShiprocketService;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateInvoice')
                ->label('Generate GST Invoice')
                ->icon('heroicon-m-document-plus')
                ->color('warning')
                ->visible(fn (Order $record): bool => ! $record->invoices()->exists())
                ->action(function (Order $record): void {
                    $invoices = app(InvoiceService::class)->generateForOrder($record, sendEmail: true);
                    $numbers = $invoices->pluck('invoice_number')->implode(', ');
                    Notification::make()
                        ->title('GST Tax Invoice Generated')
                        ->body("Issued {$numbers} for Order #{$record->order_number}.")
                        ->success()
                        ->send();
                    $this->redirect(OrderResource::getUrl('view', ['record' => $record]));
                }),
            Action::make('printInvoice')
                ->label('Print GST Invoice')
                ->icon('heroicon-m-printer')
                ->color('success')
                ->visible(fn (Order $record): bool => $record->invoices()->exists())
                ->url(fn (Order $record): string => route('billing.invoices.print', $record->invoices()->firstOrFail()), shouldOpenInNewTab: true),
            Action::make('downloadInvoicePdf')
                ->label('Download PDF')
                ->icon('heroicon-m-arrow-down-tray')
                ->color('gray')
                ->visible(fn (Order $record): bool => $record->invoices()->exists())
                ->url(fn (Order $record): string => route('billing.invoices.pdf', $record->invoices()->firstOrFail()), shouldOpenInNewTab: true),
            Action::make('shipViaShiprocket')
                ->label(fn (Order $record): string => $record->shipments()->exists() ? 'Create Another Shipment' : 'Ship via Shiprocket')
                ->icon('heroicon-m-truck')
                ->color('info')
                ->modalHeading(fn (Order $record): string => "Dispatch Order #{$record->order_number} via Shiprocket")
                ->form([
                    TextInput::make('pickup_location')
                        ->label('Shiprocket Pickup Location')
                        ->default(fn (): string => (string) (app(ShiprocketService::class)->getConfig()['pickup_location'] ?? 'Primary'))
                        ->required(),
                    TextInput::make('weight_kg')
                        ->label('Package Weight (kg)')
                        ->numeric()
                        ->step('0.05')
                        ->default(fn (): float => (float) (app(ShiprocketService::class)->getConfig()['default_weight_kg'] ?? 0.5))
                        ->required(),
                    Toggle::make('auto_assign_awb')
                        ->label('Auto-Assign Courier AWB Immediately')
                        ->default(true),
                ])
                ->action(function (Order $record, array $data): void {
                    try {
                        $shipment = app(ShiprocketService::class)->createOrderShipment($record, $data);
                        Notification::make()
                            ->title("Dispatched via Shiprocket ({$shipment->shipment_number})")
                            ->body($shipment->awb_code ? "AWB {$shipment->awb_code} ({$shipment->courier_name}) assigned." : "Shiprocket Shipment #{$shipment->shiprocket_shipment_id} created. Assign AWB in Deliveries.")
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
            Action::make('updateStatus')
                ->label('Update Status')
                ->icon('heroicon-m-arrow-path')
                ->color('primary')
                ->modalHeading('Update Order Fulfillment Status')
                ->modalWidth('lg')
                ->form([
                    Select::make('status')
                        ->label('Fulfillment Status')
                        ->options([
                            OrderStatus::PENDING->value => 'Pending Payment',
                            OrderStatus::PROCESSING->value => 'In Blending & Packing (Processing)',
                            OrderStatus::SHIPPED->value => 'Dispatched (Shipped)',
                            OrderStatus::DELIVERED->value => 'Delivered to Customer',
                            OrderStatus::CANCELLED->value => 'Cancelled',
                        ])
                        ->default(fn (Order $record): string => $record->status->value)
                        ->required()
                        ->live(),
                    Textarea::make('cancellation_reason')
                        ->label('Reason for Cancellation')
                        ->placeholder('Specify customer request, botanical batch shortage, or address discrepancy...')
                        ->required(fn (Get $get): bool => $get('status') === OrderStatus::CANCELLED->value)
                        ->visible(fn (Get $get): bool => $get('status') === OrderStatus::CANCELLED->value)
                        ->columnSpanFull(),
                    Placeholder::make('cancellation_warning')
                        ->hiddenLabel()
                        ->content(new HtmlString('<div class="p-3 bg-red-50 text-red-800 dark:bg-red-950/60 dark:text-red-200 border border-red-300 dark:border-red-900 rounded-lg text-sm font-medium">⚠️ <strong>Critical Action:</strong> Selecting Cancelled will flag this order as terminated, stamp the cancellation date, and log an audit trail.</div>'))
                        ->visible(fn (Get $get): bool => $get('status') === OrderStatus::CANCELLED->value),
                ])
                ->action(function (Order $record, array $data): void {
                    $newStatus = OrderStatus::from($data['status']);
                    $record->status = $newStatus;

                    if ($newStatus === OrderStatus::CANCELLED) {
                        $record->cancelled_at = now();
                        if (! empty($data['cancellation_reason'])) {
                            $record->admin_notes = trim(($record->admin_notes ?? '') . "\n[Cancellation] " . $data['cancellation_reason']);
                        }
                    } elseif ($newStatus === OrderStatus::DELIVERED) {
                        $record->fulfilled_at = now();
                    }

                    $record->save();

                    Notification::make()
                        ->title('Order Status Updated')
                        ->body("Order #{$record->order_number} is now {$newStatus->label()}.")
                        ->success()
                        ->send();
                }),
        ];
    }
}

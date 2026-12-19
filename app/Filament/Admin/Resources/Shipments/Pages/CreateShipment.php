<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Shipments\Pages;

use App\Filament\Admin\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateShipment extends CreateRecord
{
    protected static string $resource = ShipmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        do {
            $num = 'SHP-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
        } while (Shipment::withoutGlobalScopes()->where('shipment_number', $num)->exists());

        $data['shipment_number'] = $num;
        $data['tracking_number'] = $data['awb_code'] ?? $num;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ShipmentResource::getUrl('view', ['record' => $this->record]);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\Sales\Pages;

use App\Enums\DistributorPaymentMode;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\DistributorInventory;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class CreateSale extends CreateRecord
{
    protected static string $resource = SaleResource::class;

    protected static ?string $title = 'Log New Sale';

    public function mount(): void
    {
        parent::mount();

        $preselectedVariantId = (int) request()->query('variant', 0);
        if ($preselectedVariantId > 0) {
            $inv = DistributorInventory::query()
                ->with('variant')
                ->where('product_variant_id', $preselectedVariantId)
                ->where('quantity_on_hand', '>', 0)
                ->first();

            if ($inv?->variant) {
                $this->form->fill([
                    'payment_mode' => DistributorPaymentMode::CASH->value,
                    'discount_amount' => 0,
                    'sold_at' => now(),
                    'items' => [
                        [
                            'product_variant_id' => $inv->product_variant_id,
                            'quantity' => 1,
                            'unit_price' => (float) $inv->variant->price,
                        ],
                    ],
                ]);
            }
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = Auth::user();
        $distributor = $actor->distributor;

        if (! $distributor) {
            Notification::make()
                ->title('Account Not Linked to a Distributor')
                ->danger()
                ->send();

            $this->halt();
        }

        try {
            return app(DistributorInventoryService::class)->recordSale(
                distributor: $distributor,
                actor: $actor,
                saleMeta: [
                    'sold_at' => $data['sold_at'] ?? now(),
                    'buyer_name' => $data['buyer_name'] ?? null,
                    'buyer_phone' => $data['buyer_phone'] ?? null,
                    'payment_mode' => $data['payment_mode'] ?? DistributorPaymentMode::CASH->value,
                    'payment_reference' => $data['payment_reference'] ?? null,
                    'discount_amount' => $data['discount_amount'] ?? 0,
                    'notes' => $data['notes'] ?? null,
                ],
                items: $data['items'] ?? [],
            );
        } catch (InvalidArgumentException $e) {
            Notification::make()
                ->title('Could Not Log Sale')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Sale Logged & Assigned Stock Updated';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}

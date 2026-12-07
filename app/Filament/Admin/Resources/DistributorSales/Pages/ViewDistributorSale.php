<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DistributorSales\Pages;

use App\Enums\DistributorSaleStatus;
use App\Filament\Admin\Resources\DistributorSales\DistributorSaleResource;
use App\Models\DistributorSale;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ViewDistributorSale extends ViewRecord
{
    protected static string $resource = DistributorSaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approveVoid')
                ->label('Approve Void & Restock')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (): bool => $this->record->status !== DistributorSaleStatus::VOIDED)
                ->form([
                    Textarea::make('reason')
                        ->label('Void Reason')
                        ->default(fn (): ?string => $this->record->void_reason)
                        ->required()
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var DistributorSale $sale */
                    $sale = $this->record;
                    /** @var User $admin */
                    $admin = Auth::user();

                    try {
                        app(DistributorInventoryService::class)->approveVoid($sale, $admin, (string) $data['reason']);
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Void Failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->refreshFormData(['status', 'void_reason', 'voided_at']);
                    Notification::make()->title('Sale Voided & Stock Restored')->success()->send();
                }),
            Action::make('rejectVoid')
                ->label('Reject Void Request')
                ->icon('heroicon-o-x-circle')
                ->color('gray')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record->status === DistributorSaleStatus::VOID_REQUESTED)
                ->action(function (): void {
                    /** @var DistributorSale $sale */
                    $sale = $this->record;
                    /** @var User $admin */
                    $admin = Auth::user();

                    app(DistributorInventoryService::class)->rejectVoid($sale, $admin);
                    $this->refreshFormData(['status', 'void_reason']);
                    Notification::make()->title('Void Request Rejected')->success()->send();
                }),
        ];
    }
}

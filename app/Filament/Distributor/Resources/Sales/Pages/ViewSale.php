<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\Sales\Pages;

use App\Enums\DistributorSaleStatus;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\DistributorSale;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ViewSale extends ViewRecord
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logAnother')
                ->label('Log Another Sale')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->url(fn (): string => SaleResource::getUrl('create')),
            Action::make('requestVoid')
                ->label('Request Void')
                ->icon('heroicon-o-flag')
                ->color('warning')
                ->visible(fn (): bool => $this->record->status === DistributorSaleStatus::COMPLETED)
                ->form([
                    Textarea::make('reason')
                        ->label('Reason for Void Request')
                        ->required()
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var DistributorSale $sale */
                    $sale = $this->record;
                    /** @var User $actor */
                    $actor = Auth::user();
                    try {
                        app(DistributorInventoryService::class)->requestVoid($sale, $actor, (string) $data['reason']);
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Request Failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->refreshFormData(['status', 'void_reason']);
                    Notification::make()->title('Void Request Submitted to Admin')->warning()->send();
                }),
        ];
    }
}

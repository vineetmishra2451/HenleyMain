<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ProductUnits\Pages;

use App\Enums\ProductUnitStatus;
use App\Filament\Admin\Resources\ProductUnits\ProductUnitResource;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\ProductUnitService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class ViewProductUnit extends ViewRecord
{
    protected static string $resource = ProductUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printLabel')
                ->label('Print QR Sticker')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->url(fn (): string => route('admin.unit-labels.print', ['ids' => (string) $this->record->id]), shouldOpenInNewTab: true),

            Action::make('clearAlert')
                ->label('Mark Alert Reviewed')
                ->icon('heroicon-o-check-circle')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record->unlogged_sale_flagged_at !== null)
                ->action(function (): void {
                    $this->record->update(['unlogged_sale_flagged_at' => null]);
                    $this->refreshFormData(['unlogged_sale_flagged_at']);
                    Notification::make()->title('Unlogged Sale Alert Cleared')->success()->send();
                }),

            Action::make('recallPiece')
                ->label('Recall / Write-Off')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (): bool => $this->record->status === ProductUnitStatus::ASSIGNED && $this->record->distributor !== null)
                ->form([
                    Toggle::make('mark_damaged')
                        ->label('Write off as Damaged / Lost')
                        ->default(false)
                        ->live(),
                    Toggle::make('return_to_warehouse')
                        ->label('Return to Central Warehouse')
                        ->default(true)
                        ->visible(fn (callable $get): bool => ! (bool) $get('mark_damaged')),
                    Textarea::make('notes')
                        ->label('Reason')
                        ->required()
                        ->rows(2),
                ])
                ->action(function (array $data): void {
                    /** @var ProductUnit $unit */
                    $unit = $this->record;
                    /** @var User $admin */
                    $admin = Auth::user();
                    $markDamaged = (bool) ($data['mark_damaged'] ?? false);

                    try {
                        app(ProductUnitService::class)->recallUnits(
                            distributor: $unit->distributor,
                            unitIds: [$unit->id],
                            admin: $admin,
                            returnToWarehouse: ! $markDamaged && (bool) ($data['return_to_warehouse'] ?? true),
                            markDamaged: $markDamaged,
                            notes: (string) $data['notes'],
                        );
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->title('Recall Failed')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->refreshFormData(['status', 'distributor_id', 'assigned_at']);
                    Notification::make()->title($markDamaged ? 'Piece Written Off' : 'Piece Recalled to Warehouse')->success()->send();
                }),
        ];
    }
}

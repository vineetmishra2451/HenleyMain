<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\RelationManagers;

use App\Filament\Admin\Resources\Distributors\DistributorResource;
use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class AssignedInventoryRelationManager extends RelationManager
{
    protected static string $relationship = 'inventories';

    protected static ?string $title = 'Assigned Inventory';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['variant.product']))
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (DistributorInventory $record): string => ($record->variant?->option_label ?? 'Standard') . ' · SKU: ' . ($record->variant?->sku ?? '—')),
                TextColumn::make('variant.price')
                    ->label('MRP')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('quantity_assigned')
                    ->label('Total Assigned')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('quantity_sold')
                    ->label('Sold')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('quantity_returned')
                    ->label('Recalled')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('quantity_on_hand')
                    ->label('On Hand')
                    ->numeric()
                    ->badge()
                    ->color(fn (DistributorInventory $record): string => match (true) {
                        $record->quantity_on_hand <= 0 => 'danger',
                        $record->quantity_on_hand <= $record->low_stock_threshold => 'warning',
                        default => 'success',
                    })
                    ->alignEnd(),
                TextColumn::make('last_sold_at')
                    ->label('Last Sale')
                    ->since()
                    ->placeholder('No sales yet'),
            ])
            ->headerActions([
                DistributorResource::makeAssignStockAction(fn (): Distributor => $this->getOwnerRecord()),
            ])
            ->recordActions([
                Action::make('addMore')
                    ->label('Add Stock')
                    ->icon('heroicon-m-plus-circle')
                    ->color('success')
                    ->form([
                        TextInput::make('quantity')
                            ->label('Units to Add')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                        Toggle::make('deduct_from_warehouse')
                            ->label('Deduct from Central Warehouse')
                            ->default(true),
                        Textarea::make('notes')
                            ->label('Note')
                            ->rows(2),
                    ])
                    ->action(function (DistributorInventory $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();

                        try {
                            app(DistributorInventoryService::class)->assignStock(
                                distributor: $this->getOwnerRecord(),
                                variant: $record->variant,
                                quantity: (int) $data['quantity'],
                                actor: $actor,
                                notes: filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                                deductFromWarehouse: (bool) ($data['deduct_from_warehouse'] ?? true),
                            );
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Assignment Failed')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Stock Assigned')->success()->send();
                    }),
                Action::make('recall')
                    ->label('Recall / Write-Off')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->color('warning')
                    ->visible(fn (DistributorInventory $record): bool => $record->quantity_on_hand > 0)
                    ->form([
                        TextInput::make('quantity')
                            ->label('Units to Recall')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(fn (DistributorInventory $record): int => $record->quantity_on_hand)
                            ->required(),
                        Toggle::make('mark_damaged')
                            ->label('Write off as Damaged / Expired (do not return to warehouse)')
                            ->default(false)
                            ->live(),
                        Toggle::make('return_to_warehouse')
                            ->label('Return Stock to Central Warehouse')
                            ->default(true)
                            ->visible(fn (callable $get): bool => ! (bool) $get('mark_damaged')),
                        Textarea::make('notes')
                            ->label('Reason / Note')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (DistributorInventory $record, array $data): void {
                        /** @var User $actor */
                        $actor = Auth::user();
                        $markDamaged = (bool) ($data['mark_damaged'] ?? false);

                        try {
                            app(DistributorInventoryService::class)->recallStock(
                                distributor: $this->getOwnerRecord(),
                                variant: $record->variant,
                                quantity: (int) $data['quantity'],
                                actor: $actor,
                                notes: (string) $data['notes'],
                                returnToWarehouse: ! $markDamaged && (bool) ($data['return_to_warehouse'] ?? true),
                                markDamaged: $markDamaged,
                            );
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Recall Failed')->body($e->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title($markDamaged ? 'Damaged Stock Written Off' : 'Stock Recalled')->success()->send();
                    }),
            ]);
    }
}

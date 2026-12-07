<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Widgets;

use App\Enums\RestockRequestStatus;
use App\Models\DistributorInventory;
use App\Models\DistributorRestockRequest;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Auth;

class DistributorLowStockWidget extends BaseWidget
{
    protected static ?int $sort = 3;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                DistributorInventory::query()
                    ->with(['variant.product'])
                    ->whereColumn('quantity_on_hand', '<=', 'low_stock_threshold')
                    ->orderBy('quantity_on_hand', 'asc')
            )
            ->heading('Low & Depleted Assigned Stock')
            ->description('Request restock from Henley Admin for products running low.')
            ->emptyStateHeading('All Assigned SKUs Are Well Stocked')
            ->emptyStateDescription('No assigned products are below your alert threshold.')
            ->columns([
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->weight('bold')
                    ->description(fn (DistributorInventory $record): string => ($record->variant?->option_label ?? 'Standard') . ' · SKU: ' . ($record->variant?->sku ?? '—')),
                TextColumn::make('quantity_on_hand')
                    ->label('On Hand')
                    ->badge()
                    ->color(fn (int $state): string => $state <= 0 ? 'danger' : 'warning')
                    ->formatStateUsing(fn (int $state): string => $state <= 0 ? 'Out of Stock (0)' : "{$state} units"),
                TextColumn::make('low_stock_threshold')
                    ->label('Alert At')
                    ->formatStateUsing(fn (int $state): string => "{$state} units")
                    ->alignEnd(),
            ])
            ->recordActions([
                Action::make('requestRestock')
                    ->label('Request Restock')
                    ->icon('heroicon-m-inbox-arrow-down')
                    ->color('primary')
                    ->form([
                        TextInput::make('requested_quantity')
                            ->label('Quantity Needed')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(20)
                            ->required(),
                        Textarea::make('notes')
                            ->label('Notes for Admin (Optional)')
                            ->rows(2),
                    ])
                    ->action(function (DistributorInventory $record, array $data): void {
                        DistributorRestockRequest::create([
                            'distributor_id' => $record->distributor_id,
                            'product_variant_id' => $record->product_variant_id,
                            'requested_by_user_id' => Auth::id(),
                            'requested_quantity' => (int) $data['requested_quantity'],
                            'status' => RestockRequestStatus::PENDING,
                            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                        ]);

                        Notification::make()
                            ->title('Restock Request Submitted')
                            ->body('Henley Admin has been notified to review and assign additional stock.')
                            ->success()
                            ->send();
                    }),
            ])
            ->paginated(false);
    }
}

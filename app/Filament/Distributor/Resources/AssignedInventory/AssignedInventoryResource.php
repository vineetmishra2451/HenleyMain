<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Resources\AssignedInventory;

use App\Enums\RestockRequestStatus;
use App\Filament\Distributor\Resources\AssignedInventory\Pages\ListAssignedInventory;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\DistributorInventory;
use App\Models\DistributorRestockRequest;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Strictly READ-ONLY view of Admin-assigned inventory for Distributors, Stores, and Salespeople.
 */
class AssignedInventoryResource extends Resource
{
    protected static ?string $model = DistributorInventory::class;

    protected static ?string $navigationLabel = 'My Assigned Stock';

    protected static ?string $modelLabel = 'Assigned Stock';

    protected static ?string $pluralModelLabel = 'My Assigned Stock';

    protected static ?string $slug = 'assigned-stock';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['variant.product'])
                ->orderByDesc('quantity_on_hand')
            )
            ->description('Read-only inventory assigned by Henley Admin. Quantities cannot be edited directly — log a sale whenever you sell units.')
            ->emptyStateHeading('No Stock Assigned Yet')
            ->emptyStateDescription('Once Henley Admin assigns product stock to your account, it will appear here.')
            ->columns([
                TextColumn::make('variant.product.name')
                    ->label('Product')
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (DistributorInventory $record): string => ($record->variant?->option_label ?? 'Standard') . ' · SKU: ' . ($record->variant?->sku ?? '—')),
                TextColumn::make('variant.price')
                    ->label('Standard MRP')
                    ->money('INR')
                    ->alignEnd(),
                TextColumn::make('quantity_assigned')
                    ->label('Total Assigned')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('quantity_sold')
                    ->label('Total Sold')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('quantity_on_hand')
                    ->label('Remaining On Hand')
                    ->numeric()
                    ->sortable()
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
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('logSale')
                    ->label('Log Sale')
                    ->icon('heroicon-m-plus-circle')
                    ->color('primary')
                    ->visible(fn (DistributorInventory $record): bool => $record->quantity_on_hand > 0)
                    ->url(fn (DistributorInventory $record): string => SaleResource::getUrl('create', ['variant' => $record->product_variant_id])),
                Action::make('requestRestock')
                    ->label('Request Restock')
                    ->icon('heroicon-m-inbox-arrow-down')
                    ->color('gray')
                    ->form([
                        TextInput::make('requested_quantity')
                            ->label('Units Needed')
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
                            ->title('Restock Request Sent')
                            ->body('Henley Admin will review and assign additional stock.')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssignedInventory::route('/'),
        ];
    }
}

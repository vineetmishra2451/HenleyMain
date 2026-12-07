<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DistributorRestockRequests;

use App\Enums\RestockRequestStatus;
use App\Filament\Admin\Resources\DistributorRestockRequests\Pages\ListDistributorRestockRequests;
use App\Models\DistributorRestockRequest;
use App\Models\User;
use App\Services\DistributorInventoryService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use UnitEnum;

class DistributorRestockRequestResource extends Resource
{
    protected static ?string $model = DistributorRestockRequest::class;

    protected static string|UnitEnum|null $navigationGroup = 'Distribution';

    protected static ?string $navigationLabel = 'Restock Requests';

    protected static ?string $modelLabel = 'Restock Request';

    protected static ?string $pluralModelLabel = 'Restock Requests';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = DistributorRestockRequest::withoutGlobalScopes()
                ->where('status', RestockRequestStatus::PENDING)
                ->count();

            return $count > 0 ? (string) $count : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['distributor', 'variant.product', 'variant.inventory', 'requestedBy'])
                ->latest()
            )
            ->columns([
                TextColumn::make('created_at')
                    ->label('Requested')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('distributor.name')
                    ->label('Distributor / Store')
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (DistributorRestockRequest $record): string => $record->distributor?->code ?? ''),
                TextColumn::make('variant.product.name')
                    ->label('Product & Variant')
                    ->searchable()
                    ->description(fn (DistributorRestockRequest $record): string => ($record->variant?->option_label ?? 'Standard') . ' · Warehouse: ' . ($record->variant?->getAvailableStock() ?? 0)),
                TextColumn::make('requested_quantity')
                    ->label('Requested Qty')
                    ->numeric()
                    ->badge()
                    ->color('primary')
                    ->alignEnd(),
                TextColumn::make('notes')
                    ->label('Partner Note')
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (RestockRequestStatus $state): string => $state->label())
                    ->color(fn (RestockRequestStatus $state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(RestockRequestStatus::cases())->mapWithKeys(fn (RestockRequestStatus $s) => [$s->value => $s->label()]))
                    ->default(RestockRequestStatus::PENDING->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve & Assign')
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->visible(fn (DistributorRestockRequest $record): bool => $record->status === RestockRequestStatus::PENDING)
                    ->form([
                        TextInput::make('approved_quantity')
                            ->label('Quantity to Assign')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->default(fn (DistributorRestockRequest $record): int => $record->requested_quantity)
                            ->required(),
                        Toggle::make('deduct_from_warehouse')
                            ->label('Deduct from Central Warehouse')
                            ->default(true),
                        Textarea::make('admin_notes')
                            ->label('Dispatch Note (Optional)')
                            ->rows(2),
                    ])
                    ->action(function (DistributorRestockRequest $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        try {
                            app(DistributorInventoryService::class)->approveRestockRequest(
                                request: $record,
                                admin: $admin,
                                approvedQuantity: (int) $data['approved_quantity'],
                                deductFromWarehouse: (bool) ($data['deduct_from_warehouse'] ?? true),
                                adminNotes: filled($data['admin_notes'] ?? null) ? (string) $data['admin_notes'] : null,
                            );
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Approval Failed')->body($e->getMessage())->danger()->persistent()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Restock Approved & Inventory Assigned')
                            ->body("Assigned {$data['approved_quantity']} units to {$record->distributor->name}.")
                            ->success()
                            ->send();
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-m-x-mark')
                    ->color('danger')
                    ->visible(fn (DistributorRestockRequest $record): bool => $record->status === RestockRequestStatus::PENDING)
                    ->form([
                        Textarea::make('admin_notes')
                            ->label('Rejection Reason')
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (DistributorRestockRequest $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(DistributorInventoryService::class)->rejectRestockRequest($record, $admin, (string) $data['admin_notes']);
                        Notification::make()->title('Restock Request Rejected')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDistributorRestockRequests::route('/'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Distributors\RelationManagers;

use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Filament\Admin\Resources\DistributorSales\DistributorSaleResource;
use App\Models\DistributorSale;
use App\Models\User;
use App\Services\DistributorInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class SalesRelationManager extends RelationManager
{
    protected static string $relationship = 'sales';

    protected static ?string $title = 'Logged Sales';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('items')->latest('sold_at'))
            ->columns([
                TextColumn::make('sale_number')
                    ->label('Sale #')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('sold_at')
                    ->label('Date')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),
                TextColumn::make('buyer_name')
                    ->label('Customer')
                    ->placeholder('Walk-in Customer')
                    ->description(fn (DistributorSale $record): ?string => $record->buyer_phone),
                TextColumn::make('items_count')
                    ->label('Lines')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
                TextColumn::make('total_amount')
                    ->label('Total')
                    ->money('INR')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('payment_mode')
                    ->label('Payment')
                    ->badge()
                    ->formatStateUsing(fn (DistributorPaymentMode $state): string => $state->label())
                    ->color(fn (DistributorPaymentMode $state): string => $state->color()),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (DistributorSaleStatus $state): string => $state->label())
                    ->color(fn (DistributorSaleStatus $state): string => $state->color()),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Receipt')
                    ->icon('heroicon-m-eye')
                    ->url(fn (DistributorSale $record): string => DistributorSaleResource::getUrl('view', ['record' => $record])),
                Action::make('approveVoid')
                    ->label('Void & Restock')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (DistributorSale $record): bool => $record->status !== DistributorSaleStatus::VOIDED)
                    ->form([
                        Textarea::make('reason')
                            ->label('Void Reason')
                            ->default(fn (DistributorSale $record): ?string => $record->void_reason)
                            ->required()
                            ->rows(2),
                    ])
                    ->action(function (DistributorSale $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        try {
                            app(DistributorInventoryService::class)->approveVoid($record, $admin, (string) $data['reason']);
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title('Void Failed')->body($e->getMessage())->danger()->send();

                            return;
                        }
                        Notification::make()->title('Sale Voided & Stock Restored')->success()->send();
                    }),
            ]);
    }
}

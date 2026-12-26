<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardRedemptions;

use App\Enums\RewardAudience;
use App\Enums\RewardRedemptionStatus;
use App\Filament\Admin\Resources\RewardRedemptions\Pages\ListRewardRedemptions;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\RewardProgramService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class RewardRedemptionResource extends Resource
{
    protected static ?string $model = RewardRedemption::class;

    protected static string|UnitEnum|null $navigationGroup = 'Family Rewards';

    protected static ?string $navigationLabel = 'Gift Redemptions & Delivery';

    protected static ?string $modelLabel = 'Gift Redemption';

    protected static ?string $pluralModelLabel = 'Gift Redemptions & Delivery';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $recordTitleAttribute = 'redemption_number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $pending = RewardRedemption::where('status', RewardRedemptionStatus::PENDING->value)->count();

            return $pending > 0 ? (string) $pending : null;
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
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('redemption_number')
                    ->label('Redemption #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable()
                    ->description(fn (RewardRedemption $record): string => $record->created_at?->format('d M Y, h:i A') ?? ''),
                TextColumn::make('audience')
                    ->label('Program')
                    ->badge()
                    ->color(fn (RewardAudience $state): string => $state->color())
                    ->formatStateUsing(fn (RewardAudience $state): string => $state->label()),
                TextColumn::make('recipient_name')
                    ->label('Recipient & Contact')
                    ->searchable(['recipient_name', 'recipient_phone'])
                    ->description(fn (RewardRedemption $record): string => trim($record->recipient_phone . ' · ' . ($record->delivery_address['city'] ?? '') . ' ' . ($record->delivery_address['pincode'] ?? ''))),
                TextColumn::make('gift_title_snapshot')
                    ->label('Premium Gift')
                    ->searchable()
                    ->weight('semibold')
                    ->description(fn (RewardRedemption $record): string => number_format($record->points_spent) . ' pts · ₹' . number_format((float) $record->estimated_value_inr, 0)),
                TextColumn::make('status')
                    ->label('Delivery Status')
                    ->badge()
                    ->color(fn (RewardRedemptionStatus $state): string => $state->color())
                    ->formatStateUsing(fn (RewardRedemptionStatus $state): string => $state->label()),
                TextColumn::make('tracking_number')
                    ->label('Courier & Tracking')
                    ->placeholder('Not Dispatched')
                    ->description(fn (RewardRedemption $record): ?string => $record->courier_name),
            ])
            ->filters([
                SelectFilter::make('audience')
                    ->options([
                        RewardAudience::CUSTOMER->value => 'Retail Customer',
                        RewardAudience::DISTRIBUTOR->value => 'Distributor / Retailer',
                    ]),
                SelectFilter::make('status')
                    ->options(collect(RewardRedemptionStatus::cases())->mapWithKeys(fn (RewardRedemptionStatus $s): array => [$s->value => $s->label()])->all()),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-m-check-circle')
                    ->color('info')
                    ->visible(fn (RewardRedemption $record): bool => $record->status === RewardRedemptionStatus::PENDING)
                    ->action(function (RewardRedemption $record): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(RewardProgramService::class)->updateRedemptionStatus($record, RewardRedemptionStatus::APPROVED, $admin);
                        Notification::make()->title("Approved {$record->redemption_number}")->success()->send();
                    }),
                Action::make('dispatch')
                    ->label('Dispatch Gift')
                    ->icon('heroicon-m-truck')
                    ->color('primary')
                    ->visible(fn (RewardRedemption $record): bool => in_array($record->status, [RewardRedemptionStatus::PENDING, RewardRedemptionStatus::APPROVED], true))
                    ->modalHeading(fn (RewardRedemption $record): string => "Dispatch Gift — {$record->gift_title_snapshot}")
                    ->form([
                        TextInput::make('courier_name')->label('Courier / Delivery Partner')->placeholder('e.g. Shiprocket, BlueDart, Hand Delivery')->required(),
                        TextInput::make('tracking_number')->label('Tracking / AWB Number')->required(),
                        TextInput::make('tracking_url')->label('Tracking URL (Optional)')->url(),
                        Textarea::make('admin_notes')->label('Dispatch Notes')->rows(2),
                    ])
                    ->action(function (RewardRedemption $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(RewardProgramService::class)->updateRedemptionStatus($record, RewardRedemptionStatus::DISPATCHED, $admin, $data);
                        Notification::make()->title("Gift Dispatched ({$record->redemption_number})")->success()->send();
                    }),
                Action::make('deliver')
                    ->label('Mark Delivered')
                    ->icon('heroicon-m-check-badge')
                    ->color('success')
                    ->visible(fn (RewardRedemption $record): bool => $record->status === RewardRedemptionStatus::DISPATCHED)
                    ->requiresConfirmation()
                    ->action(function (RewardRedemption $record): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(RewardProgramService::class)->updateRedemptionStatus($record, RewardRedemptionStatus::DELIVERED, $admin);
                        Notification::make()->title("Gift Delivered ({$record->redemption_number})")->success()->send();
                    }),
                Action::make('reject')
                    ->label('Reject & Refund')
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->visible(fn (RewardRedemption $record): bool => in_array($record->status, [RewardRedemptionStatus::PENDING, RewardRedemptionStatus::APPROVED], true))
                    ->modalHeading('Reject Gift Redemption & Refund Points')
                    ->form([
                        Textarea::make('admin_notes')->label('Reason for Rejection')->required()->rows(2),
                    ])
                    ->action(function (RewardRedemption $record, array $data): void {
                        /** @var User $admin */
                        $admin = Auth::user();
                        app(RewardProgramService::class)->updateRedemptionStatus($record, RewardRedemptionStatus::REJECTED, $admin, $data);
                        Notification::make()
                            ->title("Rejected & Refunded {$record->points_spent} Points")
                            ->body("Points have been refunded back to the member's reward wallet.")
                            ->warning()
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRewardRedemptions::route('/'),
        ];
    }
}

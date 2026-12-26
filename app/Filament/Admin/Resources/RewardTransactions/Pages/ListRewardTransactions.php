<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardTransactions\Pages;

use App\Enums\RewardAudience;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\RewardTransactions\RewardTransactionResource;
use App\Models\Distributor;
use App\Models\User;
use App\Services\RewardProgramService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Auth;

class ListRewardTransactions extends ListRecords
{
    protected static string $resource = RewardTransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('adjustPoints')
                ->label('Manual Points Adjustment')
                ->icon('heroicon-m-plus-circle')
                ->color('primary')
                ->modalHeading('Credit / Debit Henley Family Reward Points')
                ->form([
                    Select::make('audience')
                        ->label('Program Tier')
                        ->options([
                            RewardAudience::CUSTOMER->value => 'Retail Customer',
                            RewardAudience::DISTRIBUTOR->value => 'Distributor / Direct Retailer',
                        ])
                        ->default(RewardAudience::DISTRIBUTOR->value)
                        ->live()
                        ->required(),
                    Select::make('user_id')
                        ->label('Customer Account')
                        ->options(fn (): array => User::where('role', UserRole::CUSTOMER->value)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->visible(fn (Get $get): bool => $get('audience') === RewardAudience::CUSTOMER->value)
                        ->required(fn (Get $get): bool => $get('audience') === RewardAudience::CUSTOMER->value),
                    Select::make('distributor_id')
                        ->label('Distributor / Store')
                        ->options(fn (): array => Distributor::orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->visible(fn (Get $get): bool => $get('audience') === RewardAudience::DISTRIBUTOR->value)
                        ->required(fn (Get $get): bool => $get('audience') === RewardAudience::DISTRIBUTOR->value),
                    Select::make('type')
                        ->label('Action')
                        ->options([
                            'credit' => 'Credit (+ Add Bonus Points)',
                            'debit' => 'Debit (- Deduct Points)',
                        ])
                        ->default('credit')
                        ->required(),
                    TextInput::make('points')
                        ->label('Points')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->required(),
                    TextInput::make('description')
                        ->label('Reason / Audit Note')
                        ->placeholder('e.g. Festival Target Bonus / Opening Balance Migration')
                        ->required()
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    /** @var User $admin */
                    $admin = Auth::user();
                    $audience = RewardAudience::from((string) $data['audience']);
                    $customer = ! empty($data['user_id']) ? User::find((int) $data['user_id']) : null;
                    $distributor = ! empty($data['distributor_id']) ? Distributor::find((int) $data['distributor_id']) : null;

                    $tx = app(RewardProgramService::class)->adjustPoints(
                        audience: $audience,
                        type: (string) $data['type'],
                        points: (int) $data['points'],
                        description: (string) $data['description'],
                        admin: $admin,
                        customer: $customer,
                        distributor: $distributor,
                    );

                    Notification::make()
                        ->title('Points Updated')
                        ->body('New balance: ' . number_format($tx->balance_after) . ' pts.')
                        ->success()
                        ->send();
                }),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Pages;

use App\Enums\RewardAudience;
use App\Enums\RewardSource;
use App\Models\Distributor;
use App\Models\RewardGift;
use App\Models\RewardPackRule;
use App\Models\RewardRedemption;
use App\Models\RewardTransaction;
use App\Models\User;
use App\Services\RewardProgramService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class Rewards extends Page
{
    protected static ?string $title = 'Henley Family Rewards';

    protected static ?string $navigationLabel = 'Family Rewards & Gifts';

    protected static ?int $navigationSort = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected string $view = 'filament.distributor.pages.rewards';

    public ?int $selectedGiftId = null;

    public function getDistributor(): ?Distributor
    {
        $user = Auth::user();
        if (! $user instanceof User || empty($user->distributor_id)) {
            return null;
        }

        return Distributor::find($user->distributor_id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $distributor = $this->getDistributor();
        $service = app(RewardProgramService::class);
        $balance = (int) ($distributor?->reward_points_balance ?? 0);

        $purchasePoints = 0;
        $salePoints = 0;
        $redemptions = collect();
        $transactions = collect();

        if ($distributor) {
            $purchasePoints = (int) RewardTransaction::where('audience', RewardAudience::DISTRIBUTOR->value)
                ->where('distributor_id', $distributor->id)
                ->where('source', RewardSource::DISTRIBUTOR_PURCHASE->value)
                ->sum('points');

            $salePoints = (int) RewardTransaction::where('audience', RewardAudience::DISTRIBUTOR->value)
                ->where('distributor_id', $distributor->id)
                ->where('source', RewardSource::DISTRIBUTOR_SALE->value)
                ->sum('points');

            $redemptions = RewardRedemption::with('gift')
                ->where('audience', RewardAudience::DISTRIBUTOR->value)
                ->where('distributor_id', $distributor->id)
                ->latest('id')
                ->limit(20)
                ->get();

            $transactions = RewardTransaction::where('audience', RewardAudience::DISTRIBUTOR->value)
                ->where('distributor_id', $distributor->id)
                ->latest('id')
                ->limit(25)
                ->get();
        }

        $packRules = RewardPackRule::where('is_active', true)->orderBy('weight_grams')->get();
        $gifts = RewardGift::where('audience', RewardAudience::DISTRIBUTOR->value)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('points_required')
            ->get();

        return [
            'distributor' => $distributor,
            'balance' => $balance,
            'rupeeValue' => $service->distributorPointsToInr($balance),
            'purchasePoints' => $purchasePoints,
            'salePoints' => $salePoints,
            'packRules' => $packRules,
            'gifts' => $gifts,
            'redemptions' => $redemptions,
            'transactions' => $transactions,
        ];
    }

    public function redeemGiftAction(): Action
    {
        return Action::make('redeemGift')
            ->label('Redeem Gift')
            ->modalHeading('Redeem Distributor Milestone Gift')
            ->modalDescription('Confirm delivery contact & shipping address for your Henley Family Reward gift.')
            ->form([
                Grid::make(2)
                    ->schema([
                        TextInput::make('recipient_name')
                            ->label('Recipient Full Name')
                            ->default(fn (): string => (string) ($this->getDistributor()?->contact_person ?: $this->getDistributor()?->name ?: Auth::user()?->name ?? ''))
                            ->required(),
                        TextInput::make('recipient_phone')
                            ->label('Mobile Phone')
                            ->tel()
                            ->default(fn (): string => (string) ($this->getDistributor()?->phone ?: Auth::user()?->phone ?? ''))
                            ->required(),
                    ]),
                TextInput::make('line_1')
                    ->label('Delivery Street Address / Shop Address')
                    ->default(fn (): string => (string) ($this->getDistributor()?->address['line_1'] ?? ''))
                    ->required(),
                Grid::make(3)
                    ->schema([
                        TextInput::make('city')
                            ->label('City')
                            ->default(fn (): string => (string) ($this->getDistributor()?->address['city'] ?? ''))
                            ->required(),
                        TextInput::make('state')
                            ->label('State')
                            ->default(fn (): string => (string) ($this->getDistributor()?->address['state'] ?? ''))
                            ->required(),
                        TextInput::make('pincode')
                            ->label('PIN Code')
                            ->maxLength(6)
                            ->default(fn (): string => (string) ($this->getDistributor()?->address['pincode'] ?? ''))
                            ->required(),
                    ]),
            ])
            ->action(function (array $arguments, array $data): void {
                $distributor = $this->getDistributor();
                /** @var User $actor */
                $actor = Auth::user();
                $giftId = (int) ($arguments['gift_id'] ?? 0);
                $gift = RewardGift::findOrFail($giftId);

                if (! $distributor) {
                    Notification::make()->title('Distributor Profile Missing')->danger()->send();

                    return;
                }

                try {
                    $redemption = app(RewardProgramService::class)->redeemGift(
                        audience: RewardAudience::DISTRIBUTOR,
                        gift: $gift,
                        delivery: $data,
                        distributor: $distributor,
                        actor: $actor,
                    );

                    Notification::make()
                        ->title("Gift Redeemed: {$gift->title}")
                        ->body("Reference #{$redemption->redemption_number} submitted for Admin approval & delivery.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Redemption Failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }
}

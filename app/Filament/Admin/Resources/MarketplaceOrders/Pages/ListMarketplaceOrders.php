<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\MarketplaceOrders\Pages;

use App\Enums\MarketplaceChannel;
use App\Filament\Admin\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Services\MarketplaceIntegrationService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListMarketplaceOrders extends ListRecords
{
    protected static string $resource = MarketplaceOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connectAmazon')
                ->label('Connect Amazon')
                ->icon('heroicon-m-link')
                ->color('warning')
                ->modalHeading('Connect Amazon India Seller Central (SP-API)')
                ->modalDescription('Enter your Amazon Selling Partner API (LWA) credentials to verify live connection and sync orders.')
                ->form([
                    TextInput::make('seller_id')->label('Amazon Seller / Merchant ID')->placeholder('e.g. A1BCDEF2345GHI')->required(),
                    TextInput::make('marketplace_id')->label('Marketplace ID')->default(MarketplaceIntegrationService::AMAZON_INDIA_MARKETPLACE_ID)->helperText('India default: A21TJRUUN4KGV')->required(),
                    TextInput::make('client_id')->label('LWA Client ID')->required(),
                    TextInput::make('client_secret')->label('LWA Client Secret')->password()->revealable()->required(),
                    TextInput::make('refresh_token')->label('LWA Refresh Token')->password()->revealable()->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        app(MarketplaceIntegrationService::class)->connectAmazon($data);
                        Notification::make()->title('Amazon India Connected')->body('LWA credentials verified and saved securely.')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Amazon Connection Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('connectFlipkart')
                ->label('Connect Flipkart')
                ->icon('heroicon-m-link')
                ->color('info')
                ->modalHeading('Connect Flipkart Seller Hub API')
                ->modalDescription('Enter your Flipkart Seller API App ID & Secret (OAuth) or direct Access Token.')
                ->form([
                    TextInput::make('seller_id')->label('Flipkart Seller ID')->required(),
                    Select::make('environment')->label('API Environment')->options(['production' => 'Production', 'sandbox' => 'Sandbox'])->default('production')->required(),
                    TextInput::make('app_id')->label('Flipkart App ID'),
                    TextInput::make('app_secret')->label('Flipkart App Secret')->password()->revealable(),
                    TextInput::make('access_token')->label('Direct Seller Access Token (Optional if App ID & Secret provided)')->password()->revealable(),
                ])
                ->action(function (array $data): void {
                    try {
                        app(MarketplaceIntegrationService::class)->connectFlipkart($data);
                        Notification::make()->title('Flipkart Seller Hub Connected')->body('Credentials verified and saved securely.')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Flipkart Connection Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('syncAmazon')
                ->label('Sync Amazon')
                ->icon('heroicon-m-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    try {
                        $res = app(MarketplaceIntegrationService::class)->syncChannel(MarketplaceChannel::AMAZON);
                        Notification::make()->title('Amazon Sync Complete')->body($res['message'])->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Amazon Sync Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('syncFlipkart')
                ->label('Sync Flipkart')
                ->icon('heroicon-m-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    try {
                        $res = app(MarketplaceIntegrationService::class)->syncChannel(MarketplaceChannel::FLIPKART);
                        Notification::make()->title('Flipkart Sync Complete')->body($res['message'])->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Flipkart Sync Failed')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}

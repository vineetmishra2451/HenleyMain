<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Enums\MarketplaceChannel;
use App\Enums\ShipmentStatus;
use App\Filament\Admin\Pages\ManageSettings;
use App\Filament\Admin\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Filament\Admin\Resources\Shipments\ShipmentResource;
use App\Models\Shipment;
use App\Services\MarketplaceIntegrationService;
use App\Services\ShiprocketService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

class DeliveryAndMarketplacesWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.admin.widgets.delivery-and-marketplaces';

    protected int | string | array $columnSpan = 'full';

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $shiprocket = app(ShiprocketService::class);
        $srConfig = $shiprocket->getConfig();

        $pendingCount = 0;
        $inTransitCount = 0;
        $ofdCount = 0;
        $deliveredCount = 0;

        try {
            $pendingCount = Shipment::withoutGlobalScopes()
                ->whereIn('status', [ShipmentStatus::PENDING->value, ShipmentStatus::LABEL_CREATED->value])
                ->count();
            $inTransitCount = Shipment::withoutGlobalScopes()
                ->whereIn('status', [ShipmentStatus::PICKED_UP->value, ShipmentStatus::IN_TRANSIT->value])
                ->count();
            $ofdCount = Shipment::withoutGlobalScopes()
                ->where('status', ShipmentStatus::OUT_FOR_DELIVERY->value)
                ->count();
            $deliveredCount = Shipment::withoutGlobalScopes()
                ->where('status', ShipmentStatus::DELIVERED->value)
                ->count();
        } catch (\Throwable) {
            // Safe fallback before migration
        }

        $amazon = null;
        $flipkart = null;
        try {
            $connections = app(MarketplaceIntegrationService::class)->ensureConnections();
            $amazon = $connections->get(MarketplaceChannel::AMAZON->value);
            $flipkart = $connections->get(MarketplaceChannel::FLIPKART->value);
        } catch (\Throwable) {
            // Safe fallback before migration
        }

        return [
            'shiprocketConfigured' => (bool) $srConfig['configured'],
            'shiprocketPickup' => (string) $srConfig['pickup_location'],
            'shiprocketStats' => [
                'pending' => $pendingCount,
                'in_transit' => $inTransitCount,
                'out_for_delivery' => $ofdCount,
                'delivered' => $deliveredCount,
            ],
            'deliveriesUrl' => ShipmentResource::getUrl('index'),
            'settingsUrl' => ManageSettings::getUrl(),
            'marketplaceOrdersUrl' => MarketplaceOrderResource::getUrl('index'),
            'amazon' => $amazon,
            'flipkart' => $flipkart,
        ];
    }

    public function connectAmazonAction(): Action
    {
        return Action::make('connectAmazon')
            ->label(fn (): string => app(MarketplaceIntegrationService::class)->getConnection(MarketplaceChannel::AMAZON)->isConnected() ? 'Configure' : 'Connect Amazon')
            ->size('xs')
            ->color('warning')
            ->icon('heroicon-m-link')
            ->modalHeading('Connect Amazon India Seller Central (SP-API)')
            ->modalDescription('Enter your Login with Amazon (LWA) SP-API credentials to verify connection and sync Amazon.in orders.')
            ->form([
                TextInput::make('seller_id')->label('Amazon Seller / Merchant ID')->placeholder('e.g. A1BCDEF2345GHI')->required(),
                TextInput::make('marketplace_id')->label('Marketplace ID')->default(MarketplaceIntegrationService::AMAZON_INDIA_MARKETPLACE_ID)->required(),
                TextInput::make('client_id')->label('LWA Client ID')->required(),
                TextInput::make('client_secret')->label('LWA Client Secret')->password()->revealable()->required(),
                TextInput::make('refresh_token')->label('LWA Refresh Token')->password()->revealable()->required(),
            ])
            ->action(function (array $data): void {
                try {
                    app(MarketplaceIntegrationService::class)->connectAmazon($data);
                    Notification::make()->title('Amazon India Connected')->body('Seller Central SP-API credentials verified and saved.')->success()->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Amazon Connection Failed')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public function syncAmazonAction(): Action
    {
        return Action::make('syncAmazon')
            ->label('Sync')
            ->size('xs')
            ->color('gray')
            ->icon('heroicon-m-arrow-path')
            ->action(function (): void {
                try {
                    $res = app(MarketplaceIntegrationService::class)->syncChannel(MarketplaceChannel::AMAZON);
                    Notification::make()->title('Amazon Synced')->body($res['message'])->success()->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Amazon Sync Failed')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public function disconnectAmazonAction(): Action
    {
        return Action::make('disconnectAmazon')
            ->label('Disconnect')
            ->size('xs')
            ->color('danger')
            ->requiresConfirmation()
            ->action(function (): void {
                app(MarketplaceIntegrationService::class)->disconnect(MarketplaceChannel::AMAZON);
                Notification::make()->title('Amazon Disconnected')->warning()->send();
            });
    }

    public function connectFlipkartAction(): Action
    {
        return Action::make('connectFlipkart')
            ->label(fn (): string => app(MarketplaceIntegrationService::class)->getConnection(MarketplaceChannel::FLIPKART)->isConnected() ? 'Configure' : 'Connect Flipkart')
            ->size('xs')
            ->color('info')
            ->icon('heroicon-m-link')
            ->modalHeading('Connect Flipkart Seller Hub API')
            ->modalDescription('Enter your Flipkart Seller App ID & Secret (OAuth) or direct Access Token.')
            ->form([
                TextInput::make('seller_id')->label('Flipkart Seller ID')->required(),
                Select::make('environment')->label('API Environment')->options(['production' => 'Production', 'sandbox' => 'Sandbox'])->default('production')->required(),
                TextInput::make('app_id')->label('Flipkart App ID'),
                TextInput::make('app_secret')->label('Flipkart App Secret')->password()->revealable(),
                TextInput::make('access_token')->label('Direct Seller Access Token (Optional)')->password()->revealable(),
            ])
            ->action(function (array $data): void {
                try {
                    app(MarketplaceIntegrationService::class)->connectFlipkart($data);
                    Notification::make()->title('Flipkart Connected')->body('Flipkart Seller Hub API credentials verified and saved.')->success()->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Flipkart Connection Failed')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public function syncFlipkartAction(): Action
    {
        return Action::make('syncFlipkart')
            ->label('Sync')
            ->size('xs')
            ->color('gray')
            ->icon('heroicon-m-arrow-path')
            ->action(function (): void {
                try {
                    $res = app(MarketplaceIntegrationService::class)->syncChannel(MarketplaceChannel::FLIPKART);
                    Notification::make()->title('Flipkart Synced')->body($res['message'])->success()->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Flipkart Sync Failed')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public function disconnectFlipkartAction(): Action
    {
        return Action::make('disconnectFlipkart')
            ->label('Disconnect')
            ->size('xs')
            ->color('danger')
            ->requiresConfirmation()
            ->action(function (): void {
                app(MarketplaceIntegrationService::class)->disconnect(MarketplaceChannel::FLIPKART);
                Notification::make()->title('Flipkart Disconnected')->warning()->send();
            });
    }
}

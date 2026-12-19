<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MarketplaceChannel;
use App\Enums\MarketplaceConnectionStatus;
use App\Models\MarketplaceConnection;
use App\Models\MarketplaceOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MarketplaceIntegrationService
{
    public const AMAZON_INDIA_MARKETPLACE_ID = 'A21TJRUUN4KGV';

    private const AMAZON_LWA_TOKEN_URL = 'https://api.amazon.com/auth/o2/token';

    private const AMAZON_SP_API_EU_BASE = 'https://sellingpartnerapi-eu.amazon.com';

    private const FLIPKART_OAUTH_URL = 'https://api.flipkart.net/oauth-service/oauth/token';

    private const FLIPKART_SELLER_BASE = 'https://api.flipkart.net/sellers/v3';

    /**
     * Ensure both Amazon and Flipkart connection rows exist (in clean disconnected state by default).
     *
     * @return Collection<string, MarketplaceConnection>
     */
    public function ensureConnections(): Collection
    {
        $amazon = MarketplaceConnection::firstOrCreate(
            ['channel' => MarketplaceChannel::AMAZON],
            [
                'display_name' => 'Amazon India Seller Central',
                'marketplace_id' => self::AMAZON_INDIA_MARKETPLACE_ID,
                'status' => MarketplaceConnectionStatus::DISCONNECTED,
                'is_enabled' => false,
            ]
        );

        $flipkart = MarketplaceConnection::firstOrCreate(
            ['channel' => MarketplaceChannel::FLIPKART],
            [
                'display_name' => 'Flipkart Seller Hub',
                'marketplace_id' => 'FLIPKART-IN',
                'status' => MarketplaceConnectionStatus::DISCONNECTED,
                'is_enabled' => false,
            ]
        );

        return collect([
            MarketplaceChannel::AMAZON->value => $amazon,
            MarketplaceChannel::FLIPKART->value => $flipkart,
        ]);
    }

    public function getConnection(MarketplaceChannel $channel): MarketplaceConnection
    {
        return $this->ensureConnections()->get($channel->value);
    }

    /**
     * Verify Amazon SP-API LWA credentials live and persist encrypted connection.
     *
     * @param  array{seller_id: string, marketplace_id?: string, client_id: string, client_secret: string, refresh_token: string, region_endpoint?: string}  $input
     */
    public function connectAmazon(array $input): MarketplaceConnection
    {
        $conn = $this->getConnection(MarketplaceChannel::AMAZON);

        $clientId = trim((string) ($input['client_id'] ?? ''));
        $clientSecret = trim((string) ($input['client_secret'] ?? ''));
        $refreshToken = trim((string) ($input['refresh_token'] ?? ''));
        $sellerId = trim((string) ($input['seller_id'] ?? ''));
        $marketplaceId = trim((string) ($input['marketplace_id'] ?? self::AMAZON_INDIA_MARKETPLACE_ID)) ?: self::AMAZON_INDIA_MARKETPLACE_ID;
        $regionEndpoint = rtrim(trim((string) ($input['region_endpoint'] ?? self::AMAZON_SP_API_EU_BASE)), '/') ?: self::AMAZON_SP_API_EU_BASE;

        if ($clientId === '' || $clientSecret === '' || $refreshToken === '' || $sellerId === '') {
            throw new RuntimeException('Seller ID, LWA Client ID, Client Secret, and Refresh Token are required to connect Amazon SP-API.');
        }

        // Verify credentials live against Login with Amazon (LWA)
        $token = $this->exchangeAmazonLwaToken($clientId, $clientSecret, $refreshToken);

        $conn->update([
            'seller_id' => $sellerId,
            'marketplace_id' => $marketplaceId,
            'status' => MarketplaceConnectionStatus::CONNECTED,
            'is_enabled' => true,
            'credentials' => [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
                'region_endpoint' => $regionEndpoint,
                'access_token_preview' => substr($token, 0, 12) . '…',
            ],
            'last_error' => null,
            'last_synced_at' => now(),
        ]);

        return $conn->fresh();
    }

    /**
     * Verify Flipkart Seller API credentials live and persist encrypted connection.
     *
     * @param  array{seller_id: string, app_id?: string, app_secret?: string, access_token?: string, environment?: string}  $input
     */
    public function connectFlipkart(array $input): MarketplaceConnection
    {
        $conn = $this->getConnection(MarketplaceChannel::FLIPKART);

        $sellerId = trim((string) ($input['seller_id'] ?? ''));
        $appId = trim((string) ($input['app_id'] ?? ''));
        $appSecret = trim((string) ($input['app_secret'] ?? ''));
        $manualToken = trim((string) ($input['access_token'] ?? ''));
        $environment = ($input['environment'] ?? 'production') === 'sandbox' ? 'sandbox' : 'production';

        if ($sellerId === '') {
            throw new RuntimeException('Flipkart Seller ID is required.');
        }
        if ($manualToken === '' && ($appId === '' || $appSecret === '')) {
            throw new RuntimeException('Provide either Flipkart App ID & App Secret (OAuth) or a valid Flipkart Seller Access Token.');
        }

        $token = $manualToken !== ''
            ? $manualToken
            : $this->exchangeFlipkartOAuthToken($appId, $appSecret, $environment);

        $conn->update([
            'seller_id' => $sellerId,
            'marketplace_id' => $environment === 'sandbox' ? 'FLIPKART-SANDBOX' : 'FLIPKART-IN',
            'status' => MarketplaceConnectionStatus::CONNECTED,
            'is_enabled' => true,
            'credentials' => [
                'app_id' => $appId,
                'app_secret' => $appSecret,
                'access_token' => $manualToken !== '' ? $manualToken : null,
                'environment' => $environment,
                'access_token_preview' => substr($token, 0, 12) . '…',
            ],
            'last_error' => null,
            'last_synced_at' => now(),
        ]);

        return $conn->fresh();
    }

    /**
     * Sync orders from Amazon SP-API or Flipkart Seller API into marketplace_orders.
     *
     * @return array{synced: int, pending: int, revenue: float, message: string}
     */
    public function syncChannel(MarketplaceChannel $channel, int $daysBack = 30): array
    {
        $conn = $this->getConnection($channel);

        if (! $conn->isConnected() || empty($conn->credentials)) {
            throw new RuntimeException("{$channel->label()} is not connected. Connect your seller credentials first.");
        }

        $conn->update(['status' => MarketplaceConnectionStatus::SYNCING, 'last_error' => null]);

        try {
            $count = match ($channel) {
                MarketplaceChannel::AMAZON => $this->syncAmazonOrders($conn, $daysBack),
                MarketplaceChannel::FLIPKART => $this->syncFlipkartOrders($conn, $daysBack),
            };

            $this->recalculateConnectionMetrics($conn);
            $conn->refresh();

            $conn->update([
                'status' => MarketplaceConnectionStatus::CONNECTED,
                'last_synced_at' => now(),
                'last_error' => null,
            ]);

            return [
                'synced' => $count,
                'pending' => $conn->pending_dispatch_count,
                'revenue' => (float) $conn->revenue_synced,
                'message' => "{$channel->label()} synced {$count} order(s) successfully.",
            ];
        } catch (\Throwable $e) {
            $conn->update([
                'status' => MarketplaceConnectionStatus::ERROR,
                'last_error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function disconnect(MarketplaceChannel $channel): MarketplaceConnection
    {
        $conn = $this->getConnection($channel);
        $conn->update([
            'status' => MarketplaceConnectionStatus::DISCONNECTED,
            'is_enabled' => false,
            'credentials' => null,
            'last_error' => null,
        ]);

        return $conn->fresh();
    }

    public function recalculateConnectionMetrics(MarketplaceConnection $conn): void
    {
        $totalOrders = MarketplaceOrder::where('marketplace_connection_id', $conn->id)->count();
        $pendingCount = MarketplaceOrder::where('marketplace_connection_id', $conn->id)
            ->whereIn('status', ['Pending', 'Unshipped', 'PartiallyShipped', 'APPROVED', 'PACKING_IN_PROGRESS', 'READY_TO_DISPATCH'])
            ->count();
        $revenue = (float) MarketplaceOrder::where('marketplace_connection_id', $conn->id)
            ->whereNotIn('status', ['Canceled', 'Cancelled', 'CANCELLED'])
            ->sum('order_total');

        $conn->update([
            'orders_synced_count' => $totalOrders,
            'pending_dispatch_count' => $pendingCount,
            'revenue_synced' => round($revenue, 2),
        ]);
    }

    private function syncAmazonOrders(MarketplaceConnection $conn, int $daysBack): int
    {
        $creds = $conn->credentials ?? [];
        $accessToken = $this->exchangeAmazonLwaToken(
            (string) ($creds['client_id'] ?? ''),
            (string) ($creds['client_secret'] ?? ''),
            (string) ($creds['refresh_token'] ?? ''),
        );

        $endpoint = rtrim((string) ($creds['region_endpoint'] ?? self::AMAZON_SP_API_EU_BASE), '/');
        $marketplaceId = $conn->marketplace_id ?: self::AMAZON_INDIA_MARKETPLACE_ID;

        $response = Http::timeout(25)
            ->acceptJson()
            ->withHeaders(['x-amz-access-token' => $accessToken])
            ->get("{$endpoint}/orders/v0/orders", [
                'MarketplaceIds' => $marketplaceId,
                'CreatedAfter' => now()->subDays(max(1, $daysBack))->toIso8601String(),
            ]);

        if (! $response->successful()) {
            $err = (string) ($response->json('errors.0.message') ?? $response->body());
            throw new RuntimeException("Amazon SP-API orders fetch failed ({$response->status()}): {$err}");
        }

        $orders = $response->json('payload.Orders', []);
        if (! is_array($orders)) {
            return 0;
        }

        $count = 0;
        foreach ($orders as $row) {
            $extId = (string) ($row['AmazonOrderId'] ?? '');
            if ($extId === '') {
                continue;
            }

            $addr = is_array($row['ShippingAddress'] ?? null) ? $row['ShippingAddress'] : [];
            $amount = (float) ($row['OrderTotal']['Amount'] ?? 0);
            $currency = (string) ($row['OrderTotal']['CurrencyCode'] ?? 'INR');

            MarketplaceOrder::updateOrCreate(
                [
                    'channel' => MarketplaceChannel::AMAZON,
                    'external_order_id' => $extId,
                ],
                [
                    'marketplace_connection_id' => $conn->id,
                    'status' => (string) ($row['OrderStatus'] ?? 'Pending'),
                    'fulfillment_channel' => (string) ($row['FulfillmentChannel'] ?? 'MFN'),
                    'buyer_name' => (string) ($row['BuyerInfo']['BuyerName'] ?? $addr['Name'] ?? 'Amazon Buyer'),
                    'buyer_city' => (string) ($addr['City'] ?? '') ?: null,
                    'buyer_state' => (string) ($addr['StateOrRegion'] ?? '') ?: null,
                    'buyer_pincode' => (string) ($addr['PostalCode'] ?? '') ?: null,
                    'items_count' => max(1, (int) (($row['NumberOfItemsShipped'] ?? 0) + ($row['NumberOfItemsUnshipped'] ?? 0))),
                    'order_total' => $amount,
                    'currency' => $currency,
                    'ordered_at' => ! empty($row['PurchaseDate']) ? Carbon::parse($row['PurchaseDate']) : now(),
                    'ship_by_date' => ! empty($row['LatestShipDate']) ? Carbon::parse($row['LatestShipDate']) : null,
                    'raw_payload' => $row,
                ]
            );
            $count++;
        }

        return $count;
    }

    private function syncFlipkartOrders(MarketplaceConnection $conn, int $daysBack): int
    {
        $creds = $conn->credentials ?? [];
        $env = (string) ($creds['environment'] ?? 'production');
        $token = ! empty($creds['access_token'])
            ? (string) $creds['access_token']
            : $this->exchangeFlipkartOAuthToken((string) ($creds['app_id'] ?? ''), (string) ($creds['app_secret'] ?? ''), $env);

        $baseUrl = $env === 'sandbox'
            ? 'https://sandbox-api.flipkart.net/sellers/v3'
            : self::FLIPKART_SELLER_BASE;

        $response = Http::timeout(25)
            ->acceptJson()
            ->withToken($token)
            ->post("{$baseUrl}/orders/search", [
                'filter' => [
                    'orderDate' => [
                        'fromDate' => now()->subDays(max(1, $daysBack))->toIso8601String(),
                        'toDate' => now()->toIso8601String(),
                    ],
                ],
            ]);

        if (! $response->successful()) {
            $err = (string) ($response->json('errors.0.message') ?? $response->json('message') ?? $response->body());
            throw new RuntimeException("Flipkart Seller API orders fetch failed ({$response->status()}): {$err}");
        }

        $items = $response->json('orderItems', []);
        if (! is_array($items)) {
            return 0;
        }

        $count = 0;
        foreach ($items as $row) {
            $extId = (string) ($row['orderId'] ?? $row['orderItemId'] ?? '');
            if ($extId === '') {
                continue;
            }

            $priceComponents = is_array($row['priceComponents'] ?? null) ? $row['priceComponents'] : [];
            $total = (float) ($priceComponents['totalPrice'] ?? $priceComponents['customerPrice'] ?? 0);

            MarketplaceOrder::updateOrCreate(
                [
                    'channel' => MarketplaceChannel::FLIPKART,
                    'external_order_id' => $extId,
                ],
                [
                    'marketplace_connection_id' => $conn->id,
                    'status' => (string) ($row['status'] ?? 'APPROVED'),
                    'fulfillment_channel' => (string) ($row['dispatchServiceTier'] ?? 'Seller'),
                    'buyer_name' => (string) ($row['buyerName'] ?? 'Flipkart Buyer'),
                    'buyer_city' => (string) ($row['deliveryAddress']['city'] ?? '') ?: null,
                    'buyer_state' => (string) ($row['deliveryAddress']['state'] ?? '') ?: null,
                    'buyer_pincode' => (string) ($row['deliveryAddress']['pincode'] ?? '') ?: null,
                    'items_count' => max(1, (int) ($row['quantity'] ?? 1)),
                    'order_total' => $total,
                    'currency' => 'INR',
                    'ordered_at' => ! empty($row['orderDate']) ? Carbon::parse($row['orderDate']) : now(),
                    'ship_by_date' => ! empty($row['dispatchByDate']) ? Carbon::parse($row['dispatchByDate']) : null,
                    'awb_code' => filled($row['trackingId'] ?? null) ? (string) $row['trackingId'] : null,
                    'raw_payload' => $row,
                ]
            );
            $count++;
        }

        return $count;
    }

    private function exchangeAmazonLwaToken(string $clientId, string $clientSecret, string $refreshToken): string
    {
        $response = Http::timeout(20)
            ->asForm()
            ->post(self::AMAZON_LWA_TOKEN_URL, [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]);

        if (! $response->successful()) {
            $err = (string) ($response->json('error_description') ?? $response->json('error') ?? 'Invalid LWA credentials');
            throw new RuntimeException("Amazon LWA authentication failed: {$err}");
        }

        $token = (string) $response->json('access_token', '');
        if ($token === '') {
            throw new RuntimeException('Amazon LWA returned an empty access token.');
        }

        return $token;
    }

    private function exchangeFlipkartOAuthToken(string $appId, string $appSecret, string $environment): string
    {
        $url = $environment === 'sandbox'
            ? 'https://sandbox-api.flipkart.net/oauth-service/oauth/token'
            : self::FLIPKART_OAUTH_URL;

        $response = Http::timeout(20)
            ->withBasicAuth($appId, $appSecret)
            ->get($url, [
                'grant_type' => 'client_credentials',
                'scope' => 'Seller_Api',
            ]);

        if (! $response->successful()) {
            $err = (string) ($response->json('error_description') ?? $response->json('error') ?? 'Invalid Flipkart App ID or Secret');
            throw new RuntimeException("Flipkart OAuth authentication failed: {$err}");
        }

        $token = (string) $response->json('access_token', '');
        if ($token === '') {
            throw new RuntimeException('Flipkart OAuth returned an empty access token.');
        }

        return $token;
    }
}

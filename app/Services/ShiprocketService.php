<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class ShiprocketService
{
    private const BASE_URL = 'https://apiv2.shiprocket.in/v1/external';

    private const TOKEN_CACHE_KEY = 'henley.shiprocket.auth_token';

    /**
     * Load Shiprocket credentials and default parcel configuration from Admin Settings / env.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        $get = static function (string $key, mixed $default): mixed {
            try {
                $val = Setting::where('key', $key)->value('value');

                return $val !== null && $val !== '' ? $val : $default;
            } catch (\Throwable) {
                return $default;
            }
        };

        $email = trim((string) $get('shiprocket_email', (string) env('SHIPROCKET_EMAIL', '')));
        $password = trim((string) $get('shiprocket_password', (string) env('SHIPROCKET_PASSWORD', '')));

        return [
            'email' => $email,
            'password' => $password,
            'configured' => $email !== '' && $password !== '',
            'pickup_location' => trim((string) $get('shiprocket_pickup_location', 'Primary')) ?: 'Primary',
            'pickup_pincode' => trim((string) $get('shiprocket_pickup_pincode', '734001')) ?: '734001',
            'channel_id' => trim((string) $get('shiprocket_channel_id', '')),
            'webhook_token' => trim((string) $get('shiprocket_webhook_token', '')),
            'default_weight_kg' => max(0.05, (float) $get('shiprocket_default_weight_kg', 0.5)),
            'default_length_cm' => max(1.0, (float) $get('shiprocket_default_length_cm', 15)),
            'default_breadth_cm' => max(1.0, (float) $get('shiprocket_default_breadth_cm', 15)),
            'default_height_cm' => max(1.0, (float) $get('shiprocket_default_height_cm', 10)),
            'auto_assign_awb' => filter_var($get('shiprocket_auto_assign_awb', true), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function isConfigured(): bool
    {
        return (bool) $this->getConfig()['configured'];
    }

    /**
     * Authenticate against Shiprocket External API and cache bearer token for 8 days.
     */
    public function authenticate(bool $forceRefresh = false): string
    {
        $cfg = $this->getConfig();
        if (! $cfg['configured']) {
            throw new RuntimeException(
                'Shiprocket API credentials are not configured. Add your Shiprocket API Email & Password in Admin Panel → Platform Settings → Shipping & Shiprocket.'
            );
        }

        if (! $forceRefresh) {
            try {
                $cached = Cache::get(self::TOKEN_CACHE_KEY);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            } catch (\Throwable) {
                // Continue without cache
            }
        }

        $response = Http::timeout(20)
            ->acceptJson()
            ->post(self::BASE_URL . '/auth/login', [
                'email' => $cfg['email'],
                'password' => $cfg['password'],
            ]);

        if (! $response->successful()) {
            $msg = (string) ($response->json('message') ?? 'Invalid Shiprocket API email or password.');
            throw new RuntimeException("Shiprocket authentication failed: {$msg}");
        }

        $token = (string) $response->json('token', '');
        if ($token === '') {
            throw new RuntimeException('Shiprocket authentication succeeded but returned an empty token.');
        }

        try {
            Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addDays(8));
        } catch (\Throwable) {
            // Non-fatal
        }

        return $token;
    }

    /**
     * Test Shiprocket credentials and return configured pickup warehouses.
     *
     * @return array{connected: bool, message: string, pickup_locations: array<int, array<string, mixed>>}
     */
    public function testConnection(): array
    {
        $token = $this->authenticate(forceRefresh: true);
        $response = $this->client($token)->get(self::BASE_URL . '/settings/company/pickup');

        if (! $response->successful()) {
            throw new RuntimeException(
                'Connected to Shiprocket auth, but failed to fetch pickup addresses: ' . ($response->json('message') ?? $response->status())
            );
        }

        $addresses = $response->json('data.shipping_address', []);
        $pickupList = is_array($addresses) ? array_values(array_map(static fn (array $row): array => [
            'pickup_location' => $row['pickup_location'] ?? 'Primary',
            'city' => $row['city'] ?? '',
            'state' => $row['state'] ?? '',
            'pin_code' => $row['pin_code'] ?? '',
        ], $addresses)) : [];

        return [
            'connected' => true,
            'message' => 'Shiprocket API connected successfully (' . count($pickupList) . ' pickup location(s) found).',
            'pickup_locations' => $pickupList,
        ];
    }

    /**
     * Check live courier serviceability, estimated delivery days, and shipping rates via Shiprocket.
     *
     * @return array<int, array<string, mixed>>
     */
    public function checkServiceability(
        string $deliveryPincode,
        ?float $weightKg = null,
        bool $isCod = false,
        ?string $pickupPincode = null,
    ): array {
        $cfg = $this->getConfig();
        $response = $this->requestWithRetry('get', '/courier/serviceability/', [
            'pickup_postcode' => $pickupPincode ?: $cfg['pickup_pincode'],
            'delivery_postcode' => trim($deliveryPincode),
            'weight' => $weightKg ?? $cfg['default_weight_kg'],
            'cod' => $isCod ? 1 : 0,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket serviceability error: ' . ($response->json('message') ?? $response->status()));
        }

        $couriers = $response->json('data.available_courier_companies', []);
        if (! is_array($couriers)) {
            return [];
        }

        return array_values(array_map(static fn (array $c): array => [
            'courier_company_id' => (int) ($c['courier_company_id'] ?? 0),
            'courier_name' => (string) ($c['courier_name'] ?? 'Courier'),
            'rate' => (float) ($c['rate'] ?? 0),
            'etd' => (string) ($c['etd'] ?? ''),
            'estimated_delivery_days' => (string) ($c['estimated_delivery_days'] ?? ''),
            'rating' => (float) ($c['rating'] ?? 0),
            'is_surface' => (bool) ($c['is_surface'] ?? false),
        ], $couriers));
    }

    /**
     * Create an order & shipment in Shiprocket from a local Henley Order (and optionally auto-assign AWB).
     *
     * @param  array<string, mixed>  $options
     */
    public function createOrderShipment(Order $order, array $options = []): Shipment
    {
        $order->loadMissing(['items', 'payments']);
        $cfg = $this->getConfig();

        $shipping = is_array($order->shipping_address) ? $order->shipping_address : [];
        $customer = is_array($order->customer_snapshot) ? $order->customer_snapshot : [];

        $fullName = trim((string) ($shipping['recipient_name'] ?? $customer['name'] ?? 'Henley Customer'));
        $parts = preg_split('/\s+/', $fullName, 2) ?: [$fullName];
        $firstName = $parts[0] ?: 'Customer';
        $lastName = $parts[1] ?? '.';

        $phoneDigits = preg_replace('/\D/', '', (string) ($shipping['phone'] ?? $customer['phone'] ?? '')) ?: '9999999999';
        if (strlen($phoneDigits) > 10) {
            $phoneDigits = substr($phoneDigits, -10);
        }

        $isCod = $order->payment_status !== PaymentStatus::CAPTURED;
        $weight = (float) ($options['weight_kg'] ?? $cfg['default_weight_kg']);
        $length = (float) ($options['length_cm'] ?? $cfg['default_length_cm']);
        $breadth = (float) ($options['breadth_cm'] ?? $cfg['default_breadth_cm']);
        $height = (float) ($options['height_cm'] ?? $cfg['default_height_cm']);
        $pickupLocation = trim((string) ($options['pickup_location'] ?? $cfg['pickup_location'])) ?: 'Primary';

        $orderItems = $order->items->map(static fn ($item): array => [
            'name' => Str::limit($item->product_name . ($item->variant_label ? " ({$item->variant_label})" : ''), 120, ''),
            'sku' => $item->sku ?: ('HNL-' . $item->id),
            'units' => max(1, (int) $item->quantity),
            'selling_price' => (float) $item->unit_price,
            'discount' => (float) ($item->line_discount ?? 0),
            'tax' => (float) ($item->line_tax ?? 0),
            'hsn' => (string) ($item->product?->hsn_code ?: '0902'),
        ])->values()->all();

        if ($orderItems === []) {
            $orderItems = [[
                'name' => "Henley Order {$order->order_number}",
                'sku' => $order->order_number,
                'units' => 1,
                'selling_price' => (float) $order->grand_total,
                'discount' => 0,
                'tax' => (float) $order->tax_amount,
                'hsn' => '0902',
            ]];
        }

        $payload = [
            'order_id' => $order->order_number,
            'order_date' => ($order->placed_at ?? now())->format('Y-m-d H:i'),
            'pickup_location' => $pickupLocation,
            'billing_customer_name' => $firstName,
            'billing_last_name' => $lastName,
            'billing_address' => trim((string) ($shipping['line_1'] ?? 'India')) ?: 'India',
            'billing_address_2' => trim((string) ($shipping['line_2'] ?? '')),
            'billing_city' => trim((string) ($shipping['city'] ?? 'Kolkata')) ?: 'Kolkata',
            'billing_pincode' => trim((string) ($shipping['pincode'] ?? '700001')) ?: '700001',
            'billing_state' => trim((string) ($shipping['state'] ?? 'West Bengal')) ?: 'West Bengal',
            'billing_country' => 'India',
            'billing_email' => (string) ($customer['email'] ?? 'orders@henleytea.com'),
            'billing_phone' => $phoneDigits,
            'shipping_is_billing' => true,
            'order_items' => $orderItems,
            'payment_method' => $isCod ? 'COD' : 'Prepaid',
            'shipping_charges' => (float) $order->shipping_amount,
            'total_discount' => (float) $order->discount_amount,
            'sub_total' => (float) max(1.0, (float) $order->grand_total),
            'length' => $length,
            'breadth' => $breadth,
            'height' => $height,
            'weight' => $weight,
        ];

        if ($cfg['channel_id'] !== '') {
            $payload['channel_id'] = $cfg['channel_id'];
        }

        $response = $this->requestWithRetry('post', '/orders/create/adhoc', $payload);

        if (! $response->successful()) {
            $err = (string) ($response->json('message') ?? json_encode($response->json('errors') ?? 'Shiprocket order creation failed'));
            throw new RuntimeException("Shiprocket create order failed: {$err}");
        }

        $data = $response->json() ?? [];
        $srOrderId = isset($data['order_id']) ? (string) $data['order_id'] : null;
        $srShipmentId = isset($data['shipment_id']) ? (string) $data['shipment_id'] : null;

        if (! $srShipmentId) {
            throw new RuntimeException('Shiprocket did not return a shipment_id: ' . ($data['message'] ?? 'Unknown response'));
        }

        $shipment = Shipment::create([
            'order_id' => $order->id,
            'vendor_id' => $order->items->first()?->vendor_id,
            'shipment_number' => $this->generateShipmentNumber(),
            'provider' => 'shiprocket',
            'shiprocket_order_id' => $srOrderId,
            'shiprocket_shipment_id' => $srShipmentId,
            'shiprocket_channel_id' => $cfg['channel_id'] ?: null,
            'courier_name' => (string) ($data['courier_name'] ?? 'Shiprocket (Unassigned)'),
            'tracking_number' => (string) ($data['awb_code'] ?? ''),
            'awb_code' => filled($data['awb_code'] ?? null) ? (string) $data['awb_code'] : null,
            'tracking_url' => filled($data['awb_code'] ?? null)
                ? 'https://shiprocket.co/tracking/' . $data['awb_code']
                : null,
            'pickup_location' => $pickupLocation,
            'weight_kg' => $weight,
            'length_cm' => $length,
            'breadth_cm' => $breadth,
            'height_cm' => $height,
            'shipping_charges' => (float) $order->shipping_amount,
            'cod_amount' => $isCod ? (float) $order->grand_total : 0.00,
            'status' => filled($data['awb_code'] ?? null) ? ShipmentStatus::LABEL_CREATED : ShipmentStatus::PENDING,
            'last_tracking_event' => 'Shipment created in Shiprocket',
            'raw_payload' => $data,
            'last_synced_at' => now(),
        ]);

        $autoAssign = array_key_exists('auto_assign_awb', $options)
            ? (bool) $options['auto_assign_awb']
            : (bool) $cfg['auto_assign_awb'];

        if ($autoAssign && empty($shipment->awb_code)) {
            try {
                $courierId = ! empty($options['courier_id']) ? (int) $options['courier_id'] : null;
                $shipment = $this->assignAwb($shipment, $courierId);
            } catch (\Throwable $e) {
                Log::warning('Shiprocket auto AWB assignment skipped', [
                    'shipment_id' => $shipment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $shipment->fresh();
    }

    /**
     * Assign AWB & courier partner to an existing Shiprocket shipment.
     */
    public function assignAwb(Shipment $shipment, ?int $courierId = null): Shipment
    {
        if (! $shipment->shiprocket_shipment_id) {
            throw new RuntimeException('Shipment does not have a Shiprocket Shipment ID.');
        }

        $body = ['shipment_id' => $shipment->shiprocket_shipment_id];
        if ($courierId) {
            $body['courier_id'] = $courierId;
        }

        $response = $this->requestWithRetry('post', '/courier/assign/awb', $body);
        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket AWB assignment failed: ' . ($response->json('message') ?? $response->status()));
        }

        $awbData = $response->json('response.data') ?? $response->json() ?? [];
        $awbCode = (string) ($awbData['awb_code'] ?? '');
        if ($awbCode === '') {
            throw new RuntimeException('Shiprocket did not assign an AWB: ' . ($response->json('message') ?? 'Insufficient Shiprocket wallet balance or courier unavailable.'));
        }

        $courierName = (string) ($awbData['courier_name'] ?? $shipment->courier_name ?? 'Shiprocket Courier');

        $shipment->update([
            'awb_code' => $awbCode,
            'tracking_number' => $awbCode,
            'courier_name' => $courierName,
            'shiprocket_courier_id' => isset($awbData['courier_company_id']) ? (int) $awbData['courier_company_id'] : $shipment->shiprocket_courier_id,
            'tracking_url' => 'https://shiprocket.co/tracking/' . $awbCode,
            'status' => ShipmentStatus::LABEL_CREATED,
            'last_tracking_event' => "AWB {$awbCode} assigned ({$courierName})",
            'last_synced_at' => now(),
            'raw_payload' => array_merge($shipment->raw_payload ?? [], ['awb_response' => $awbData]),
        ]);

        return $shipment->fresh();
    }

    /**
     * Request courier pickup from the warehouse via Shiprocket.
     */
    public function schedulePickup(Shipment $shipment): Shipment
    {
        if (! $shipment->shiprocket_shipment_id) {
            throw new RuntimeException('Shipment does not have a Shiprocket Shipment ID.');
        }

        $response = $this->requestWithRetry('post', '/courier/generate/pickup', [
            'shipment_id' => [(int) $shipment->shiprocket_shipment_id],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket pickup request failed: ' . ($response->json('message') ?? $response->status()));
        }

        $data = $response->json('response') ?? $response->json() ?? [];
        $token = (string) ($data['pickup_token_number'] ?? '');

        $shipment->update([
            'pickup_scheduled_at' => now(),
            'pickup_token_number' => $token ?: $shipment->pickup_token_number,
            'last_tracking_event' => 'Courier pickup scheduled' . ($token ? " (Token: {$token})" : ''),
            'last_synced_at' => now(),
            'raw_payload' => array_merge($shipment->raw_payload ?? [], ['pickup_response' => $data]),
        ]);

        return $shipment->fresh();
    }

    /**
     * Generate printable Shiprocket shipping label PDF URL.
     */
    public function generateLabel(Shipment $shipment): Shipment
    {
        if (! $shipment->shiprocket_shipment_id) {
            throw new RuntimeException('Shipment does not have a Shiprocket Shipment ID.');
        }

        $response = $this->requestWithRetry('post', '/courier/generate/label', [
            'shipment_id' => [(int) $shipment->shiprocket_shipment_id],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket label generation failed: ' . ($response->json('message') ?? $response->status()));
        }

        $labelUrl = (string) ($response->json('label_url') ?? '');
        if ($labelUrl === '') {
            throw new RuntimeException('Shiprocket did not return a label URL. Ensure AWB is assigned first.');
        }

        $shipment->update([
            'label_url' => $labelUrl,
            'last_synced_at' => now(),
        ]);

        return $shipment->fresh();
    }

    /**
     * Generate Shiprocket courier manifest PDF URL.
     */
    public function generateManifest(Shipment $shipment): Shipment
    {
        if (! $shipment->shiprocket_shipment_id) {
            throw new RuntimeException('Shipment does not have a Shiprocket Shipment ID.');
        }

        $response = $this->requestWithRetry('post', '/manifests/generate', [
            'shipment_id' => [(int) $shipment->shiprocket_shipment_id],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket manifest generation failed: ' . ($response->json('message') ?? $response->status()));
        }

        $manifestUrl = (string) ($response->json('manifest_url') ?? '');
        $shipment->update([
            'manifest_url' => $manifestUrl ?: $shipment->manifest_url,
            'last_synced_at' => now(),
        ]);

        return $shipment->fresh();
    }

    /**
     * Pull latest tracking checkpoints from Shiprocket and sync Shipment & Order statuses.
     */
    public function trackShipment(Shipment $shipment): Shipment
    {
        $endpoint = filled($shipment->awb_code)
            ? '/courier/track/awb/' . urlencode((string) $shipment->awb_code)
            : ($shipment->shiprocket_shipment_id
                ? '/courier/track/shipment/' . urlencode((string) $shipment->shiprocket_shipment_id)
                : null);

        if (! $endpoint) {
            throw new RuntimeException('Shipment has neither an AWB code nor a Shiprocket Shipment ID.');
        }

        $response = $this->requestWithRetry('get', $endpoint);
        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket tracking error: ' . ($response->json('message') ?? $response->status()));
        }

        $trackingData = $response->json('tracking_data') ?? [];
        $trackRow = $trackingData['shipment_track'][0] ?? [];
        $activities = $trackingData['shipment_track_activities'] ?? [];

        $statusText = (string) ($trackRow['current_status'] ?? '');
        $statusCode = isset($trackingData['shipment_status']) ? (int) $trackingData['shipment_status'] : null;
        $mappedStatus = $this->mapShiprocketStatus($statusCode, $statusText, $shipment->status);

        $latestActivity = is_array($activities) && isset($activities[0]) ? $activities[0] : null;
        $location = (string) ($latestActivity['location'] ?? $trackRow['destination'] ?? $shipment->current_location ?? '');
        $event = (string) ($latestActivity['activity'] ?? $statusText ?: $shipment->last_tracking_event ?? '');

        $updates = [
            'status' => $mappedStatus,
            'current_location' => $location ?: null,
            'last_tracking_event' => $event ?: null,
            'etd' => (string) ($trackingData['etd'] ?? $trackRow['edd'] ?? $shipment->etd ?? '') ?: null,
            'tracking_url' => (string) ($trackingData['track_url'] ?? $shipment->tracking_url ?? '') ?: null,
            'tracking_history' => is_array($activities) ? array_slice($activities, 0, 25) : $shipment->tracking_history,
            'last_synced_at' => now(),
        ];

        if (in_array($mappedStatus, [ShipmentStatus::PICKED_UP, ShipmentStatus::IN_TRANSIT, ShipmentStatus::OUT_FOR_DELIVERY, ShipmentStatus::DELIVERED], true) && ! $shipment->shipped_at) {
            $updates['shipped_at'] = now();
        }
        if ($mappedStatus === ShipmentStatus::DELIVERED && ! $shipment->delivered_at) {
            $updates['delivered_at'] = now();
        }

        $shipment->update($updates);
        $this->syncOrderFromShipment($shipment->fresh('order'));

        return $shipment->fresh();
    }

    /**
     * Cancel an order in Shiprocket.
     */
    public function cancelShipment(Shipment $shipment): Shipment
    {
        if (! $shipment->shiprocket_order_id) {
            throw new RuntimeException('Shipment does not have a Shiprocket Order ID.');
        }

        $response = $this->requestWithRetry('post', '/orders/cancel', [
            'ids' => [(int) $shipment->shiprocket_order_id],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException('Shiprocket cancellation failed: ' . ($response->json('message') ?? $response->status()));
        }

        $shipment->update([
            'status' => ShipmentStatus::FAILED,
            'last_tracking_event' => 'Cancelled in Shiprocket',
            'last_synced_at' => now(),
        ]);

        return $shipment->fresh();
    }

    /**
     * Process inbound Shiprocket live status webhook payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhookPayload(array $payload): ?Shipment
    {
        $awb = trim((string) ($payload['awb'] ?? ''));
        $srShipmentId = trim((string) ($payload['shipment_id'] ?? ''));
        $srOrderId = trim((string) ($payload['sr_order_id'] ?? $payload['order_id'] ?? ''));

        $shipment = Shipment::withoutGlobalScopes()
            ->when($awb !== '', fn ($q) => $q->where('awb_code', $awb)->orWhere('tracking_number', $awb))
            ->when($awb === '' && $srShipmentId !== '', fn ($q) => $q->where('shiprocket_shipment_id', $srShipmentId))
            ->when($awb === '' && $srShipmentId === '' && $srOrderId !== '', fn ($q) => $q->where('shiprocket_order_id', $srOrderId))
            ->latest('id')
            ->first();

        if (! $shipment) {
            return null;
        }

        $statusCode = isset($payload['current_status_id']) ? (int) $payload['current_status_id'] : null;
        $statusText = (string) ($payload['current_status'] ?? $payload['shipment_status'] ?? '');
        $mapped = $this->mapShiprocketStatus($statusCode, $statusText, $shipment->status);

        $scans = is_array($payload['scans'] ?? null) ? $payload['scans'] : null;
        $latestScan = is_array($scans) && isset($scans[0]) ? $scans[0] : null;

        $updates = [
            'status' => $mapped,
            'courier_name' => filled($payload['courier_name'] ?? null) ? (string) $payload['courier_name'] : $shipment->courier_name,
            'awb_code' => $awb !== '' ? $awb : $shipment->awb_code,
            'tracking_number' => $awb !== '' ? $awb : $shipment->tracking_number,
            'current_location' => (string) ($latestScan['location'] ?? $shipment->current_location ?? '') ?: null,
            'last_tracking_event' => (string) ($latestScan['activity'] ?? $statusText ?: $shipment->last_tracking_event ?? '') ?: null,
            'etd' => filled($payload['etd'] ?? null) ? (string) $payload['etd'] : $shipment->etd,
            'tracking_history' => $scans ?? $shipment->tracking_history,
            'last_synced_at' => now(),
            'raw_payload' => array_merge($shipment->raw_payload ?? [], ['last_webhook' => $payload]),
        ];

        if (in_array($mapped, [ShipmentStatus::PICKED_UP, ShipmentStatus::IN_TRANSIT, ShipmentStatus::OUT_FOR_DELIVERY, ShipmentStatus::DELIVERED], true) && ! $shipment->shipped_at) {
            $updates['shipped_at'] = now();
        }
        if ($mapped === ShipmentStatus::DELIVERED && ! $shipment->delivered_at) {
            $updates['delivered_at'] = now();
        }

        $shipment->update($updates);
        $this->syncOrderFromShipment($shipment->fresh('order'));

        return $shipment->fresh();
    }

    public function mapShiprocketStatus(?int $statusCode, string $statusText, ShipmentStatus $fallback = ShipmentStatus::PENDING): ShipmentStatus
    {
        $text = strtolower(trim($statusText));

        if ($statusCode === 7 || str_contains($text, 'delivered')) {
            return ShipmentStatus::DELIVERED;
        }
        if ($statusCode === 17 || str_contains($text, 'out for delivery')) {
            return ShipmentStatus::OUT_FOR_DELIVERY;
        }
        if (in_array($statusCode, [6, 18, 20, 42], true) || str_contains($text, 'in transit') || str_contains($text, 'shipped')) {
            return ShipmentStatus::IN_TRANSIT;
        }
        if (in_array($statusCode, [19, 3], true) || str_contains($text, 'picked up') || str_contains($text, 'pickup')) {
            return ShipmentStatus::PICKED_UP;
        }
        if (in_array($statusCode, [9, 10, 14, 15, 16], true) || str_contains($text, 'rto') || str_contains($text, 'return')) {
            return ShipmentStatus::RETURNED;
        }
        if (in_array($statusCode, [8, 12, 13, 21], true) || str_contains($text, 'cancel') || str_contains($text, 'undelivered') || str_contains($text, 'lost')) {
            return ShipmentStatus::FAILED;
        }
        if (in_array($statusCode, [2, 4, 5], true) || str_contains($text, 'awb') || str_contains($text, 'label') || str_contains($text, 'ready to ship')) {
            return ShipmentStatus::LABEL_CREATED;
        }

        return $fallback;
    }

    private function syncOrderFromShipment(Shipment $shipment): void
    {
        $order = $shipment->order;
        if (! $order) {
            return;
        }

        if ($shipment->status === ShipmentStatus::DELIVERED && $order->status !== OrderStatus::DELIVERED) {
            $order->update([
                'status' => OrderStatus::DELIVERED,
                'fulfilled_at' => $order->fulfilled_at ?? now(),
            ]);
        } elseif (in_array($shipment->status, [ShipmentStatus::PICKED_UP, ShipmentStatus::IN_TRANSIT, ShipmentStatus::OUT_FOR_DELIVERY], true)
            && in_array($order->status, [OrderStatus::PENDING, OrderStatus::CONFIRMED, OrderStatus::PROCESSING], true)) {
            $order->update(['status' => OrderStatus::SHIPPED]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requestWithRetry(string $method, string $path, array $data = []): \Illuminate\Http\Client\Response
    {
        $token = $this->authenticate();
        $response = $this->client($token)->{$method}(self::BASE_URL . $path, $data);

        if ($response->status() === 401) {
            $token = $this->authenticate(forceRefresh: true);
            $response = $this->client($token)->{$method}(self::BASE_URL . $path, $data);
        }

        return $response;
    }

    private function client(string $token): PendingRequest
    {
        return Http::timeout(25)
            ->acceptJson()
            ->withToken($token);
    }

    private function generateShipmentNumber(): string
    {
        do {
            $num = 'SHP-' . now()->format('Y') . '-' . strtoupper(Str::random(6));
        } while (Shipment::withoutGlobalScopes()->where('shipment_number', $num)->exists());

        return $num;
    }
}

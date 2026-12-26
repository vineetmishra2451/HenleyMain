<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Contracts\SmsServiceContract;
use App\Enums\AddressType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Customer;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StorefrontAuthController extends Controller
{
    public function resolveUser(Request $request): ?User
    {
        $bearer = $request->bearerToken();
        if ($bearer) {
            $user = User::findByApiToken($bearer);
            if ($user) {
                return $user;
            }
        }

        if ($request->user() instanceof User) {
            return $request->user();
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUser(User $user): array
    {
        $referralCode = $user->getOrCreateReferralCode();

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'tier' => $user->orders()->where('status', '!=', OrderStatus::CANCELLED)->count() >= 5
                ? 'Grand Patron Reserve'
                : 'Henley Member',
            'memberSince' => $user->created_at ? $user->created_at->format('Y') : now()->format('Y'),
            'walletBalance' => (float) $user->wallet_balance,
            'rewardPointsBalance' => (int) ($user->reward_points_balance ?? 0),
            'rewardValueInr' => round(((int) ($user->reward_points_balance ?? 0)) / 3, 2),
            'referralCode' => $referralCode,
            'emailVerified' => $user->email_verified_at !== null,
        ];
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : null,
                'password' => $validated['password'],
                'role' => UserRole::CUSTOMER,
                'is_active' => true,
                'wallet_balance' => 0.00,
                'last_login_at' => now(),
            ]);

            Customer::firstOrCreate(['user_id' => $user->id]);
            $user->getOrCreateReferralCode();

            return $user;
        });

        $token = $user->issueApiToken();

        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => $this->serializeUser($user->fresh()),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email address or password.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'This account is currently inactive. Please contact concierge support.',
            ], 403);
        }

        Customer::firstOrCreate(['user_id' => $user->id]);
        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->issueApiToken();

        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => $this->serializeUser($user->fresh()),
        ]);
    }

    public function sendOtp(Request $request, SmsServiceContract $sms): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:7', 'max:25'],
            'name' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', 'in:login,register'],
        ]);

        $normalizedPhone = preg_replace('/\s+/', '', trim($validated['phone'])) ?: trim($validated['phone']);

        // Invalidate previous unverified OTPs for this identifier
        OtpCode::where('identifier', $normalizedPhone)
            ->whereNull('verified_at')
            ->delete();

        $code = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::create([
            'identifier' => $normalizedPhone,
            'code' => Hash::make($code),
            'type' => 'whatsapp_login',
            'expires_at' => now()->addMinutes(10),
            'attempts' => 0,
        ]);

        $sms->sendOtp($normalizedPhone, $code);

        $response = [
            'success' => true,
            'message' => 'A 6-digit verification code has been dispatched.',
            'expires_in_seconds' => 600,
        ];

        // Expose code ONLY in local/testing environments for developer verification (never in production)
        if (app()->environment(['local', 'testing']) && config('app.debug')) {
            $response['dev_otp_preview'] = $code;
        }

        return response()->json($response);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'min:7', 'max:25'],
            'code' => ['required', 'string', 'size:6'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $normalizedPhone = preg_replace('/\s+/', '', trim($validated['phone'])) ?: trim($validated['phone']);

        $otp = OtpCode::where('identifier', $normalizedPhone)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp || ! $otp->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'Verification code has expired or is invalid. Please request a new code.',
            ], 422);
        }

        if ($otp->attempts >= 5) {
            return response()->json([
                'success' => false,
                'message' => 'Too many incorrect attempts. Please request a new verification code.',
            ], 429);
        }

        if (! Hash::check($validated['code'], $otp->code)) {
            $otp->increment('attempts');

            return response()->json([
                'success' => false,
                'message' => 'Invalid verification code. Please check and try again.',
            ], 422);
        }

        $otp->update(['verified_at' => now()]);

        $user = DB::transaction(function () use ($normalizedPhone, $validated): User {
            $existing = User::where('phone', $normalizedPhone)->first();
            if ($existing) {
                $existing->forceFill(['last_login_at' => now()])->save();
                Customer::firstOrCreate(['user_id' => $existing->id]);

                return $existing;
            }

            $digits = preg_replace('/\D/', '', $normalizedPhone) ?: Str::random(8);
            $user = User::create([
                'name' => trim((string) ($validated['name'] ?? '')) ?: 'Henley Member',
                'email' => "member_{$digits}@phone.henleytea.com",
                'phone' => $normalizedPhone,
                'password' => Str::random(32),
                'role' => UserRole::CUSTOMER,
                'is_active' => true,
                'wallet_balance' => 0.00,
                'last_login_at' => now(),
            ]);

            Customer::firstOrCreate(['user_id' => $user->id]);
            $user->getOrCreateReferralCode();

            return $user;
        });

        $token = $user->issueApiToken();

        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => $this->serializeUser($user->fresh()),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        return response()->json([
            'success' => true,
            'user' => $this->serializeUser($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : $user->phone,
        ]);

        return response()->json([
            'success' => true,
            'user' => $this->serializeUser($user->fresh()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if ($user) {
            $user->forceFill(['api_token' => null])->save();
        }

        return response()->json(['success' => true]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $orders = $user->orders()
            ->withoutGlobalScopes()
            ->with(['items', 'shipments', 'payments', 'invoices', 'creditNotes'])
            ->latest('placed_at')
            ->limit(25)
            ->get()
            ->map(function ($order): array {
                $latestShipment = $order->shipments->first();
                $latestPayment = $order->payments->first();

                return [
                    'id' => $order->id,
                    'orderNumber' => $order->order_number,
                    'status' => $order->status->value,
                    'statusLabel' => $order->status->label(),
                    'paymentStatus' => $order->payment_status->value,
                    'paymentStatusLabel' => $order->payment_status->label(),
                    'paymentGateway' => $latestPayment?->gateway,
                    'paymentMethod' => $latestPayment?->payment_method,
                    'isB2b' => (bool) $order->is_b2b,
                    'buyerBusinessName' => $order->buyer_business_name,
                    'buyerGstin' => $order->buyer_gstin,
                    'subtotal' => (float) $order->subtotal,
                    'discountAmount' => (float) $order->discount_amount,
                    'shippingAmount' => (float) $order->shipping_amount,
                    'taxAmount' => (float) $order->tax_amount,
                    'grandTotal' => (float) $order->grand_total,
                    'placedAt' => $order->placed_at?->format('F j, Y') ?? $order->created_at?->format('F j, Y'),
                    'shippingAddress' => $order->shipping_address,
                    'trackingNumber' => $latestShipment?->tracking_number,
                    'courierName' => $latestShipment?->courier_name,
                    'items' => $order->items->map(fn ($item): array => [
                        'name' => $item->product_name,
                        'variant' => $item->variant_label,
                        'quantity' => $item->quantity,
                        'unitPrice' => (float) $item->unit_price,
                        'lineTotal' => (float) $item->line_total,
                    ])->values()->all(),
                    'invoices' => $order->invoices->map(fn ($inv): array => [
                        'id' => $inv->id,
                        'invoiceNumber' => $inv->invoice_number,
                        'invoiceType' => $inv->invoice_type->value,
                        'status' => $inv->status->label(),
                        'sellerName' => $inv->seller_name,
                        'issuedAt' => $inv->issued_at?->format('d M Y') ?? '',
                        'taxAmount' => (float) $inv->total_tax_amount,
                        'grandTotal' => (float) $inv->grand_total,
                        'pdfPath' => "/api/account/invoices/{$inv->id}/pdf",
                        'printPath' => "/api/account/invoices/{$inv->id}/print",
                    ])->values()->all(),
                    'creditNotes' => $order->creditNotes->map(fn ($cn): array => [
                        'id' => $cn->id,
                        'creditNoteNumber' => $cn->credit_note_number,
                        'reasonLabel' => $cn->reason->label(),
                        'issuedAt' => $cn->issued_at?->format('d M Y') ?? '',
                        'totalAmount' => (float) $cn->total_amount,
                        'pdfPath' => "/api/account/credit-notes/{$cn->id}/pdf",
                        'printPath' => "/api/account/credit-notes/{$cn->id}/print",
                    ])->values()->all(),
                ];
            })->values()->all();

        $addresses = Address::where('user_id', $user->id)
            ->orderByDesc('is_default_shipping')
            ->latest('id')
            ->get()
            ->map(fn (Address $addr): array => [
                'id' => $addr->id,
                'recipientName' => $addr->recipient_name,
                'phone' => $addr->phone,
                'line1' => $addr->line_1,
                'line2' => $addr->line_2,
                'city' => $addr->city,
                'state' => $addr->state,
                'pincode' => $addr->pincode,
                'isDefault' => (bool) $addr->is_default_shipping,
            ])->values()->all();

        $transactions = $user->walletTransactions()
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn ($tx): array => [
                'id' => (string) $tx->id,
                'type' => $tx->type,
                'amount' => (float) $tx->amount,
                'balanceAfter' => (float) $tx->balance_after,
                'description' => $tx->description,
                'date' => $tx->created_at?->format('M d, Y') ?? '',
            ])->values()->all();

        $referralEarnings = (float) $user->referrals()
            ->where('status', 'completed')
            ->sum('store_credit_awarded');

        $referralCount = $user->referrals()
            ->where('status', 'completed')
            ->count();

        $activeOrdersCount = $user->orders()
            ->withoutGlobalScopes()
            ->whereNotIn('status', [OrderStatus::DELIVERED->value, OrderStatus::CANCELLED->value, OrderStatus::REFUNDED->value])
            ->count();

        return response()->json([
            'success' => true,
            'user' => $this->serializeUser($user),
            'metrics' => [
                'walletBalance' => (float) $user->wallet_balance,
                'rewardPointsBalance' => (int) ($user->reward_points_balance ?? 0),
                'rewardValueInr' => round(((int) ($user->reward_points_balance ?? 0)) / 3, 2),
                'activeOrdersCount' => $activeOrdersCount,
                'totalOrdersCount' => count($orders),
                'referralEarnings' => $referralEarnings,
                'referralCount' => $referralCount,
            ],
            'orders' => $orders,
            'addresses' => $addresses,
            'walletTransactions' => $transactions,
        ]);
    }

    public function updateReferralCode(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:4', 'max:28', 'regex:/^[A-Za-z0-9-]+$/'],
        ]);

        $clean = strtoupper(trim($validated['code']));

        $taken = User::whereRaw('UPPER(referral_code) = ?', [$clean])
            ->where('id', '!=', $user->id)
            ->exists();

        if ($taken) {
            return response()->json([
                'success' => false,
                'message' => "The referral code '{$clean}' is already taken. Please choose another.",
            ], 422);
        }

        $user->update(['referral_code' => $clean]);

        return response()->json([
            'success' => true,
            'referralCode' => $clean,
        ]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'line_1' => ['required', 'string', 'max:255'],
            'line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $customer = Customer::firstOrCreate(['user_id' => $user->id]);

        $isDefault = (bool) ($validated['is_default'] ?? true);
        if ($isDefault) {
            Address::where('user_id', $user->id)->update(['is_default_shipping' => false]);
        }

        $address = Address::create([
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'recipient_name' => $validated['recipient_name'],
            'phone' => $validated['phone'],
            'line_1' => $validated['line_1'],
            'line_2' => $validated['line_2'] ?? null,
            'city' => $validated['city'],
            'state' => $validated['state'],
            'pincode' => $validated['pincode'],
            'country' => 'IN',
            'type' => AddressType::HOME,
            'is_default_shipping' => $isDefault,
            'is_default_billing' => $isDefault,
        ]);

        return response()->json([
            'success' => true,
            'address' => [
                'id' => $address->id,
                'recipientName' => $address->recipient_name,
                'phone' => $address->phone,
                'line1' => $address->line_1,
                'line2' => $address->line_2,
                'city' => $address->city,
                'state' => $address->state,
                'pincode' => $address->pincode,
                'isDefault' => (bool) $address->is_default_shipping,
            ],
        ], 201);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\RewardAudience;
use App\Http\Controllers\Controller;
use App\Models\RewardGift;
use App\Models\RewardPackRule;
use App\Models\RewardRedemption;
use App\Models\RewardTransaction;
use App\Models\User;
use App\Services\RewardProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RewardController extends Controller
{
    public function __construct(
        private readonly RewardProgramService $rewards,
    ) {}

    /**
     * Public Henley Family Rewards catalog (both Customer & Distributor rules & gifts).
     */
    public function catalog(): JsonResponse
    {
        $packRules = RewardPackRule::where('is_active', true)
            ->orderBy('weight_grams')
            ->get()
            ->map(fn (RewardPackRule $r): array => [
                'id' => $r->id,
                'packLabel' => $r->pack_label,
                'weightGrams' => $r->weight_grams,
                'customerPoints' => $r->customer_points,
                'customerRupeeValue' => $this->rewards->customerPointsToInr($r->customer_points),
                'distributorPurchasePoints' => $r->distributor_purchase_points,
                'distributorSalePoints' => $r->distributor_sale_points,
                'distributorTotalPoints' => $r->distributor_purchase_points + $r->distributor_sale_points,
            ])->values()->all();

        $formatGift = static fn (RewardGift $g): array => [
            'id' => $g->id,
            'audience' => $g->audience->value,
            'title' => $g->title,
            'subtitle' => $g->subtitle,
            'category' => $g->category,
            'iconEmoji' => $g->icon_emoji ?: '🎁',
            'imageUrl' => $g->image_url,
            'pointsRequired' => $g->points_required,
            'estimatedValueInr' => (float) $g->estimated_value_inr,
            'inStock' => $g->isInStock(),
        ];

        $customerGifts = RewardGift::where('audience', RewardAudience::CUSTOMER->value)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('points_required')
            ->get()
            ->map($formatGift)
            ->values()
            ->all();

        $distributorGifts = RewardGift::where('audience', RewardAudience::DISTRIBUTOR->value)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('points_required')
            ->get()
            ->map($formatGift)
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'program' => [
                'name' => 'Henley Family Rewards',
                'customerPointsPerRupee' => RewardProgramService::CUSTOMER_POINTS_PER_RUPEE,
                'distributorRupeePerPoint' => RewardProgramService::DISTRIBUTOR_RUPEE_PER_POINT,
            ],
            'packRules' => $packRules,
            'customerGifts' => $customerGifts,
            'distributorGifts' => $distributorGifts,
        ]);
    }

    /**
     * Authenticated customer's Reward Points Wallet, Gifts, Redemptions & Ledger.
     */
    public function accountSummary(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $balance = (int) $user->reward_points_balance;

        $packRules = RewardPackRule::where('is_active', true)
            ->orderBy('weight_grams')
            ->get()
            ->map(fn (RewardPackRule $r): array => [
                'packLabel' => $r->pack_label,
                'weightGrams' => $r->weight_grams,
                'customerPoints' => $r->customer_points,
                'customerRupeeValue' => $this->rewards->customerPointsToInr($r->customer_points),
            ])->values()->all();

        $gifts = RewardGift::where('audience', RewardAudience::CUSTOMER->value)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('points_required')
            ->get()
            ->map(fn (RewardGift $g): array => [
                'id' => $g->id,
                'title' => $g->title,
                'subtitle' => $g->subtitle,
                'category' => $g->category,
                'iconEmoji' => $g->icon_emoji ?: '🎁',
                'pointsRequired' => $g->points_required,
                'estimatedValueInr' => (float) $g->estimated_value_inr,
                'inStock' => $g->isInStock(),
                'eligible' => $balance >= $g->points_required && $g->isInStock(),
                'progressPercent' => $g->points_required > 0 ? min(100, (int) round(($balance / $g->points_required) * 100)) : 0,
            ])->values()->all();

        $redemptions = RewardRedemption::where('audience', RewardAudience::CUSTOMER->value)
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (RewardRedemption $r): array => [
                'id' => $r->id,
                'redemptionNumber' => $r->redemption_number,
                'giftTitle' => $r->gift_title_snapshot,
                'pointsSpent' => $r->points_spent,
                'estimatedValueInr' => (float) $r->estimated_value_inr,
                'status' => $r->status->value,
                'statusLabel' => $r->status->label(),
                'courierName' => $r->courier_name,
                'trackingNumber' => $r->tracking_number,
                'trackingUrl' => $r->tracking_url,
                'createdAt' => $r->created_at?->format('d M Y') ?? '',
                'dispatchedAt' => $r->dispatched_at?->format('d M Y'),
                'deliveredAt' => $r->delivered_at?->format('d M Y'),
            ])->values()->all();

        $transactions = RewardTransaction::where('audience', RewardAudience::CUSTOMER->value)
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (RewardTransaction $tx): array => [
                'id' => (string) $tx->id,
                'type' => $tx->type,
                'source' => $tx->source->value,
                'sourceLabel' => $tx->source->label(),
                'points' => $tx->points,
                'balanceAfter' => $tx->balance_after,
                'description' => $tx->description,
                'date' => $tx->created_at?->format('d M Y, h:i A') ?? '',
            ])->values()->all();

        return response()->json([
            'success' => true,
            'wallet' => [
                'pointsBalance' => $balance,
                'rewardValueInr' => $this->rewards->customerPointsToInr($balance),
                'pointsPerRupee' => RewardProgramService::CUSTOMER_POINTS_PER_RUPEE,
            ],
            'packRules' => $packRules,
            'gifts' => $gifts,
            'redemptions' => $redemptions,
            'transactions' => $transactions,
        ]);
    }

    /**
     * Customer claims a Henley Tea Pack QR / Unique Code for Reward Points.
     */
    public function claimQr(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Please sign in to claim QR reward points.'], 401);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:60'],
        ]);

        try {
            $result = $this->rewards->claimUnitQrCode($user, (string) $validated['code']);

            return response()->json([
                'success' => true,
                'message' => "+{$result['points']} Henley Family Reward Points credited for {$result['product_name']} ({$result['pack_label']})!",
                'claim' => $result,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Customer redeems a Premium Gift with their delivery address.
     */
    public function redeem(Request $request): JsonResponse
    {
        $user = $this->resolveUser($request);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Please sign in to redeem gifts.'], 401);
        }

        $validated = $request->validate([
            'gift_id' => ['required', 'integer', 'exists:reward_gifts,id'],
            'recipient_name' => ['required', 'string', 'min:2', 'max:160'],
            'recipient_phone' => ['required', 'string', 'min:7', 'max:30'],
            'line_1' => ['required', 'string', 'min:4', 'max:255'],
            'city' => ['required', 'string', 'min:2', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
        ]);

        $gift = RewardGift::findOrFail((int) $validated['gift_id']);

        try {
            $redemption = $this->rewards->redeemGift(
                audience: RewardAudience::CUSTOMER,
                gift: $gift,
                delivery: $validated,
                customer: $user,
                actor: $user,
            );

            return response()->json([
                'success' => true,
                'message' => "Gift redemption #{$redemption->redemption_number} submitted! Our team will dispatch your {$redemption->gift_title_snapshot} shortly.",
                'redemption' => [
                    'id' => $redemption->id,
                    'redemptionNumber' => $redemption->redemption_number,
                    'giftTitle' => $redemption->gift_title_snapshot,
                    'pointsSpent' => $redemption->points_spent,
                    'status' => $redemption->status->value,
                    'statusLabel' => $redemption->status->label(),
                ],
                'newBalance' => (int) $user->fresh()->reward_points_balance,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function resolveUser(Request $request): ?User
    {
        if ($request->user() instanceof User) {
            return $request->user();
        }
        $bearer = $request->bearerToken();

        return $bearer ? User::findByApiToken($bearer) : null;
    }
}

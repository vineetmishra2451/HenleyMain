<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RewardAudience;
use App\Enums\RewardRedemptionStatus;
use App\Enums\RewardSource;
use App\Models\Distributor;
use App\Models\DistributorSale;
use App\Models\Order;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\RewardGift;
use App\Models\RewardPackRule;
use App\Models\RewardRedemption;
use App\Models\RewardTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RewardProgramService
{
    public const CUSTOMER_POINTS_PER_RUPEE = 3.0; // 3 Points = ₹1 Reward Value

    public const DISTRIBUTOR_RUPEE_PER_POINT = 0.06; // 1 Point = ₹0.06 Reward Value

    public function customerPointsToInr(int $points): float
    {
        return round($points / self::CUSTOMER_POINTS_PER_RUPEE, 2);
    }

    public function distributorPointsToInr(int $points): float
    {
        return round($points * self::DISTRIBUTOR_RUPEE_PER_POINT, 2);
    }

    /**
     * Resolve pack weight in grams from a ProductVariant or label (e.g. "200g Tin", "1kg", "100 g").
     */
    public function parseWeightGrams(?int $weightGrams, ?string $label = null): int
    {
        if ($weightGrams !== null && $weightGrams > 0) {
            return $weightGrams;
        }

        if (filled($label)) {
            $clean = strtolower((string) $label);
            if (preg_match('/(\d+(?:\.\d+)?)\s*kg\b/', $clean, $m)) {
                return (int) round(((float) $m[1]) * 1000);
            }
            if (preg_match('/(\d+)\s*(?:g|gm|gms|grams?)\b/', $clean, $m)) {
                return (int) $m[1];
            }
        }

        return 100; // Default to smallest Henley 100g tea pack tier
    }

    /**
     * Match a pack weight against active RewardPackRule tiers (exact match first, else closest <= tier).
     */
    public function resolvePackRule(?int $weightGrams, ?string $label = null): ?RewardPackRule
    {
        $rules = RewardPackRule::where('is_active', true)
            ->orderBy('weight_grams')
            ->get();

        if ($rules->isEmpty()) {
            return null;
        }

        $grams = $this->parseWeightGrams($weightGrams, $label);

        // Exact weight match (e.g. 100g, 200g, 300g, 400g, 600g, 1000g)
        $exact = $rules->firstWhere('weight_grams', $grams);
        if ($exact) {
            return $exact;
        }

        // Largest tier not exceeding pack weight (e.g. 250g -> 200g tier, 500g -> 400g tier)
        $lowerOrEqual = $rules->filter(fn (RewardPackRule $r): bool => $r->weight_grams <= $grams)->last();

        return $lowerOrEqual ?? $rules->first();
    }

    /**
     * Automatically award Customer Reward Points for a confirmed/paid storefront Order (idempotent).
     */
    public function awardForCustomerOrder(Order $order): int
    {
        if (! $order->user_id) {
            return 0;
        }

        $alreadyAwarded = RewardTransaction::where('audience', RewardAudience::CUSTOMER->value)
            ->where('source', RewardSource::ONLINE_ORDER->value)
            ->where('reference_type', Order::class)
            ->where('reference_id', (string) $order->id)
            ->exists();

        if ($alreadyAwarded) {
            return 0;
        }

        $order->loadMissing(['items.variant']);

        $totalPoints = 0;
        $totalPacks = 0;
        foreach ($order->items as $item) {
            $rule = $this->resolvePackRule(
                $item->variant?->weight_grams,
                $item->variant_label ?: $item->product_name
            );
            if ($rule && $rule->customer_points > 0) {
                $totalPoints += $rule->customer_points * max(1, (int) $item->quantity);
                $totalPacks += max(1, (int) $item->quantity);
            }
        }

        if ($totalPoints <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($order, $totalPoints, $totalPacks): int {
            $user = User::where('id', $order->user_id)->lockForUpdate()->first();
            if (! $user) {
                return 0;
            }

            $newBalance = (int) $user->reward_points_balance + $totalPoints;
            $user->forceFill(['reward_points_balance' => $newBalance])->save();

            RewardTransaction::create([
                'audience' => RewardAudience::CUSTOMER,
                'user_id' => $user->id,
                'type' => 'credit',
                'source' => RewardSource::ONLINE_ORDER,
                'points' => $totalPoints,
                'balance_after' => $newBalance,
                'quantity' => $totalPacks,
                'reference_type' => Order::class,
                'reference_id' => (string) $order->id,
                'description' => "Earned {$totalPoints} pts for Order #{$order->order_number} ({$totalPacks} pack" . ($totalPacks === 1 ? '' : 's') . ')',
                'created_at' => now(),
            ]);

            return $totalPoints;
        });
    }

    /**
     * Customer scans or enters a serialized Tea Pack QR Code (HNL-XXXX-YYYY) to claim Customer Reward Points.
     * Strictly single-claim per unique tin (atomic row lock).
     *
     * @return array{points: int, balance: int, rupee_value: float, pack_label: string, product_name: string, unit_code: string}
     */
    public function claimUnitQrCode(User $customer, string $rawCode): array
    {
        $normalized = ProductUnit::normalizeCode($rawCode);
        if ($normalized === '') {
            throw new InvalidArgumentException('Please enter or scan a valid Henley pack QR code (e.g. HNL-XXXX-YYYY).');
        }

        return DB::transaction(function () use ($customer, $normalized): array {
            $unit = ProductUnit::withoutGlobalScopes()
                ->with(['variant.product'])
                ->where('unit_code', $normalized)
                ->lockForUpdate()
                ->first();

            if (! $unit) {
                throw new InvalidArgumentException("Pack code {$normalized} was not found in Henley's registry.");
            }

            if ($unit->reward_claimed_at !== null) {
                throw new InvalidArgumentException("Reward points for pack {$unit->unit_code} have already been claimed.");
            }

            $variant = $unit->variant;
            $rule = $this->resolvePackRule($variant?->weight_grams, $variant?->option_label ?: $variant?->product?->name);
            $points = $rule ? $rule->customer_points : 3;
            $packLabel = $rule ? $rule->pack_label : ($variant?->option_label ?: '100g');

            $lockedUser = User::where('id', $customer->id)->lockForUpdate()->firstOrFail();
            $newBalance = (int) $lockedUser->reward_points_balance + $points;
            $lockedUser->forceFill(['reward_points_balance' => $newBalance])->save();

            $unit->update([
                'reward_claimed_by_user_id' => $lockedUser->id,
                'reward_claimed_at' => now(),
                'reward_points_awarded' => $points,
            ]);

            $productName = $variant?->product?->name ?? 'Henley Premium Tea';

            RewardTransaction::create([
                'audience' => RewardAudience::CUSTOMER,
                'user_id' => $lockedUser->id,
                'type' => 'credit',
                'source' => RewardSource::QR_SCAN,
                'points' => $points,
                'balance_after' => $newBalance,
                'pack_weight_grams' => $rule?->weight_grams ?? $variant?->weight_grams,
                'quantity' => 1,
                'reference_type' => ProductUnit::class,
                'reference_id' => $unit->unit_code,
                'description' => "QR Scan & Earn: +{$points} pts for {$productName} ({$packLabel}) — {$unit->unit_code}",
                'actor_id' => $lockedUser->id,
                'created_at' => now(),
            ]);

            return [
                'points' => $points,
                'balance' => $newBalance,
                'rupee_value' => $this->customerPointsToInr($newBalance),
                'pack_label' => $packLabel,
                'product_name' => $productName,
                'unit_code' => $unit->unit_code,
            ];
        });
    }

    /**
     * Award Distributor PURCHASE Business Points when Admin assigns stock to a distributor.
     */
    public function awardForDistributorPurchase(
        Distributor $distributor,
        ProductVariant $variant,
        int $quantity,
        User $actor,
        ?string $notes = null,
    ): int {
        if ($quantity <= 0) {
            return 0;
        }

        $rule = $this->resolvePackRule($variant->weight_grams, $variant->option_label ?: $variant->product?->name);
        if (! $rule || $rule->distributor_purchase_points <= 0) {
            return 0;
        }

        $points = $rule->distributor_purchase_points * $quantity;

        $lockedDist = Distributor::where('id', $distributor->id)->lockForUpdate()->first();
        if (! $lockedDist) {
            return 0;
        }

        $newBalance = (int) $lockedDist->reward_points_balance + $points;
        $lockedDist->forceFill(['reward_points_balance' => $newBalance])->save();

        RewardTransaction::create([
            'audience' => RewardAudience::DISTRIBUTOR,
            'distributor_id' => $lockedDist->id,
            'type' => 'credit',
            'source' => RewardSource::DISTRIBUTOR_PURCHASE,
            'points' => $points,
            'balance_after' => $newBalance,
            'pack_weight_grams' => $rule->weight_grams,
            'quantity' => $quantity,
            'reference_type' => ProductVariant::class,
            'reference_id' => (string) $variant->id,
            'description' => "Purchase Points: +{$points} pts ({$quantity} × {$rule->pack_label})" . ($notes ? " — {$notes}" : ''),
            'actor_id' => $actor->id,
            'created_at' => now(),
        ]);

        return $points;
    }

    /**
     * Reverse Distributor PURCHASE points when Admin recalls stock from a distributor.
     */
    public function reverseForDistributorRecall(
        Distributor $distributor,
        ProductVariant $variant,
        int $quantity,
        User $actor,
        ?string $notes = null,
    ): int {
        if ($quantity <= 0) {
            return 0;
        }

        $rule = $this->resolvePackRule($variant->weight_grams, $variant->option_label ?: $variant->product?->name);
        if (! $rule || $rule->distributor_purchase_points <= 0) {
            return 0;
        }

        $lockedDist = Distributor::where('id', $distributor->id)->lockForUpdate()->first();
        if (! $lockedDist) {
            return 0;
        }

        $deduct = min((int) $lockedDist->reward_points_balance, $rule->distributor_purchase_points * $quantity);
        if ($deduct <= 0) {
            return 0;
        }

        $newBalance = max(0, (int) $lockedDist->reward_points_balance - $deduct);
        $lockedDist->forceFill(['reward_points_balance' => $newBalance])->save();

        RewardTransaction::create([
            'audience' => RewardAudience::DISTRIBUTOR,
            'distributor_id' => $lockedDist->id,
            'type' => 'debit',
            'source' => RewardSource::STOCK_RECALL_REVERSAL,
            'points' => $deduct,
            'balance_after' => $newBalance,
            'pack_weight_grams' => $rule->weight_grams,
            'quantity' => $quantity,
            'reference_type' => ProductVariant::class,
            'reference_id' => (string) $variant->id,
            'description' => "Stock Recall Reversal: -{$deduct} pts ({$quantity} × {$rule->pack_label})" . ($notes ? " — {$notes}" : ''),
            'actor_id' => $actor->id,
            'created_at' => now(),
        ]);

        return $deduct;
    }

    /**
     * Award Distributor SALE Business Points when a distributor logs a sale (bulk or QR Scan & Sell).
     */
    public function awardForDistributorSale(DistributorSale $sale, User $actor): int
    {
        $sale->loadMissing(['items.variant']);

        $totalPoints = 0;
        $totalPacks = 0;
        foreach ($sale->items as $item) {
            $rule = $this->resolvePackRule(
                $item->variant?->weight_grams,
                $item->variant_label ?: $item->product_name
            );
            if ($rule && $rule->distributor_sale_points > 0) {
                $totalPoints += $rule->distributor_sale_points * max(1, (int) $item->quantity);
                $totalPacks += max(1, (int) $item->quantity);
            }
        }

        if ($totalPoints <= 0) {
            return 0;
        }

        $lockedDist = Distributor::where('id', $sale->distributor_id)->lockForUpdate()->first();
        if (! $lockedDist) {
            return 0;
        }

        $newBalance = (int) $lockedDist->reward_points_balance + $totalPoints;
        $lockedDist->forceFill(['reward_points_balance' => $newBalance])->save();

        RewardTransaction::create([
            'audience' => RewardAudience::DISTRIBUTOR,
            'distributor_id' => $lockedDist->id,
            'type' => 'credit',
            'source' => RewardSource::DISTRIBUTOR_SALE,
            'points' => $totalPoints,
            'balance_after' => $newBalance,
            'quantity' => $totalPacks,
            'reference_type' => DistributorSale::class,
            'reference_id' => (string) $sale->id,
            'description' => "Sale Points: +{$totalPoints} pts for Receipt {$sale->sale_number} ({$totalPacks} pack" . ($totalPacks === 1 ? '' : 's') . ')',
            'actor_id' => $actor->id,
            'created_at' => now(),
        ]);

        return $totalPoints;
    }

    /**
     * Reverse Distributor SALE points when Admin approves a sale void.
     */
    public function reverseForDistributorVoid(DistributorSale $sale, User $admin): int
    {
        $originalTx = RewardTransaction::where('audience', RewardAudience::DISTRIBUTOR->value)
            ->where('source', RewardSource::DISTRIBUTOR_SALE->value)
            ->where('reference_type', DistributorSale::class)
            ->where('reference_id', (string) $sale->id)
            ->first();

        if (! $originalTx || $originalTx->points <= 0) {
            return 0;
        }

        $lockedDist = Distributor::where('id', $sale->distributor_id)->lockForUpdate()->first();
        if (! $lockedDist) {
            return 0;
        }

        $deduct = min((int) $lockedDist->reward_points_balance, (int) $originalTx->points);
        if ($deduct <= 0) {
            return 0;
        }

        $newBalance = max(0, (int) $lockedDist->reward_points_balance - $deduct);
        $lockedDist->forceFill(['reward_points_balance' => $newBalance])->save();

        RewardTransaction::create([
            'audience' => RewardAudience::DISTRIBUTOR,
            'distributor_id' => $lockedDist->id,
            'type' => 'debit',
            'source' => RewardSource::VOID_REVERSAL,
            'points' => $deduct,
            'balance_after' => $newBalance,
            'quantity' => $originalTx->quantity,
            'reference_type' => DistributorSale::class,
            'reference_id' => (string) $sale->id,
            'description' => "Voided Sale Reversal: -{$deduct} pts for Receipt {$sale->sale_number}",
            'actor_id' => $admin->id,
            'created_at' => now(),
        ]);

        return $deduct;
    }

    /**
     * Redeem a Premium Gift for either a Customer or a Distributor (atomic point deduction + stock check).
     *
     * @param  array{recipient_name: string, recipient_phone: string, line_1: string, city: string, state?: string|null, pincode: string}  $delivery
     */
    public function redeemGift(
        RewardAudience $audience,
        RewardGift $gift,
        array $delivery,
        ?User $customer = null,
        ?Distributor $distributor = null,
        ?User $actor = null,
    ): RewardRedemption {
        if ($gift->audience !== $audience) {
            throw new InvalidArgumentException("This gift is exclusively for {$gift->audience->label()} members.");
        }

        return DB::transaction(function () use ($audience, $gift, $delivery, $customer, $distributor, $actor): RewardRedemption {
            $lockedGift = RewardGift::where('id', $gift->id)->lockForUpdate()->firstOrFail();

            if (! $lockedGift->is_active || ! $lockedGift->isInStock()) {
                throw new InvalidArgumentException("{$lockedGift->title} is currently out of stock or unavailable.");
            }

            $cost = (int) $lockedGift->points_required;

            if ($audience === RewardAudience::CUSTOMER) {
                if (! $customer) {
                    throw new InvalidArgumentException('Customer account is required.');
                }
                $lockedUser = User::where('id', $customer->id)->lockForUpdate()->firstOrFail();
                if ((int) $lockedUser->reward_points_balance < $cost) {
                    $shortfall = $cost - (int) $lockedUser->reward_points_balance;
                    throw new InvalidArgumentException(
                        "Insufficient reward points for {$lockedGift->title}. You need " . number_format($shortfall) . ' more points.'
                    );
                }
                $newBalance = (int) $lockedUser->reward_points_balance - $cost;
                $lockedUser->forceFill(['reward_points_balance' => $newBalance])->save();
            } else {
                if (! $distributor) {
                    throw new InvalidArgumentException('Distributor account is required.');
                }
                $lockedDist = Distributor::where('id', $distributor->id)->lockForUpdate()->firstOrFail();
                if ((int) $lockedDist->reward_points_balance < $cost) {
                    $shortfall = $cost - (int) $lockedDist->reward_points_balance;
                    throw new InvalidArgumentException(
                        "Insufficient business points for {$lockedGift->title}. You need " . number_format($shortfall) . ' more points.'
                    );
                }
                $newBalance = (int) $lockedDist->reward_points_balance - $cost;
                $lockedDist->forceFill(['reward_points_balance' => $newBalance])->save();
            }

            if ($lockedGift->stock_quantity !== null) {
                $lockedGift->decrement('stock_quantity');
            }

            $redemption = RewardRedemption::create([
                'redemption_number' => RewardRedemption::generateNumber(),
                'audience' => $audience,
                'user_id' => $customer?->id,
                'distributor_id' => $distributor?->id,
                'reward_gift_id' => $lockedGift->id,
                'gift_title_snapshot' => $lockedGift->title,
                'points_spent' => $cost,
                'estimated_value_inr' => (float) $lockedGift->estimated_value_inr,
                'status' => RewardRedemptionStatus::PENDING,
                'recipient_name' => trim((string) ($delivery['recipient_name'] ?? $customer?->name ?? $distributor?->name ?? 'Recipient')),
                'recipient_phone' => trim((string) ($delivery['recipient_phone'] ?? $customer?->phone ?? $distributor?->phone ?? '')),
                'delivery_address' => [
                    'line_1' => trim((string) ($delivery['line_1'] ?? '')),
                    'city' => trim((string) ($delivery['city'] ?? '')),
                    'state' => trim((string) ($delivery['state'] ?? 'India')),
                    'pincode' => trim((string) ($delivery['pincode'] ?? '')),
                ],
            ]);

            RewardTransaction::create([
                'audience' => $audience,
                'user_id' => $audience === RewardAudience::CUSTOMER ? $customer?->id : null,
                'distributor_id' => $audience === RewardAudience::DISTRIBUTOR ? $distributor?->id : null,
                'type' => 'debit',
                'source' => RewardSource::GIFT_REDEMPTION,
                'points' => $cost,
                'balance_after' => $newBalance,
                'quantity' => 1,
                'reference_type' => RewardRedemption::class,
                'reference_id' => $redemption->redemption_number,
                'description' => "Redeemed {$lockedGift->title} ({$redemption->redemption_number})",
                'actor_id' => $actor?->id ?? $customer?->id,
                'created_at' => now(),
            ]);

            return $redemption->fresh(['gift']);
        });
    }

    /**
     * Admin updates a Gift Redemption lifecycle (Approve / Dispatch / Deliver / Reject with automatic point refund).
     *
     * @param  array{courier_name?: string|null, tracking_number?: string|null, tracking_url?: string|null, admin_notes?: string|null}  $meta
     */
    public function updateRedemptionStatus(
        RewardRedemption $redemption,
        RewardRedemptionStatus $newStatus,
        User $admin,
        array $meta = [],
    ): RewardRedemption {
        return DB::transaction(function () use ($redemption, $newStatus, $admin, $meta): RewardRedemption {
            $locked = RewardRedemption::where('id', $redemption->id)->lockForUpdate()->firstOrFail();
            $wasRefunded = in_array($locked->status, [RewardRedemptionStatus::REJECTED, RewardRedemptionStatus::CANCELLED], true);
            $isRefundingNow = in_array($newStatus, [RewardRedemptionStatus::REJECTED, RewardRedemptionStatus::CANCELLED], true);

            $updates = [
                'status' => $newStatus,
                'processed_by_user_id' => $admin->id,
            ];

            if (array_key_exists('courier_name', $meta)) {
                $updates['courier_name'] = $meta['courier_name'];
            }
            if (array_key_exists('tracking_number', $meta)) {
                $updates['tracking_number'] = $meta['tracking_number'];
            }
            if (array_key_exists('tracking_url', $meta)) {
                $updates['tracking_url'] = $meta['tracking_url'];
            }
            if (filled($meta['admin_notes'] ?? null)) {
                $updates['admin_notes'] = trim((string) $meta['admin_notes']);
            }

            if ($newStatus === RewardRedemptionStatus::APPROVED) {
                $updates['approved_at'] = $locked->approved_at ?? now();
            } elseif ($newStatus === RewardRedemptionStatus::DISPATCHED) {
                $updates['approved_at'] = $locked->approved_at ?? now();
                $updates['dispatched_at'] = now();
            } elseif ($newStatus === RewardRedemptionStatus::DELIVERED) {
                $updates['delivered_at'] = now();
            } elseif ($isRefundingNow) {
                $updates['rejected_at'] = now();
            }

            $locked->update($updates);

            // Refund points & restore gift stock atomically when rejecting/cancelling
            if ($isRefundingNow && ! $wasRefunded) {
                $refundPoints = (int) $locked->points_spent;

                if ($locked->audience === RewardAudience::CUSTOMER && $locked->user_id) {
                    $u = User::where('id', $locked->user_id)->lockForUpdate()->first();
                    if ($u) {
                        $newBal = (int) $u->reward_points_balance + $refundPoints;
                        $u->forceFill(['reward_points_balance' => $newBal])->save();
                        RewardTransaction::create([
                            'audience' => RewardAudience::CUSTOMER,
                            'user_id' => $u->id,
                            'type' => 'credit',
                            'source' => RewardSource::REDEMPTION_REFUND,
                            'points' => $refundPoints,
                            'balance_after' => $newBal,
                            'reference_type' => RewardRedemption::class,
                            'reference_id' => $locked->redemption_number,
                            'description' => "Points Refunded for {$locked->gift_title_snapshot} ({$locked->redemption_number})",
                            'actor_id' => $admin->id,
                            'created_at' => now(),
                        ]);
                    }
                } elseif ($locked->audience === RewardAudience::DISTRIBUTOR && $locked->distributor_id) {
                    $d = Distributor::where('id', $locked->distributor_id)->lockForUpdate()->first();
                    if ($d) {
                        $newBal = (int) $d->reward_points_balance + $refundPoints;
                        $d->forceFill(['reward_points_balance' => $newBal])->save();
                        RewardTransaction::create([
                            'audience' => RewardAudience::DISTRIBUTOR,
                            'distributor_id' => $d->id,
                            'type' => 'credit',
                            'source' => RewardSource::REDEMPTION_REFUND,
                            'points' => $refundPoints,
                            'balance_after' => $newBal,
                            'reference_type' => RewardRedemption::class,
                            'reference_id' => $locked->redemption_number,
                            'description' => "Points Refunded for {$locked->gift_title_snapshot} ({$locked->redemption_number})",
                            'actor_id' => $admin->id,
                            'created_at' => now(),
                        ]);
                    }
                }

                if ($locked->reward_gift_id) {
                    $g = RewardGift::where('id', $locked->reward_gift_id)->lockForUpdate()->first();
                    if ($g && $g->stock_quantity !== null) {
                        $g->increment('stock_quantity');
                    }
                }
            }

            return $locked->fresh();
        });
    }

    /**
     * Manual Admin points credit/debit adjustment for any Customer or Distributor.
     */
    public function adjustPoints(
        RewardAudience $audience,
        string $type,
        int $points,
        string $description,
        User $admin,
        ?User $customer = null,
        ?Distributor $distributor = null,
    ): RewardTransaction {
        if ($points <= 0) {
            throw new InvalidArgumentException('Points must be greater than zero.');
        }

        return DB::transaction(function () use ($audience, $type, $points, $description, $admin, $customer, $distributor): RewardTransaction {
            if ($audience === RewardAudience::CUSTOMER) {
                $locked = User::where('id', $customer?->id)->lockForUpdate()->firstOrFail();
                $newBal = $type === 'credit'
                    ? (int) $locked->reward_points_balance + $points
                    : max(0, (int) $locked->reward_points_balance - $points);
                $locked->forceFill(['reward_points_balance' => $newBal])->save();

                return RewardTransaction::create([
                    'audience' => RewardAudience::CUSTOMER,
                    'user_id' => $locked->id,
                    'type' => $type,
                    'source' => RewardSource::ADMIN_ADJUSTMENT,
                    'points' => $points,
                    'balance_after' => $newBal,
                    'description' => trim($description),
                    'actor_id' => $admin->id,
                    'created_at' => now(),
                ]);
            }

            $locked = Distributor::where('id', $distributor?->id)->lockForUpdate()->firstOrFail();
            $newBal = $type === 'credit'
                ? (int) $locked->reward_points_balance + $points
                : max(0, (int) $locked->reward_points_balance - $points);
            $locked->forceFill(['reward_points_balance' => $newBal])->save();

            return RewardTransaction::create([
                'audience' => RewardAudience::DISTRIBUTOR,
                'distributor_id' => $locked->id,
                'type' => $type,
                'source' => RewardSource::ADMIN_ADJUSTMENT,
                'points' => $points,
                'balance_after' => $newBal,
                'description' => trim($description),
                'actor_id' => $admin->id,
                'created_at' => now(),
            ]);
        });
    }
}

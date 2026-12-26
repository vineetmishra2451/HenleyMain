<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Hero Wallet Banner --}}
        <div class="rounded-2xl border border-emerald-800/30 bg-gradient-to-br from-[#0F3D2E] via-[#154A38] to-[#0B2D22] p-6 text-white shadow-lg">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                <div class="space-y-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-400/20 px-3 py-1 text-[11px] font-semibold uppercase tracking-widest text-amber-200 border border-amber-300/30">
                        ✦ Henley Family Rewards · Distributor Tier
                    </span>
                    <h2 class="text-2xl sm:text-3xl font-bold tracking-tight">
                        Buy &amp; Sell Henley — Earn Business Points on Both!
                    </h2>
                    <p class="text-sm text-emerald-100/80 max-w-2xl">
                        1 Business Point = ₹0.06 Reward Value · Earn automatically when stock is assigned to your store AND again every time you log a pack sale.
                    </p>
                </div>

                <div class="grid grid-cols-3 gap-3 shrink-0">
                    <div class="rounded-xl bg-white/10 backdrop-blur px-4 py-3 text-center border border-white/15">
                        <div class="text-[11px] uppercase tracking-wider text-amber-200">Wallet Balance</div>
                        <div class="text-2xl font-extrabold text-white mt-0.5">{{ number_format($balance) }}</div>
                        <div class="text-[11px] text-emerald-100">pts (≈ ₹{{ number_format($rupeeValue, 2) }})</div>
                    </div>
                    <div class="rounded-xl bg-white/10 backdrop-blur px-4 py-3 text-center border border-white/15">
                        <div class="text-[11px] uppercase tracking-wider text-emerald-200">Purchase Pts</div>
                        <div class="text-xl font-bold text-white mt-0.5">{{ number_format($purchasePoints) }}</div>
                        <div class="text-[11px] text-emerald-100">Stock Received</div>
                    </div>
                    <div class="rounded-xl bg-white/10 backdrop-blur px-4 py-3 text-center border border-white/15">
                        <div class="text-[11px] uppercase tracking-wider text-emerald-200">Sale Pts</div>
                        <div class="text-xl font-bold text-white mt-0.5">{{ number_format($salePoints) }}</div>
                        <div class="text-[11px] text-emerald-100">Packs Sold</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Business Points Per Pack + Premium Gifts Grid --}}
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            {{-- Left: Business Points Per Pack --}}
            <div class="xl:col-span-4 rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">Business Points (Per Pack)</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 mb-4">
                    Earn on Purchase (stock assigned) + Sale (sold to buyer).
                </p>

                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left border-collapse">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400 uppercase text-[10px]">
                                <th class="py-2 pr-2">Tea Pack</th>
                                <th class="py-2 px-2 text-right">Purchase</th>
                                <th class="py-2 px-2 text-right">Sale</th>
                                <th class="py-2 pl-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($packRules as $rule)
                                <tr>
                                    <td class="py-2.5 pr-2 font-bold text-gray-900 dark:text-white">{{ $rule->pack_label }}</td>
                                    <td class="py-2.5 px-2 text-right text-gray-700 dark:text-gray-300">+{{ $rule->distributor_purchase_points }}</td>
                                    <td class="py-2.5 px-2 text-right text-gray-700 dark:text-gray-300">+{{ $rule->distributor_sale_points }}</td>
                                    <td class="py-2.5 pl-2 text-right font-bold text-emerald-600 dark:text-emerald-400">{{ $rule->distributor_purchase_points + $rule->distributor_sale_points }} pts</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Right: Milestone Gifts Catalog --}}
            <div class="xl:col-span-8 rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">Redeem Premium Distributor Gifts</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">More big milestones — Activa, Bullet, Swift, Scorpio &amp; seasonal awards managed by Henley.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach ($gifts as $gift)
                        @php
                            $pct = $gift->points_required > 0 ? min(100, (int) round(($balance / $gift->points_required) * 100)) : 0;
                            $eligible = $balance >= $gift->points_required && $gift->isInStock();
                        @endphp
                        <div class="rounded-xl border {{ $eligible ? 'border-emerald-500/40 bg-emerald-50/40 dark:bg-emerald-950/20' : 'border-gray-200 dark:border-gray-800 bg-gray-50/60 dark:bg-gray-800/40' }} p-4 flex flex-col justify-between gap-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <div class="h-11 w-11 rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 flex items-center justify-center text-2xl shrink-0">
                                        {{ $gift->icon_emoji ?: '🎁' }}
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-gray-900 dark:text-white">{{ $gift->title }}</h4>
                                        <p class="text-xs font-semibold text-amber-700 dark:text-amber-400">
                                            {{ number_format($gift->points_required) }} Points · ₹{{ number_format((float) $gift->estimated_value_inr, 0) }}
                                        </p>
                                    </div>
                                </div>
                                @if ($eligible)
                                    <span class="rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:text-emerald-300">Eligible</span>
                                @endif
                            </div>

                            <div class="space-y-1">
                                <div class="flex justify-between text-[11px] text-gray-500 dark:text-gray-400">
                                    <span>Progress: {{ $pct }}%</span>
                                    @if (! $eligible)
                                        <span>{{ number_format(max(0, $gift->points_required - $balance)) }} pts needed</span>
                                    @else
                                        <span class="text-emerald-600 dark:text-emerald-400 font-semibold">Ready to claim!</span>
                                    @endif
                                </div>
                                <div class="h-2 w-full rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                                    <div class="h-full rounded-full {{ $eligible ? 'bg-emerald-500' : 'bg-[#4B1421]' }}" style="width: {{ $pct }}%"></div>
                                </div>
                            </div>

                            <div class="pt-1">
                                @if ($eligible)
                                    <button
                                        type="button"
                                        wire:click="mountAction('redeemGift', { gift_id: {{ $gift->id }} })"
                                        class="w-full rounded-lg bg-[#0F3D2E] hover:bg-[#154A38] px-3 py-2 text-xs font-semibold text-white transition cursor-pointer"
                                    >
                                        Redeem {{ $gift->title }} →
                                    </button>
                                @else
                                    <button type="button" disabled class="w-full rounded-lg bg-gray-200 dark:bg-gray-800 px-3 py-2 text-xs font-medium text-gray-500 dark:text-gray-400 cursor-not-allowed">
                                        Keep Earning ({{ $pct }}%)
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Redemptions & Ledger --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <h3 class="text-base font-bold text-gray-900 dark:text-white mb-3">Gift Delivery &amp; Redemptions</h3>
                @if ($redemptions->isEmpty())
                    <p class="text-xs text-gray-500 dark:text-gray-400 py-6 text-center">No gifts redeemed yet. Reach 6,000 points to claim your first milestone reward!</p>
                @else
                    <div class="divide-y divide-gray-100 dark:divide-gray-800 text-xs">
                        @foreach ($redemptions as $rdm)
                            <div class="py-3 flex items-center justify-between gap-2">
                                <div>
                                    <p class="font-bold text-gray-900 dark:text-white">{{ $rdm->gift_title_snapshot }}</p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        {{ $rdm->redemption_number }} · {{ number_format($rdm->points_spent) }} pts · {{ $rdm->created_at?->format('d M Y') }}
                                    </p>
                                    @if ($rdm->tracking_number)
                                        <p class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-0.5">
                                            {{ $rdm->courier_name }} · Tracking: {{ $rdm->tracking_number }}
                                        </p>
                                    @endif
                                </div>
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-semibold bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 shrink-0">
                                    {{ $rdm->status->label() }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                <h3 class="text-base font-bold text-gray-900 dark:text-white mb-3">Recent Business Points Ledger</h3>
                @if ($transactions->isEmpty())
                    <p class="text-xs text-gray-500 dark:text-gray-400 py-6 text-center">No points transactions yet. Points credit automatically on stock assignments &amp; logged sales.</p>
                @else
                    <div class="divide-y divide-gray-100 dark:divide-gray-800 text-xs">
                        @foreach ($transactions as $tx)
                            <div class="py-2.5 flex items-center justify-between gap-2">
                                <div>
                                    <p class="font-medium text-gray-900 dark:text-white">{{ $tx->description }}</p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ $tx->created_at?->format('d M Y, h:i A') }} · Bal: {{ number_format($tx->balance_after) }} pts</p>
                                </div>
                                <span class="font-mono font-bold {{ $tx->type === 'credit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }} shrink-0">
                                    {{ $tx->type === 'credit' ? '+' : '-' }}{{ number_format($tx->points) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>

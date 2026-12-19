<x-filament-widgets::widget>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- 1. Shiprocket Delivery Management Card --}}
        <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 flex flex-col justify-between gap-4 shadow-sm">
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Delivery Management
                        </p>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white mt-0.5">
                            Shiprocket Logistics
                        </h3>
                    </div>
                    @if ($shiprocketConfigured)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            Connected
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-700 dark:text-amber-300 border border-amber-500/20">
                            <span class="h-2 w-2 rounded-full bg-amber-500"></span>
                            Setup Needed
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-4 gap-2 pt-1">
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $shiprocketStats['pending'] }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Pending</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-blue-600 dark:text-blue-400">{{ $shiprocketStats['in_transit'] }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Transit</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-amber-600 dark:text-amber-400">{{ $shiprocketStats['out_for_delivery'] }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">OFD</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ $shiprocketStats['delivered'] }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Delivered</div>
                    </div>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Pickup Hub: <span class="font-medium text-gray-700 dark:text-gray-200">{{ $shiprocketPickup }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-gray-100 dark:border-gray-800">
                <a href="{{ $deliveriesUrl }}" class="inline-flex items-center justify-center rounded-lg bg-[#4B1421] px-3 py-1.5 text-xs font-semibold text-white hover:opacity-90 transition">
                    Manage Deliveries →
                </a>
                <a href="{{ $settingsUrl }}" class="inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                    Shiprocket Settings
                </a>
            </div>
        </div>

        {{-- 2. Amazon India Seller Central Card --}}
        @php
            $amzStatus = $amazon?->status?->value ?? 'disconnected';
            $amzConnected = $amzStatus === 'connected';
        @endphp
        <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 flex flex-col justify-between gap-4 shadow-sm">
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Marketplace Channel
                        </p>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white mt-0.5">
                            Amazon India (SP-API)
                        </h3>
                    </div>
                    @if ($amzConnected)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            Connected
                        </span>
                    @elseif ($amzStatus === 'error')
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-500/10 px-2.5 py-1 text-xs font-semibold text-red-700 dark:text-red-300 border border-red-500/20">
                            <span class="h-2 w-2 rounded-full bg-red-500"></span>
                            Error
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-500/10 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:text-gray-300 border border-gray-500/20">
                            <span class="h-2 w-2 rounded-full bg-gray-400"></span>
                            Disconnected
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-3 gap-2 pt-1">
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $amazon?->orders_synced_count ?? 0 }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Orders</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-amber-600 dark:text-amber-400">{{ $amazon?->pending_dispatch_count ?? 0 }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">To Ship</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-sm font-bold text-gray-900 dark:text-white leading-7">₹{{ number_format((float) ($amazon?->revenue_synced ?? 0), 0) }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Revenue</div>
                    </div>
                </div>

                <div class="text-xs text-gray-500 dark:text-gray-400 space-y-0.5">
                    @if ($amazon?->seller_id)
                        <p>Seller ID: <span class="font-mono text-gray-700 dark:text-gray-200">{{ $amazon->seller_id }}</span></p>
                    @endif
                    <p>
                        Last Sync:
                        <span class="text-gray-700 dark:text-gray-200">{{ $amazon?->last_synced_at ? $amazon->last_synced_at->diffForHumans() : 'Never' }}</span>
                    </p>
                    @if ($amazon?->last_error)
                        <p class="text-red-600 dark:text-red-400 truncate" title="{{ $amazon->last_error }}">{{ $amazon->last_error }}</p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-gray-100 dark:border-gray-800">
                {{ $this->connectAmazonAction }}
                @if ($amzConnected)
                    {{ $this->syncAmazonAction }}
                    {{ $this->disconnectAmazonAction }}
                @endif
                <a href="{{ $marketplaceOrdersUrl }}" class="ml-auto text-xs font-medium text-gray-600 dark:text-gray-300 hover:underline">
                    Orders →
                </a>
            </div>
        </div>

        {{-- 3. Flipkart Seller Hub Card --}}
        @php
            $fkStatus = $flipkart?->status?->value ?? 'disconnected';
            $fkConnected = $fkStatus === 'connected';
        @endphp
        <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 flex flex-col justify-between gap-4 shadow-sm">
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Marketplace Channel
                        </p>
                        <h3 class="text-base font-bold text-gray-900 dark:text-white mt-0.5">
                            Flipkart Seller Hub
                        </h3>
                    </div>
                    @if ($fkConnected)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            Connected
                        </span>
                    @elseif ($fkStatus === 'error')
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-500/10 px-2.5 py-1 text-xs font-semibold text-red-700 dark:text-red-300 border border-red-500/20">
                            <span class="h-2 w-2 rounded-full bg-red-500"></span>
                            Error
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-gray-500/10 px-2.5 py-1 text-xs font-semibold text-gray-600 dark:text-gray-300 border border-gray-500/20">
                            <span class="h-2 w-2 rounded-full bg-gray-400"></span>
                            Disconnected
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-3 gap-2 pt-1">
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-gray-900 dark:text-white">{{ $flipkart?->orders_synced_count ?? 0 }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Orders</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-lg font-bold text-blue-600 dark:text-blue-400">{{ $flipkart?->pending_dispatch_count ?? 0 }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">To Ship</div>
                    </div>
                    <div class="rounded-lg bg-gray-50 dark:bg-gray-800/70 p-2 text-center">
                        <div class="text-sm font-bold text-gray-900 dark:text-white leading-7">₹{{ number_format((float) ($flipkart?->revenue_synced ?? 0), 0) }}</div>
                        <div class="text-[10px] text-gray-500 dark:text-gray-400">Revenue</div>
                    </div>
                </div>

                <div class="text-xs text-gray-500 dark:text-gray-400 space-y-0.5">
                    @if ($flipkart?->seller_id)
                        <p>Seller ID: <span class="font-mono text-gray-700 dark:text-gray-200">{{ $flipkart->seller_id }}</span></p>
                    @endif
                    <p>
                        Last Sync:
                        <span class="text-gray-700 dark:text-gray-200">{{ $flipkart?->last_synced_at ? $flipkart->last_synced_at->diffForHumans() : 'Never' }}</span>
                    </p>
                    @if ($flipkart?->last_error)
                        <p class="text-red-600 dark:text-red-400 truncate" title="{{ $flipkart->last_error }}">{{ $flipkart->last_error }}</p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-gray-100 dark:border-gray-800">
                {{ $this->connectFlipkartAction }}
                @if ($fkConnected)
                    {{ $this->syncFlipkartAction }}
                    {{ $this->disconnectFlipkartAction }}
                @endif
                <a href="{{ $marketplaceOrdersUrl }}" class="ml-auto text-xs font-medium text-gray-600 dark:text-gray-300 hover:underline">
                    Orders →
                </a>
            </div>
        </div>
    </div>

    <x-filament-actions::modals />
</x-filament-widgets::widget>

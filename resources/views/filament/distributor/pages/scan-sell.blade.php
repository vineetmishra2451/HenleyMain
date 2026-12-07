<x-filament-panels::page>
    <div
        x-data="{
            cameraActive: false,
            cameraStarting: false,
            cameraError: null,
            scanner: null,
            async startCamera() {
                this.cameraError = null;
                if (!window.HenleyUnitQr) {
                    this.cameraError = 'QR scanner module is loading — try again in a moment or type the code below.';
                    return;
                }
                // Make the viewport container visible BEFORE Html5Qrcode measures its width!
                this.cameraActive = true;
                this.cameraStarting = true;
                await this.$nextTick();
                await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

                try {
                    this.scanner = window.HenleyUnitQr.createScanner('henley-qr-reader', (decodedText) => {
                        $wire.addScannedCode(decodedText);
                    });
                    await this.scanner.start();
                    this.cameraStarting = false;
                } catch (err) {
                    this.cameraStarting = false;
                    this.cameraActive = false;
                    this.cameraError = 'Could not start camera (' + (err?.message || 'permission denied') + '). You can still use Scan Photo or type/USB-scan codes below.';
                }
            },
            async stopCamera() {
                if (this.scanner) {
                    await this.scanner.stop();
                }
                this.cameraStarting = false;
                this.cameraActive = false;
            },
            async scanPhoto(event) {
                this.cameraError = null;
                const file = event.target.files?.[0];
                event.target.value = '';
                if (!file || !window.HenleyUnitQr) return;
                try {
                    const helper = this.scanner || window.HenleyUnitQr.createScanner('henley-qr-reader', (decodedText) => {
                        $wire.addScannedCode(decodedText);
                    });
                    await helper.scanImageFile(file);
                } catch (err) {
                    this.cameraError = 'No QR code detected in that image. Try closer lighting or type the HNL-XXXX-YYYY code below.';
                }
            }
        }"
        x-on:beforeunload.window="stopCamera()"
        class="grid grid-cols-1 lg:grid-cols-12 gap-6"
    >
        <!-- Left Column: Camera Scanner & Manual Entry -->
        <div class="lg:col-span-5 space-y-6">
            <x-filament::section>
                <x-slot name="heading">1. Scan QR Code or Enter Piece Code</x-slot>
                <x-slot name="description">Use your phone camera, a USB barcode scanner, or type the HNL-XXXX-YYYY code printed on the tin.</x-slot>

                <div class="space-y-4">
                    <!-- Camera Controls -->
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            x-show="!cameraActive"
                            @click="startCamera()"
                            class="inline-flex items-center gap-x-2 px-4 py-2 text-sm font-semibold rounded-lg bg-[#4B1421] dark:bg-[#6E1F32] text-white hover:bg-[#380e18] transition"
                        >
                            <x-heroicon-m-camera style="width: 16px; height: 16px; flex-shrink: 0;" />
                            <span>Start Camera Scanner</span>
                        </button>
                        <button
                            type="button"
                            x-show="cameraActive"
                            x-cloak
                            @click="stopCamera()"
                            class="inline-flex items-center gap-x-2 px-4 py-2 text-sm font-semibold rounded-lg bg-rose-600 text-white hover:bg-rose-700 transition"
                        >
                            <x-heroicon-m-stop-circle style="width: 16px; height: 16px; flex-shrink: 0;" />
                            <span x-text="cameraStarting ? 'Starting Camera...' : 'Stop Camera'"></span>
                        </button>

                        <label class="inline-flex items-center gap-x-1.5 px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer transition">
                            <x-heroicon-m-photo style="width: 15px; height: 15px; flex-shrink: 0;" />
                            <span>Scan Photo</span>
                            <input type="file" accept="image/*" capture="environment" class="hidden" @change="scanPhoto($event)" />
                        </label>
                    </div>

                    <div
                        wire:ignore
                        x-show="cameraActive"
                        x-cloak
                        class="w-full overflow-hidden rounded-xl border border-gray-200 dark:border-gray-800 bg-black"
                        style="min-height: 280px;"
                    >
                        <div id="henley-qr-reader" style="width: 100%; min-height: 280px;"></div>
                    </div>

                    <div x-show="cameraError" x-cloak class="rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-xs text-amber-800 dark:text-amber-300" x-text="cameraError"></div>

                    <!-- Manual / USB Barcode Gun Entry -->
                    <form wire:submit.prevent="addManualCode" class="flex items-center gap-2 pt-2 border-t border-gray-200 dark:border-gray-800">
                        <input
                            type="text"
                            wire:model="manualCode"
                            placeholder="Scan or type e.g. HNL-A7K9-M2P4"
                            autocomplete="off"
                            class="flex-1 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm font-mono uppercase text-gray-900 dark:text-white"
                        />
                        <button
                            type="submit"
                            class="inline-flex items-center gap-x-1.5 px-4 py-2 text-sm font-semibold rounded-lg bg-gray-900 dark:bg-gray-100 text-white dark:text-gray-900 hover:opacity-90 transition"
                        >
                            <span>Add</span>
                        </button>
                    </form>

                    @if($scanError)
                        <div class="rounded-lg border border-rose-300 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 px-3 py-2.5 text-xs font-medium text-rose-700 dark:text-rose-300">
                            {{ $scanError }}
                        </div>
                    @endif

                    @if($scanSuccess)
                        <div class="rounded-lg border border-emerald-300 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/40 px-3 py-2.5 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                            {{ $scanSuccess }}
                        </div>
                    @endif
                </div>
            </x-filament::section>
        </div>

        <!-- Right Column: Scanned Pieces Cart & Checkout -->
        <div class="lg:col-span-7 space-y-6">
            <x-filament::section>
                <x-slot name="heading">
                    <div class="flex items-center justify-between gap-2">
                        <span>2. Scanned Pieces ({{ count($cart) }})</span>
                        @if(count($cart) > 0)
                            <button type="button" wire:click="clearCart" class="text-xs font-medium text-rose-600 dark:text-rose-400 hover:underline">
                                Clear All
                            </button>
                        @endif
                    </div>
                </x-slot>

                @if(empty($cart))
                    <div class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                        No pieces scanned yet. Start the camera scanner or type a piece code on the left to add items.
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach($cart as $idx => $item)
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-xl border border-gray-200 dark:border-gray-800 bg-gray-50/70 dark:bg-gray-900/60 p-3.5">
                                <div class="min-w-0">
                                    <div class="flex items-center flex-wrap gap-2">
                                        <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-[#4B1421]/10 dark:bg-[#E6C687]/15 text-[#4B1421] dark:text-[#E6C687]">
                                            {{ $item['unit_code'] }}
                                        </span>
                                        @if($item['batch_code'])
                                            <span class="font-mono text-[11px] text-gray-500 dark:text-gray-400">{{ $item['batch_code'] }}</span>
                                        @endif
                                    </div>
                                    <div class="mt-1 text-sm font-semibold text-gray-900 dark:text-white truncate">
                                        {{ $item['product_name'] }}
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">
                                        {{ $item['variant_label'] }} · MRP ₹{{ number_format($item['mrp_price'], 2) }}
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <div>
                                        <label class="block text-[10px] uppercase tracking-wider text-gray-500 dark:text-gray-400">Selling Price (₹)</label>
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            wire:model.live="cart.{{ $idx }}.unit_price"
                                            class="w-28 rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-2.5 py-1.5 text-sm font-semibold text-gray-900 dark:text-white"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="removeCartItem({{ $idx }})"
                                        class="mt-4 p-2 rounded-lg text-gray-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition"
                                        title="Remove piece"
                                    >
                                        <x-heroicon-m-trash style="width: 16px; height: 16px;" />
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>

            <x-filament::section>
                <x-slot name="heading">3. Payment & Customer Details</x-slot>

                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Payment Mode</label>
                            <select
                                wire:model="paymentMode"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                            >
                                @foreach($this->getPaymentModeOptions() as $val => $label)
                                    <option value="{{ $val }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Bill Discount (₹)</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                wire:model.live="discountAmount"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">UPI / Card Ref (Optional)</label>
                            <input
                                type="text"
                                wire:model="paymentReference"
                                placeholder="e.g. UTR"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Customer Name (Optional)</label>
                            <input
                                type="text"
                                wire:model="buyerName"
                                placeholder="Walk-in Customer"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Customer Phone (Optional)</label>
                            <input
                                type="text"
                                wire:model="buyerPhone"
                                placeholder="10-digit mobile"
                                class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Notes (Optional)</label>
                        <input
                            type="text"
                            wire:model="notes"
                            placeholder="Optional note"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white"
                        />
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-4 border-t border-gray-200 dark:border-gray-800">
                        <div>
                            <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Net Total to Collect</div>
                            <div class="text-2xl font-bold font-serif text-[#4B1421] dark:text-[#E6C687]">
                                ₹{{ number_format($this->getNetTotal(), 2) }}
                            </div>
                        </div>

                        <button
                            type="button"
                            wire:click="completeSale"
                            wire:loading.attr="disabled"
                            @disabled(empty($cart))
                            class="inline-flex items-center justify-center gap-x-2 px-6 py-3 text-sm font-semibold rounded-xl bg-[#4B1421] dark:bg-[#6E1F32] text-white hover:bg-[#380e18] disabled:opacity-40 transition shadow-sm"
                        >
                            <x-heroicon-m-check-badge style="width: 18px; height: 18px; flex-shrink: 0;" />
                            <span>Complete Sale ({{ count($cart) }} {{ count($cart) === 1 ? 'Piece' : 'Pieces' }})</span>
                        </button>
                    </div>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>

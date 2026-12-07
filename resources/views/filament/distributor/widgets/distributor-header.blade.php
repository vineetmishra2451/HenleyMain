@php
    $distributor = $this->getDistributor();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex items-center flex-wrap gap-2">
                    <x-filament::badge color="success" size="sm">
                        {{ $distributor?->type?->label() ?? 'Distributor' }}
                    </x-filament::badge>
                    @if($distributor?->code)
                        <x-filament::badge color="gray" size="sm">
                            {{ $distributor->code }}
                        </x-filament::badge>
                    @endif
                    @if($distributor?->territory)
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            Territory: <strong class="text-gray-800 dark:text-gray-200">{{ $distributor->territory }}</strong>
                        </span>
                    @endif
                </div>

                <h2 class="font-serif text-2xl font-bold text-gray-900 dark:text-white">
                    {{ $distributor?->name ?? 'Henley Sales Partner' }}
                </h2>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Assigned inventory is controlled by Henley Admin. Log each sale below to automatically deduct your stock on hand.
                </p>
            </div>

            <div class="flex items-center flex-wrap gap-2.5 shrink-0">
                <x-filament::button
                    href="{{ \App\Filament\Distributor\Resources\AssignedInventory\AssignedInventoryResource::getUrl('index') }}"
                    tag="a"
                    color="gray"
                    size="sm"
                    icon="heroicon-o-cube"
                >
                    My Stock
                </x-filament::button>

                <x-filament::button
                    href="{{ \App\Filament\Distributor\Resources\Sales\SaleResource::getUrl('create') }}"
                    tag="a"
                    color="gray"
                    size="sm"
                    icon="heroicon-o-plus-circle"
                >
                    Log Sale
                </x-filament::button>

                <x-filament::button
                    href="{{ \App\Filament\Distributor\Pages\ScanSell::getUrl() }}"
                    tag="a"
                    color="primary"
                    size="sm"
                    icon="heroicon-o-qr-code"
                >
                    Scan & Sell (QR)
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

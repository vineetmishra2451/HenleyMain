@php
    $distributor = $this->getDistributor();
    $user = auth()->user();
@endphp

<x-filament-panels::page>
    <div class="space-y-6 max-w-4xl">
        <x-filament::section>
            <x-slot name="heading">Assigned Partner Profile</x-slot>
            <x-slot name="description">Profile, code, and territory are managed by Henley Admin.</x-slot>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-sm">
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Partner / Store Name</div>
                    <div class="mt-1 font-semibold text-gray-900 dark:text-white">{{ $distributor?->name ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Partner Code</div>
                    <div class="mt-1 font-mono font-semibold text-[#4B1421] dark:text-[#E6C687]">{{ $distributor?->code ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Channel Type</div>
                    <div class="mt-1 font-medium text-gray-900 dark:text-white">{{ $distributor?->type?->label() ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Territory</div>
                    <div class="mt-1 font-medium text-gray-900 dark:text-white">{{ $distributor?->territory ?: 'Not specified' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Login Email</div>
                    <div class="mt-1 font-medium text-gray-900 dark:text-white">{{ $user?->email ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">Commission / Margin</div>
                    <div class="mt-1 font-semibold text-[#4B1421] dark:text-[#E6C687]">{{ number_format((float) ($distributor?->commission_rate ?? 0), 1) }}%</div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Change Password</x-slot>
            <form wire:submit.prevent="updatePassword" class="space-y-4 max-w-md">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Current Password</label>
                    <input type="password" wire:model="currentPassword" class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white" />
                    @error('currentPassword') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">New Password</label>
                    <input type="password" wire:model="newPassword" class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white" />
                    @error('newPassword') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-1">Confirm New Password</label>
                    <input type="password" wire:model="newPasswordConfirmation" class="w-full rounded-lg border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-900 dark:text-white" />
                </div>
                <div class="pt-1">
                    <x-filament::button type="submit" color="primary" size="sm">Update Password</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section>
            <div class="flex items-center justify-between flex-wrap gap-4">
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Sign Out</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">End your current distributor portal session.</p>
                </div>
                <x-filament::button wire:click="logout" color="danger" size="sm" icon="heroicon-o-arrow-right-on-rectangle">
                    Sign Out
                </x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

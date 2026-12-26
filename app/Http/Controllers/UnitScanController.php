<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ProductUnitStatus;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\ProductUnits\ProductUnitResource;
use App\Filament\Distributor\Pages\ScanSell;
use App\Filament\Distributor\Resources\Sales\SaleResource;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\ProductUnitService;
use App\Services\RewardProgramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class UnitScanController extends Controller
{
    public function show(Request $request, string $code): RedirectResponse|View
    {
        $normalized = ProductUnit::normalizeCode($code);

        $unit = ProductUnit::withoutGlobalScopes()
            ->with(['variant.product', 'distributor', 'sale', 'batch'])
            ->where('unit_code', $normalized)
            ->first();

        if (! $unit) {
            return view('units.scan-popup', [
                'verified' => false,
                'title' => 'Unrecognized Product Code',
                'message' => "Code {$normalized} was not found in Henley's registry. Please double-check the sticker.",
                'unit' => null,
                'storefrontUrl' => env('STOREFRONT_URL', 'https://henleystore.netlify.app'),
            ]);
        }

        $user = $request->user();

        // 1. Logged-in Admin -> jump straight to full piece traceability
        if ($user instanceof User && in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            return redirect()->to(ProductUnitResource::getUrl('view', ['record' => $unit], panel: 'admin'));
        }

        // 2. Logged-in Distributor -> jump straight to 1-tap Scan & Sell (or Sale Receipt if already sold)
        if ($user instanceof User && $user->role === UserRole::DISTRIBUTOR && ! empty($user->distributor_id)) {
            if ($unit->distributor_id === $user->distributor_id && $unit->status === ProductUnitStatus::ASSIGNED) {
                return redirect()->to(ScanSell::getUrl(['code' => $unit->unit_code], panel: 'distributor'));
            }

            if ($unit->distributor_id === $user->distributor_id && $unit->status === ProductUnitStatus::SOLD && $unit->sale) {
                return redirect()->to(SaleResource::getUrl('view', ['record' => $unit->sale], panel: 'distributor'));
            }

            return view('units.scan-popup', [
                'verified' => false,
                'title' => 'Piece Not Assigned to Your Account',
                'message' => "Piece {$unit->unit_code} is currently marked {$unit->status->label()} and cannot be sold from your account.",
                'unit' => $unit,
                'storefrontUrl' => env('STOREFRONT_URL', 'https://henleystore.netlify.app'),
            ]);
        }

        // 3. Public / End Customer Scan -> record scan & silently alert Admin if distributor never logged the sale!
        $triggeredAlert = app(ProductUnitService::class)->recordCustomerScan(
            unit: $unit,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );

        if ($triggeredAlert) {
            activity('distribution')
                ->performedOn($unit)
                ->withProperties([
                    'unit_code' => $unit->unit_code,
                    'distributor_id' => $unit->distributor_id,
                    'distributor_name' => $unit->distributor?->name,
                    'ip' => $request->ip(),
                ])
                ->log("Unlogged sale alert: Customer scanned unsold piece {$unit->unit_code} held by {$unit->distributor?->name}");

            Log::warning('Henley unlogged distributor sale alert', [
                'unit_code' => $unit->unit_code,
                'distributor_id' => $unit->distributor_id,
                'distributor_name' => $unit->distributor?->name,
            ]);
        }

        $rewardService = app(RewardProgramService::class);
        $rule = $rewardService->resolvePackRule(
            $unit->variant?->weight_grams,
            $unit->variant?->option_label ?: $unit->variant?->product?->name
        );
        $claimPoints = $rule ? $rule->customer_points : 3;
        $storefrontUrl = rtrim((string) env('STOREFRONT_URL', 'https://henleystore.netlify.app'), '/');

        return view('units.scan-popup', [
            'verified' => true,
            'title' => 'Verified Genuine Henley Product',
            'message' => ($unit->variant?->product?->name ?? 'Henley Botanical')
                . ($unit->variant?->option_label ? " ({$unit->variant->option_label})" : '')
                . " · Code {$unit->unit_code}",
            'unit' => $unit,
            'storefrontUrl' => $storefrontUrl,
            'rewardPoints' => $claimPoints,
            'rewardClaimed' => $unit->reward_claimed_at !== null,
            'claimRewardUrl' => "{$storefrontUrl}/account?tab=rewards&claim_code=" . urlencode($unit->unit_code),
        ]);
    }
}

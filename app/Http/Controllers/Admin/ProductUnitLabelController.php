<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ProductUnit;
use App\Models\ProductUnitBatch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductUnitLabelController extends Controller
{
    public function print(Request $request): View
    {
        $this->authorizeAdmin($request);

        $layout = (string) $request->query('layout', 'a4-24');
        if (! in_array($layout, ['a4-24', 'a4-40', 'thermal-50x25', 'thermal-50x50'], true)) {
            $layout = 'a4-24';
        }

        [$units, $title, $csvQuery] = $this->resolveUnits($request);

        return view('admin.unit-labels.print', [
            'units' => $units,
            'layout' => $layout,
            'title' => $title,
            'csvUrl' => route('admin.unit-labels.csv', $csvQuery),
            'basePrintQuery' => $csvQuery,
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $this->authorizeAdmin($request);

        [$units, $title] = $this->resolveUnits($request);
        $slug = preg_replace('/[^a-z0-9\-]+/i', '-', strtolower($title)) ?: 'labels';
        $filename = "henley-qr-{$slug}-" . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($units): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Unit Code',
                'QR URL',
                'SKU',
                'Product Name',
                'Variant',
                'MRP (INR)',
                'Batch Code',
                'Mfg Date',
                'Expiry Date',
                'Status',
                'Assigned Partner',
            ]);

            foreach ($units as $unit) {
                fputcsv($out, [
                    $unit->unit_code,
                    $unit->qrUrl(),
                    $unit->variant?->sku,
                    $unit->variant?->product?->name,
                    $unit->variant?->option_label,
                    $unit->variant?->price,
                    $unit->batch?->batch_code,
                    $unit->batch?->manufactured_at?->format('Y-m-d'),
                    $unit->batch?->expires_at?->format('Y-m-d'),
                    $unit->status?->label(),
                    $unit->distributor?->name ?? 'Central Warehouse',
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        if (! $user instanceof User || ! in_array($user->role, [UserRole::SUPER_ADMIN, UserRole::ADMIN], true)) {
            abort(403, 'Only Henley Admins can print serialized QR labels.');
        }
    }

    /**
     * @return array{0: Collection<int, ProductUnit>, 1: string, 2: array<string, mixed>}
     */
    private function resolveUnits(Request $request): array
    {
        $batchId = (int) $request->query('batch', 0);
        if ($batchId > 0) {
            $batch = ProductUnitBatch::with(['variant.product'])->findOrFail($batchId);
            $units = ProductUnit::withoutGlobalScopes()
                ->with(['variant.product', 'batch', 'distributor'])
                ->where('batch_id', $batch->id)
                ->orderBy('id')
                ->get();

            return [$units, $batch->batch_code, ['batch' => $batch->id]];
        }

        $rawIds = (string) $request->query('ids', '');
        $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds)), fn (int $id): bool => $id > 0));

        if (empty($ids)) {
            abort(404, 'No unit IDs or batch specified for label printing.');
        }

        $units = ProductUnit::withoutGlobalScopes()
            ->with(['variant.product', 'batch', 'distributor'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();

        return [$units, 'selected-' . $units->count(), ['ids' => implode(',', $ids)]];
    }
}

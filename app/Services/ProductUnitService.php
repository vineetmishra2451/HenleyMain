<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductUnitEventType;
use App\Enums\ProductUnitStatus;
use App\Models\Distributor;
use App\Models\DistributorSale;
use App\Models\ProductUnit;
use App\Models\ProductUnitBatch;
use App\Models\ProductUnitEvent;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProductUnitService
{
    public function __construct(
        private readonly DistributorInventoryService $distributorInventoryService,
    ) {}

    /**
     * Generate a batch of serialized ProductUnits in warehouse (ready for label printing & assignment).
     *
     * @param  array{batch_code?: string|null, manufactured_at?: string|null, expires_at?: string|null, notes?: string|null}  $meta
     */
    public function generateBatch(
        ProductVariant $variant,
        int $quantity,
        User $actor,
        array $meta = [],
    ): ProductUnitBatch {
        if ($quantity <= 0 || $quantity > 5000) {
            throw new InvalidArgumentException('Batch quantity must be between 1 and 5,000 units.');
        }

        return DB::transaction(function () use ($variant, $quantity, $actor, $meta): ProductUnitBatch {
            $batchCode = filled($meta['batch_code'] ?? null)
                ? strtoupper(trim((string) $meta['batch_code']))
                : ProductUnitBatch::generateNextCode();

            $batch = ProductUnitBatch::create([
                'batch_code' => $batchCode,
                'product_variant_id' => $variant->id,
                'quantity' => $quantity,
                'manufactured_at' => $meta['manufactured_at'] ?? null,
                'expires_at' => $meta['expires_at'] ?? null,
                'created_by_user_id' => $actor->id,
                'notes' => filled($meta['notes'] ?? null) ? trim((string) $meta['notes']) : null,
            ]);

            $codes = $this->generateUniqueCodes($quantity);
            $now = now();

            $unitRows = [];
            foreach ($codes as $code) {
                $unitRows[] = [
                    'unit_code' => $code,
                    'batch_id' => $batch->id,
                    'product_variant_id' => $variant->id,
                    'status' => ProductUnitStatus::IN_WAREHOUSE->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($unitRows, 500) as $chunk) {
                ProductUnit::withoutGlobalScopes()->insert($chunk);
            }

            $createdUnits = ProductUnit::withoutGlobalScopes()
                ->where('batch_id', $batch->id)
                ->get(['id']);

            $eventRows = [];
            foreach ($createdUnits as $unit) {
                $eventRows[] = [
                    'product_unit_id' => $unit->id,
                    'event_type' => ProductUnitEventType::CREATED->value,
                    'actor_id' => $actor->id,
                    'metadata' => json_encode(['batch_code' => $batchCode]),
                    'created_at' => $now,
                ];
            }

            foreach (array_chunk($eventRows, 500) as $chunk) {
                ProductUnitEvent::insert($chunk);
            }

            return $batch->load(['variant.product', 'units']);
        });
    }

    /**
     * Generate new QR units AND immediately assign them to a distributor (1-step dispatch + print stickers).
     *
     * @param  array{batch_code?: string|null, manufactured_at?: string|null, expires_at?: string|null, notes?: string|null}  $meta
     */
    public function generateAndAssignBatch(
        Distributor $distributor,
        ProductVariant $variant,
        int $quantity,
        User $admin,
        array $meta = [],
        bool $deductFromWarehouse = true,
        ?int $lowStockThreshold = null,
    ): ProductUnitBatch {
        return DB::transaction(function () use (
            $distributor,
            $variant,
            $quantity,
            $admin,
            $meta,
            $deductFromWarehouse,
            $lowStockThreshold
        ): ProductUnitBatch {
            $notes = filled($meta['notes'] ?? null) ? (string) $meta['notes'] : "Auto-generated serialized batch for {$distributor->name}";

            // 1. Validate & transfer aggregate stock first (deducts central warehouse if requested)
            $this->distributorInventoryService->assignStock(
                distributor: $distributor,
                variant: $variant,
                quantity: $quantity,
                actor: $admin,
                notes: $notes,
                deductFromWarehouse: $deductFromWarehouse,
                lowStockThreshold: $lowStockThreshold,
            );

            // 2. Generate serialized unit batch
            $batch = $this->generateBatch($variant, $quantity, $admin, $meta);

            // 3. Mark all units in batch as ASSIGNED to this distributor
            $now = now();
            ProductUnit::withoutGlobalScopes()
                ->where('batch_id', $batch->id)
                ->update([
                    'status' => ProductUnitStatus::ASSIGNED->value,
                    'distributor_id' => $distributor->id,
                    'assigned_by_user_id' => $admin->id,
                    'assigned_at' => $now,
                    'updated_at' => $now,
                ]);

            $unitIds = ProductUnit::withoutGlobalScopes()
                ->where('batch_id', $batch->id)
                ->pluck('id');

            $eventRows = [];
            foreach ($unitIds as $unitId) {
                $eventRows[] = [
                    'product_unit_id' => $unitId,
                    'event_type' => ProductUnitEventType::ASSIGNED->value,
                    'actor_id' => $admin->id,
                    'distributor_id' => $distributor->id,
                    'metadata' => json_encode([
                        'batch_code' => $batch->batch_code,
                        'notes' => $notes,
                    ]),
                    'created_at' => $now,
                ];
            }

            foreach (array_chunk($eventRows, 500) as $chunk) {
                ProductUnitEvent::insert($chunk);
            }

            return $batch->fresh(['variant.product', 'units']);
        });
    }

    /**
     * Assign specific existing IN_WAREHOUSE units (by IDs or scanned/typed codes) to a distributor.
     *
     * @param  array<int, int|string>  $unitIdsOrCodes
     * @return Collection<int, ProductUnit>
     */
    public function assignUnitsToDistributor(
        Distributor $distributor,
        array $unitIdsOrCodes,
        User $admin,
        bool $deductFromWarehouse = true,
        ?string $notes = null,
    ): Collection {
        if (empty($unitIdsOrCodes)) {
            throw new InvalidArgumentException('Please scan or select at least one piece to assign.');
        }

        return DB::transaction(function () use (
            $distributor,
            $unitIdsOrCodes,
            $admin,
            $deductFromWarehouse,
            $notes
        ): Collection {
            $ids = [];
            $codes = [];

            foreach ($unitIdsOrCodes as $entry) {
                if (is_int($entry) || (is_string($entry) && ctype_digit(trim($entry)))) {
                    $ids[] = (int) $entry;
                } else {
                    $normalized = ProductUnit::normalizeCode((string) $entry);
                    if ($normalized !== '') {
                        $codes[] = $normalized;
                    }
                }
            }

            $ids = array_values(array_unique($ids));
            $codes = array_values(array_unique($codes));

            $units = ProductUnit::withoutGlobalScopes()
                ->with(['variant.product', 'distributor'])
                ->where(function ($q) use ($ids, $codes): void {
                    if (! empty($ids)) {
                        $q->orWhereIn('id', $ids);
                    }
                    if (! empty($codes)) {
                        $q->orWhereIn('unit_code', $codes);
                    }
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (! empty($codes)) {
                $foundCodes = $units->pluck('unit_code')->all();
                $missing = array_diff($codes, $foundCodes);
                if (! empty($missing)) {
                    throw new InvalidArgumentException('Unknown unit code(s): ' . implode(', ', $missing));
                }
            }

            if ($units->isEmpty()) {
                throw new InvalidArgumentException('No matching product units were found.');
            }

            $invalid = $units->filter(fn (ProductUnit $u): bool => $u->status !== ProductUnitStatus::IN_WAREHOUSE);
            if ($invalid->isNotEmpty()) {
                $summary = $invalid->map(fn (ProductUnit $u): string => "{$u->unit_code} ({$u->status->label()})")->implode(', ');
                throw new InvalidArgumentException("Only In-Warehouse pieces can be assigned. Invalid: {$summary}");
            }

            // Sync aggregate distributor_inventories + central warehouse per variant
            foreach ($units->groupBy('product_variant_id') as $variantId => $group) {
                $variant = $group->first()->variant;
                $this->distributorInventoryService->assignStock(
                    distributor: $distributor,
                    variant: $variant,
                    quantity: $group->count(),
                    actor: $admin,
                    notes: $notes ?: "Assigned {$group->count()} serialized QR piece(s)",
                    deductFromWarehouse: $deductFromWarehouse,
                );
            }

            $now = now();
            $eventRows = [];
            foreach ($units as $unit) {
                $unit->update([
                    'status' => ProductUnitStatus::ASSIGNED,
                    'distributor_id' => $distributor->id,
                    'assigned_by_user_id' => $admin->id,
                    'assigned_at' => $now,
                ]);

                $eventRows[] = [
                    'product_unit_id' => $unit->id,
                    'event_type' => ProductUnitEventType::ASSIGNED->value,
                    'actor_id' => $admin->id,
                    'distributor_id' => $distributor->id,
                    'metadata' => json_encode(['notes' => $notes]),
                    'created_at' => $now,
                ];
            }

            ProductUnitEvent::insert($eventRows);

            return $units->fresh(['variant.product', 'distributor']);
        });
    }

    /**
     * Validate a scanned QR URL or typed unit code for sale by a specific Distributor.
     */
    public function validateUnitForSale(string $rawInput, Distributor $distributor): ProductUnit
    {
        $code = ProductUnit::normalizeCode($rawInput);

        if ($code === '') {
            throw new InvalidArgumentException('Please scan a valid QR code or enter a unit code (e.g. HNL-A7K9-M2P4).');
        }

        $unit = ProductUnit::withoutGlobalScopes()
            ->with(['variant.product', 'sale', 'distributor', 'batch'])
            ->where('unit_code', $code)
            ->first();

        if (! $unit) {
            throw new InvalidArgumentException("Unit code {$code} was not found. Check the label or contact Henley Admin.");
        }

        if ($unit->status === ProductUnitStatus::SOLD) {
            $receipt = $unit->sale?->sale_number ? " (Receipt {$unit->sale->sale_number})" : '';
            $date = $unit->sold_at ? ' on ' . $unit->sold_at->format('d M Y') : '';
            throw new InvalidArgumentException("Piece {$code} was ALREADY SOLD{$date}{$receipt}. Duplicate sales are blocked.");
        }

        if ($unit->status === ProductUnitStatus::DAMAGED) {
            throw new InvalidArgumentException("Piece {$code} is marked Damaged / Written Off and cannot be sold.");
        }

        if ($unit->status === ProductUnitStatus::IN_WAREHOUSE || $unit->distributor_id === null) {
            throw new InvalidArgumentException("Piece {$code} is still in Central Warehouse and has not been assigned to you yet.");
        }

        if ($unit->distributor_id !== $distributor->id) {
            throw new InvalidArgumentException("Piece {$code} is assigned to a different distributor/store and cannot be sold from your account.");
        }

        return $unit;
    }

    /**
     * Atomically sell one or more scanned serialized pieces (supporting custom price per piece + bill discount).
     *
     * @param  array<string, mixed>  $saleMeta
     * @param  array<int, array{unit_code: string, unit_price?: float|int|string|null}>  $scannedLines
     */
    public function recordSerializedSale(
        Distributor $distributor,
        User $actor,
        array $saleMeta,
        array $scannedLines,
    ): DistributorSale {
        if (empty($scannedLines)) {
            throw new InvalidArgumentException('Please scan or add at least one piece to complete the sale.');
        }

        return DB::transaction(function () use ($distributor, $actor, $saleMeta, $scannedLines): DistributorSale {
            $priceByCode = [];
            foreach ($scannedLines as $line) {
                $code = ProductUnit::normalizeCode((string) ($line['unit_code'] ?? ''));
                if ($code === '') {
                    throw new InvalidArgumentException('Every scanned item must have a valid unit code.');
                }
                if (array_key_exists($code, $priceByCode)) {
                    throw new InvalidArgumentException("Duplicate scan detected in cart for piece {$code}.");
                }
                $priceByCode[$code] = isset($line['unit_price']) && $line['unit_price'] !== ''
                    ? round(max(0.0, (float) $line['unit_price']), 2)
                    : null;
            }

            $codes = array_keys($priceByCode);

            $units = ProductUnit::withoutGlobalScopes()
                ->with(['variant.product', 'sale'])
                ->whereIn('unit_code', $codes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('unit_code');

            // Re-validate every locked piece strictly inside the transaction
            foreach ($codes as $code) {
                /** @var ProductUnit|null $unit */
                $unit = $units->get($code);
                if (! $unit) {
                    throw new InvalidArgumentException("Unit code {$code} was not found.");
                }
                if ($unit->status === ProductUnitStatus::SOLD) {
                    throw new InvalidArgumentException("Piece {$code} has already been sold.");
                }
                if ($unit->status !== ProductUnitStatus::ASSIGNED || $unit->distributor_id !== $distributor->id) {
                    throw new InvalidArgumentException("Piece {$code} is not currently assigned to your account.");
                }
            }

            // Group pieces by (product_variant_id + selling price) so DistributorSaleItem stays accurate
            $groupedLines = [];
            $unitsByGroupKey = [];

            foreach ($codes as $code) {
                /** @var ProductUnit $unit */
                $unit = $units->get($code);
                $effectivePrice = $priceByCode[$code] ?? round((float) $unit->variant->price, 2);
                $groupKey = $unit->product_variant_id . ':' . number_format($effectivePrice, 2, '.', '');

                if (! isset($groupedLines[$groupKey])) {
                    $groupedLines[$groupKey] = [
                        'product_variant_id' => $unit->product_variant_id,
                        'quantity' => 0,
                        'unit_price' => $effectivePrice,
                    ];
                }
                $groupedLines[$groupKey]['quantity']++;
                $unitsByGroupKey[$groupKey][] = ['unit' => $unit, 'price' => $effectivePrice];
            }

            $saleMeta['_serialized_sale'] = true;

            $sale = $this->distributorInventoryService->recordSale(
                distributor: $distributor,
                actor: $actor,
                saleMeta: $saleMeta,
                items: array_values($groupedLines),
            );

            $sale->load('items');

            // Link each ProductUnit to the created DistributorSale + matching DistributorSaleItem
            $now = now();
            $eventRows = [];

            foreach ($unitsByGroupKey as $groupKey => $entries) {
                $sampleUnit = $entries[0]['unit'];
                $samplePrice = $entries[0]['price'];

                $matchingItem = $sale->items->first(function ($item) use ($sampleUnit, $samplePrice): bool {
                    return $item->product_variant_id === $sampleUnit->product_variant_id
                        && abs((float) $item->unit_price - $samplePrice) < 0.005;
                }) ?? $sale->items->firstWhere('product_variant_id', $sampleUnit->product_variant_id);

                foreach ($entries as $entry) {
                    /** @var ProductUnit $unit */
                    $unit = $entry['unit'];
                    $unit->update([
                        'status' => ProductUnitStatus::SOLD,
                        'distributor_sale_id' => $sale->id,
                        'distributor_sale_item_id' => $matchingItem?->id,
                        'sold_by_user_id' => $actor->id,
                        'sold_at' => $sale->sold_at ?? $now,
                        'sold_price' => $entry['price'],
                        'unlogged_sale_flagged_at' => null,
                    ]);

                    $eventRows[] = [
                        'product_unit_id' => $unit->id,
                        'event_type' => ProductUnitEventType::SOLD->value,
                        'actor_id' => $actor->id,
                        'distributor_id' => $distributor->id,
                        'distributor_sale_id' => $sale->id,
                        'metadata' => json_encode([
                            'sale_number' => $sale->sale_number,
                            'sold_price' => $entry['price'],
                            'buyer_name' => $sale->buyer_name,
                        ]),
                        'created_at' => $now,
                    ];
                }
            }

            ProductUnitEvent::insert($eventRows);

            return $sale->load(['items', 'units']);
        });
    }

    /**
     * Recall specific serialized pieces from a distributor back to warehouse (or mark damaged).
     *
     * @param  array<int, int>  $unitIds
     * @return Collection<int, ProductUnit>
     */
    public function recallUnits(
        Distributor $distributor,
        array $unitIds,
        User $admin,
        bool $returnToWarehouse = true,
        bool $markDamaged = false,
        ?string $notes = null,
    ): Collection {
        if (empty($unitIds)) {
            throw new InvalidArgumentException('Select at least one piece to recall.');
        }

        return DB::transaction(function () use (
            $distributor,
            $unitIds,
            $admin,
            $returnToWarehouse,
            $markDamaged,
            $notes
        ): Collection {
            $units = ProductUnit::withoutGlobalScopes()
                ->with('variant')
                ->whereIn('id', $unitIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($units as $unit) {
                if ($unit->status !== ProductUnitStatus::ASSIGNED || $unit->distributor_id !== $distributor->id) {
                    throw new InvalidArgumentException("Piece {$unit->unit_code} is not currently assigned to {$distributor->name}.");
                }
            }

            foreach ($units->groupBy('product_variant_id') as $group) {
                $this->distributorInventoryService->recallStock(
                    distributor: $distributor,
                    variant: $group->first()->variant,
                    quantity: $group->count(),
                    actor: $admin,
                    notes: $notes ?: "Recalled {$group->count()} serialized piece(s)",
                    returnToWarehouse: $returnToWarehouse,
                    markDamaged: $markDamaged,
                );
            }

            $now = now();
            $eventRows = [];
            foreach ($units as $unit) {
                $unit->update([
                    'status' => $markDamaged ? ProductUnitStatus::DAMAGED : ProductUnitStatus::IN_WAREHOUSE,
                    'distributor_id' => $markDamaged ? $distributor->id : null,
                    'assigned_by_user_id' => $markDamaged ? $unit->assigned_by_user_id : null,
                    'assigned_at' => $markDamaged ? $unit->assigned_at : null,
                    'unlogged_sale_flagged_at' => null,
                ]);

                $eventRows[] = [
                    'product_unit_id' => $unit->id,
                    'event_type' => $markDamaged ? ProductUnitEventType::DAMAGED->value : ProductUnitEventType::RECALLED->value,
                    'actor_id' => $admin->id,
                    'distributor_id' => $distributor->id,
                    'metadata' => json_encode(['notes' => $notes]),
                    'created_at' => $now,
                ];
            }

            ProductUnitEvent::insert($eventRows);

            return $units->fresh();
        });
    }

    /**
     * Record a public/customer scan on /u/{code}.
     * Returns true if an UNLOGGED SALE ALERT was triggered (piece is still marked ASSIGNED to a distributor!).
     */
    public function recordCustomerScan(ProductUnit $unit, ?string $ip = null, ?string $userAgent = null): bool
    {
        return DB::transaction(function () use ($unit, $ip, $userAgent): bool {
            $locked = ProductUnit::withoutGlobalScopes()
                ->with('distributor')
                ->where('id', $unit->id)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now();
            $isUnloggedSale = $locked->status === ProductUnitStatus::ASSIGNED && $locked->distributor_id !== null;

            $locked->update([
                'customer_scan_count' => $locked->customer_scan_count + 1,
                'first_customer_scanned_at' => $locked->first_customer_scanned_at ?? $now,
                'unlogged_sale_flagged_at' => $isUnloggedSale
                    ? ($locked->unlogged_sale_flagged_at ?? $now)
                    : $locked->unlogged_sale_flagged_at,
            ]);

            ProductUnitEvent::create([
                'product_unit_id' => $locked->id,
                'event_type' => $isUnloggedSale
                    ? ProductUnitEventType::UNLOGGED_SALE_ALERT
                    : ProductUnitEventType::CUSTOMER_SCAN,
                'distributor_id' => $locked->distributor_id,
                'distributor_sale_id' => $locked->distributor_sale_id,
                'metadata' => [
                    'ip' => $ip,
                    'user_agent' => $userAgent ? substr($userAgent, 0, 180) : null,
                    'status_at_scan' => $locked->status->value,
                    'distributor_name' => $locked->distributor?->name,
                ],
                'created_at' => $now,
            ]);

            return $isUnloggedSale;
        });
    }

    /**
     * @return list<string>
     */
    private function generateUniqueCodes(int $count): array
    {
        $codes = [];

        while (count($codes) < $count) {
            $batch = [];
            $needed = ($count - count($codes)) + 16;
            for ($i = 0; $i < $needed; $i++) {
                $candidate = ProductUnit::generateRandomCode();
                if (! isset($codes[$candidate])) {
                    $batch[$candidate] = true;
                }
            }

            $existing = ProductUnit::withoutGlobalScopes()
                ->whereIn('unit_code', array_keys($batch))
                ->pluck('unit_code')
                ->all();

            foreach ($existing as $taken) {
                unset($batch[$taken]);
            }

            foreach (array_keys($batch) as $fresh) {
                $codes[$fresh] = true;
                if (count($codes) >= $count) {
                    break;
                }
            }
        }

        return array_keys($codes);
    }
}

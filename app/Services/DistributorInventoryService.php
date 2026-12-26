<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DistributorMovementType;
use App\Enums\DistributorPaymentMode;
use App\Enums\DistributorSaleStatus;
use App\Enums\ProductUnitEventType;
use App\Enums\ProductUnitStatus;
use App\Enums\RestockRequestStatus;
use App\Enums\StockMovementReason;
use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\DistributorRestockRequest;
use App\Models\DistributorSale;
use App\Models\DistributorSaleItem;
use App\Models\DistributorStockMovement;
use App\Models\Inventory;
use App\Models\ProductUnit;
use App\Models\ProductUnitEvent;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DistributorInventoryService
{
    /**
     * Admin assigns stock of a ProductVariant to a Distributor/Store/Salesperson.
     * By default deducts atomically from central warehouse inventory and logs both ledgers.
     */
    public function assignStock(
        Distributor $distributor,
        ProductVariant $variant,
        int $quantity,
        User $actor,
        ?string $notes = null,
        bool $deductFromWarehouse = true,
        ?int $lowStockThreshold = null,
    ): DistributorInventory {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Assigned quantity must be greater than zero.');
        }

        return DB::transaction(function () use (
            $distributor,
            $variant,
            $quantity,
            $actor,
            $notes,
            $deductFromWarehouse,
            $lowStockThreshold
        ): DistributorInventory {
            if ($deductFromWarehouse) {
                $warehouse = Inventory::withoutGlobalScopes()
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                $available = $warehouse ? max(0, $warehouse->quantity_on_hand - $warehouse->quantity_reserved) : 0;

                if (! $warehouse || $available < $quantity) {
                    $label = $variant->product?->name
                        ? "{$variant->product->name} ({$variant->option_label})"
                        : "SKU {$variant->sku}";

                    throw new InvalidArgumentException(
                        "Insufficient central warehouse stock for {$label}. Available: {$available}, requested: {$quantity}."
                    );
                }

                $newWarehouseQty = $warehouse->quantity_on_hand - $quantity;
                $warehouse->update(['quantity_on_hand' => $newWarehouseQty]);

                StockMovement::withoutGlobalScopes()->create([
                    'product_variant_id' => $variant->id,
                    'reason' => StockMovementReason::DISTRIBUTOR_ALLOCATION,
                    'quantity_delta' => -$quantity,
                    'balance_after' => $newWarehouseQty,
                    'actor_id' => $actor->id,
                    'reference_type' => Distributor::class,
                    'reference_id' => $distributor->id,
                    'notes' => $notes ?: "Assigned to {$distributor->name} ({$distributor->code})",
                    'created_at' => now(),
                ]);
            }

            $distInventory = DistributorInventory::withoutGlobalScopes()
                ->where('distributor_id', $distributor->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (! $distInventory) {
                $distInventory = DistributorInventory::withoutGlobalScopes()->create([
                    'distributor_id' => $distributor->id,
                    'product_variant_id' => $variant->id,
                    'quantity_assigned' => $quantity,
                    'quantity_sold' => 0,
                    'quantity_returned' => 0,
                    'quantity_on_hand' => $quantity,
                    'low_stock_threshold' => $lowStockThreshold ?? 5,
                    'last_assigned_at' => now(),
                ]);
            } else {
                $update = [
                    'quantity_assigned' => $distInventory->quantity_assigned + $quantity,
                    'quantity_on_hand' => $distInventory->quantity_on_hand + $quantity,
                    'last_assigned_at' => now(),
                ];

                if ($lowStockThreshold !== null) {
                    $update['low_stock_threshold'] = max(0, $lowStockThreshold);
                }

                $distInventory->update($update);
            }

            DistributorStockMovement::withoutGlobalScopes()->create([
                'distributor_id' => $distributor->id,
                'product_variant_id' => $variant->id,
                'actor_id' => $actor->id,
                'type' => DistributorMovementType::ASSIGNED,
                'quantity_delta' => $quantity,
                'balance_after' => $distInventory->quantity_on_hand,
                'reference_type' => Distributor::class,
                'reference_id' => $distributor->id,
                'notes' => $notes ?: ($deductFromWarehouse ? 'Assigned from central warehouse' : 'Assigned directly by Admin'),
                'created_at' => now(),
            ]);

            // Award Henley Family Rewards Distributor Purchase Points
            app(RewardProgramService::class)->awardForDistributorPurchase(
                distributor: $distributor,
                variant: $variant,
                quantity: $quantity,
                actor: $actor,
                notes: $notes,
            );

            return $distInventory->fresh();
        });
    }

    /**
     * Admin recalls unsold stock (or writes off damaged stock) from a Distributor/Store/Salesperson.
     */
    public function recallStock(
        Distributor $distributor,
        ProductVariant $variant,
        int $quantity,
        User $actor,
        ?string $notes = null,
        bool $returnToWarehouse = true,
        bool $markDamaged = false,
    ): DistributorInventory {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('Recall quantity must be greater than zero.');
        }

        return DB::transaction(function () use (
            $distributor,
            $variant,
            $quantity,
            $actor,
            $notes,
            $returnToWarehouse,
            $markDamaged
        ): DistributorInventory {
            $distInventory = DistributorInventory::withoutGlobalScopes()
                ->where('distributor_id', $distributor->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (! $distInventory || $distInventory->quantity_on_hand < $quantity) {
                $available = $distInventory?->quantity_on_hand ?? 0;
                throw new InvalidArgumentException(
                    "Cannot recall {$quantity} units — distributor only holds {$available} units on hand."
                );
            }

            $newBalance = $distInventory->quantity_on_hand - $quantity;

            $distInventory->update([
                'quantity_on_hand' => $newBalance,
                'quantity_returned' => $markDamaged
                    ? $distInventory->quantity_returned
                    : $distInventory->quantity_returned + $quantity,
            ]);

            if ($returnToWarehouse && ! $markDamaged) {
                $warehouse = Inventory::withoutGlobalScopes()
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                if ($warehouse) {
                    $newWarehouseQty = $warehouse->quantity_on_hand + $quantity;
                    $warehouse->update(['quantity_on_hand' => $newWarehouseQty]);

                    StockMovement::withoutGlobalScopes()->create([
                        'product_variant_id' => $variant->id,
                        'reason' => StockMovementReason::DISTRIBUTOR_RETURN,
                        'quantity_delta' => $quantity,
                        'balance_after' => $newWarehouseQty,
                        'actor_id' => $actor->id,
                        'reference_type' => Distributor::class,
                        'reference_id' => $distributor->id,
                        'notes' => $notes ?: "Recalled from {$distributor->name} ({$distributor->code})",
                        'created_at' => now(),
                    ]);
                }
            }

            DistributorStockMovement::withoutGlobalScopes()->create([
                'distributor_id' => $distributor->id,
                'product_variant_id' => $variant->id,
                'actor_id' => $actor->id,
                'type' => $markDamaged ? DistributorMovementType::DAMAGED : DistributorMovementType::RECALLED,
                'quantity_delta' => -$quantity,
                'balance_after' => $newBalance,
                'reference_type' => Distributor::class,
                'reference_id' => $distributor->id,
                'notes' => $notes ?: ($markDamaged ? 'Damaged stock write-off' : 'Recalled by Admin'),
                'created_at' => now(),
            ]);

            // Reverse Distributor Purchase Points for recalled stock
            if (! $markDamaged) {
                app(RewardProgramService::class)->reverseForDistributorRecall(
                    distributor: $distributor,
                    variant: $variant,
                    quantity: $quantity,
                    actor: $actor,
                    notes: $notes,
                );
            }

            return $distInventory->fresh();
        });
    }

    /**
     * Record a manual offline/in-store/field sale by a Distributor/Store/Salesperson.
     * Supports custom selling price per line item + optional bill-level discount.
     * Atomically locks & deducts assigned stock, preventing overselling.
     *
     * @param  array<string, mixed>  $saleMeta
     * @param  array<int, array{product_variant_id: int, quantity: int, unit_price?: float|int|string|null}>  $items
     */
    public function recordSale(
        Distributor $distributor,
        User $actor,
        array $saleMeta,
        array $items,
    ): DistributorSale {
        if (empty($items)) {
            throw new InvalidArgumentException('Please add at least one product item to log a sale.');
        }

        return DB::transaction(function () use ($distributor, $actor, $saleMeta, $items): DistributorSale {
            // Normalize & validate line items
            $normalizedItems = [];
            $qtyByVariant = [];

            foreach ($items as $row) {
                $variantId = (int) ($row['product_variant_id'] ?? 0);
                $qty = (int) ($row['quantity'] ?? 0);

                if ($variantId <= 0 || $qty <= 0) {
                    throw new InvalidArgumentException('Every sale line must specify a valid product and quantity greater than zero.');
                }

                $qtyByVariant[$variantId] = ($qtyByVariant[$variantId] ?? 0) + $qty;
                $normalizedItems[] = [
                    'product_variant_id' => $variantId,
                    'quantity' => $qty,
                    'unit_price' => isset($row['unit_price']) && $row['unit_price'] !== ''
                        ? round((float) $row['unit_price'], 2)
                        : null,
                ];
            }

            // Lock all distributor inventory rows in deterministic ID order to prevent deadlocks & overselling
            $variantIds = array_keys($qtyByVariant);
            sort($variantIds);

            $inventories = DistributorInventory::withoutGlobalScopes()
                ->where('distributor_id', $distributor->id)
                ->whereIn('product_variant_id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_variant_id');

            $variants = ProductVariant::with('product')
                ->whereIn('id', $variantIds)
                ->get()
                ->keyBy('id');

            foreach ($qtyByVariant as $variantId => $totalNeeded) {
                $inv = $inventories->get($variantId);
                $variant = $variants->get($variantId);
                $label = $variant
                    ? trim(($variant->product?->name ?? 'Product') . ' ' . ($variant->option_label ? "({$variant->option_label})" : ''))
                    : "Variant #{$variantId}";

                if (empty($saleMeta['_serialized_sale']) && ($variant?->product?->requires_unit_serialization ?? false)) {
                    throw new InvalidArgumentException(
                        "{$label} requires piece-level QR code tracking. Please use the \"Scan & Sell (QR)\" screen to scan each tin/box."
                    );
                }

                if (! $inv || $inv->quantity_on_hand < $totalNeeded) {
                    $available = $inv?->quantity_on_hand ?? 0;

                    throw new InvalidArgumentException(
                        "Insufficient assigned stock for {$label}. On hand: {$available}, attempted to sell: {$totalNeeded}."
                    );
                }
            }

            // Compute subtotal & line snapshots
            $subtotal = 0.0;
            $preparedLines = [];

            foreach ($normalizedItems as $line) {
                /** @var ProductVariant $variant */
                $variant = $variants->get($line['product_variant_id']);
                $mrp = round((float) $variant->price, 2);
                $unitPrice = $line['unit_price'] !== null ? max(0.0, $line['unit_price']) : $mrp;
                $lineTotal = round($unitPrice * $line['quantity'], 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $preparedLines[] = [
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product?->name ?? 'Henley Product',
                    'variant_label' => $variant->option_label,
                    'sku' => $variant->sku,
                    'quantity' => $line['quantity'],
                    'mrp_price' => $mrp,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            $discountAmount = round(max(0.0, (float) ($saleMeta['discount_amount'] ?? 0.0)), 2);
            $discountAmount = min($discountAmount, $subtotal);
            $totalAmount = round($subtotal - $discountAmount, 2);

            $paymentMode = $saleMeta['payment_mode'] instanceof DistributorPaymentMode
                ? $saleMeta['payment_mode']
                : DistributorPaymentMode::tryFrom((string) ($saleMeta['payment_mode'] ?? 'cash')) ?? DistributorPaymentMode::CASH;

            $sale = DistributorSale::withoutGlobalScopes()->create([
                'sale_number' => DistributorSale::generateSaleNumber(),
                'distributor_id' => $distributor->id,
                'recorded_by_user_id' => $actor->id,
                'sold_at' => $saleMeta['sold_at'] ?? now(),
                'buyer_name' => filled($saleMeta['buyer_name'] ?? null) ? trim((string) $saleMeta['buyer_name']) : null,
                'buyer_phone' => filled($saleMeta['buyer_phone'] ?? null) ? trim((string) $saleMeta['buyer_phone']) : null,
                'payment_mode' => $paymentMode,
                'payment_reference' => filled($saleMeta['payment_reference'] ?? null) ? trim((string) $saleMeta['payment_reference']) : null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'status' => DistributorSaleStatus::COMPLETED,
                'notes' => filled($saleMeta['notes'] ?? null) ? trim((string) $saleMeta['notes']) : null,
            ]);

            foreach ($preparedLines as $lineData) {
                DistributorSaleItem::create(array_merge($lineData, [
                    'distributor_sale_id' => $sale->id,
                ]));
            }

            // Deduct assigned inventory & write immutable ledger entries
            foreach ($qtyByVariant as $variantId => $qtySold) {
                /** @var DistributorInventory $inv */
                $inv = $inventories->get($variantId);
                $newBalance = $inv->quantity_on_hand - $qtySold;

                $inv->update([
                    'quantity_on_hand' => $newBalance,
                    'quantity_sold' => $inv->quantity_sold + $qtySold,
                    'last_sold_at' => now(),
                ]);

                DistributorStockMovement::withoutGlobalScopes()->create([
                    'distributor_id' => $distributor->id,
                    'product_variant_id' => $variantId,
                    'actor_id' => $actor->id,
                    'type' => DistributorMovementType::SALE,
                    'quantity_delta' => -$qtySold,
                    'balance_after' => $newBalance,
                    'reference_type' => DistributorSale::class,
                    'reference_id' => $sale->id,
                    'notes' => "Sale {$sale->sale_number}" . ($sale->buyer_name ? " — {$sale->buyer_name}" : ''),
                    'created_at' => now(),
                ]);
            }

            // Award Henley Family Rewards Distributor Sale Points
            app(RewardProgramService::class)->awardForDistributorSale($sale, $actor);

            return $sale->load('items');
        });
    }

    /**
     * Distributor requests a void on an accidental sale entry (awaits Admin approval).
     */
    public function requestVoid(DistributorSale $sale, User $actor, string $reason): DistributorSale
    {
        if ($sale->status !== DistributorSaleStatus::COMPLETED) {
            throw new InvalidArgumentException('Only completed sales can be flagged for void review.');
        }

        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Please provide a reason for requesting a void.');
        }

        $sale->update([
            'status' => DistributorSaleStatus::VOID_REQUESTED,
            'void_reason' => $trimmed,
        ]);

        return $sale->fresh();
    }

    /**
     * Admin approves a void (or directly voids a sale) and restores stock back to the distributor.
     */
    public function approveVoid(DistributorSale $sale, User $admin, ?string $reason = null): DistributorSale
    {
        return DB::transaction(function () use ($sale, $admin, $reason): DistributorSale {
            $lockedSale = DistributorSale::withoutGlobalScopes()
                ->with('items')
                ->where('id', $sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSale->status === DistributorSaleStatus::VOIDED) {
                throw new InvalidArgumentException('This sale has already been voided.');
            }

            $qtyByVariant = [];
            foreach ($lockedSale->items as $item) {
                $qtyByVariant[$item->product_variant_id] = ($qtyByVariant[$item->product_variant_id] ?? 0) + $item->quantity;
            }

            $variantIds = array_keys($qtyByVariant);
            sort($variantIds);

            $inventories = DistributorInventory::withoutGlobalScopes()
                ->where('distributor_id', $lockedSale->distributor_id)
                ->whereIn('product_variant_id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_variant_id');

            $finalReason = filled($reason) ? trim((string) $reason) : ($lockedSale->void_reason ?: 'Voided by Admin');

            foreach ($qtyByVariant as $variantId => $qtyRestored) {
                $inv = $inventories->get($variantId);
                if (! $inv) {
                    $inv = DistributorInventory::withoutGlobalScopes()->create([
                        'distributor_id' => $lockedSale->distributor_id,
                        'product_variant_id' => $variantId,
                        'quantity_assigned' => 0,
                        'quantity_sold' => 0,
                        'quantity_returned' => 0,
                        'quantity_on_hand' => $qtyRestored,
                        'low_stock_threshold' => 5,
                    ]);
                } else {
                    $inv->update([
                        'quantity_on_hand' => $inv->quantity_on_hand + $qtyRestored,
                        'quantity_sold' => max(0, $inv->quantity_sold - $qtyRestored),
                    ]);
                }

                DistributorStockMovement::withoutGlobalScopes()->create([
                    'distributor_id' => $lockedSale->distributor_id,
                    'product_variant_id' => $variantId,
                    'actor_id' => $admin->id,
                    'type' => DistributorMovementType::SALE_VOIDED,
                    'quantity_delta' => $qtyRestored,
                    'balance_after' => $inv->quantity_on_hand,
                    'reference_type' => DistributorSale::class,
                    'reference_id' => $lockedSale->id,
                    'notes' => "Voided sale {$lockedSale->sale_number}: {$finalReason}",
                    'created_at' => now(),
                ]);
            }

            $lockedSale->update([
                'status' => DistributorSaleStatus::VOIDED,
                'void_reason' => $finalReason,
                'voided_by_user_id' => $admin->id,
                'voided_at' => now(),
            ]);

            // Restore any serialized ProductUnits linked to this sale back to ASSIGNED so they can be resold
            $linkedUnits = ProductUnit::withoutGlobalScopes()
                ->where('distributor_sale_id', $lockedSale->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($linkedUnits->isNotEmpty()) {
                $now = now();
                $unitEvents = [];

                foreach ($linkedUnits as $unit) {
                    $unit->update([
                        'status' => ProductUnitStatus::ASSIGNED,
                        'distributor_sale_id' => null,
                        'distributor_sale_item_id' => null,
                        'sold_by_user_id' => null,
                        'sold_at' => null,
                        'sold_price' => null,
                        'unlogged_sale_flagged_at' => null,
                    ]);

                    $unitEvents[] = [
                        'product_unit_id' => $unit->id,
                        'event_type' => ProductUnitEventType::SALE_VOIDED->value,
                        'actor_id' => $admin->id,
                        'distributor_id' => $lockedSale->distributor_id,
                        'distributor_sale_id' => $lockedSale->id,
                        'metadata' => json_encode([
                            'sale_number' => $lockedSale->sale_number,
                            'reason' => $finalReason,
                        ]),
                        'created_at' => $now,
                    ];
                }

                ProductUnitEvent::insert($unitEvents);
            }

            // Reverse Distributor Sale Points for voided sale
            app(RewardProgramService::class)->reverseForDistributorVoid($lockedSale, $admin);

            return $lockedSale->fresh('items');
        });
    }

    /**
     * Admin rejects a distributor's void request and keeps the sale completed.
     */
    public function rejectVoid(DistributorSale $sale, User $admin): DistributorSale
    {
        if ($sale->status !== DistributorSaleStatus::VOID_REQUESTED) {
            throw new InvalidArgumentException('Only pending void requests can be rejected.');
        }

        $sale->update([
            'status' => DistributorSaleStatus::COMPLETED,
            'void_reason' => null,
        ]);

        return $sale->fresh();
    }

    /**
     * Admin approves a distributor's restock request and assigns stock atomically in one step.
     */
    public function approveRestockRequest(
        DistributorRestockRequest $request,
        User $admin,
        ?int $approvedQuantity = null,
        bool $deductFromWarehouse = true,
        ?string $adminNotes = null,
    ): DistributorRestockRequest {
        return DB::transaction(function () use (
            $request,
            $admin,
            $approvedQuantity,
            $deductFromWarehouse,
            $adminNotes
        ): DistributorRestockRequest {
            $locked = DistributorRestockRequest::withoutGlobalScopes()
                ->with(['distributor', 'variant.product'])
                ->where('id', $request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== RestockRequestStatus::PENDING) {
                throw new InvalidArgumentException('This restock request has already been processed.');
            }

            $qty = $approvedQuantity ?? $locked->requested_quantity;

            $this->assignStock(
                distributor: $locked->distributor,
                variant: $locked->variant,
                quantity: $qty,
                actor: $admin,
                notes: $adminNotes ?: "Approved restock request #{$locked->id}",
                deductFromWarehouse: $deductFromWarehouse,
            );

            $locked->update([
                'requested_quantity' => $qty,
                'status' => RestockRequestStatus::APPROVED,
                'admin_notes' => $adminNotes,
                'reviewed_by_user_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Admin rejects a distributor's restock request.
     */
    public function rejectRestockRequest(
        DistributorRestockRequest $request,
        User $admin,
        ?string $adminNotes = null,
    ): DistributorRestockRequest {
        if ($request->status !== RestockRequestStatus::PENDING) {
            throw new InvalidArgumentException('This restock request has already been processed.');
        }

        $request->update([
            'status' => RestockRequestStatus::REJECTED,
            'admin_notes' => $adminNotes,
            'reviewed_by_user_id' => $admin->id,
            'reviewed_at' => now(),
        ]);

        return $request->fresh();
    }
}

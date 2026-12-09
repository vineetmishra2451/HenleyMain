<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CreditNoteReason;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Mail\CreditNoteMailable;
use App\Mail\InvoiceMailable;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceSequence;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Support\IndianStates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        private readonly GstCalculatorService $gst,
    ) {}

    /**
     * Fetch Company GST & Billing configuration from Admin Platform Settings.
     *
     * @return array<string, mixed>
     */
    public function getCompanyBillingProfile(): array
    {
        $get = static fn (string $key, mixed $default): mixed => Setting::where('key', $key)->value('value') ?? $default;

        $gstin = strtoupper(trim((string) $get('gstin_number', '19AAACH7409R1ZZ')));
        $pan = strtoupper(trim((string) $get('company_pan', strlen($gstin) >= 12 ? substr($gstin, 2, 10) : 'AAACH7409R')));
        $state = trim((string) $get('company_billing_state', 'West Bengal'));

        return [
            'legal_name' => trim((string) $get('company_legal_name', 'Henley Botanicals Pvt. Ltd.')),
            'gstin' => $gstin,
            'pan' => $pan,
            'state' => $state,
            'address' => trim((string) $get('company_billing_address', 'Darjeeling Tea House, Siliguri, West Bengal - 734001, India')),
            'invoice_prefix' => strtoupper(trim((string) $get('invoice_prefix', 'HNL'))) ?: 'HNL',
            'credit_note_prefix' => strtoupper(trim((string) $get('credit_note_prefix', 'CN'))) ?: 'CN',
            'tax_mode' => (string) $get('tax_calculation_mode', 'exclusive'),
            'default_gst_rate' => (float) $get('default_gst_rate_percent', 5.0),
            'default_hsn' => trim((string) $get('hsn_default_tea', '0902')) ?: '0902',
            'vendor_wise_invoicing' => filter_var($get('vendor_wise_invoicing', false), FILTER_VALIDATE_BOOLEAN),
            'auto_generate_invoice' => filter_var($get('auto_generate_invoice', true), FILTER_VALIDATE_BOOLEAN),
            'auto_email_invoice' => filter_var($get('auto_email_invoice', true), FILTER_VALIDATE_BOOLEAN),
            'invoice_footer_notes' => trim((string) $get('invoice_footer_notes', 'This is a computer-generated GST Tax Invoice and requires no physical signature.')),
            'signatory_name' => trim((string) $get('invoice_signatory_name', 'Authorized Signatory — Henley Botanicals')),
        ];
    }

    /**
     * Concurrency-safe Financial Year sequential number generator (e.g. HNL/26-27/0001).
     *
     * @return array{sequence: int, financial_year: string, formatted: string}
     */
    public function allocateNextNumber(string $scopeKey, string $prefix, ?string $financialYear = null): array
    {
        $fy = $financialYear ?: $this->gst->financialYear();

        $seq = InvoiceSequence::where('scope_key', $scopeKey)
            ->where('financial_year', $fy)
            ->lockForUpdate()
            ->first();

        if (! $seq) {
            $seq = InvoiceSequence::create([
                'scope_key' => $scopeKey,
                'financial_year' => $fy,
                'last_number' => 1,
            ]);
            $next = 1;
        } else {
            $next = $seq->last_number + 1;
            $seq->update(['last_number' => $next]);
        }

        $padded = str_pad((string) $next, 4, '0', STR_PAD_LEFT);

        return [
            'sequence' => $next,
            'financial_year' => $fy,
            'formatted' => "{$prefix}/{$fy}/{$padded}",
        ];
    }

    /**
     * Automatically generate GST Tax Invoice(s) for an Order.
     * Supports consolidated Henley invoicing OR vendor-wise split invoicing when vendors are independent sellers.
     *
     * @return Collection<int, Invoice>
     */
    public function generateForOrder(Order $order, bool $sendEmail = true): Collection
    {
        $existing = Invoice::where('order_id', $order->id)->with(['items', 'vendor', 'creditNotes'])->get();
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        $order->loadMissing(['items.product', 'items.vendor']);
        if ($order->items->isEmpty()) {
            throw new InvalidArgumentException("Order {$order->order_number} has no line items to invoice.");
        }

        $profile = $this->getCompanyBillingProfile();

        // Group items by vendor when vendor-wise invoicing is enabled
        $groups = $profile['vendor_wise_invoicing']
            ? $order->items->groupBy(fn ($item): string => $item->vendor_id ? "vendor:{$item->vendor_id}" : 'company')
            : collect(['company' => $order->items]);

        $created = DB::transaction(function () use ($order, $groups, $profile): Collection {
            $invoices = collect();
            $totalOrderLinesSubtotal = max(0.01, (float) $order->items->sum('line_total'));

            $customerSnap = is_array($order->customer_snapshot) ? $order->customer_snapshot : [];
            $billingAddr = is_array($order->billing_address) && ! empty($order->billing_address)
                ? $order->billing_address
                : (is_array($order->shipping_address) ? $order->shipping_address : []);

            $buyerGstin = strtoupper(trim((string) ($order->buyer_gstin ?: ($customerSnap['buyer_gstin'] ?? ''))));
            $buyerBusiness = trim((string) ($order->buyer_business_name ?: ($customerSnap['buyer_business_name'] ?? '')));
            $isB2b = $buyerGstin !== '' && IndianStates::isValidGstin($buyerGstin);

            $buyerAddressText = implode(', ', array_filter([
                $billingAddr['line_1'] ?? null,
                $billingAddr['line_2'] ?? null,
                $billingAddr['city'] ?? null,
                $billingAddr['state'] ?? null,
                $billingAddr['pincode'] ?? null,
            ]));

            foreach ($groups as $groupKey => $items) {
                $vendor = null;
                if (str_starts_with((string) $groupKey, 'vendor:')) {
                    $vendorId = (int) substr((string) $groupKey, 7);
                    $vendor = Vendor::withoutGlobalScopes()->find($vendorId);
                }

                // Seller identity (Independent Vendor OR Henley Company)
                if ($vendor) {
                    $vendorAddr = is_array($vendor->address) ? $vendor->address : [];
                    $sellerName = $vendor->legal_name ?: $vendor->business_name;
                    $sellerGstin = strtoupper(trim((string) ($vendor->gstin ?? '')));
                    $sellerPan = strlen($sellerGstin) >= 12 ? substr($sellerGstin, 2, 10) : null;
                    $sellerState = $vendor->billing_state ?: ($vendorAddr['state'] ?? $profile['state']);
                    $sellerAddress = implode(', ', array_filter([
                        $vendorAddr['line_1'] ?? null,
                        $vendorAddr['city'] ?? null,
                        $vendorAddr['state'] ?? null,
                        $vendorAddr['pincode'] ?? null,
                    ])) ?: $profile['address'];
                    $prefix = strtoupper(trim((string) ($vendor->invoice_prefix ?: ('V' . str_pad((string) $vendor->id, 2, '0', STR_PAD_LEFT)))));
                    $scopeKey = "vendor:{$vendor->id}:invoice";
                } else {
                    $sellerName = $profile['legal_name'];
                    $sellerGstin = $profile['gstin'];
                    $sellerPan = $profile['pan'];
                    $sellerState = $profile['state'];
                    $sellerAddress = $profile['address'];
                    $prefix = $profile['invoice_prefix'];
                    $scopeKey = 'company:invoice';
                }

                $pos = $this->gst->resolvePlaceOfSupply(
                    sellerState: $sellerState,
                    sellerGstin: $sellerGstin,
                    buyerState: (string) ($billingAddr['state'] ?? ''),
                    buyerGstin: $isB2b ? $buyerGstin : null,
                );

                $seq = $this->allocateNextNumber($scopeKey, $prefix, $this->gst->financialYear($order->placed_at ?? now()));

                $groupShare = min(1.0, (float) $items->sum('line_total') / $totalOrderLinesSubtotal);
                $groupDiscount = round((float) $order->discount_amount * $groupShare, 2);
                $groupShipping = round((float) $order->shipping_amount * $groupShare, 2);
                $groupGross = max(0.01, (float) $items->sum('line_total'));

                $taxableSum = 0.0;
                $cgstSum = 0.0;
                $sgstSum = 0.0;
                $igstSum = 0.0;
                $linesTotal = 0.0;
                $preparedItems = [];

                foreach ($items as $orderItem) {
                    $product = $orderItem->product;
                    $gstRate = ($product && $product->tax_rate_percent !== null)
                        ? (float) $product->tax_rate_percent
                        : $profile['default_gst_rate'];
                    $hsn = ($product && filled($product->hsn_code))
                        ? (string) $product->hsn_code
                        : $profile['default_hsn'];

                    $lineDiscount = round($groupDiscount * ((float) $orderItem->line_total / $groupGross), 2);

                    $calc = $this->gst->calculateLine(
                        unitPrice: (float) $orderItem->unit_price,
                        quantity: (int) $orderItem->quantity,
                        discountAmount: $lineDiscount,
                        gstRate: $gstRate,
                        isInterstate: $pos['is_interstate'],
                        taxMode: $profile['tax_mode'],
                    );

                    $taxableSum = round($taxableSum + $calc['taxable_value'], 2);
                    $cgstSum = round($cgstSum + $calc['cgst_amount'], 2);
                    $sgstSum = round($sgstSum + $calc['sgst_amount'], 2);
                    $igstSum = round($igstSum + $calc['igst_amount'], 2);
                    $linesTotal = round($linesTotal + $calc['line_total'], 2);

                    $preparedItems[] = [
                        'order_item_id' => $orderItem->id,
                        'product_id' => $orderItem->product_id,
                        'product_variant_id' => $orderItem->product_variant_id,
                        'description' => $orderItem->product_name,
                        'variant_label' => $orderItem->variant_label,
                        'sku' => $orderItem->sku,
                        'hsn_code' => $hsn,
                        'quantity' => (int) $orderItem->quantity,
                        'unit_price' => (float) $orderItem->unit_price,
                        'discount_amount' => $lineDiscount,
                        'taxable_value' => $calc['taxable_value'],
                        'gst_rate' => $calc['gst_rate'],
                        'cgst_rate' => $calc['cgst_rate'],
                        'cgst_amount' => $calc['cgst_amount'],
                        'sgst_rate' => $calc['sgst_rate'],
                        'sgst_amount' => $calc['sgst_amount'],
                        'igst_rate' => $calc['igst_rate'],
                        'igst_amount' => $calc['igst_amount'],
                        'line_total' => $calc['line_total'],
                    ];
                }

                $totalTax = round($cgstSum + $sgstSum + $igstSum, 2);
                $grandTotal = round($linesTotal + $groupShipping, 2);

                $invoice = Invoice::create([
                    'invoice_number' => $seq['formatted'],
                    'financial_year' => $seq['financial_year'],
                    'sequence_number' => $seq['sequence'],
                    'invoice_type' => $isB2b ? InvoiceType::B2B : InvoiceType::B2C,
                    'status' => $order->payment_status === PaymentStatus::CAPTURED ? InvoiceStatus::PAID : InvoiceStatus::ISSUED,
                    'order_id' => $order->id,
                    'vendor_id' => $vendor?->id,
                    'user_id' => $order->user_id,
                    'issued_at' => now(),
                    'seller_name' => $sellerName,
                    'seller_gstin' => $sellerGstin ?: null,
                    'seller_pan' => $sellerPan,
                    'seller_state' => $pos['seller_state'],
                    'seller_state_code' => $pos['seller_state_code'],
                    'seller_address' => $sellerAddress,
                    'buyer_name' => (string) ($customerSnap['name'] ?? $billingAddr['recipient_name'] ?? 'Valued Customer'),
                    'buyer_business_name' => $buyerBusiness ?: null,
                    'buyer_gstin' => $isB2b ? $buyerGstin : null,
                    'buyer_email' => $customerSnap['email'] ?? null,
                    'buyer_phone' => $customerSnap['phone'] ?? ($billingAddr['phone'] ?? null),
                    'buyer_state' => $pos['buyer_state'],
                    'buyer_state_code' => $pos['buyer_state_code'],
                    'buyer_address' => $buyerAddressText ?: null,
                    'place_of_supply' => $pos['place_of_supply'],
                    'is_interstate' => $pos['is_interstate'],
                    'tax_mode' => $profile['tax_mode'],
                    'taxable_amount' => $taxableSum,
                    'discount_amount' => $groupDiscount,
                    'shipping_amount' => $groupShipping,
                    'cgst_amount' => $cgstSum,
                    'sgst_amount' => $sgstSum,
                    'igst_amount' => $igstSum,
                    'total_tax_amount' => $totalTax,
                    'round_off' => 0.00,
                    'grand_total' => $grandTotal,
                    'currency' => $order->currency ?: 'INR',
                    'notes' => $profile['invoice_footer_notes'],
                ]);

                foreach ($preparedItems as $itemData) {
                    InvoiceItem::create(array_merge($itemData, ['invoice_id' => $invoice->id]));
                }

                $invoices->push($invoice->load(['items', 'vendor', 'creditNotes']));
            }

            return $invoices;
        });

        if ($sendEmail && $profile['auto_email_invoice']) {
            foreach ($created as $inv) {
                $this->sendInvoiceEmail($inv);
            }
        }

        return $created;
    }

    /**
     * Create a standalone manual B2B or B2C GST Tax Invoice from Admin Panel.
     *
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function createManualInvoice(array $header, array $lines, bool $sendEmail = false): Invoice
    {
        if (empty($lines)) {
            throw new InvalidArgumentException('Add at least one line item to generate an invoice.');
        }

        $profile = $this->getCompanyBillingProfile();

        $invoice = DB::transaction(function () use ($header, $lines, $profile): Invoice {
            $vendor = ! empty($header['vendor_id'])
                ? Vendor::withoutGlobalScopes()->find((int) $header['vendor_id'])
                : null;

            if ($vendor) {
                $vendorAddr = is_array($vendor->address) ? $vendor->address : [];
                $sellerName = $vendor->legal_name ?: $vendor->business_name;
                $sellerGstin = strtoupper(trim((string) ($vendor->gstin ?? '')));
                $sellerPan = strlen($sellerGstin) >= 12 ? substr($sellerGstin, 2, 10) : null;
                $sellerState = $vendor->billing_state ?: ($vendorAddr['state'] ?? $profile['state']);
                $sellerAddress = implode(', ', array_filter([
                    $vendorAddr['line_1'] ?? null,
                    $vendorAddr['city'] ?? null,
                    $vendorAddr['state'] ?? null,
                    $vendorAddr['pincode'] ?? null,
                ])) ?: $profile['address'];
                $prefix = strtoupper(trim((string) ($vendor->invoice_prefix ?: ('V' . str_pad((string) $vendor->id, 2, '0', STR_PAD_LEFT)))));
                $scopeKey = "vendor:{$vendor->id}:invoice";
            } else {
                $sellerName = $profile['legal_name'];
                $sellerGstin = $profile['gstin'];
                $sellerPan = $profile['pan'];
                $sellerState = $profile['state'];
                $sellerAddress = $profile['address'];
                $prefix = $profile['invoice_prefix'];
                $scopeKey = 'company:invoice';
            }

            $buyerGstin = strtoupper(trim((string) ($header['buyer_gstin'] ?? '')));
            $isB2b = $buyerGstin !== '' && IndianStates::isValidGstin($buyerGstin);
            $taxMode = (string) ($header['tax_mode'] ?? $profile['tax_mode']);

            $pos = $this->gst->resolvePlaceOfSupply(
                sellerState: $sellerState,
                sellerGstin: $sellerGstin,
                buyerState: (string) ($header['buyer_state'] ?? ''),
                buyerGstin: $isB2b ? $buyerGstin : null,
            );

            $seq = $this->allocateNextNumber($scopeKey, $prefix);

            $taxableSum = 0.0;
            $discountSum = 0.0;
            $cgstSum = 0.0;
            $sgstSum = 0.0;
            $igstSum = 0.0;
            $linesTotal = 0.0;
            $prepared = [];

            foreach ($lines as $row) {
                $product = ! empty($row['product_id']) ? Product::withoutGlobalScopes()->find((int) $row['product_id']) : null;
                $qty = max(1, (int) ($row['quantity'] ?? 1));
                $unitPrice = round(max(0.0, (float) ($row['unit_price'] ?? $product?->base_price ?? 0)), 2);
                $lineDiscount = round(max(0.0, (float) ($row['discount_amount'] ?? 0)), 2);
                $gstRate = isset($row['gst_rate']) && $row['gst_rate'] !== ''
                    ? (float) $row['gst_rate']
                    : ($product && $product->tax_rate_percent !== null ? (float) $product->tax_rate_percent : $profile['default_gst_rate']);
                $hsn = filled($row['hsn_code'] ?? null)
                    ? trim((string) $row['hsn_code'])
                    : ($product && filled($product->hsn_code) ? (string) $product->hsn_code : $profile['default_hsn']);

                $calc = $this->gst->calculateLine($unitPrice, $qty, $lineDiscount, $gstRate, $pos['is_interstate'], $taxMode);

                $taxableSum = round($taxableSum + $calc['taxable_value'], 2);
                $discountSum = round($discountSum + $lineDiscount, 2);
                $cgstSum = round($cgstSum + $calc['cgst_amount'], 2);
                $sgstSum = round($sgstSum + $calc['sgst_amount'], 2);
                $igstSum = round($igstSum + $calc['igst_amount'], 2);
                $linesTotal = round($linesTotal + $calc['line_total'], 2);

                $prepared[] = [
                    'product_id' => $product?->id,
                    'description' => filled($row['description'] ?? null) ? trim((string) $row['description']) : ($product?->name ?? 'Henley Product'),
                    'variant_label' => filled($row['variant_label'] ?? null) ? trim((string) $row['variant_label']) : null,
                    'sku' => filled($row['sku'] ?? null) ? trim((string) $row['sku']) : null,
                    'hsn_code' => $hsn,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $lineDiscount,
                    'taxable_value' => $calc['taxable_value'],
                    'gst_rate' => $calc['gst_rate'],
                    'cgst_rate' => $calc['cgst_rate'],
                    'cgst_amount' => $calc['cgst_amount'],
                    'sgst_rate' => $calc['sgst_rate'],
                    'sgst_amount' => $calc['sgst_amount'],
                    'igst_rate' => $calc['igst_rate'],
                    'igst_amount' => $calc['igst_amount'],
                    'line_total' => $calc['line_total'],
                ];
            }

            $shipping = round(max(0.0, (float) ($header['shipping_amount'] ?? 0)), 2);
            $totalTax = round($cgstSum + $sgstSum + $igstSum, 2);
            $grandTotal = round($linesTotal + $shipping, 2);

            $invoice = Invoice::create([
                'invoice_number' => $seq['formatted'],
                'financial_year' => $seq['financial_year'],
                'sequence_number' => $seq['sequence'],
                'invoice_type' => $isB2b ? InvoiceType::B2B : InvoiceType::B2C,
                'status' => InvoiceStatus::tryFrom((string) ($header['status'] ?? 'issued')) ?? InvoiceStatus::ISSUED,
                'order_id' => ! empty($header['order_id']) ? (int) $header['order_id'] : null,
                'vendor_id' => $vendor?->id,
                'user_id' => ! empty($header['user_id']) ? (int) $header['user_id'] : null,
                'issued_at' => $header['issued_at'] ?? now(),
                'seller_name' => $sellerName,
                'seller_gstin' => $sellerGstin ?: null,
                'seller_pan' => $sellerPan,
                'seller_state' => $pos['seller_state'],
                'seller_state_code' => $pos['seller_state_code'],
                'seller_address' => $sellerAddress,
                'buyer_name' => trim((string) ($header['buyer_name'] ?? 'Customer')),
                'buyer_business_name' => filled($header['buyer_business_name'] ?? null) ? trim((string) $header['buyer_business_name']) : null,
                'buyer_gstin' => $isB2b ? $buyerGstin : null,
                'buyer_email' => filled($header['buyer_email'] ?? null) ? strtolower(trim((string) $header['buyer_email'])) : null,
                'buyer_phone' => filled($header['buyer_phone'] ?? null) ? trim((string) $header['buyer_phone']) : null,
                'buyer_state' => $pos['buyer_state'],
                'buyer_state_code' => $pos['buyer_state_code'],
                'buyer_address' => filled($header['buyer_address'] ?? null) ? trim((string) $header['buyer_address']) : null,
                'place_of_supply' => $pos['place_of_supply'],
                'is_interstate' => $pos['is_interstate'],
                'tax_mode' => $taxMode,
                'taxable_amount' => $taxableSum,
                'discount_amount' => $discountSum,
                'shipping_amount' => $shipping,
                'cgst_amount' => $cgstSum,
                'sgst_amount' => $sgstSum,
                'igst_amount' => $igstSum,
                'total_tax_amount' => $totalTax,
                'round_off' => 0.00,
                'grand_total' => $grandTotal,
                'currency' => 'INR',
                'notes' => filled($header['notes'] ?? null) ? trim((string) $header['notes']) : $profile['invoice_footer_notes'],
            ]);

            foreach ($prepared as $itemData) {
                InvoiceItem::create(array_merge($itemData, ['invoice_id' => $invoice->id]));
            }

            return $invoice->load('items');
        });

        if ($sendEmail) {
            $this->sendInvoiceEmail($invoice);
        }

        return $invoice;
    }

    /**
     * Issue a sequential FY Credit Note for a full or partial return / refund against an Invoice.
     *
     * @param  array<int, array{invoice_item_id?: int|null, description?: string, hsn_code?: string, quantity: int, unit_price?: float, gst_rate?: float}>|null  $lineInputs
     */
    public function issueCreditNote(
        Invoice $invoice,
        CreditNoteReason $reason,
        User $actor,
        ?array $lineInputs = null,
        ?string $reasonNotes = null,
        bool $sendEmail = true,
    ): CreditNote {
        $profile = $this->getCompanyBillingProfile();

        $creditNote = DB::transaction(function () use ($invoice, $reason, $actor, $lineInputs, $reasonNotes, $profile): CreditNote {
            $lockedInvoice = Invoice::with(['items', 'creditNotes'])
                ->where('id', $invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $remaining = $lockedInvoice->remainingCreditableAmount();
            if ($remaining <= 0) {
                throw new InvalidArgumentException("Invoice {$lockedInvoice->invoice_number} has already been fully credited.");
            }

            // Default to full credit of all invoice items if no partial lines were specified
            if (empty($lineInputs)) {
                $lineInputs = $lockedInvoice->items->map(fn (InvoiceItem $item): array => [
                    'invoice_item_id' => $item->id,
                    'description' => $item->description,
                    'hsn_code' => $item->hsn_code,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'discount_amount' => (float) $item->discount_amount,
                    'gst_rate' => (float) $item->gst_rate,
                ])->all();
            }

            $scopeKey = $lockedInvoice->vendor_id
                ? "vendor:{$lockedInvoice->vendor_id}:credit_note"
                : 'company:credit_note';
            $prefix = $lockedInvoice->vendor_id
                ? 'VCN' . str_pad((string) $lockedInvoice->vendor_id, 2, '0', STR_PAD_LEFT)
                : $profile['credit_note_prefix'];

            $seq = $this->allocateNextNumber($scopeKey, $prefix);

            $taxableSum = 0.0;
            $cgstSum = 0.0;
            $sgstSum = 0.0;
            $igstSum = 0.0;
            $totalSum = 0.0;
            $preparedItems = [];

            foreach ($lineInputs as $row) {
                $refItem = ! empty($row['invoice_item_id'])
                    ? $lockedInvoice->items->firstWhere('id', (int) $row['invoice_item_id'])
                    : null;

                $qty = max(1, (int) ($row['quantity'] ?? $refItem?->quantity ?? 1));
                $unitPrice = isset($row['unit_price']) && $row['unit_price'] !== ''
                    ? round(max(0.0, (float) $row['unit_price']), 2)
                    : (float) ($refItem?->unit_price ?? 0);
                $lineDiscount = isset($row['discount_amount']) ? (float) $row['discount_amount'] : 0.0;
                $gstRate = isset($row['gst_rate']) && $row['gst_rate'] !== ''
                    ? (float) $row['gst_rate']
                    : (float) ($refItem?->gst_rate ?? $profile['default_gst_rate']);
                $hsn = filled($row['hsn_code'] ?? null)
                    ? trim((string) $row['hsn_code'])
                    : ($refItem?->hsn_code ?? $profile['default_hsn']);

                $calc = $this->gst->calculateLine(
                    unitPrice: $unitPrice,
                    quantity: $qty,
                    discountAmount: $lineDiscount,
                    gstRate: $gstRate,
                    isInterstate: (bool) $lockedInvoice->is_interstate,
                    taxMode: (string) ($lockedInvoice->tax_mode ?: 'exclusive'),
                );

                $taxableSum = round($taxableSum + $calc['taxable_value'], 2);
                $cgstSum = round($cgstSum + $calc['cgst_amount'], 2);
                $sgstSum = round($sgstSum + $calc['sgst_amount'], 2);
                $igstSum = round($igstSum + $calc['igst_amount'], 2);
                $totalSum = round($totalSum + $calc['line_total'], 2);

                $preparedItems[] = [
                    'invoice_item_id' => $refItem?->id,
                    'description' => filled($row['description'] ?? null) ? trim((string) $row['description']) : ($refItem?->description ?? 'Return Adjustment'),
                    'hsn_code' => $hsn,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'taxable_value' => $calc['taxable_value'],
                    'gst_rate' => $calc['gst_rate'],
                    'cgst_amount' => $calc['cgst_amount'],
                    'sgst_amount' => $calc['sgst_amount'],
                    'igst_amount' => $calc['igst_amount'],
                    'line_total' => $calc['line_total'],
                ];
            }

            if ($totalSum > ($remaining + 0.05)) {
                throw new InvalidArgumentException(
                    "Credit Note total (₹" . number_format($totalSum, 2) . ") exceeds remaining creditable balance (₹" . number_format($remaining, 2) . ")."
                );
            }

            $totalTax = round($cgstSum + $sgstSum + $igstSum, 2);

            $creditNote = CreditNote::create([
                'credit_note_number' => $seq['formatted'],
                'financial_year' => $seq['financial_year'],
                'sequence_number' => $seq['sequence'],
                'invoice_id' => $lockedInvoice->id,
                'order_id' => $lockedInvoice->order_id,
                'vendor_id' => $lockedInvoice->vendor_id,
                'user_id' => $lockedInvoice->user_id,
                'issued_at' => now(),
                'reason' => $reason,
                'reason_notes' => filled($reasonNotes) ? trim($reasonNotes) : null,
                'taxable_amount' => $taxableSum,
                'cgst_amount' => $cgstSum,
                'sgst_amount' => $sgstSum,
                'igst_amount' => $igstSum,
                'total_tax_amount' => $totalTax,
                'total_amount' => $totalSum,
                'status' => 'issued',
                'issued_by_user_id' => $actor->id,
            ]);

            foreach ($preparedItems as $item) {
                CreditNoteItem::create(array_merge($item, ['credit_note_id' => $creditNote->id]));
            }

            $newRemaining = max(0.0, round($remaining - $totalSum, 2));
            $lockedInvoice->update([
                'status' => $newRemaining <= 0.05 ? InvoiceStatus::CREDITED : InvoiceStatus::PARTIALLY_CREDITED,
            ]);

            return $creditNote->load(['items', 'invoice']);
        });

        if ($sendEmail) {
            $this->sendCreditNoteEmail($creditNote);
        }

        return $creditNote;
    }

    public function sendInvoiceEmail(Invoice $invoice): bool
    {
        if (! filled($invoice->buyer_email)) {
            return false;
        }

        try {
            $invoice->loadMissing(['items', 'order']);
            Mail::to($invoice->buyer_email)->send(new InvoiceMailable($invoice));
            $invoice->forceFill(['emailed_at' => now()])->saveQuietly();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Invoice email skipped/failed (check MAIL_* settings)', [
                'invoice_number' => $invoice->invoice_number,
                'email' => $invoice->buyer_email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function sendCreditNoteEmail(CreditNote $creditNote): bool
    {
        $creditNote->loadMissing(['invoice', 'items']);
        $email = $creditNote->invoice?->buyer_email;

        if (! filled($email)) {
            return false;
        }

        try {
            Mail::to($email)->send(new CreditNoteMailable($creditNote));
            $creditNote->forceFill(['emailed_at' => now()])->saveQuietly();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Credit Note email skipped/failed (check MAIL_* settings)', [
                'credit_note_number' => $creditNote->credit_note_number,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

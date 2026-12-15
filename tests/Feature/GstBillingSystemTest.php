<?php

declare(strict_types=1);

use App\Enums\CreditNoteReason;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\GstCalculatorService;
use App\Services\GstReportExportService;
use App\Services\InvoiceService;
use App\Services\SimpleInvoicePdfRenderer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('financial year calculation follows Indian April to March fiscal calendar', function (): void {
    $gst = app(GstCalculatorService::class);

    expect($gst->financialYear(Carbon::create(2026, 3, 31)))->toBe('25-26');
    expect($gst->financialYear(Carbon::create(2026, 4, 1)))->toBe('26-27');
    expect($gst->financialYear(Carbon::create(2026, 12, 10)))->toBe('26-27');
});

test('GST calculator splits intra-state into CGST+SGST and inter-state into IGST', function (): void {
    $gst = app(GstCalculatorService::class);

    $intra = $gst->calculateLine(1000.0, 2, 0.0, 5.0, isInterstate: false, taxMode: 'exclusive');
    expect($intra['taxable_value'])->toBe(2000.0)
        ->and($intra['cgst_amount'])->toBe(50.0)
        ->and($intra['sgst_amount'])->toBe(50.0)
        ->and($intra['igst_amount'])->toBe(0.0)
        ->and($intra['line_total'])->toBe(2100.0);

    $inter = $gst->calculateLine(1000.0, 2, 0.0, 12.0, isInterstate: true, taxMode: 'exclusive');
    expect($inter['taxable_value'])->toBe(2000.0)
        ->and($inter['cgst_amount'])->toBe(0.0)
        ->and($inter['sgst_amount'])->toBe(0.0)
        ->and($inter['igst_amount'])->toBe(240.0)
        ->and($inter['line_total'])->toBe(2240.0);

    $inclusive = $gst->calculateLine(1050.0, 1, 0.0, 5.0, isInterstate: false, taxMode: 'inclusive');
    expect($inclusive['taxable_value'])->toBe(1000.0)
        ->and($inclusive['cgst_amount'])->toBe(25.0)
        ->and($inclusive['sgst_amount'])->toBe(25.0)
        ->and($inclusive['line_total'])->toBe(1050.0);
});

test('automatic invoice generation uses FY sequential numbering, product HSN/GST, and B2B GSTIN', function (): void {
    $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
    $product = Product::create([
        'name' => 'Kashmiri Saffron Reserve',
        'slug' => 'kashmiri-saffron-reserve',
        'description' => 'Grade A1 Saffron',
        'base_price' => 2000.00,
        'tax_rate_percent' => 12.00,
        'hsn_code' => '0910',
    ]);

    $order = Order::create([
        'order_number' => 'HNL-2026-B2B001',
        'user_id' => $customer->id,
        'customer_snapshot' => ['name' => 'Aarav', 'email' => 'aarav@acme.in', 'phone' => '9876543210'],
        'buyer_business_name' => 'Acme Hospitality Pvt Ltd',
        'buyer_gstin' => '27AABCU9603R1ZM',
        'is_b2b' => true,
        'shipping_address' => ['state' => 'Maharashtra', 'city' => 'Mumbai', 'pincode' => '400001'],
        'billing_address' => ['state' => 'Maharashtra', 'city' => 'Mumbai', 'pincode' => '400001'],
        'subtotal' => 2000.00,
        'discount_amount' => 0.00,
        'tax_amount' => 240.00,
        'shipping_amount' => 0.00,
        'grand_total' => 2240.00,
        'status' => OrderStatus::CONFIRMED,
        'payment_status' => PaymentStatus::CAPTURED,
        'placed_at' => Carbon::create(2026, 6, 15),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'variant_label' => '5g Tin',
        'sku' => 'HNL-SAF-5G',
        'unit_price' => 2000.00,
        'quantity' => 1,
        'line_total' => 2000.00,
    ]);

    $service = app(InvoiceService::class);
    $invoices = $service->generateForOrder($order, sendEmail: false);

    expect($invoices)->toHaveCount(1);
    /** @var Invoice $invoice */
    $invoice = $invoices->first();

    expect($invoice->invoice_number)->toBe('HNL/26-27/0001')
        ->and($invoice->invoice_type)->toBe(InvoiceType::B2B)
        ->and($invoice->buyer_gstin)->toBe('27AABCU9603R1ZM')
        ->and($invoice->is_interstate)->toBeTrue()
        ->and((float) $invoice->igst_amount)->toBe(240.0)
        ->and((float) $invoice->cgst_amount)->toBe(0.0)
        ->and($invoice->items->first()->hsn_code)->toBe('0910');

    // Idempotent second call returns existing invoice without incrementing sequence
    $again = $service->generateForOrder($order, sendEmail: false);
    expect($again->first()->id)->toBe($invoice->id);
});

test('vendor-wise split invoicing issues separate sequential invoices per independent vendor', function (): void {
    Setting::updateOrCreate(['key' => 'vendor_wise_invoicing'], ['group' => 'tax', 'value' => '1', 'type' => 'boolean']);

    $vendorA = Vendor::create([
        'business_name' => 'Darjeeling First Estate',
        'slug' => 'darjeeling-first',
        'email' => 'v1@estate.in',
        'gstin' => '19AABCU9603R1Z1',
        'billing_state' => 'West Bengal',
        'invoice_prefix' => 'DFE',
        'status' => VendorStatus::APPROVED,
    ]);
    $vendorB = Vendor::create([
        'business_name' => 'Assam Gold Tea Co',
        'slug' => 'assam-gold',
        'email' => 'v2@estate.in',
        'gstin' => '18AABCU9603R1Z2',
        'billing_state' => 'Assam',
        'invoice_prefix' => 'AGT',
        'status' => VendorStatus::APPROVED,
    ]);

    $order = Order::create([
        'order_number' => 'HNL-2026-VEND01',
        'customer_snapshot' => ['name' => 'Meera', 'email' => 'meera@test.in'],
        'shipping_address' => ['state' => 'West Bengal', 'city' => 'Kolkata', 'pincode' => '700001'],
        'billing_address' => ['state' => 'West Bengal', 'city' => 'Kolkata', 'pincode' => '700001'],
        'subtotal' => 1500.00,
        'discount_amount' => 0.00,
        'tax_amount' => 75.00,
        'shipping_amount' => 0.00,
        'grand_total' => 1575.00,
        'status' => OrderStatus::CONFIRMED,
        'payment_status' => PaymentStatus::CAPTURED,
        'placed_at' => Carbon::create(2026, 7, 10),
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'vendor_id' => $vendorA->id,
        'product_name' => 'Darjeeling White Tea',
        'variant_label' => '100g Tin',
        'sku' => 'DFE-WT-100',
        'unit_price' => 1000.00,
        'quantity' => 1,
        'line_total' => 1000.00,
    ]);
    OrderItem::create([
        'order_id' => $order->id,
        'vendor_id' => $vendorB->id,
        'product_name' => 'Assam Orthodox',
        'variant_label' => '100g Tin',
        'sku' => 'AGT-AO-100',
        'unit_price' => 500.00,
        'quantity' => 1,
        'line_total' => 500.00,
    ]);

    $invoices = app(InvoiceService::class)->generateForOrder($order, sendEmail: false);
    expect($invoices)->toHaveCount(2);

    $invA = $invoices->firstWhere('vendor_id', $vendorA->id);
    $invB = $invoices->firstWhere('vendor_id', $vendorB->id);

    expect($invA->invoice_number)->toBe('DFE/26-27/0001')
        ->and($invA->is_interstate)->toBeFalse();
    expect($invB->invoice_number)->toBe('AGT/26-27/0001')
        ->and($invB->is_interstate)->toBeTrue();
});

test('credit notes, pure-PHP PDF output, GSTR-1 exports, and customer access control work end-to-end', function (): void {
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);
    $owner = User::factory()->create(['role' => UserRole::CUSTOMER]);
    $other = User::factory()->create(['role' => UserRole::CUSTOMER]);

    $service = app(InvoiceService::class);
    $invoice = $service->createManualInvoice([
        'user_id' => $owner->id,
        'buyer_name' => $owner->name,
        'buyer_email' => $owner->email,
        'buyer_state' => 'West Bengal',
        'tax_mode' => 'exclusive',
    ], [
        [
            'description' => 'Darjeeling Muscatel 100g',
            'hsn_code' => '0902',
            'quantity' => 2,
            'unit_price' => 500.00,
            'gst_rate' => 5.0,
        ],
    ], sendEmail: false);

    // Issue partial credit note for 1 tin
    $cn = $service->issueCreditNote(
        invoice: $invoice,
        reason: CreditNoteReason::RETURN,
        actor: $admin,
        lineInputs: [[
            'description' => 'Darjeeling Muscatel 100g',
            'hsn_code' => '0902',
            'quantity' => 1,
            'unit_price' => 500.00,
            'gst_rate' => 5.0,
        ]],
        reasonNotes: 'Damaged tin returned',
        sendEmail: false,
    );

    expect($cn->credit_note_number)->toStartWith('CN/')
        ->and((float) $cn->total_amount)->toBe(525.0)
        ->and($invoice->fresh()->status)->toBe(InvoiceStatus::PARTIALLY_CREDITED);

    // Pure-PHP PDF renderer produces valid PDF 1.4 binary bytes
    $renderer = app(SimpleInvoicePdfRenderer::class);
    $invPdf = $renderer->renderInvoice($invoice->fresh(['items', 'order']));
    $cnPdf = $renderer->renderCreditNote($cn->fresh(['items', 'invoice']));
    expect($invPdf)->toStartWith('%PDF-1.4')->toContain('%%EOF');
    expect($cnPdf)->toStartWith('%PDF-1.4')->toContain('%%EOF');

    // GSTR-1 Excel & CSV export endpoints stream valid content
    $exporter = app(GstReportExportService::class);
    expect($exporter->streamGstr1Excel()->getStatusCode())->toBe(200);
    expect($exporter->streamInvoicesCsv()->getStatusCode())->toBe(200);

    // Customer ownership enforcement via API token
    $ownerToken = $owner->issueApiToken();
    $otherToken = $other->issueApiToken();

    $this->get("/api/account/invoices/{$invoice->id}/pdf?token={$ownerToken}")->assertOk();
    $this->get("/api/account/credit-notes/{$cn->id}/pdf?token={$ownerToken}")->assertOk();
    $this->get("/api/account/invoices/{$invoice->id}/pdf?token={$otherToken}")->assertForbidden();
    $this->get("/api/account/credit-notes/{$cn->id}/pdf?token={$otherToken}")->assertForbidden();
});

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * GST-Compliant Tax Invoice (B2C / B2B, Company or Vendor-Wise).
 *
 * @property int $id
 * @property string $invoice_number
 * @property string $financial_year
 * @property int $sequence_number
 * @property InvoiceType $invoice_type
 * @property InvoiceStatus $status
 * @property bool $is_interstate
 * @property float $taxable_amount
 * @property float $cgst_amount
 * @property float $sgst_amount
 * @property float $igst_amount
 * @property float $total_tax_amount
 * @property float $grand_total
 */
class Invoice extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'financial_year',
        'sequence_number',
        'invoice_type',
        'status',
        'order_id',
        'distributor_sale_id',
        'vendor_id',
        'user_id',
        'issued_at',
        'seller_name',
        'seller_gstin',
        'seller_pan',
        'seller_state',
        'seller_state_code',
        'seller_address',
        'buyer_name',
        'buyer_business_name',
        'buyer_gstin',
        'buyer_email',
        'buyer_phone',
        'buyer_state',
        'buyer_state_code',
        'buyer_address',
        'place_of_supply',
        'is_interstate',
        'tax_mode',
        'taxable_amount',
        'discount_amount',
        'shipping_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_tax_amount',
        'round_off',
        'grand_total',
        'currency',
        'emailed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'invoice_type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'sequence_number' => 'integer',
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'is_interstate' => 'boolean',
            'taxable_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'shipping_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'total_tax_amount' => 'decimal:2',
            'round_off' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<DistributorSale, $this>
     */
    public function distributorSale(): BelongsTo
    {
        return $this->belongsTo(DistributorSale::class);
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function creditedTotal(): float
    {
        return round((float) $this->creditNotes()->sum('total_amount'), 2);
    }

    public function remainingCreditableAmount(): float
    {
        return max(0.0, round((float) $this->grand_total - $this->creditedTotal(), 2));
    }
}

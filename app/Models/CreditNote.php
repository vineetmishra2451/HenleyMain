<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CreditNoteReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * GST Credit Note linked to a Tax Invoice for Returns, Refunds, or Adjustments.
 *
 * @property int $id
 * @property string $credit_note_number
 * @property string $financial_year
 * @property CreditNoteReason $reason
 * @property float $total_amount
 */
class CreditNote extends Model
{
    protected $fillable = [
        'credit_note_number',
        'financial_year',
        'sequence_number',
        'invoice_id',
        'order_id',
        'vendor_id',
        'user_id',
        'issued_at',
        'reason',
        'reason_notes',
        'taxable_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_tax_amount',
        'total_amount',
        'status',
        'issued_by_user_id',
        'emailed_at',
    ];

    protected function casts(): array
    {
        return [
            'reason' => CreditNoteReason::class,
            'sequence_number' => 'integer',
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'taxable_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'total_tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * @return HasMany<CreditNoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }
}

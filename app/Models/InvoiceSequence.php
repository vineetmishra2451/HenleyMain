<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Concurrency-safe financial-year sequential counter for Invoices and Credit Notes.
 */
class InvoiceSequence extends Model
{
    protected $fillable = [
        'scope_key',
        'financial_year',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}

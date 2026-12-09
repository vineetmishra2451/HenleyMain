<?php

declare(strict_types=1);

namespace App\Filament\Vendor\Resources\Invoices\Pages;

use App\Filament\Vendor\Resources\Invoices\VendorInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListVendorInvoices extends ListRecords
{
    protected static string $resource = VendorInvoiceResource::class;
}

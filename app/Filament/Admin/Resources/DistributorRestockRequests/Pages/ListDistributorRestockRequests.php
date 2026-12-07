<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DistributorRestockRequests\Pages;

use App\Filament\Admin\Resources\DistributorRestockRequests\DistributorRestockRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListDistributorRestockRequests extends ListRecords
{
    protected static string $resource = DistributorRestockRequestResource::class;
}

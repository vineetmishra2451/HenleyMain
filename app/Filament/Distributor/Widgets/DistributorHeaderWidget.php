<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Widgets;

use App\Models\Distributor;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class DistributorHeaderWidget extends Widget
{
    protected string $view = 'filament.distributor.widgets.distributor-header';

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function getDistributor(): ?Distributor
    {
        return Auth::user()?->distributor;
    }
}

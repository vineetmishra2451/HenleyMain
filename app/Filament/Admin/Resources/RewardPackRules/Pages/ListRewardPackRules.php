<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardPackRules\Pages;

use App\Filament\Admin\Resources\RewardPackRules\RewardPackRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRewardPackRules extends ListRecords
{
    protected static string $resource = RewardPackRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add Pack Weight Rule'),
        ];
    }
}

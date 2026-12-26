<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardPackRules\Pages;

use App\Filament\Admin\Resources\RewardPackRules\RewardPackRuleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRewardPackRule extends CreateRecord
{
    protected static string $resource = RewardPackRuleResource::class;

    protected function getRedirectUrl(): string
    {
        return RewardPackRuleResource::getUrl('index');
    }
}

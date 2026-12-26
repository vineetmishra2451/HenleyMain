<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardPackRules\Pages;

use App\Filament\Admin\Resources\RewardPackRules\RewardPackRuleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRewardPackRule extends EditRecord
{
    protected static string $resource = RewardPackRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return RewardPackRuleResource::getUrl('index');
    }
}

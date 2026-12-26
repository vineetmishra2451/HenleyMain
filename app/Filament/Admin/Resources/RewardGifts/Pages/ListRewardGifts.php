<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardGifts\Pages;

use App\Filament\Admin\Resources\RewardGifts\RewardGiftResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRewardGifts extends ListRecords
{
    protected static string $resource = RewardGiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add Premium Gift'),
        ];
    }
}

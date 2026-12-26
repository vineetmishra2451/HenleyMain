<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardGifts\Pages;

use App\Filament\Admin\Resources\RewardGifts\RewardGiftResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRewardGift extends CreateRecord
{
    protected static string $resource = RewardGiftResource::class;

    protected function getRedirectUrl(): string
    {
        return RewardGiftResource::getUrl('index');
    }
}

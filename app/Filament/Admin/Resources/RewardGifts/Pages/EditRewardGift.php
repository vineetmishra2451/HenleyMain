<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\RewardGifts\Pages;

use App\Filament\Admin\Resources\RewardGifts\RewardGiftResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRewardGift extends EditRecord
{
    protected static string $resource = RewardGiftResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return RewardGiftResource::getUrl('index');
    }
}

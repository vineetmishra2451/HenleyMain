<?php

declare(strict_types=1);

namespace App\Filament\Distributor\Pages;

use App\Models\Distributor;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class Account extends Page
{
    protected static ?string $navigationLabel = 'Account';

    protected static ?string $title = 'Partner Account & Security';

    protected static ?string $slug = 'account';

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected string $view = 'filament.distributor.pages.account';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public function getDistributor(): ?Distributor
    {
        return Auth::user()?->distributor;
    }

    public function updatePassword(): void
    {
        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => 'required|string|min:8|same:newPasswordConfirmation',
        ]);

        $user = Auth::user();
        if (! $user || ! Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'The current password is incorrect.');

            return;
        }

        $user->update(['password' => $this->newPassword]);

        $this->currentPassword = '';
        $this->newPassword = '';
        $this->newPasswordConfirmation = '';

        Notification::make()
            ->title('Password Updated')
            ->success()
            ->send();
    }

    public function logout(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        $this->redirect(Filament::getLoginUrl() ?? url('/distributor/login'));
    }
}

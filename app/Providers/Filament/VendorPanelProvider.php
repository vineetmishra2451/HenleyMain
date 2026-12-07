<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class VendorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $usePathMode = config('domains.panel_mode', 'domain') === 'path';

        $panel = $panel
            ->id('vendor')
            ->path($usePathMode ? 'vendor' : '/');

        if (! $usePathMode) {
            $panel = $panel->domain(config('domains.vendor', 'vendor.henley.com') ?: 'vendor.henley.com');
        }

        return $panel
            ->brandName('Henley — Vendor')
            ->brandLogo(fn () => view('filament.vendor.logo'))
            ->favicon('/favicon.ico')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
                    ? app(Vite::class)('resources/css/filament/panels.css')
                    : ''
            )
            ->colors([
                'primary' => Color::hex('#4B1421'),
            ])
            ->login(\App\Filament\Pages\Auth\Login::class)
            ->passwordReset()
            ->authGuard('web')
            ->discoverResources(in: app_path('Filament/Vendor/Resources'), for: 'App\\Filament\\Vendor\\Resources')
            ->discoverPages(in: app_path('Filament/Vendor/Pages'), for: 'App\\Filament\\Vendor\\Pages')
            ->discoverWidgets(in: app_path('Filament/Vendor/Widgets'), for: 'App\\Filament\\Vendor\\Widgets')
            ->pages([
                \App\Filament\Vendor\Pages\Dashboard::class,
            ])
            ->navigationGroups([
                'Sales',
            ])
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

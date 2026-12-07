<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class DistributorPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $usePathMode = config('domains.panel_mode', 'domain') === 'path';

        $panel = $panel
            ->id('distributor')
            ->path($usePathMode ? 'distributor' : '/');

        if (! $usePathMode) {
            $panel = $panel->domain(config('domains.distributor', 'distributor.henley.com') ?: 'distributor.henley.com');
        }

        return $panel
            ->brandName('Henley — Distributor')
            ->brandLogo(fn () => view('filament.distributor.logo'))
            ->favicon('/favicon.ico')
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
                    ? app(Vite::class)(['resources/css/filament/panels.css', 'resources/js/unit-qr.js'])
                    : ''
            )
            ->colors([
                'primary' => Color::hex('#4B1421'),
            ])
            ->login(\App\Filament\Pages\Auth\Login::class)
            ->authGuard('web')
            ->discoverResources(in: app_path('Filament/Distributor/Resources'), for: 'App\\Filament\\Distributor\\Resources')
            ->discoverPages(in: app_path('Filament/Distributor/Pages'), for: 'App\\Filament\\Distributor\\Pages')
            ->discoverWidgets(in: app_path('Filament/Distributor/Widgets'), for: 'App\\Filament\\Distributor\\Widgets')
            ->pages([
                \App\Filament\Distributor\Pages\Dashboard::class,
            ])
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

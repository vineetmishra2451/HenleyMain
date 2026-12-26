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

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $usePathMode = config('domains.panel_mode', 'domain') === 'path';

        $panel = $panel
            ->default()
            ->id('admin')
            ->path($usePathMode ? 'admin' : '/');

        if (! $usePathMode) {
            $panel = $panel->domain(config('domains.admin', 'admin.henley.com') ?: 'admin.henley.com');
        }

        return $panel
            ->brandName('Henley — Admin')
            ->brandLogo(fn () => view('filament.admin.logo'))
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
            ->passwordReset()
            ->authGuard('web')
            ->navigationGroups([
                'Catalog',
                'Commerce',
                'Logistics & Delivery',
                'Billing & GST',
                'Distribution',
                'Family Rewards',
                'Reports',
                'CMS',
                'Administration',
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                \App\Filament\Admin\Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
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

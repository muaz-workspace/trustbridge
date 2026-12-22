<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsIconAlias;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        // The menu button is "three lines" (☰) both when the menu is closed and open, like a phone app.
        FilamentIcon::register([
            PanelsIconAlias::SIDEBAR_EXPAND_BUTTON => Heroicon::OutlinedBars3,
            PanelsIconAlias::SIDEBAR_EXPAND_BUTTON_RTL => Heroicon::OutlinedBars3,
            PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => Heroicon::OutlinedBars3BottomLeft,
            PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON_RTL => Heroicon::OutlinedBars3BottomRight,
        ]);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class) // one sign in page for everyone: /admin/login opens /app/login
            ->profile() // top-right menu > Profile: the admin can change their own password
            ->brandName('TrustBridge Admin')
            // Logo + flat theme CSS in filament/theme.blade.php (role accent colour from RoleTheme)
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.25rem')
            ->favicon('/favicon.svg?v=2') // browser tab icon, same shield as the website
            // IBM Plex Sans: an institutional, bank-like voice and clear tabular figures for RM amounts (instead of the default Inter)
            ->font('IBM Plex Sans')
            ->colors([
                // Primary = TrustBridge navy (the role colour from RoleTheme replaces it per staff role in theme.blade.php)
                'primary' => array_replace(Color::hex('#1B3570'), [600 => Color::convertToOklch('#1B3570'), 700 => Color::hex('#1B3570')[950]]),
                'info' => Color::Teal,      // app Teal
                'success' => Color::Green,
                'warning' => Color::Amber,
                'danger' => Color::Red,
                'gray' => Color::Slate,
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme'))
            // Sign-in page: navy panel beside the form (only for guests, so the Profile page keeps its normal layout)
            // Menu = slim icon bar; the ☰ button in the top bar opens the full menu with names. (Default closed: theme.blade.php)
            ->sidebarCollapsibleOnDesktop()
            // Menu sections, in this order (each resource sets its own $navigationGroup)
            ->navigationGroups(['Work queue', 'Money', 'People', 'Records'])
            ->collapsedSidebarWidth('5rem')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class, // App\Filament\Pages\Dashboard: work queue + totals + charts
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Http\Middleware\CheckPasswordChange;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->userMenuItems([
                MenuItem::make()
                    ->label('Profil & Password (SIPETRA)')
                    ->url(fn (): string => rtrim(config('services.sipetra.base_url', 'https://bpsdemak.com'), '/') . '/account')
                    ->icon('heroicon-o-shield-check')
                    ->openUrlInNewTab(),
                MenuItem::make()
                    ->label('Sinkronkan Profil dari SIPETRA')
                    ->url(fn (): string => route('sipetra.login'))
                    ->icon('heroicon-o-arrow-path'),
            ])
            ->brandName('Portal CKP')
            ->brandLogo(fn () => view('filament.admin.logo', [
                'appName' => 'Portal CKP',
                'subtitle' => 'BPS Kabupaten Demak',
            ]))
            ->brandLogoHeight('2.25rem')
            ->favicon(fn () => asset('images/logo_bps.png'))
            ->colors([
                'primary' => Color::generateV3Palette('#005596'),
                'gray' => Color::Slate,
                'info' => Color::generateV3Palette('#0284C7'),
                'success' => Color::generateV3Palette('#2E8B57'),
                'warning' => Color::generateV3Palette('#D97706'),
                'danger' => Color::Rose,
            ])
            ->font('Plus Jakarta Sans')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('16.5rem')
            ->maxContentWidth(Width::ScreenTwoExtraLarge)
            ->navigationGroups([
                NavigationGroup::make('CKP & KIPAPP'),
                NavigationGroup::make('Penilaian Kinerja')->collapsed(),
                NavigationGroup::make('Master Data'),
                NavigationGroup::make('Pengaturan & Akses')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                // Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                // Widgets\AccountWidget::class,
            ])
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
                CheckPasswordChange::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup('Pengaturan & Akses')
                    ->navigationLabel('Hak Akses (Roles)')
                    ->navigationIcon('heroicon-o-shield-check')
                    ->navigationSort(3),
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}


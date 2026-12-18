<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Widgets\CaseCreationTrendChart;
use App\Filament\Widgets\CaseStatusChart;
use App\Filament\Widgets\PhotographerAllocatedCases;
use App\Filament\Widgets\PhotographerStatsOverview;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\UserMenuPosition;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('/')
            ->login(Login::class)       // Enables custom split login page
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->recoverable()
                    ->codeWindow(1),
            ], isRequired: true)
            ->passwordReset()            // Enables "Forgot Password?" link
            ->passwordReset(RequestPasswordReset::class)
            ->brandName('CID Studios')
            ->favicon(asset('badge.jpeg'))
            ->viteTheme(['resources/css/filament/admin/theme.css'])
            ->colors([
                'primary' => '#d4af37',
                'success' => '#1d4e89',
                'warning' => '#d4af37',
                'danger' => '#c2185b',
            ])
            ->topbar(true)
            ->darkMode(true)
            ->themeSwitcher(true)
            ->userMenu(true, UserMenuPosition::Topbar)
            ->sidebarWidth('14rem')
            ->collapsedSidebarWidth('4rem')
            ->sidebarCollapsibleOnDesktop(true)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                PhotographerStatsOverview::class,
                CaseStatusChart::class,
                CaseCreationTrendChart::class,
                PhotographerAllocatedCases::class,
            ])
            ->userMenuItems([
                'profile' => Action::make('profile')
                    ->label(fn (): string => trim((Auth::user()?->getFilamentName() ?? 'User').' • '.(Auth::user()?->role ?? 'USER'))),
            ])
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

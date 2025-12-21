<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('app')
            ->path('app')
            ->login()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\\Filament\\App\\Resources')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/Inventory/Filament/Resources'), for: 'Modules\\Inventory\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/Sales/Filament/Resources'), for: 'Modules\\Sales\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/Purchasing/Filament/Resources'), for: 'Modules\\Purchasing\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/POS/Filament/Resources'), for: 'Modules\\POS\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/Core/Filament/Resources'), for: 'Modules\\Core\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/Finance/Filament/Resources'), for: 'Modules\\Finance\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/HR/Filament/Resources'), for: 'Modules\\HR\\Filament\\Resources')
            ->discoverResources(in: base_path('modules/CRM/Filament/Resources'), for: 'Modules\\CRM\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\\Filament\\App\\Pages')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverPages(in: base_path('modules/Inventory/Filament/Pages'), for: 'Modules\\Inventory\\Filament\\Pages')
            ->discoverPages(in: base_path('modules/POS/Filament/Pages'), for: 'Modules\\POS\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\\Filament\\App\\Widgets')
            ->discoverWidgets(in: base_path('modules/Inventory/Filament/Widgets'), for: 'Modules\\Inventory\\Filament\\Widgets')
            ->discoverWidgets(in: base_path('modules/Finance/Filament/Widgets'), for: 'Modules\\Finance\\Filament\\Widgets')
            ->discoverWidgets(in: base_path('modules/Analytics/Filament/Widgets'), for: 'Modules\\Analytics\\Filament\\Widgets')
            ->discoverWidgets(in: base_path('modules/HR/Filament/Widgets'), for: 'Modules\\HR\\Filament\\Widgets')
            ->discoverWidgets(in: base_path('modules/POS/Filament/Widgets'), for: 'Modules\\POS\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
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
                // Disable tenancy middleware for local development
                // \Stancl\Tenancy\Middleware\InitializeTenancyByDomain::class,
                // \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class,
                // Temporarily disable subscription middleware for development
                // \Modules\Core\Http\Middleware\EnforceSubscriptionReadOnly::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Core\Http\Middleware\EnforceSubscriptionReadOnly;
use Modules\Core\Services\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/**
 * The workspace application (/app on each tenant domain).
 *
 * Every module contributes resources, pages and widgets from modules/{Module}/Filament.
 * Access to each screen is decided by the screen itself (plan + permission), see
 * Modules\Core\Filament\Concerns\ChecksModuleAccess.
 */
class AppPanelProvider extends PanelProvider
{
    /** Modules whose Filament folders are discovered, in navigation order. */
    public const MODULES = ['Core', 'Sales', 'POS', 'Inventory', 'Purchasing', 'Finance', 'Assets', 'CRM', 'HR', 'Reports'];

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->id('app')
            ->path('app')
            ->login()
            ->passwordReset()
            ->profile(isSimple: false)
            ->brandName(fn () => tenancy()->initialized ? app(Settings::class)->companyName() : config('app.name'))
            ->colors([
                'primary' => Color::Emerald,
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->navigationGroups([
                NavigationGroup::make('Sales'),
                NavigationGroup::make('Point of Sale'),
                NavigationGroup::make('Inventory'),
                NavigationGroup::make('Purchasing'),
                NavigationGroup::make('Accounting'),
                NavigationGroup::make('Customers & CRM'),
                NavigationGroup::make('HR & Payroll'),
                NavigationGroup::make('Reports'),
                NavigationGroup::make('Settings')->collapsed(),
            ])
            ->pages([
                Pages\Dashboard::class,
            ]);

        // Custom theme (compiled with `npm run build`) so Tailwind classes in module views exist.
        // Skipped until built, so the panel always works with Filament's default stylesheet.
        $manifest = public_path('build/manifest.json');

        if (is_file($manifest) && str_contains((string) file_get_contents($manifest), 'resources/css/filament/app/theme.css')) {
            $panel->viteTheme('resources/css/filament/app/theme.css');
        }

        foreach (self::MODULES as $module) {
            $base = base_path("modules/{$module}/Filament");
            $namespace = "Modules\\{$module}\\Filament";

            is_dir("{$base}/Resources") && $panel->discoverResources(in: "{$base}/Resources", for: "{$namespace}\\Resources");
            is_dir("{$base}/Pages") && $panel->discoverPages(in: "{$base}/Pages", for: "{$namespace}\\Pages");
            is_dir("{$base}/Widgets") && $panel->discoverWidgets(in: "{$base}/Widgets", for: "{$namespace}\\Widgets");
        }

        return $panel
            // Persistent: re-applied by Livewire to its background update requests, so those
            // requests also run inside the workspace. Tenancy first, so authentication uses
            // the workspace database.
            ->middleware([
                InitializeTenancyByDomain::class,
                PreventAccessFromCentralDomains::class,
            ], isPersistent: true)
            // Not persistent: Livewire's own route already runs the session, cookie and CSRF
            // middleware; running them twice per request resets the session ("page expired").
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
            ->middleware([
                EnforceSubscriptionReadOnly::class,
            ], isPersistent: true)
            ->authMiddleware([
                Authenticate::class,
            ], isPersistent: true);
    }
}

<?php

namespace App\Providers\Filament;

use App\Filament\App\Pages\CompareBranches;
use App\Filament\App\Pages\Dashboard;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use App\Filament\App\Pages\YourPlan;
use App\Filament\App\Stock\Pages\StockDashboard;
use App\Filament\Auth\Login;
use App\Filament\Shared\BackOfficeLook;
use App\Http\Middleware\UseCompanyTimezone;
use App\Models\Company;
use App\Support\MenuAccess;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Restaurant back office for owners and managers: /app/{company-slug}/...
 * Each company is a Filament tenant, so every resource is automatically
 * limited to the company in the URL (through each model's company() relation).
 */
class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return BackOfficeLook::panel($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->brandName('Roumdoul Order')
            ->login(Login::class)
            ->registration()
            ->passwordReset()
            ->profile()
            ->spa()
            ->tenant(Company::class, slugAttribute: 'slug', ownershipRelationship: 'company')
            ->tenantRegistration(RegisterCompany::class)
            ->tenantProfile(EditCompanyProfile::class)
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            // Branch "Areas & menu" is a view page; its areas and menu must stay editable there.
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            // "Use my current location" on the branch form (public/js/use-my-location.js).
            ->renderHook(PanelsRenderHook::BODY_END, fn () => new HtmlString(
                '<script src="'.asset('js/use-my-location.js').'?v='.@filemtime(public_path('js/use-my-location.js')).'"></script>',
            ))
            // Menu order follows an owner's day: Today (dashboard) → Sales → Menu → Stock, then setup and the plan.
            ->navigationGroups([
                'Sales',
                'Menu',
                'Stock',
                'Setup',
                'Account',
            ])
            ->navigationItems([
                // Restaurant settings also live in the restaurant switcher; most owners look for them here.
                NavigationItem::make('Restaurant settings')
                    ->group('Setup')
                    ->sort(0)
                    ->icon(Heroicon::OutlinedCog6Tooth)
                    ->url(fn () => Filament::getTenantProfileUrl())
                    ->isActiveWhen(fn () => request()->routeIs('filament.app.tenant.profile'))
                    ->visible(fn () => MenuAccess::isOwner()),
            ])
            ->errorNotifications(fn () => app()->environment('production'))
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\Filament\App\Resources')
            ->discoverResources(in: app_path('Filament/App/Stock/Resources'), for: 'App\Filament\App\Stock\Resources')
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\Filament\App\Widgets')
            // Plan payment due soon or late (read-only), on every back-office page.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.app.billing-banner'))
            ->pages([
                Dashboard::class,
                YourPlan::class,
                StockDashboard::class,
                CompareBranches::class,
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
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->tenantMiddleware([
                UseCompanyTimezone::class,
            ], isPersistent: true);
    }
}

<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Branches\BranchResource;
use App\Filament\App\Resources\DiningTables\DiningTableResource;
use App\Filament\App\Resources\MenuItems\MenuItemResource;
use App\Filament\App\Resources\Staff\StaffResource;
use App\Support\MenuAccess;
use App\Support\Tenant;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;

/**
 * "Get ready to take QR orders": the setup steps in the order they make sense, each with a tick
 * when done and a link to the right screen. The first open step is highlighted as "next".
 * Hides itself once every step is done, so a running café does not see it any more.
 */
class SetupChecklist extends Widget
{
    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.setup-checklist';

    public static function canView(): bool
    {
        $steps = self::steps();

        return $steps !== [] && collect($steps)->contains(fn (array $step) => ! $step['done']);
    }

    /**
     * @return list<array{name: string, hint: string, done: bool, url: ?string, go: string}>
     */
    public static function steps(): array
    {
        $company = Tenant::current();

        if (! $company) {
            return [];
        }

        $owner = MenuAccess::isOwner();
        $hasAddress = $company->branches()->where('is_active', true)->whereNotNull('address')->where('address', '!=', '')->exists();

        return [
            [
                'name' => 'Restaurant details',
                'hint' => 'Logo, cover photo and the KHQR code printed on bills.',
                'done' => filled($company->logo_path),
                'url' => $owner ? Filament::getTenantProfileUrl() : null,
                'go' => 'Open settings',
            ],
            [
                'name' => 'Branch',
                'hint' => 'Address, phone, and when the business day ends.',
                'done' => $hasAddress,
                'url' => BranchResource::getUrl(),
                'go' => 'Open branches',
            ],
            [
                'name' => 'Menu',
                'hint' => 'Categories first, then items with prices and photos.',
                'done' => $company->menuItems()->where('is_active', true)->exists(),
                'url' => MenuItemResource::getUrl(),
                'go' => 'Add menu items',
            ],
            [
                'name' => 'Tables & QR codes',
                'hint' => 'Add your tables, then print a QR code for each one.',
                'done' => $company->diningTables()->where('is_active', true)->exists(),
                'url' => DiningTableResource::getUrl(),
                'go' => 'Add tables',
            ],
            [
                'name' => 'Staff logins',
                'hint' => 'Kitchen, waiter and cashier accounts for the staff screens.',
                'done' => $company->memberships()->count() > 1,
                'url' => StaffResource::getUrl(),
                'go' => 'Add staff',
            ],
            [
                'name' => 'First order',
                'hint' => 'Scan a table QR code with your phone and send a test order.',
                'done' => $company->orders()->exists(),
                'url' => DiningTableResource::getUrl(),
                'go' => 'Find a QR code',
            ],
        ];
    }

    protected function getViewData(): array
    {
        $steps = self::steps();
        $done = collect($steps)->where('done', true)->count();

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => count($steps),
            // The first open step is the one to do now.
            'next' => collect($steps)->search(fn (array $step) => ! $step['done']),
        ];
    }
}

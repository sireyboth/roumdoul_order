<?php

namespace Tests\Feature;

use App\Filament\App\Resources\OptionGroups\Pages\ListOptionGroups;
use App\Filament\App\Resources\Orders\Pages\ListOrders;
use App\Filament\App\Resources\Shifts\Pages\ListShifts;
use App\Filament\App\Widgets\SetupChecklist;
use App\Models\Company;
use App\Models\OptionGroup;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPlacer;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Back office look and guidance: theme, menu groups, dashboard greeting, setup checklist, "Locked" boxes. */
class BackOfficeLookTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();

        $this->actingAs(User::query()->where('email', 'owner@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();
    }

    public function test_pages_load_the_theme_and_the_menu_follows_the_owners_day(): void
    {
        $this->get('/app/demo-cafe')
            ->assertOk()
            ->assertSee('css/roumdoul-backoffice.css', false)
            ->assertSeeInOrder(['Today', 'Sales', 'Orders', 'Menu', 'Stock', 'Setup', 'Restaurant settings', 'Account', 'Your plan'])
            ->assertSee('Good ')
            ->assertSee('Demo Café')
            ->assertSee('Open staff screens');

        // The Roumdoul team panel uses the same look.
        auth()->logout();
        $this->get('/admin/login')->assertOk()->assertSee('css/roumdoul-backoffice.css', false);
    }

    public function test_setup_checklist_shows_the_next_step_and_hides_when_all_done(): void
    {
        // Demo café: menu, tables and staff are done; logo, branch address and a first order are not.
        Livewire::test(SetupChecklist::class)
            ->assertSee('Get ready to take QR orders')
            ->assertSee('3 of 6')
            ->assertSee('Open settings');
        $this->assertTrue(SetupChecklist::canView());

        $this->company->update(['logo_path' => 'logos/demo.png']);
        $this->company->branches()->update(['address' => 'Street 308, BKK1']);
        $table = $this->company->diningTables()->firstOrFail();
        $item = $this->company->menuItems()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        app(OrderPlacer::class)->place($table, [['menu_item_id' => $item->id, 'quantity' => 1]]);

        $this->assertFalse(SetupChecklist::canView());
    }

    public function test_locked_features_say_so_with_the_plan_that_has_them(): void
    {
        $this->get('/app/demo-cafe/profile')->assertOk()->assertDontSee('Locked: not in your plan');

        // Starter has Telegram but no stock: only the stock alerts part is locked.
        $this->company->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);

        $this->get('/app/demo-cafe/profile')
            ->assertOk()
            ->assertSee('Locked: not in your plan')
            ->assertSee('Upgrade on the')
            ->assertSee('See plans');
    }

    public function test_shift_modal_is_a_cash_statement_with_tables(): void
    {
        $branch = $this->company->branches()->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        $shifts = app(ShiftService::class);
        $shift = $shifts->open($branch, $cashier, 2000, 40000);
        $shifts->addMovement($shift, 'out', 500, 'USD', 'Ice delivery', $cashier);
        $shifts->addMovement($shift, 'in', 300, 'USD', 'Small notes', $cashier);
        // Expected $18.00 and 40,000៛; counted $20.00 and 38,000៛.
        $shifts->close($shift, 2000, 38000, null, $cashier);

        Livewire::test(ListShifts::class)
            ->mountTableAction('view', $shift)
            ->assertMountedActionModalSee(['Cash drawer', 'Opening count', 'Expected in drawer', 'Takings by method', 'Cash in and out'])
            ->assertMountedActionModalSee(['+$2.00', '−2,000៛', 'Dollars over, Riel short'])
            ->assertMountedActionModalSee(['Ice delivery', '− $5.00', 'Small notes', '+ $3.00', 'Demo Cashier']);
    }

    public function test_order_modal_lists_items_in_a_table_with_the_subtotal(): void
    {
        $table = $this->company->diningTables()->firstOrFail();
        $rice = $this->company->menuItems()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        $order = app(OrderPlacer::class)->place($table, [['menu_item_id' => $rice->id, 'quantity' => 2, 'note' => 'No chili']]);

        Livewire::test(ListOrders::class)
            ->mountTableAction('view', $order)
            ->assertMountedActionModalSee(['Items', 'Khmer rice noodles', '× 2', '$2.50', 'Subtotal', '$5.00', 'Note: No chili', 'Customer (QR)']);
    }

    public function test_option_group_choices_fold_to_one_line_with_the_extra_price(): void
    {
        $size = OptionGroup::query()->where('company_id', $this->company->id)->where('name->en', 'Size')->firstOrFail();

        Livewire::test(ListOptionGroups::class)
            ->mountTableAction('edit', $size)
            ->assertMountedActionModalSee(['Small', 'Pre-selected', 'Large', '+$0.50'])
            ->assertMountedActionModalDontSee('+$50.00');
    }
}

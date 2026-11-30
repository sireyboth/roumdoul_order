<?php

namespace Tests\Feature;

use App\Models\OptionGroup;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPlacer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What the back office pages are given to show: setup steps, locked features, detail sheets. */
class BackOfficeLookTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    public function test_the_roumdoul_team_panel_keeps_the_back_office_look(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('css/roumdoul-backoffice.css', false);
    }

    public function test_setup_checklist_shows_the_next_step_and_hides_when_all_done(): void
    {
        // Demo café: menu, tables and staff are done; logo, branch address and a first order are not.
        $steps = collect($this->office()->getJson($this->url('dashboard'))->assertOk()->json('data.setup'));
        $this->assertSame(3, $steps->where('done', true)->count());
        $this->assertSame(6, $steps->count());
        $this->assertSame('details', $steps->firstWhere('done', false)['key']);
        $this->assertSame('settings', $steps->firstWhere('key', 'details')['page']);

        $this->company->update(['logo_path' => 'logos/demo.png']);
        $this->company->branches()->update(['address' => 'Street 308, BKK1']);
        $table = $this->company->diningTables()->where('is_counter', false)->firstOrFail();
        $item = $this->company->menuItems()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        app(OrderPlacer::class)->place($table, [['menu_item_id' => $item->id, 'quantity' => 1]]);

        $steps = collect($this->office()->getJson($this->url('dashboard'))->json('data.setup'));
        $this->assertTrue($steps->every(fn ($s) => $s['done']));
    }

    public function test_locked_features_say_so_with_the_plan_that_has_them(): void
    {
        $this->office()->getJson($this->url('context'))->assertJsonPath('data.features.inventory.allowed', true)->assertJsonPath('data.features.inventory.hint', null);

        // Starter has Telegram but no stock: only the stock part is locked.
        $this->company->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);

        $features = $this->office()->getJson($this->url('context'))->json('data.features');
        $this->assertTrue($features['telegram']['allowed']);
        $this->assertFalse($features['inventory']['allowed']);
        $this->assertStringContainsString('Upgrade on the', $features['inventory']['hint']);
        $this->office()->getJson($this->url('stock'))->assertJsonPath('data.locked', true);
    }

    public function test_shift_detail_is_a_cash_statement(): void
    {
        $branch = $this->company->branches()->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        $shifts = app(ShiftService::class);
        $shift = $shifts->open($branch, $cashier, 2000, 40000);
        $shifts->addMovement($shift, 'out', 500, 'USD', 'Ice delivery', $cashier);
        $shifts->addMovement($shift, 'in', 300, 'USD', 'Small notes', $cashier);
        // Expected $18.00 and 40,000៛; counted $20.00 and 38,000៛.
        $shifts->close($shift, 2000, 38000, null, $cashier);

        $data = $this->office()->getJson($this->url("shifts/{$shift->id}"))->assertOk()->json('data');
        $this->assertSame(1800, $data['summary']['expected_usd']);
        $this->assertSame(40000, $data['summary']['expected_khr']);
        $this->assertSame(200, $data['difference_usd']);
        $this->assertSame(-2000, $data['difference_khr']);
        $this->assertSame(['Ice delivery', 'Small notes'], array_column($data['movements'], 'reason'));
        $this->assertSame('Demo Cashier', $data['opened_by']);
    }

    public function test_order_detail_lists_items_with_the_subtotal(): void
    {
        $table = $this->company->diningTables()->where('is_counter', false)->firstOrFail();
        $rice = $this->company->menuItems()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        $order = app(OrderPlacer::class)->place($table, [['menu_item_id' => $rice->id, 'quantity' => 2, 'note' => 'No chili']]);

        $this->office()->getJson($this->url("orders/{$order->id}"))
            ->assertOk()
            ->assertJsonPath('data.items.0.name.en', 'Khmer rice noodles')
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', 250)
            ->assertJsonPath('data.items.0.note', 'No chili')
            ->assertJsonPath('data.subtotal', 500)
            ->assertJsonPath('data.source', 'qr');
    }

    public function test_option_group_choices_come_with_the_extra_price_in_cents(): void
    {
        $size = OptionGroup::query()->where('company_id', $this->company->id)->where('name->en', 'Size')->firstOrFail();
        $options = collect($this->office()->getJson($this->url("option-groups/{$size->id}"))->json('data.options'));

        $this->assertTrue($options->firstWhere('name.en', 'Small')['is_default']);
        $this->assertSame(50, $options->firstWhere('name.en', 'Large')['price_delta']);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\StaffRole;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\Billing\ShiftService;
use App\Services\CompanyProvisioner;
use App\Services\Ordering\OrderPlacer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Who may open the back office API, and the read-only pages (orders, shifts). */
class BackOfficeAccessTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    public function test_owner_signs_in_and_sees_their_restaurant(): void
    {
        $this->postJson('/api/office/login', ['email' => 'owner@roumdoul.test', 'password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/office/login', ['email' => 'owner@roumdoul.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.companies.0.slug', 'demo-cafe')
            ->assertJsonPath('data.companies.0.role', 'owner')
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email']]]);

        $this->office()->getJson($this->url('context'))->assertOk()->assertJsonPath('data.is_owner', true)->assertJsonPath('data.company.currency', 'USD');
    }

    public function test_branch_areas_and_menu_load(): void
    {
        $branch = $this->company->branches()->first();

        $this->office()->getJson($this->url("branches/{$branch->id}/menu"))->assertOk()->assertJsonPath('data.branch.id', $branch->id);
        $this->office()->getJson($this->url("branches/{$branch->id}/areas"))->assertOk();
    }

    public function test_order_shows_and_cancels_with_reason(): void
    {
        $table = $this->company->diningTables()->where('is_counter', false)->firstOrFail();
        $rice = MenuItem::query()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        $order = app(OrderPlacer::class)->place($table, [['menu_item_id' => $rice->id, 'quantity' => 2]]);

        $this->office()->getJson($this->url('orders'))->assertOk()->assertJsonFragment(['number' => $order->number]);
        $this->office()->getJson($this->url("orders/{$order->id}"))->assertOk()->assertJsonPath('data.items.0.name.en', 'Khmer rice noodles');

        $this->office()->postJson($this->url("orders/{$order->id}/cancel"), [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->office()->postJson($this->url("orders/{$order->id}/cancel"), ['reason' => 'Kitchen ran out'])->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status->value);
        $this->assertSame('Kitchen ran out', $order->fresh()->cancel_reason);

        // Being prepared: it also asks whether it was already made.
        $started = app(OrderPlacer::class)->place($table, [['menu_item_id' => $rice->id, 'quantity' => 1]]);
        $started->moveTo(OrderStatus::Preparing);

        $this->office()->getJson($this->url("orders/{$started->id}"))->assertJsonPath('data.needs_made_answer', true);
        $this->office()->postJson($this->url("orders/{$started->id}/cancel"), ['reason' => 'Guest left'])->assertStatus(422)->assertJsonValidationErrors('made');
        $this->office()->postJson($this->url("orders/{$started->id}/cancel"), ['reason' => 'Guest left', 'made' => true])->assertOk();

        $this->assertSame('cancelled', $started->fresh()->status->value);
        // A cancelled order cannot be cancelled again.
        $this->office()->postJson($this->url("orders/{$started->id}/cancel"), ['reason' => 'Again'])->assertStatus(422);
    }

    public function test_shift_shows_the_drawer_and_hides_other_restaurants(): void
    {
        $branch = $this->company->branches()->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        $shifts = app(ShiftService::class);
        $shift = $shifts->open($branch, $cashier, 2000, 40000);
        $shifts->addMovement($shift, 'out', 500, 'USD', 'Ice delivery', $cashier);
        $shifts->close($shift, 1400, 40000, null, $cashier);

        $stranger = User::factory()->create();
        $rival = app(CompanyProvisioner::class)->create(['name' => 'Rival Café', 'slug' => 'rival'], $stranger);
        $rivalShift = $shifts->open($rival->branches()->firstOrFail(), $stranger, 0, 0);

        $rows = $this->office()->getJson($this->url('shifts'))->assertOk()->json('data.rows');
        $this->assertSame([$shift->id], array_column($rows, 'id'));
        $this->assertSame(-100, $rows[0]['difference_usd']);

        $this->office()->getJson($this->url("shifts/{$shift->id}"))
            ->assertOk()
            ->assertJsonPath('data.movements.0.reason', 'Ice delivery')
            ->assertJsonPath('data.summary.expected_usd', 1500);

        $this->office()->getJson($this->url("shifts/{$rivalShift->id}"))->assertNotFound();
    }

    public function test_owner_cannot_open_another_restaurant(): void
    {
        $rival = app(CompanyProvisioner::class)->create(['name' => 'Rival Café', 'slug' => 'rival'], User::factory()->create());

        $this->office()->getJson($this->url('context', $rival))->assertForbidden();
        $this->office()->getJson($this->url('orders', $rival))->assertForbidden();
    }

    public function test_kitchen_staff_cannot_use_the_back_office(): void
    {
        $cook = User::query()->where('email', 'kitchen@roumdoul.test')->firstOrFail();

        $this->assertFalse($cook->canAccessTenant($this->company));
        $this->postJson('/api/office/login', ['email' => 'kitchen@roumdoul.test', 'password' => 'password'])->assertStatus(422);
        $this->office($cook)->getJson($this->url('context'))->assertForbidden();
    }

    public function test_staff_screen_tokens_cannot_open_the_back_office(): void
    {
        $this->app['auth']->forgetGuards();
        $token = $this->owner->createToken('staff-screen', ['staff'])->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'])->getJson($this->url('context'))->assertForbidden();
    }

    public function test_only_platform_admins_open_admin_panel(): void
    {
        $this->actingAs($this->owner)->get('/admin')->assertForbidden();

        $admin = User::query()->where('email', 'admin@roumdoul.test')->firstOrFail();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->actingAs($admin)->get('/admin/companies')->assertOk();
        $this->actingAs($admin)->get('/admin/plans')->assertOk();
    }

    public function test_plan_limit_blocks_extra_tables(): void
    {
        $plan = $this->company->subscription->plan;
        $plan->update(['max_tables' => $this->company->diningTables()->count()]);

        $this->assertTrue($this->company->fresh()->hasReachedLimit('tables'));
        $this->office()->getJson($this->url('tables'))->assertJsonPath('data.can_create', false);
        $this->office()->postJson($this->url('tables'), ['branch_id' => $this->company->branches()->value('id'), 'name' => 'T99'])->assertStatus(422);
    }

    public function test_old_back_office_links_go_to_the_new_one(): void
    {
        $this->get('/app/demo-cafe/menu-items')->assertRedirect(config('tok.frontend_url').'/office/demo-cafe/menu-items');
        $this->get('/app')->assertRedirect(config('tok.frontend_url').'/office');
    }
}

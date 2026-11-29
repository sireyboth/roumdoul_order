<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\BillService;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPlacer;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffHistoryTest extends TestCase
{
    use RefreshDatabase;

    private DiningTable $table;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->table = $company->diningTables()->where('name', 'T1')->firstOrFail();
        $this->cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        app(ShiftService::class)->open($this->table->branch, $this->cashier, 0, 0);
    }

    private function token(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/staff/login', ['email' => $email, 'password' => 'password'])->assertOk()->json('data.token');
    }

    private function placeOrder(string $item = 'Fried rice'): Order
    {
        $menuItem = MenuItem::query()->where('name->en', $item)->with('optionGroups.options')->firstOrFail();
        // First choice of every required group (spice level, size...).
        $options = $menuItem->optionGroups->where('min_select', '>', 0)->map(fn ($g) => $g->options->first()->id)->values()->all();

        return app(OrderPlacer::class)->place($this->table, [['menu_item_id' => $menuItem->id, 'quantity' => 1, 'option_ids' => $options]], idempotencyKey: (string) Str::uuid());
    }

    public function test_cashier_sees_todays_bills_with_search_status_and_pages(): void
    {
        $bills = app(BillService::class);

        // Bill 1: paid in cash. Bill 2: still open (next visit of the same table).
        $first = $bills->openFor($this->placeOrder()->session, $this->cashier);
        $bills->addPayment($first, ['idempotency_key' => (string) Str::uuid(), 'method' => 'cash', 'tendered_amount' => 1000, 'tendered_currency' => 'USD'], $this->cashier);
        $bills->openFor($this->placeOrder('Iced latte')->session, $this->cashier);

        $branchId = $this->table->branch_id;
        $token = $this->token('cashier@roumdoul.test');

        $this->withToken($token)->getJson("/api/staff/branches/{$branchId}/history/bills?per_page=1")
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.pages', 2)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.summary.paid_count', 1)
            ->assertJsonPath('data.summary.open_count', 1)
            ->assertJsonPath('data.any_day', false);

        $this->withToken($token)->getJson("/api/staff/branches/{$branchId}/history/bills?status=paid")
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.number', $first->number)
            ->assertJsonPath('data.rows.0.table', 'T1')
            ->assertJsonPath('data.rows.0.methods', ['cash']);

        // Search by an item on the bill
        $this->withToken($token)->getJson("/api/staff/branches/{$branchId}/history/bills?q=latte")
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.status', 'open');
    }

    public function test_orders_history_shows_cancelled_orders_with_reason_and_who(): void
    {
        $order = $this->placeOrder();
        $order->moveTo(OrderStatus::Cancelled, $this->cashier, 'Wrong table');
        $this->placeOrder('Iced latte');

        $branchId = $this->table->branch_id;

        // Every staff member can see the orders of the day (here: kitchen).
        $this->withToken($this->token('kitchen@roumdoul.test'))
            ->getJson("/api/staff/branches/{$branchId}/history/orders?status=cancelled")
            ->assertOk()
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.cancel_reason', 'Wrong table')
            ->assertJsonPath('data.rows.0.cancelled_by', $this->cashier->name)
            ->assertJsonPath('data.summary.cancelled', 1)
            ->assertJsonPath('data.summary.placed', 1);
    }

    public function test_kitchen_cannot_see_bills_and_only_owners_or_managers_see_older_days(): void
    {
        $branch = $this->table->branch;
        $today = CarbonImmutable::parse($branch->businessDate());

        $this->withToken($this->token('kitchen@roumdoul.test'))->getJson("/api/staff/branches/{$branch->id}/history/bills")->assertForbidden();

        $cashier = $this->token('cashier@roumdoul.test');
        $this->withToken($cashier)->getJson("/api/staff/branches/{$branch->id}/history/bills?date={$today->subDay()->toDateString()}")->assertOk();
        $this->withToken($cashier)->getJson("/api/staff/branches/{$branch->id}/history/bills?date={$today->subDays(2)->toDateString()}")->assertForbidden();
        $this->withToken($cashier)->getJson("/api/staff/branches/{$branch->id}/history/bills?date={$today->addDay()->toDateString()}")->assertStatus(422);

        $this->withToken($this->token('owner@roumdoul.test'))
            ->getJson("/api/staff/branches/{$branch->id}/history/bills?date={$today->subDays(30)->toDateString()}")
            ->assertOk()
            ->assertJsonPath('data.any_day', true)
            ->assertJsonCount(0, 'data.rows');
    }
}

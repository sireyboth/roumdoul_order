<?php

namespace Tests\Feature;

use App\Filament\App\Pages\CompareBranches;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DailyBranchSale;
use App\Models\DailyItemSale;
use App\Models\MenuItem;
use App\Models\Plan;
use App\Models\User;
use App\Services\Ordering\OrderPlacer;
use App\Services\Reports\BranchComparison;
use App\Services\Reports\SalesReport;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class CompareBranchesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $bkk;

    private Branch $tk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->bkk = $this->company->branches()->firstOrFail();
        $this->tk = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'Toul Kork', 'code' => 'TK', 'sort_order' => 2]);

        $this->actingAs(User::query()->where('email', 'owner@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();
    }

    private function onPlan(string $code): void
    {
        $plan = Plan::query()->where('code', $code)->firstOrFail();
        $this->company->subscriptions()->update(['status' => 'ended', 'ended_at' => now()]);
        $this->company->subscriptions()->create([
            'plan_id' => $plan->id, 'status' => 'active', 'interval' => 'monthly',
            'price_cents' => $plan->priceFor('monthly'), 'currency' => 'USD',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(),
        ]);
        $this->company->unsetRelation('subscription');
    }

    private function day(Branch $branch, string $date, int $net, int $bills, int $cancelled = 0): void
    {
        DailyBranchSale::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $branch->id, 'business_date' => $date, 'currency' => 'USD',
            'orders_count' => $bills, 'cancelled_count' => $cancelled, 'bills_count' => $bills, 'net' => $net, 'gross' => $net,
        ]);
    }

    public function test_branches_side_by_side_against_the_period_before(): void
    {
        $today = Carbon::parse((new SalesReport($this->company))->today());

        // This week: BKK $300 in 10 bills, TK $100 in 5. The week before: BKK $200, TK $200.
        $this->day($this->bkk, $today->toDateString(), 30000, 10, cancelled: 2);
        $this->day($this->tk, $today->copy()->subDays(3)->toDateString(), 10000, 5);
        $this->day($this->bkk, $today->copy()->subDays(8)->toDateString(), 20000, 8);
        $this->day($this->tk, $today->copy()->subDays(10)->toDateString(), 20000, 8);
        DailyItemSale::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'business_date' => $today->toDateString(),
            'name_en' => 'Iced latte', 'name_km' => 'ឡាតេ', 'quantity' => 7, 'amount' => 1575,
        ]);

        $report = new BranchComparison($this->company);
        $range = $report->range(7);
        $now = $report->totals($range['from'], $range['to']);
        $before = $report->totals($range['before_from'], $range['before_to']);

        $this->assertSame(30000, $now[$this->bkk->id]['net']);
        $this->assertSame(3000, $now[$this->bkk->id]['average']);
        $this->assertSame(2000, $now[$this->tk->id]['average']);
        $this->assertSame(50, BranchComparison::change($now[$this->bkk->id]['net'], $before[$this->bkk->id]['net']));
        $this->assertSame(-50, BranchComparison::change($now[$this->tk->id]['net'], $before[$this->tk->id]['net']));
        $this->assertNull(BranchComparison::change(100, 0));

        $this->onPlan('chain');
        Livewire::test(CompareBranches::class)
            ->assertOk()
            ->assertSee(['BKK1', 'Toul Kork', '$400.00', '$300.00', '▲ 50%', '▼ 50%', 'Iced latte', 'Busy hours'])
            ->call('setPeriod', '30')
            ->assertSet('period', '30')
            ->call('setPeriod', 'nonsense')
            ->assertSet('period', '7');
    }

    public function test_busy_hours_count_orders_in_the_restaurants_time_zone(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 03:15:00', 'UTC')); // Wednesday 10:15 in Phnom Penh
        $this->company->update(['timezone' => 'Asia/Phnom_Penh']);

        $table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
        $rice = MenuItem::query()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        foreach (range(1, 2) as $i) {
            app(OrderPlacer::class)->place($table, [['menu_item_id' => $rice->id, 'quantity' => 1, 'option_ids' => []]], idempotencyKey: "busy-{$i}");
        }

        $report = new BranchComparison($this->company->fresh());
        $range = $report->range(7);
        $grid = $report->busyHours($range['from'], $range['to']);

        $this->assertSame(2, $grid[$this->bkk->id][3][10]);
        $this->assertArrayNotHasKey($this->tk->id, $grid->all());
    }

    public function test_it_is_a_chain_plan_feature_and_needs_two_branches(): void
    {
        // Pro plan: the page is there but locked.
        Livewire::test(CompareBranches::class)->assertSee('Available on')->assertDontSee('Side by side');

        // One branch: nothing to compare, so no page.
        $this->tk->delete();
        $this->assertFalse(CompareBranches::canAccess());
    }
}

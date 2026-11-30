<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\BillService;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPlacer;
use App\Services\Reports\CsvExport;
use App\Services\Reports\DailySales;
use App\Support\StaffAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Owners see every branch; everyone else only the branches ticked for them. */
class BranchAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $bkk;

    private Branch $tk;

    private User $owner;

    private User $tkManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@roumdoul.test')->firstOrFail();
        $this->bkk = $this->company->branches()->firstOrFail();

        // A second branch with one table, and a manager who works only there.
        $this->tk = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'Toul Kork', 'code' => 'TK', 'sort_order' => 2]);
        DiningTable::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'name' => 'K1']);

        $this->tkManager = User::factory()->create(['email' => 'tk@roumdoul.test', 'password' => 'password', 'is_active' => true]);
        $this->company->memberships()->create(['user_id' => $this->tkManager->id, 'role' => StaffRole::Manager, 'is_active' => true]);
        DB::table('branch_user')->insert(['branch_id' => $this->tk->id, 'user_id' => $this->tkManager->id]);
    }

    /** A paid $2.50 bill at the first table of a branch. */
    private function sale(Branch $branch): Order
    {
        $table = DiningTable::query()->seated()->where('branch_id', $branch->id)->orderBy('id')->firstOrFail();
        $noodles = MenuItem::query()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        $order = app(OrderPlacer::class)->place($table, [['menu_item_id' => $noodles->id, 'quantity' => 1]], idempotencyKey: (string) Str::uuid());

        $cashier = $this->owner;
        if (! ShiftService::openFor($branch->id)) {
            app(ShiftService::class)->open($branch, $cashier, 0, 0);
        }
        $bills = app(BillService::class);
        $bill = $bills->openFor($order->session, $cashier);
        $bills->addPayment($bill, ['idempotency_key' => (string) Str::uuid(), 'method' => 'khqr'], $cashier);
        app(DailySales::class)->rebuild($branch->id, $bill->business_date->toDateString());

        return $order;
    }

    private function token(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/staff/login', ['email' => $email, 'password' => 'password'])->json('data.token');
    }

    public function test_adding_a_second_branch_keeps_existing_staff_at_the_first(): void
    {
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        $membership = $this->company->memberships()->where('user_id', $cashier->id)->firstOrFail();

        $this->assertSame([$this->bkk->id], StaffAccess::branchIds($membership));
        $this->assertNull(StaffAccess::branchIds($this->company->memberships()->where('user_id', $this->owner->id)->firstOrFail()));
    }

    public function test_staff_screens_only_open_their_own_branch(): void
    {
        $this->postJson('/api/staff/login', ['email' => 'cashier@roumdoul.test', 'password' => 'password'])
            ->assertJsonCount(1, 'data.branches')
            ->assertJsonPath('data.branches.0.name', 'BKK1');

        $cashier = $this->token('cashier@roumdoul.test');
        $this->withToken($cashier)->getJson("/api/staff/branches/{$this->bkk->id}/tables")->assertOk();
        $this->withToken($cashier)->getJson("/api/staff/branches/{$this->tk->id}/tables")->assertForbidden();

        $manager = $this->token('tk@roumdoul.test');
        $this->withToken($manager)->getJson("/api/staff/branches/{$this->tk->id}/board")->assertOk();
        $this->withToken($manager)->getJson("/api/staff/branches/{$this->bkk->id}/board")->assertForbidden();

        // The owner works everywhere.
        $this->postJson('/api/staff/login', ['email' => 'owner@roumdoul.test', 'password' => 'password'])
            ->assertJsonCount(2, 'data.branches');
    }

    private function office(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('t', ['office'])->plainTextToken, 'Accept' => 'application/json']);
    }

    public function test_back_office_shows_a_manager_only_their_branch(): void
    {
        $bkkOrder = $this->sale($this->bkk);
        $tkOrder = $this->sale($this->tk);
        $url = fn (string $path) => '/api/office/c/demo-cafe/'.$path;
        $ids = fn ($response, string $key = 'id') => array_column($response->json('data.rows'), $key);

        $m = fn () => $this->office($this->tkManager);
        $this->assertSame([$tkOrder->id], $ids($m()->getJson($url('orders'))->assertOk()));
        $this->assertSame(['Toul Kork'], $ids($m()->getJson($url('branches')), 'name'));
        $m()->getJson($url("branches/{$this->bkk->id}"))->assertNotFound();
        $m()->getJson($url("branches/{$this->tk->id}"))->assertOk();
        $m()->getJson($url("branches/{$this->bkk->id}/menu"))->assertNotFound();
        $this->assertSame(['K1'], $ids($m()->getJson($url('tables')), 'name'));
        $this->assertSame(['Toul Kork'], array_unique($ids($m()->getJson($url('shifts')), 'branch')));
        $this->assertSame(['Toul Kork'], array_unique($ids($m()->getJson($url('daily-sales')), 'branch')));
        $m()->getJson($url("orders/{$bkkOrder->id}"))->assertNotFound();
        $this->assertSame([$this->tk->id], array_column($m()->getJson($url('context'))->json('data.branches'), 'id'));

        // Dashboard: one $2.50 sale at Toul Kork for the manager, both for the owner.
        $m()->getJson($url('dashboard'))->assertJsonPath('data.stats.today_net', 250)->assertJsonPath('data.stats.today_bills', 1);
        $this->office($this->owner)->getJson($url('dashboard'))->assertJsonPath('data.stats.today_net', 500)->assertJsonPath('data.stats.today_bills', 2);

        $date = $bkkOrder->business_date->toDateString();
        $this->assertCount(1 + 1, iterator_to_array((new CsvExport($this->company, [$this->tk->id]))->orders($date, $date), false));
        $this->assertCount(1 + 0, iterator_to_array((new CsvExport($this->company, [$this->tk->id]))->orders($date, $date, $this->bkk->id), false));
        $this->assertCount(1 + 2, iterator_to_array((new CsvExport($this->company))->orders($date, $date), false));
        // The export refuses a branch the manager does not see.
        $m()->get($url("daily-sales/export?type=orders&from={$date}&to={$date}&branch={$this->bkk->id}"))->assertForbidden();
    }

    public function test_managers_cannot_make_owners_or_widen_branches(): void
    {
        $url = fn (string $path) => '/api/office/c/demo-cafe/'.$path;
        $m = fn () => $this->office($this->tkManager);

        // No "Owner" in the role list, and no owner can be made.
        $this->assertNotContains('owner', array_column($m()->getJson($url('staff'))->json('data.roles'), 'value'));
        $m()->postJson($url('staff'), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret123', 'role' => 'owner', 'branch_ids' => [$this->tk->id]])
            ->assertStatus(422)->assertJsonValidationErrors('role');

        // The owner's row is protected.
        $ownerRow = $this->company->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $m()->putJson($url("staff/{$ownerRow->id}"), ['name' => 'Hacked', 'role' => 'cashier'])->assertNotFound();

        // A cashier at both branches: the TK manager can only change the TK part.
        $both = User::factory()->create();
        $membership = $this->company->memberships()->create(['user_id' => $both->id, 'role' => StaffRole::Cashier, 'is_active' => true]);
        DB::table('branch_user')->insert([['branch_id' => $this->bkk->id, 'user_id' => $both->id], ['branch_id' => $this->tk->id, 'user_id' => $both->id]]);
        $branchesOf = fn () => DB::table('branch_user')->where('user_id', $both->id)->pluck('branch_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $m()->putJson($url("staff/{$membership->id}"), ['name' => $both->name, 'role' => 'cashier', 'branch_ids' => [], 'is_active' => true])->assertStatus(422);
        // Ticking only Toul Kork keeps BKK1: it is not the manager's to take away.
        $m()->putJson($url("staff/{$membership->id}"), ['name' => $both->name, 'role' => 'cashier', 'branch_ids' => [$this->tk->id], 'is_active' => true])->assertOk();
        $this->assertSame(collect([$this->bkk->id, $this->tk->id])->sort()->values()->all(), $branchesOf());

        $m()->putJson($url("staff/{$membership->id}"), ['name' => $both->name, 'role' => 'cashier', 'branch_ids' => [$this->bkk->id], 'is_active' => true])->assertOk(); // untick Toul Kork
        $this->assertSame([$this->bkk->id], $branchesOf());

        // The Staff list only shows people of the manager's branches (and the manager).
        $emails = array_column($m()->getJson($url('staff'))->json('data.rows'), 'email');
        $this->assertContains('tk@roumdoul.test', $emails);
        $this->assertNotContains('kitchen@roumdoul.test', $emails);
        $this->assertContains('kitchen@roumdoul.test', array_column($this->office($this->owner)->getJson($url('staff?per_page=50'))->json('data.rows'), 'email'));
    }
}

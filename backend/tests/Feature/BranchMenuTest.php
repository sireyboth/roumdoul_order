<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OptionGroup;
use App\Models\User;
use App\Services\MenuBuilder;
use App\Services\Ordering\OrderPlacer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Company menu + branch menus: the owner's items can be sold at any branch ("Sold at"),
 * a manager's items belong to their branch only and nobody else sees or changes them.
 */
class BranchMenuTest extends TestCase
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

    /** Back office API as this person. */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('t', ['office'])->plainTextToken, 'Accept' => 'application/json']);
    }

    private function url(string $path): string
    {
        return '/api/office/c/demo-cafe/'.$path;
    }

    /** Names on a branch's menu (what customers and the New order screen see). @return list<string> */
    private function menuNames(Branch $branch): array
    {
        return collect(app(MenuBuilder::class)->branchMenu($branch->fresh()))
            ->flatMap(fn (array $c) => array_map(fn ($i) => $i['name']['en'], $c['items']))
            ->all();
    }

    private function tkItem(string $name = 'Toul Kork special'): MenuItem
    {
        $category = Category::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'name_km' => 'ពិសេស', 'name_en' => 'TK specials']);

        return MenuItem::query()->create([
            'company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'category_id' => $category->id,
            'name_km' => 'ពិសេស', 'name_en' => $name, 'price' => 300, 'station' => 'bar',
        ]);
    }

    public function test_a_branch_item_is_only_on_that_branch_menu_and_only_orderable_there(): void
    {
        $item = $this->tkItem();

        $this->assertSame([$this->tk->id], $item->branchSettings()->pluck('branch_id')->all(), 'only its own branch gets a menu row');
        $this->assertContains('Toul Kork special', $this->menuNames($this->tk));
        $this->assertContains('TK specials', collect(app(MenuBuilder::class)->branchMenu($this->tk->fresh()))->pluck('name.en')->all());
        $this->assertNotContains('Toul Kork special', $this->menuNames($this->bkk));
        $this->assertContains('Iced latte', $this->menuNames($this->tk), 'company items are still there');

        // Someone posting the id at the other branch is refused.
        $table = DiningTable::query()->seated()->where('branch_id', $this->bkk->id)->firstOrFail();
        $this->expectException(ValidationException::class);
        app(OrderPlacer::class)->place($table, [['menu_item_id' => $item->id, 'quantity' => 1]], idempotencyKey: (string) Str::uuid());
    }

    public function test_a_new_branch_gets_company_items_but_not_other_branches_items(): void
    {
        $this->tkItem();
        $new = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'Riverside', 'code' => 'RS', 'sort_order' => 3]);

        $this->assertContains('Iced latte', $this->menuNames($new));
        $this->assertNotContains('Toul Kork special', $this->menuNames($new));
    }

    public function test_a_manager_creates_items_for_their_own_branch(): void
    {
        $category = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();

        $this->as($this->tkManager)->postJson($this->url('menu-items'), [
            'type' => 'single', 'name' => ['km' => 'កាហ្វេដូង', 'en' => 'Coconut coffee'],
            'category_id' => $category->id, 'price' => 250, 'station' => 'bar',
        ])->assertCreated();

        $item = MenuItem::query()->where('name->en', 'Coconut coffee')->firstOrFail();
        $this->assertSame($this->tk->id, $item->branch_id);
        $this->assertContains('Coconut coffee', $this->menuNames($this->tk));
        $this->assertNotContains('Coconut coffee', $this->menuNames($this->bkk));
    }

    public function test_a_manager_cannot_put_an_item_in_the_company_or_another_branch(): void
    {
        $category = Category::query()->whereNull('branch_id')->value('id');
        foreach (['company' => null, 'bkk' => $this->bkk->id] as $label => $wanted) {
            $this->as($this->tkManager)->postJson($this->url('menu-items'), [
                'branch_id' => $wanted, 'type' => 'single', 'name' => ['km' => 'ក', 'en' => "Sneaky {$label}"],
                'category_id' => $category, 'price' => 100, 'station' => 'bar',
            ])->assertCreated();
        }

        // The save path always puts it in their own branch.
        $this->assertSame([$this->tk->id], MenuItem::query()->where('name->en', 'like', 'Sneaky%')->pluck('branch_id')->unique()->values()->all());
    }

    public function test_a_manager_sees_company_items_read_only_and_never_other_branches_items(): void
    {
        $tkItem = $this->tkItem();
        $bkkCategory = Category::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->bkk->id, 'name_km' => 'ក', 'name_en' => 'BKK only']);
        $bkkItem = MenuItem::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->bkk->id, 'category_id' => $bkkCategory->id, 'name_km' => 'ក', 'name_en' => 'BKK secret', 'price' => 100, 'station' => 'bar']);
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->firstOrFail();

        $rows = collect($this->as($this->tkManager)->getJson($this->url('menu-items?per_page=100'))->assertOk()->json('data.rows'))->keyBy('id');
        $this->assertTrue($rows->has($tkItem->id));
        $this->assertTrue($rows->has($latte->id));
        $this->assertFalse($rows->has($bkkItem->id));
        // Company item: view only. Their own item: can change.
        $this->assertFalse($rows[$latte->id]['can_change']);
        $this->assertTrue($rows[$tkItem->id]['can_change']);

        $this->as($this->tkManager)->getJson($this->url("menu-items/{$bkkItem->id}"))->assertNotFound();
        $this->as($this->tkManager)->deleteJson($this->url("menu-items/{$latte->id}"))->assertForbidden();
        $this->as($this->tkManager)->postJson($this->url("menu-items/{$latte->id}/active"), ['is_active' => false])->assertForbidden();
        $this->assertTrue($latte->fresh()->is_active);

        $this->assertNotContains($bkkCategory->id, array_column($this->as($this->tkManager)->getJson($this->url('categories'))->json('data.rows'), 'id'));
    }

    public function test_owner_ticks_where_a_company_item_is_sold(): void
    {
        $category = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();
        $payload = ['type' => 'single', 'name' => ['km' => 'តែ', 'en' => 'Lychee tea'], 'category_id' => $category->id, 'price' => 200, 'station' => 'bar'];

        $this->as($this->owner)->postJson($this->url('menu-items'), $payload + ['sold_at' => [$this->bkk->id]])->assertCreated();

        $item = MenuItem::query()->where('name->en', 'Lychee tea')->firstOrFail();
        $this->assertNull($item->branch_id);
        $this->assertContains('Lychee tea', $this->menuNames($this->bkk));
        $this->assertNotContains('Lychee tea', $this->menuNames($this->tk));

        $this->as($this->owner)->getJson($this->url("menu-items/{$item->id}"))->assertJsonPath('data.sold_at', [$this->bkk->id]);
        $this->as($this->owner)->postJson($this->url("menu-items/{$item->id}"), $payload + ['sold_at' => [$this->bkk->id, $this->tk->id]])->assertOk();

        $this->assertContains('Lychee tea', $this->menuNames($this->tk));
    }

    public function test_owner_makes_a_branch_item_a_company_item(): void
    {
        $item = $this->tkItem();
        $group = OptionGroup::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'name_km' => 'ក', 'name_en' => 'TK toppings', 'min_select' => 0, 'max_select' => 1]);
        $item->optionGroups()->attach($group);
        $company = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();

        // Managers may not.
        $this->as($this->tkManager)->postJson($this->url("menu-items/{$item->id}/share"), ['category_id' => $company->id, 'sold_at' => [$this->tk->id]])->assertForbidden();

        $this->as($this->owner)->postJson($this->url("menu-items/{$item->id}/share"), ['category_id' => $company->id, 'sold_at' => [$this->bkk->id, $this->tk->id]])->assertOk();

        $item->refresh();
        $this->assertNull($item->branch_id);
        $this->assertSame($company->id, $item->category_id);
        $this->assertNull($group->fresh()->branch_id, 'its option group goes with it');
        $this->assertContains('Toul Kork special', $this->menuNames($this->bkk));
    }

    public function test_a_company_item_cannot_sit_in_a_branch_category(): void
    {
        $category = Category::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'name_km' => 'ក', 'name_en' => 'TK only']);

        $this->expectException(\DomainException::class);
        MenuItem::query()->create(['company_id' => $this->company->id, 'category_id' => $category->id, 'name_km' => 'ក', 'name_en' => 'Wrong', 'price' => 100, 'station' => 'bar']);
    }

    public function test_company_wide_pages_are_owner_only(): void
    {
        $this->as($this->tkManager)->getJson($this->url('settings'))->assertForbidden();
        $this->as($this->tkManager)->getJson($this->url('plan'))->assertForbidden();
        $this->as($this->tkManager)->postJson($this->url('branches'), ['name' => 'X', 'day_ends_at' => '04:00'])->assertForbidden();
        $this->as($this->tkManager)->getJson($this->url('branches'))->assertJsonPath('data.can_create', false);

        $this->as($this->owner)->getJson($this->url('settings'))->assertOk();
    }

    public function test_a_manager_of_a_one_branch_restaurant_cannot_add_branches(): void
    {
        $this->tk->delete();

        $this->as($this->tkManager)->getJson($this->url('branches'))->assertJsonPath('data.can_create', false);
        $this->as($this->tkManager)->postJson($this->url('branches'), ['name' => 'X', 'day_ends_at' => '04:00'])->assertForbidden();
    }
}

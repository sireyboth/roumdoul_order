<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Resources\Branches\BranchResource;
use App\Filament\App\Resources\Categories\Pages\ListCategories;
use App\Filament\App\Resources\MenuItems\MenuItemResource;
use App\Filament\App\Resources\MenuItems\Pages\ListMenuItems;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OptionGroup;
use App\Models\User;
use App\Services\MenuBuilder;
use App\Services\Ordering\OrderPlacer;
use App\Support\MenuAccess;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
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

    private function signIn(User $user): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();
    }

    /** A row button of the Menu items list, for one record, as the signed-in person sees it. */
    private function rowAction(string $name, MenuItem $record): Action
    {
        return Livewire::test(ListMenuItems::class)->instance()->getTable()->getAction($name)->record($record);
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
        $this->signIn($this->tkManager);
        $category = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();

        Livewire::test(ListMenuItems::class)
            ->callAction('create', [
                'name.km' => 'កាហ្វេដូង', 'name.en' => 'Coconut coffee',
                'category_id' => $category->id, 'price' => '2.50', 'station' => 'bar',
            ])
            ->assertHasNoActionErrors();

        $item = MenuItem::query()->where('name->en', 'Coconut coffee')->firstOrFail();
        $this->assertSame($this->tk->id, $item->branch_id);
        $this->assertContains('Coconut coffee', $this->menuNames($this->tk));
        $this->assertNotContains('Coconut coffee', $this->menuNames($this->bkk));
    }

    public function test_a_manager_cannot_put_an_item_in_the_company_or_another_branch(): void
    {
        $this->signIn($this->tkManager);

        // The form refuses an empty or foreign branch; the save path forces their own anyway.
        $this->assertSame($this->tk->id, MenuAccess::ownerBranchFor(null));
        $this->assertSame($this->tk->id, MenuAccess::ownerBranchFor($this->bkk->id));
        Livewire::test(ListMenuItems::class)
            ->callAction('create', ['branch_id' => null, 'name.km' => 'ក', 'name.en' => 'Sneaky', 'category_id' => Category::query()->whereNull('branch_id')->value('id'), 'price' => '1', 'station' => 'bar'])
            ->assertHasActionErrors(['branch_id' => 'required']);
    }

    public function test_a_manager_sees_company_items_read_only_and_never_other_branches_items(): void
    {
        $tkItem = $this->tkItem();
        $bkkCategory = Category::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->bkk->id, 'name_km' => 'ក', 'name_en' => 'BKK only']);
        $bkkItem = MenuItem::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->bkk->id, 'category_id' => $bkkCategory->id, 'name_km' => 'ក', 'name_en' => 'BKK secret', 'price' => 100, 'station' => 'bar']);
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->firstOrFail();

        $this->signIn($this->tkManager);

        Livewire::test(ListMenuItems::class)
            ->assertCanSeeTableRecords([$tkItem, $latte])
            ->assertCanNotSeeTableRecords([$bkkItem]);
        // Company item: View only. Their own item: Edit.
        $this->assertFalse($this->rowAction('edit', $latte)->isVisible());
        $this->assertTrue($this->rowAction('view', $latte)->isVisible());
        $this->assertTrue($this->rowAction('edit', $tkItem)->isVisible());
        $this->assertFalse($this->rowAction('view', $tkItem)->isVisible());
        $this->assertFalse(MenuItemResource::canEdit($latte));
        $this->assertFalse(MenuItemResource::canDelete($latte));

        Livewire::test(ListCategories::class)->assertCanNotSeeTableRecords([$bkkCategory]);
    }

    public function test_owner_ticks_where_a_company_item_is_sold(): void
    {
        $this->signIn($this->owner);
        $category = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();

        Livewire::test(ListMenuItems::class)
            ->callAction('create', [
                'name.km' => 'តែ', 'name.en' => 'Lychee tea', 'category_id' => $category->id,
                'price' => '2', 'station' => 'bar', 'sold_at' => [$this->bkk->id],
            ])
            ->assertHasNoActionErrors();

        $item = MenuItem::query()->where('name->en', 'Lychee tea')->firstOrFail();
        $this->assertNull($item->branch_id);
        $this->assertContains('Lychee tea', $this->menuNames($this->bkk));
        $this->assertNotContains('Lychee tea', $this->menuNames($this->tk));

        Livewire::test(ListMenuItems::class)
            ->mountTableAction('edit', $item)
            ->assertTableActionDataSet(['sold_at' => [$this->bkk->id]])
            ->setTableActionData(['sold_at' => [$this->bkk->id, $this->tk->id]])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertContains('Lychee tea', $this->menuNames($this->tk));
    }

    public function test_owner_makes_a_branch_item_a_company_item(): void
    {
        $item = $this->tkItem();
        $group = OptionGroup::query()->create(['company_id' => $this->company->id, 'branch_id' => $this->tk->id, 'name_km' => 'ក', 'name_en' => 'TK toppings', 'min_select' => 0, 'max_select' => 1]);
        $item->optionGroups()->attach($group);
        $company = Category::query()->whereNull('branch_id')->where('company_id', $this->company->id)->firstOrFail();

        $this->signIn($this->owner);
        Livewire::test(ListMenuItems::class)
            ->callTableAction('share', $item, ['category_id' => $company->id, 'sold_at' => [$this->bkk->id, $this->tk->id]])
            ->assertHasNoTableActionErrors();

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
        $this->signIn($this->tkManager);
        $this->assertFalse(EditCompanyProfile::canView($this->company));
        $this->assertFalse(BranchResource::canCreate());

        $this->signIn($this->owner);
        $this->assertTrue(EditCompanyProfile::canView($this->company));
    }

    public function test_a_manager_of_a_one_branch_restaurant_cannot_add_branches(): void
    {
        $this->tk->delete();
        $this->signIn($this->tkManager);

        $this->assertFalse(BranchResource::canCreate());
    }
}

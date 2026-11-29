<?php

namespace Tests\Feature;

use App\Filament\App\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\App\Stock\Pages\StockDashboard;
use App\Filament\App\Stock\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\App\Stock\Widgets\StockAlertsWidget;
use App\Filament\App\Stock\Widgets\StockStats;
use App\Filament\App\Stock\Widgets\StockUsageChart;
use App\Filament\App\Stock\Widgets\TopUsedWidget;
use App\Models\Company;
use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Plan;
use App\Models\RecipeLine;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class StockBackOfficeTest extends TestCase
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

    public function test_owner_only_watches_stock_in_the_back_office(): void
    {
        $this->get('/app/demo-cafe/stock')->assertOk()->assertSee('Here you only watch');
        $this->get('/app/demo-cafe/stock-movements')->assertOk();
        // Stock items and suppliers moved to the staff Stock screen.
        $this->get('/app/demo-cafe/ingredients')->assertNotFound();
        $this->get('/app/demo-cafe/suppliers')->assertNotFound();

        Livewire::test(StockDashboard::class)
            ->assertActionExists('export')
            ->assertActionDoesNotExist('receive')
            ->assertActionDoesNotExist('waste')
            ->assertActionDoesNotExist('import');

        Livewire::test(StockStats::class, ['pageFilters' => ['days' => 7]])->assertSee('Stock value now');
        Livewire::test(StockUsageChart::class, ['pageFilters' => ['days' => 30]])->assertOk();
        Livewire::test(StockAlertsWidget::class, ['pageFilters' => []])
            ->assertSee('Pork')->assertSee('Expired')
            ->set('tab', 'medium')->assertSee('Tapioca pearls');
        Livewire::test(TopUsedWidget::class, ['pageFilters' => []])->assertSee('Most used');
        Livewire::test(ListStockMovements::class)->assertOk()->assertActionExists('export');
    }

    public function test_recipe_on_a_menu_item_is_saved_in_base_units(): void
    {
        $item = MenuItem::query()->where('name->en', 'Hot Americano')->firstOrFail();
        $milk = Ingredient::query()->where('name', 'Fresh milk')->with('units')->firstOrFail();
        $bottle = $milk->units->firstWhere('name', 'bottle');

        $component = Livewire::test(ListMenuItems::class)->mountTableAction('edit', $item);
        $lines = $component->get('mountedActions.0.data.recipeLines');
        $lines[(string) Str::uuid()] = ['ingredient_id' => (string) $milk->id, 'quantity' => '0.25', 'ingredient_unit_id' => (string) $bottle->id];
        $component->setTableActionData(['recipeLines' => $lines])->callMountedTableAction()->assertHasNoTableActionErrors();

        $line = RecipeLine::query()->where('menu_item_id', $item->id)->where('ingredient_id', $milk->id)->firstOrFail();
        $this->assertSame(250_000, $line->quantity); // a quarter bottle = 250 ml
        $this->assertSame(3, RecipeLine::query()->where('menu_item_id', $item->id)->count());

        // Opening it again shows the amount in the unit it was typed in.
        Livewire::test(ListMenuItems::class)->mountTableAction('edit', $item)
            ->assertTableActionDataSet(fn (array $data) => collect($data['recipeLines'])->contains(fn ($l) => $l['quantity'] === '0.25'));
    }

    public function test_recipes_import_and_export_from_the_menu_items_list(): void
    {
        $csv = "Menu item,Option,Uses,Quantity,Unit,Instead of\nHot Americano,,Fresh milk,30,ml,\n";

        Livewire::test(ListMenuItems::class)
            ->callAction('importRecipes', ['file' => TemporaryUploadedFile::fake()->createWithContent('recipes.csv', $csv)])
            ->assertHasNoActionErrors();

        $item = MenuItem::query()->where('name->en', 'Hot Americano')->firstOrFail();
        $milk = Ingredient::query()->where('name', 'Fresh milk')->firstOrFail();
        $this->assertSame(30_000, RecipeLine::query()->where('menu_item_id', $item->id)->where('ingredient_id', $milk->id)->value('quantity'));

        Livewire::test(ListMenuItems::class)->callAction('exportRecipes', ['format' => 'csv'])->assertFileDownloaded();
    }

    public function test_owner_downloads_stock_spreadsheets(): void
    {
        Livewire::test(StockDashboard::class)
            ->callAction('export', ['type' => 'items', 'format' => 'csv'])
            ->assertFileDownloaded();
    }

    public function test_locked_without_the_plan_feature(): void
    {
        $this->company->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);

        $this->get('/app/demo-cafe/stock')->assertOk()->assertSee('Locked');
        Livewire::test(StockDashboard::class)->assertActionDisabled('export');
        Livewire::test(ListMenuItems::class)->assertActionHidden('importRecipes');
    }
}

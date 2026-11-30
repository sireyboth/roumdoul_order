<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\Plan;
use App\Models\RecipeLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The owner only watches stock in the back office; recipes live with the menu. */
class StockBackOfficeTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    public function test_owner_only_watches_stock_in_the_back_office(): void
    {
        $data = $this->office()->getJson($this->url('stock?days=7'))->assertOk()->assertJsonPath('data.locked', false)->json('data');
        $this->assertArrayHasKey('stock_value', $data['summary']);
        $this->assertCount(7, $data['daily']['labels']);
        $alerts = collect($data['alerts']);
        $this->assertTrue($alerts->contains(fn ($a) => $a['ingredient'] === 'Pork' && $a['level'] === 'high'));
        $this->assertTrue($alerts->contains(fn ($a) => $a['ingredient'] === 'Tapioca pearls' && $a['level'] === 'medium'));

        $this->office()->getJson($this->url('stock?days=30'))->assertJsonPath('data.days', 30);
        $this->office()->getJson($this->url('stock/movements'))->assertOk()->assertJsonStructure(['data' => ['rows', 'types', 'ingredients']]);

        // Stock work (stock in, waste, counts, items) is on the staff Stock screen only.
        $this->office()->postJson($this->url('stock/receive'))->assertNotFound();
    }

    public function test_recipe_on_a_menu_item_is_saved_in_base_units(): void
    {
        $item = MenuItem::query()->where('name->en', 'Hot Americano')->firstOrFail();
        $milk = Ingredient::query()->where('name', 'Fresh milk')->with('units')->firstOrFail();
        $bottle = $milk->units->firstWhere('name', 'bottle');

        $detail = $this->office()->getJson($this->url("menu-items/{$item->id}"))->json('data');
        $detail['recipe'][] = ['ingredient_id' => $milk->id, 'quantity' => '0.25', 'unit_id' => $bottle->id];
        $this->office()->postJson($this->url("menu-items/{$item->id}"), $detail)->assertOk();

        $line = RecipeLine::query()->where('menu_item_id', $item->id)->where('ingredient_id', $milk->id)->firstOrFail();
        $this->assertSame(250_000, $line->quantity); // a quarter bottle = 250 ml
        $this->assertSame(3, RecipeLine::query()->where('menu_item_id', $item->id)->count());

        // Opening it again shows the amount in the unit it was typed in.
        $recipe = collect($this->office()->getJson($this->url("menu-items/{$item->id}"))->json('data.recipe'));
        $this->assertTrue($recipe->contains(fn ($l) => $l['quantity'] === '0.25' && $l['unit_id'] === $bottle->id));

        // Cost while typing.
        $this->office()->postJson($this->url('menu/recipe-cost'), ['lines' => [['ingredient_id' => $milk->id, 'quantity' => '30', 'unit_id' => 0]], 'price' => 200])
            ->assertOk()->assertJsonStructure(['data' => ['cost', 'percent']]);
    }

    public function test_option_recipe_saves_a_swap(): void
    {
        $oat = Option::query()->whereHas('recipeLines')->with('group', 'recipeLines')->first();
        $this->assertNotNull($oat, 'the demo has an option that uses stock');
        $group = $oat->group;

        $detail = $this->office()->getJson($this->url("option-groups/{$group->id}"))->assertOk()->json('data');
        $this->office()->putJson($this->url("option-groups/{$group->id}"), $detail)->assertOk();

        // Saving it unchanged keeps the same stock use.
        $this->assertSame($oat->recipeLines->pluck('quantity')->all(), $oat->fresh()->recipeLines->pluck('quantity')->all());
        $this->assertSame($oat->recipeLines->pluck('replaces_ingredient_id')->all(), $oat->fresh()->recipeLines->pluck('replaces_ingredient_id')->all());
    }

    public function test_recipes_import_and_export_from_the_menu_items_list(): void
    {
        $csv = "Menu item,Option,Uses,Quantity,Unit,Instead of\nHot Americano,,Fresh milk,30,ml,\n";

        $this->office()->post($this->url('menu-items/recipes/import'), ['file' => UploadedFile::fake()->createWithContent('recipes.csv', $csv)])
            ->assertOk()->assertJsonPath('data.count', 1);

        $item = MenuItem::query()->where('name->en', 'Hot Americano')->firstOrFail();
        $milk = Ingredient::query()->where('name', 'Fresh milk')->firstOrFail();
        $this->assertSame(30_000, RecipeLine::query()->where('menu_item_id', $item->id)->where('ingredient_id', $milk->id)->value('quantity'));

        $download = $this->office()->get($this->url('menu-items/recipes/export?format=csv'))->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));
    }

    public function test_owner_downloads_stock_spreadsheets(): void
    {
        $this->office()->get($this->url('stock/export?type=items&format=csv'))->assertOk();
        $this->office()->get($this->url('stock/export?type=movements&format=xlsx&from=2026-01-01&to=2026-12-31'))->assertOk();
    }

    public function test_locked_without_the_plan_feature(): void
    {
        $this->company->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);

        $this->office()->getJson($this->url('stock'))->assertOk()->assertJsonPath('data.locked', true);
        $this->office()->get($this->url('stock/export?type=items'))->assertForbidden();
        $this->office()->post($this->url('menu-items/recipes/import'), ['file' => UploadedFile::fake()->createWithContent('r.csv', "a\n")])->assertForbidden();
    }
}

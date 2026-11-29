<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\Plan;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffStockApiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->branch = $this->company->branches()->firstOrFail();
    }

    private function token(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/staff/login', ['email' => $email, 'password' => 'password'])->assertOk()->json('data.token');
    }

    private function ingredient(string $name): Ingredient
    {
        return Ingredient::query()->where('company_id', $this->company->id)->where('name', $name)->with('units')->firstOrFail();
    }

    private function level(string $name): int
    {
        return (int) StockLevel::query()->where('branch_id', $this->branch->id)->where('ingredient_id', $this->ingredient($name)->id)->value('quantity');
    }

    public function test_stock_keeper_sees_the_list_alerts_and_suppliers(): void
    {
        $login = $this->postJson('/api/staff/login', ['email' => 'stock@roumdoul.test', 'password' => 'password'])->assertOk();
        $this->assertTrue($login->json('data.branches.0.stock'));
        $this->assertSame('stock', $login->json('data.branches.0.role'));

        $res = $this->withToken($login->json('data.token'))->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertOk();

        $res->assertJsonPath('data.can_manage', true);
        $this->assertGreaterThanOrEqual(1, $res->json('data.alert_counts.high'));
        $milk = collect($res->json('data.ingredients'))->firstWhere('name', 'Fresh milk');
        $this->assertSame('1 box', $milk['quantity_text']);
        $this->assertSame(['ml', 'bottle', 'box'], array_column($milk['units'], 'name'));
        $dairy = collect($res->json('data.suppliers'))->firstWhere('name', 'Phnom Penh Dairy');
        $this->assertCount(2, $dairy['usual']); // last delivery, to repeat
    }

    public function test_waiters_cannot_open_stock_and_plans_without_it_are_refused(): void
    {
        $this->withToken($this->token('waiter@roumdoul.test'))->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertForbidden();

        $this->company->subscription->update(['plan_id' => Plan::query()->where('code', 'starter')->value('id')]);
        $this->withToken($this->token('stock@roumdoul.test'))->getJson("/api/staff/branches/{$this->branch->id}/stock")
            ->assertForbidden()->assertJsonPath('code', 'feature_not_in_plan');
    }

    public function test_stock_in_with_units_cost_and_retry(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $milk = $this->ingredient('Fresh milk');
        $before = $this->level('Fresh milk');
        $body = [
            'idempotency_key' => 'k-1',
            'reference' => 'INV-77',
            'lines' => [['ingredient_id' => $milk->id, 'quantity' => '2', 'unit_id' => $milk->units->firstWhere('name', 'bottle')->id, 'cost' => 500, 'expires_on' => now()->addDays(6)->toDateString()]],
        ];

        $first = $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/receive", $body)->assertCreated();
        $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/receive", $body)->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame($before + 2_000_000, $this->level('Fresh milk'));
        $this->assertSame('2 bottle', $first->json('data.batches.0.quantity_text'));

        $this->withToken($token)->getJson('/api/staff/stock-receipts/'.$first->json('data.id').'/labels')->assertOk()->assertJsonPath('data.reference', 'INV-77');
    }

    public function test_staff_add_a_new_unit_while_stocking_in(): void
    {
        $milk = $this->ingredient('Fresh milk');
        $url = "/api/staff/branches/{$this->branch->id}/stock/items/{$milk->id}/units";
        $before = $this->level('Fresh milk');

        // No manager PIN any more.
        $token = $this->token('stock@roumdoul.test');
        $res = $this->withToken($token)->postJson($url, ['name' => 'carton', 'size' => '6', 'size_unit' => 'bottle'])->assertCreated();
        $this->assertContains('carton', array_column($res->json('data.units'), 'name'));

        // Same name twice (any case), or the base unit, is refused.
        $this->withToken($token)->postJson($url, ['name' => 'Carton', 'size' => '2'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($token)->postJson($url, ['name' => 'ml', 'size' => '2'])->assertUnprocessable()->assertJsonValidationErrors('name');
        // An unknown inner unit is refused too.
        $this->withToken($token)->postJson($url, ['name' => 'crate', 'size' => '2', 'size_unit' => 'pallet'])->assertUnprocessable();

        // A plain size means the smallest unit.
        $this->withToken($token)->postJson($url, ['name' => 'gallon', 'size' => '3785'])->assertCreated();

        // Stock in 2 cartons (= 12 L) with the new unit.
        $carton = $res->json('data.unit_id');
        $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/receive", [
            'idempotency_key' => 'carton-1',
            'lines' => [['ingredient_id' => $milk->id, 'quantity' => '2', 'unit_id' => $carton]],
        ])->assertCreated();

        $this->assertSame($before + 12_000_000, $this->level('Fresh milk'));
        $this->assertSame(3_785_000, IngredientUnit::query()->where('ingredient_id', $milk->id)->where('name', 'gallon')->value('factor'));
    }

    public function test_staff_waste_without_a_pin(): void
    {
        $token = $this->token('kitchen@roumdoul.test');
        $egg = $this->ingredient('Egg');
        $url = "/api/staff/branches/{$this->branch->id}/stock/waste";

        $this->withToken($token)->postJson($url, ['ingredient_id' => $egg->id, 'quantity' => '3', 'reason' => 'Broken'])->assertCreated();

        $this->assertSame(27_000, $this->level('Egg'));
        $move = StockMovement::query()->where('type', 'waste')->latest('id')->firstOrFail();
        $this->assertNull($move->approved_by_user_id);
        $this->assertSame(\App\Models\User::query()->where('email', 'kitchen@roumdoul.test')->value('id'), $move->user_id);
    }

    public function test_count_in_several_units_without_a_pin(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $milk = $this->ingredient('Fresh milk'); // 1 box = 12 bottles = 12000 ml
        $url = "/api/staff/branches/{$this->branch->id}/stock/count";
        $bottle = $milk->units->firstWhere('name', 'bottle')->id;
        $box = $milk->units->firstWhere('name', 'box')->id;

        $this->withToken($token)->postJson($url, ['ingredient_id' => $milk->id, 'parts' => [['quantity' => '1', 'unit_id' => $box]]])
            ->assertOk()->assertJsonPath('data.difference', 0);

        // 11 bottles + 500 ml: 500 ml missing.
        $parts = [['quantity' => '11', 'unit_id' => $bottle], ['quantity' => '500', 'unit_id' => null]];
        $this->withToken($token)->postJson($url, ['ingredient_id' => $milk->id, 'parts' => $parts])
            ->assertOk()->assertJsonPath('data.difference', -500_000)->assertJsonPath('data.difference_text', '-500 ml');

        $this->assertSame(11_500_000, $this->level('Fresh milk'));
    }

    public function test_owner_counts_without_pin_and_sees_item_history(): void
    {
        $token = $this->token('owner@roumdoul.test');
        $egg = $this->ingredient('Egg');

        $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/count", ['ingredient_id' => $egg->id, 'parts' => [['quantity' => '20']]])->assertOk();
        $rows = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock/items/{$egg->id}/movements")->assertOk()->json('data');

        $this->assertSame('count', $rows[0]['type']);
        $this->assertSame('-10 pcs', $rows[0]['quantity_text']);
    }

    public function test_stock_keeper_creates_and_edits_an_item_with_units(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $base = "/api/staff/branches/{$this->branch->id}/stock/items";
        $dairy = \App\Models\Supplier::query()->where('name', 'Phnom Penh Dairy')->firstOrFail();

        $list = $this->withToken($token)->getJson($base)->assertOk();
        $this->assertContains('ml', $list->json('data.unit_suggestions.base'));
        $this->assertNotEmpty($list->json('data.groups'));

        $created = $this->withToken($token)->postJson($base, [
            'name' => 'Oat milk',
            'name_km' => 'ទឹកដោះ oat',
            'group' => 'Dairy',
            'default_supplier_id' => $dairy->id,
            'base_unit' => 'ml',
            'min_level' => '2000',
            'track_expiry' => true,
            'shelf_life_days' => 30,
            'units' => [
                ['name' => 'bottle', 'size' => '1000'],
                ['name' => 'case', 'size' => '6', 'size_unit' => 'bottle', 'is_purchase' => true],
            ],
        ])->assertCreated();

        $oat = Ingredient::query()->where('company_id', $this->company->id)->where('name', 'Oat milk')->with('units')->firstOrFail();
        $this->assertSame(2_000_000, $oat->min_level);
        $this->assertSame(6_000_000, $oat->units->firstWhere('name', 'case')->factor);
        $this->assertTrue($oat->units->firstWhere('name', 'case')->is_purchase);
        $this->assertSame(30, $oat->shelf_life_days);
        $this->assertFalse($created->json('data.base_locked'));

        // It shows on the stock list at once.
        $stock = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertOk();
        $this->assertNotNull(collect($stock->json('data.ingredients'))->firstWhere('name', 'Oat milk'));

        // Stock moves: the smallest unit is now fixed, bigger units can still change.
        $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/receive", [
            'idempotency_key' => 'oat-1',
            'lines' => [['ingredient_id' => $oat->id, 'quantity' => '1', 'unit_id' => $oat->units->firstWhere('name', 'case')->id]],
        ])->assertCreated();

        $units = $created->json('data.units');
        $edit = [
            'name' => 'Oat milk (Oatly)', 'base_unit' => 'ml', 'min_level' => '3000', 'track_expiry' => false,
            'units' => [
                ['id' => $units[0]['id'], 'name' => 'bottle', 'size' => '1000'],
                ['id' => $units[1]['id'], 'name' => 'carton', 'size' => '12', 'size_unit' => 'bottle', 'is_purchase' => true],
            ],
        ];
        $this->withToken($token)->putJson("{$base}/{$oat->id}", ['base_unit' => 'L'] + $edit)->assertUnprocessable()->assertJsonValidationErrors('base_unit');
        $res = $this->withToken($token)->putJson("{$base}/{$oat->id}", $edit)->assertOk();

        $this->assertTrue($res->json('data.base_locked'));
        $oat->refresh()->load('units');
        $this->assertSame('Oat milk (Oatly)', $oat->name);
        $this->assertSame(3_000_000, $oat->min_level);
        $this->assertNull($oat->shelf_life_days);
        $this->assertSame(['bottle', 'carton'], $oat->units->pluck('name')->all());
        $this->assertSame(12_000_000, $oat->units->firstWhere('name', 'carton')->factor);
        $this->assertSame(6_000_000, $this->level('Oat milk (Oatly)')); // stock already in stays the same

        // Hide it (never deleted): gone from the stock list, still in the items list.
        $this->withToken($token)->putJson("{$base}/{$oat->id}", ['is_active' => false] + $edit)->assertOk();
        $stock = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertOk();
        $this->assertNull(collect($stock->json('data.ingredients'))->firstWhere('id', $oat->id));
        $this->assertFalse(collect($this->withToken($token)->getJson($base)->json('data.items'))->firstWhere('id', $oat->id)['is_active']);
    }

    public function test_item_rules(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $base = "/api/staff/branches/{$this->branch->id}/stock/items";

        // Same name as another item (any case).
        $this->withToken($token)->postJson($base, ['name' => 'fresh MILK', 'base_unit' => 'ml'])->assertUnprocessable()->assertJsonValidationErrors('name');
        // A unit twice, or made of a unit that comes later.
        $this->withToken($token)->postJson($base, ['name' => 'Syrup', 'base_unit' => 'ml', 'units' => [['name' => 'bottle', 'size' => '750'], ['name' => 'Bottle', 'size' => '1']]])
            ->assertUnprocessable()->assertJsonValidationErrors('units.1.name');
        $this->withToken($token)->postJson($base, ['name' => 'Syrup', 'base_unit' => 'ml', 'units' => [['name' => 'case', 'size' => '6', 'size_unit' => 'bottle'], ['name' => 'bottle', 'size' => '750']]])
            ->assertUnprocessable()->assertJsonValidationErrors('units.0.size_unit');
        // Another restaurant's supplier.
        $other = \App\Models\Supplier::query()->forceCreate(['company_id' => $this->otherCompany()->id, 'name' => 'Elsewhere', 'is_active' => true]);
        $this->withToken($token)->postJson($base, ['name' => 'Syrup', 'base_unit' => 'ml', 'default_supplier_id' => $other->id])->assertNotFound();
    }

    public function test_only_owner_manager_and_stock_keeper_set_up_stock(): void
    {
        $milk = $this->ingredient('Fresh milk');
        $kitchen = $this->token('kitchen@roumdoul.test');

        $this->withToken($kitchen)->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertOk()->assertJsonPath('data.can_manage', false);
        $this->withToken($kitchen)->getJson("/api/staff/branches/{$this->branch->id}/stock/items")->assertForbidden();
        $this->withToken($kitchen)->postJson("/api/staff/branches/{$this->branch->id}/stock/items", ['name' => 'X', 'base_unit' => 'g'])->assertForbidden();
        $this->withToken($kitchen)->putJson("/api/staff/branches/{$this->branch->id}/stock/items/{$milk->id}", ['name' => 'X', 'base_unit' => 'ml'])->assertForbidden();
        $this->withToken($kitchen)->getJson("/api/staff/branches/{$this->branch->id}/stock/suppliers")->assertForbidden();
        $this->withToken($kitchen)->getJson("/api/staff/branches/{$this->branch->id}/stock/export?type=items&format=csv")->assertForbidden();
        // Kitchen still sees the history.
        $this->withToken($kitchen)->getJson("/api/staff/branches/{$this->branch->id}/stock/history")->assertOk();

        $this->withToken($this->token('owner@roumdoul.test'))->getJson("/api/staff/branches/{$this->branch->id}/stock/items")->assertOk();
    }

    public function test_items_of_another_restaurant_are_not_found(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $foreign = Ingredient::query()->forceCreate(['company_id' => $this->otherCompany()->id, 'name' => 'Foreign', 'base_unit' => 'g', 'is_active' => true]);

        $this->withToken($token)->putJson("/api/staff/branches/{$this->branch->id}/stock/items/{$foreign->id}", ['name' => 'Mine now', 'base_unit' => 'g'])->assertNotFound();
        $this->assertSame('Foreign', $foreign->fresh()->name);
    }

    public function test_suppliers_add_edit_and_stop_buying(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $url = "/api/staff/branches/{$this->branch->id}/stock/suppliers";

        $rows = $this->withToken($token)->getJson($url)->assertOk()->json('data');
        $dairy = collect($rows)->firstWhere('name', 'Phnom Penh Dairy');
        $this->assertGreaterThanOrEqual(1, $dairy['items_count']);
        $this->assertNotNull($dairy['last_delivery']);

        $id = $this->withToken($token)->postJson($url, ['name' => 'Market Lady', 'phone' => '012 345 678'])->assertCreated()->json('data.id');
        // The same name again gives the same supplier (quick add on the stock-in sheet).
        $this->withToken($token)->postJson($url, ['name' => 'Market Lady'])->assertCreated()->assertJsonPath('data.id', $id);

        $this->withToken($token)->putJson("{$url}/{$id}", ['name' => 'Phnom Penh Dairy'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->withToken($token)->putJson("{$url}/{$id}", ['name' => 'Market Lady', 'telegram' => '@lady', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

        // Stopped suppliers are not offered on stock in.
        $stock = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock")->assertOk();
        $this->assertNull(collect($stock->json('data.suppliers'))->firstWhere('id', $id));
    }

    public function test_history_is_filtered_and_paged(): void
    {
        $token = $this->token('cashier@roumdoul.test');
        $egg = $this->ingredient('Egg');
        $this->withToken($token)->postJson("/api/staff/branches/{$this->branch->id}/stock/waste", ['ingredient_id' => $egg->id, 'quantity' => '2', 'reason' => 'Broken'])->assertCreated();

        $all = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock/history")->assertOk();
        $this->assertSame(1, $all->json('data.page'));
        $this->assertSame('waste', $all->json('data.rows.0.type'));
        $this->assertSame('Egg', $all->json('data.rows.0.ingredient'));

        $waste = $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock/history?type=waste&item={$egg->id}")->assertOk();
        $this->assertSame(1, $waste->json('data.total'));
        $this->assertSame('-2 pcs', $waste->json('data.rows.0.quantity_text'));

        $this->withToken($token)->getJson("/api/staff/branches/{$this->branch->id}/stock/history?type=nope")->assertUnprocessable();
    }

    public function test_import_items_and_export_from_the_staff_screen(): void
    {
        $token = $this->token('stock@roumdoul.test');
        $csv = "Name,Khmer name,Group,SKU,Base unit,Units,Minimum,Track expiry,Shelf life (days),Supplier\nBrown sugar,,Syrup,,g,bag=1000 (buy),500,no,,\n";

        $this->withToken($token)->post("/api/staff/branches/{$this->branch->id}/stock/import", [
            'type' => 'items',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('items.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.message', '1 new, 0 updated.');

        $sugar = $this->ingredient('Brown sugar');
        $this->assertSame(1_000_000, $sugar->units->firstWhere('name', 'bag')->factor);

        $before = $this->level('Egg');
        $this->withToken($token)->post("/api/staff/branches/{$this->branch->id}/stock/import", [
            'type' => 'stock_in',
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('delivery.csv', "Item,Quantity,Unit,Cost,Expires on\nEgg,2,tray,9.00,\n"),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($before + 60_000, $this->level('Egg'));

        $this->withToken($token)->get("/api/staff/branches/{$this->branch->id}/stock/export?type=items&format=csv")
            ->assertOk()->assertDownload();
        $this->withToken($token)->get("/api/staff/branches/{$this->branch->id}/stock/export?type=movements&format=xlsx")
            ->assertOk()->assertDownload();
    }

    private function otherCompany(): Company
    {
        return Company::query()->whereKeyNot($this->company->id)->first()
            ?? Company::query()->forceCreate(['name' => 'Other Café', 'slug' => 'other-cafe', 'currency' => 'USD', 'timezone' => 'Asia/Phnom_Penh']);
    }
}

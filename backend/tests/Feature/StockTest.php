<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\Order;
use App\Models\Plan;
use App\Models\RecipeLine;
use App\Models\StockBatch;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Ordering\OrderPlacer;
use App\Services\Stock\IngredientEditor;
use App\Services\Stock\StockAlerts;
use App\Services\Stock\StockReport;
use App\Services\Stock\StockService;
use App\Services\Stock\StockSpreadsheet;
use App\Support\StockQty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private DiningTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->branch = $this->company->branches()->firstOrFail();
        $this->table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
    }

    private function ingredient(string $name): Ingredient
    {
        return Ingredient::query()->where('company_id', $this->company->id)->where('name', $name)->with('units')->firstOrFail();
    }

    private function level(string $name): int
    {
        return (int) StockLevel::query()->where('branch_id', $this->branch->id)->where('ingredient_id', $this->ingredient($name)->id)->value('quantity');
    }

    /** @param  array<int, string>  $options  option names (English) */
    private function order(string $item, int $quantity = 1, array $options = []): Order
    {
        $menuItem = MenuItem::query()->where('company_id', $this->company->id)->where('name->en', $item)->with('optionGroups.options')->firstOrFail();
        $ids = $menuItem->optionGroups->flatMap(function ($group) use ($options) {
            $picked = $group->options->whereIn('name_en', $options)->pluck('id');

            return $picked->isNotEmpty() || $group->min_select === 0 ? $picked : $group->options->where('is_default', true)->pluck('id');
        })->values()->all();

        return app(OrderPlacer::class)->place($this->table, [['menu_item_id' => $menuItem->id, 'quantity' => $quantity, 'option_ids' => $ids]], idempotencyKey: (string) Str::uuid());
    }

    public function test_quantities_are_exact_integers_in_thousandths(): void
    {
        $this->assertSame(30000, StockQty::toMilli('30'));
        $this->assertSame(2500, StockQty::toMilli('2.5'));
        $this->assertSame(1250000, StockQty::toMilli('2.5', 500000)); // 2.5 bottles of 500 ml
        $this->assertSame('12.5', StockQty::decimal(12500));
        $this->assertSame('0.75', StockQty::decimal(375000, 500000)); // 375 ml = 0.75 bottle

        $this->expectException(ValidationException::class);
        StockQty::toMilli('1/2');
    }

    public function test_units_build_on_each_other_box_of_bottles_of_ml(): void
    {
        $milk = $this->ingredient('Fresh milk'); // bottle = 1000 ml, box = 12 bottle
        $box = $milk->units->firstWhere('name', 'box');

        $this->assertSame(12_000_000, $box->factor);
        $this->assertSame('1 box 2 bottle 120 ml', $milk->format(14_120_000));
        $this->assertSame('-50 ml', $milk->format(-50_000));
    }

    public function test_an_order_takes_its_recipe_and_options_out_of_stock(): void
    {
        $milkBefore = $this->level('Fresh milk');
        $beansBefore = $this->level('Coffee beans');
        $cupsBefore = $this->level('Cup 16oz');

        // 2 iced lattes, Large (+60 ml milk on a latte) and Extra shot (+18 g beans on any item).
        $this->order('Iced latte', 2, ['Large', 'Extra shot']);

        $this->assertSame($milkBefore - 2 * 240_000, $this->level('Fresh milk'));     // (180 + 60) ml × 2
        $this->assertSame($beansBefore - 2 * 36_000, $this->level('Coffee beans'));   // (18 + 18) g × 2
        $this->assertSame($cupsBefore - 2_000, $this->level('Cup 16oz'));
    }

    public function test_an_option_tied_to_one_item_does_not_apply_to_others(): void
    {
        $milkBefore = $this->level('Fresh milk');

        $this->order('Hot Americano', 1, ['Large']); // Large adds milk only on lattes / milk tea

        $this->assertSame($milkBefore, $this->level('Fresh milk'));
    }

    public function test_an_option_can_swap_one_ingredient_for_another(): void
    {
        $oat = Ingredient::query()->create(['company_id' => $this->company->id, 'name' => 'Oat milk', 'base_unit' => 'ml', 'is_active' => true]);
        $foam = Option::query()->where('company_id', $this->company->id)->where('name->en', 'Milk foam')->firstOrFail();
        // Use "Milk foam" as the swap for this test: oat milk 200 ml instead of fresh milk.
        RecipeLine::query()->where('option_id', $foam->id)->delete();
        RecipeLine::query()->create(['company_id' => $this->company->id, 'option_id' => $foam->id, 'ingredient_id' => $oat->id, 'quantity' => 200_000, 'replaces_ingredient_id' => $this->ingredient('Fresh milk')->id]);

        $milkBefore = $this->level('Fresh milk');
        $this->order('Iced latte', 1, ['Milk foam']);

        $this->assertSame($milkBefore, $this->level('Fresh milk'));
        $this->assertSame(-200_000, $this->level('Oat milk')); // never stocked: goes below zero, selling never stops
    }

    public function test_sales_use_the_batch_that_expires_first_and_cancel_puts_it_back(): void
    {
        $milk = $this->ingredient('Fresh milk');
        $stock = app(StockService::class);
        $today = Carbon::parse($this->branch->businessDate());

        // A second delivery that expires SOONER than the first one.
        $stock->receive($this->branch, [['ingredient_id' => $milk->id, 'quantity' => '1', 'unit_id' => $milk->units->firstWhere('name', 'bottle')->id, 'cost' => 250, 'expires_on' => $today->copy()->addDay()->toDateString()]]);
        $soon = StockBatch::query()->where('ingredient_id', $milk->id)->latest('id')->firstOrFail();

        $order = $this->order('Iced latte'); // 180 ml

        $this->assertSame(1_000_000 - 180_000, $soon->fresh()->quantity_left);
        $sale = StockMovement::query()->where('order_id', $order->id)->where('ingredient_id', $milk->id)->firstOrFail();
        $this->assertSame($soon->id, $sale->stock_batch_id);
        $this->assertSame(-45, $sale->value); // 180 ml of a $2.50 litre

        $before = $this->level('Fresh milk');
        $order->moveTo(OrderStatus::Cancelled, null, 'Guest left');

        $this->assertSame($before + 180_000, $this->level('Fresh milk'));
        $this->assertSame(1_000_000, $soon->fresh()->quantity_left);
        $this->assertSame(1, StockMovement::query()->where('order_id', $order->id)->where('ingredient_id', $milk->id)->where('type', 'return')->count());
    }

    public function test_stock_can_go_below_zero_and_the_next_delivery_covers_it(): void
    {
        $lemon = $this->ingredient('Lemon');
        $this->order('Iced lemon tea', 15); // 12 in stock

        $this->assertSame(-3_000, $this->level('Lemon'));

        app(StockService::class)->receive($this->branch, [['ingredient_id' => $lemon->id, 'quantity' => '1', 'unit_id' => $lemon->units->firstWhere('name', 'bag')->id, 'cost' => 1000]]);

        $this->assertSame(47_000, $this->level('Lemon'));
        $this->assertSame(47_000, (int) StockBatch::query()->where('ingredient_id', $lemon->id)->sum('quantity_left'));
    }

    private function batchesLeft(string $name): int
    {
        return (int) StockBatch::query()->where('branch_id', $this->branch->id)->where('ingredient_id', $this->ingredient($name)->id)->sum('quantity_left');
    }

    public function test_cancel_while_still_below_zero_puts_back_exactly_what_was_there(): void
    {
        $order = $this->order('Iced lemon tea', 15); // 12 in stock → −3
        $order->moveTo(OrderStatus::Cancelled, null, 'Guest left');

        $this->assertSame(12_000, $this->level('Lemon'));
        $this->assertSame(12_000, $this->batchesLeft('Lemon'));
    }

    public function test_cancel_after_a_delivery_covered_the_shortfall_keeps_batches_equal_to_stock(): void
    {
        $lemon = $this->ingredient('Lemon');
        $order = $this->order('Iced lemon tea', 15); // −3
        app(StockService::class)->receive($this->branch, [['ingredient_id' => $lemon->id, 'quantity' => '1', 'unit_id' => $lemon->units->firstWhere('name', 'bag')->id, 'cost' => 1000]]);
        $bag = StockBatch::query()->where('ingredient_id', $lemon->id)->latest('id')->firstOrFail();
        $this->assertSame(47_000, $bag->quantity_left); // 3 of the 50 covered what was sold

        $order->moveTo(OrderStatus::Cancelled, null, 'Guest left');

        // On the shelf: 12 + 50 = 62. The 3 go back to the bag that covered them.
        $this->assertSame(62_000, $this->level('Lemon'));
        $this->assertSame(62_000, $this->batchesLeft('Lemon'));
        $this->assertSame(50_000, $bag->fresh()->quantity_left);
    }

    public function test_cancel_after_a_count_keeps_batches_equal_to_stock(): void
    {
        $order = $this->order('Iced lemon tea', 15); // −3
        app(StockService::class)->count($this->branch, $this->ingredient('Lemon'), 5_000);
        $order->moveTo(OrderStatus::Cancelled, null, 'Guest left');

        $this->assertSame(20_000, $this->level('Lemon'));
        $this->assertSame(20_000, $this->batchesLeft('Lemon'));
    }

    public function test_cancelling_an_order_being_prepared_must_say_if_it_was_made(): void
    {
        $order = $this->order('Iced latte');
        $order->moveTo(OrderStatus::Preparing);

        try {
            $order->moveTo(OrderStatus::Cancelled, null, 'Guest left');
            $this->fail('Cancelling a started order without the answer must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('made', $e->errors());
        }
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
    }

    public function test_an_order_cancelled_after_it_was_made_counts_as_waste(): void
    {
        $milkBefore = $this->level('Fresh milk');
        $batchesBefore = $this->batchesLeft('Fresh milk');
        $order = $this->order('Iced latte'); // 180 ml milk
        $order->moveTo(OrderStatus::Preparing);
        $order->moveTo(OrderStatus::Cancelled, null, 'Guest left', made: true);

        // The milk is gone: nothing comes back to the shelf.
        $this->assertSame($milkBefore - 180_000, $this->level('Fresh milk'));
        $this->assertSame($batchesBefore - 180_000, $this->batchesLeft('Fresh milk'));

        $milk = $this->ingredient('Fresh milk');
        $moves = StockMovement::query()->where('order_id', $order->id)->where('ingredient_id', $milk->id)->orderBy('id')->get();
        $this->assertSame(['sale', 'return', 'waste'], $moves->pluck('type')->all());
        $this->assertSame([-180_000, 180_000, -180_000], $moves->pluck('quantity')->all());
        $this->assertSame($moves[0]->value, $moves[2]->value);
        $this->assertSame($milkBefore - 180_000, $moves[2]->balance_after);

        // Calling it again changes nothing.
        app(StockService::class)->writeOffForOrder($order);
        $this->assertSame(3, StockMovement::query()->where('order_id', $order->id)->where('ingredient_id', $milk->id)->count());
    }

    public function test_an_order_cancelled_before_it_was_made_goes_back_to_stock(): void
    {
        $before = $this->level('Fresh milk');
        $order = $this->order('Iced latte');
        $order->moveTo(OrderStatus::Preparing);
        $order->moveTo(OrderStatus::Cancelled, null, 'Wrong table', made: false);

        $this->assertSame($before, $this->level('Fresh milk'));
    }

    public function test_a_served_order_sent_back_to_the_kitchen_also_asks_if_it_was_made(): void
    {
        $before = $this->level('Cup 16oz');
        $order = $this->order('Hot Americano');
        foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served, OrderStatus::Preparing] as $status) {
            $order->moveTo($status);
        }
        $order->moveTo(OrderStatus::Cancelled, null, 'Spilled', made: true);

        $this->assertSame($before - 1_000, $this->level('Cup 16oz'));
    }

    public function test_a_unit_that_is_not_on_the_item_is_refused(): void
    {
        $milk = $this->ingredient('Fresh milk');
        $box = $milk->units->firstWhere('name', 'box');
        $box->delete(); // removed while the stock-in sheet was open

        $this->expectException(ValidationException::class);
        app(StockService::class)->receive($this->branch, [['ingredient_id' => $milk->id, 'quantity' => '2', 'unit_id' => $box->id]]);
    }

    public function test_an_item_still_in_a_recipe_cannot_be_hidden(): void
    {
        $lemon = $this->ingredient('Lemon');
        $editor = app(IngredientEditor::class);
        $data = ['name' => 'Lemon', 'base_unit' => 'pcs', 'is_active' => false, 'units' => []];

        try {
            $editor->save($this->company, $data, $lemon);
            $this->fail('Hiding an item used in a recipe must be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Iced lemon tea', $e->errors()['is_active'][0]);
        }
        $this->assertTrue($lemon->fresh()->is_active);

        // Out of the recipe: now it can be hidden.
        RecipeLine::query()->where('ingredient_id', $lemon->id)->delete();
        $editor->save($this->company, $data, $lemon->fresh('units'));
        $this->assertFalse($lemon->fresh()->is_active);
    }

    public function test_items_without_the_plan_feature_are_not_deducted(): void
    {
        $plan = Plan::query()->where('code', 'starter')->firstOrFail();
        $this->company->subscription->update(['plan_id' => $plan->id]);
        $this->company->unsetRelation('subscription');

        $before = $this->level('Cup 16oz');
        $this->order('Hot Americano');

        $this->assertSame($before, $this->level('Cup 16oz'));
    }

    public function test_receive_is_idempotent(): void
    {
        $cup = $this->ingredient('Cup 16oz');
        $stock = app(StockService::class);
        $before = $this->level('Cup 16oz');

        $a = $stock->receive($this->branch, [['ingredient_id' => $cup->id, 'quantity' => '50']], idempotencyKey: 'abc');
        $b = $stock->receive($this->branch, [['ingredient_id' => $cup->id, 'quantity' => '50']], idempotencyKey: 'abc');

        $this->assertSame($a->id, $b->id);
        $this->assertSame($before + 50_000, $this->level('Cup 16oz'));
    }

    public function test_waste_and_count_write_the_difference_only(): void
    {
        $egg = $this->ingredient('Egg'); // 30 in stock
        $stock = app(StockService::class);
        $owner = User::query()->where('email', 'owner@roumdoul.test')->firstOrFail();

        $stock->waste($this->branch, $egg, 2_000, 'Broken', $owner);
        $this->assertSame(28_000, $this->level('Egg'));

        $diff = $stock->count($this->branch, $egg, 25_000, [], $owner, null, 'Weekly count');
        $this->assertSame(-3_000, $diff);
        $this->assertSame(25_000, $this->level('Egg'));

        $diff = $stock->count($this->branch, $egg, 26_000, [], $owner);
        $this->assertSame(1_000, $diff);
        $this->assertSame(26_000, $this->level('Egg'));
        $this->assertSame(['purchase', 'waste', 'count', 'count'], StockMovement::query()->where('ingredient_id', $egg->id)->orderBy('id')->pluck('type')->all());
    }

    public function test_counting_one_batch_fixes_that_batch(): void
    {
        $pork = $this->ingredient('Pork'); // 1.5 kg, expired batch
        $batch = StockBatch::query()->where('ingredient_id', $pork->id)->firstOrFail();

        app(StockService::class)->count($this->branch, $pork, null, [$batch->id => 0]);

        $this->assertSame(0, $batch->fresh()->quantity_left);
        $this->assertSame(0, $this->level('Pork'));
    }

    public function test_alerts_are_split_into_high_medium_low(): void
    {
        $alerts = app(StockAlerts::class)->forBranch($this->branch);

        $this->assertTrue($alerts->contains(fn ($a) => $a['level'] === 'high' && $a['ingredient'] === 'Pork' && $a['kind'] === 'expired'));
        $this->assertTrue($alerts->contains(fn ($a) => $a['level'] === 'medium' && $a['ingredient'] === 'Tapioca pearls' && $a['kind'] === 'expiring'));
        $this->assertTrue($alerts->contains(fn ($a) => $a['level'] === 'low' && $a['ingredient'] === 'Fresh milk' && $a['kind'] === 'expiring'));

        $this->order('Iced lemon tea', 12); // lemons gone
        $alerts = app(StockAlerts::class)->forBranch($this->branch);
        $this->assertTrue($alerts->contains(fn ($a) => $a['level'] === 'high' && $a['ingredient'] === 'Lemon' && $a['kind'] === 'out'));
    }

    public function test_items_and_recipes_export_and_import_round_trip(): void
    {
        $sheet = new StockSpreadsheet($this->company);
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';

        foreach (['items' => fn () => $sheet->itemRows(), 'recipes' => fn () => $sheet->recipeRows()] as $type => $rows) {
            $response = $sheet->write($rows(), 'xlsx', $type);
            copy($response->getFile()->getPathname(), $path);
            $read = $sheet->read($path);
            $this->assertNotEmpty($read);

            if ($type === 'items') {
                $read[] = ['name' => 'Oat milk', 'base unit' => 'ml', 'units' => 'bottle=1000 (buy); case=6 bottle', 'minimum' => '2000', 'supplier' => 'Green Farm'];
                [$created, $updated] = $sheet->importItems($read);
                $this->assertSame(1, $created);
                $this->assertSame(12, $updated);
                $this->assertSame(6_000_000, IngredientUnit::query()->where('name', 'case')->value('factor'));
            } else {
                $before = RecipeLine::query()->count();
                $this->assertSame($before, $sheet->importRecipes($read));
                $this->assertSame($before, RecipeLine::query()->count());
            }
        }
    }

    public function test_a_stock_in_file_becomes_one_delivery(): void
    {
        $sheet = new StockSpreadsheet($this->company);
        $receipt = $sheet->importStockIn($this->branch, [
            ['item' => 'Egg', 'quantity' => '2', 'unit' => 'tray', 'cost' => '9.00', 'expires on' => ''],
            ['item' => 'Rice', 'quantity' => '', 'unit' => 'sack', 'cost' => '', 'expires on' => ''], // skipped
        ], null, null, 'INV-9');

        $this->assertSame(900, $receipt->total_cost);
        $this->assertSame(90_000, $this->level('Egg'));
    }

    public function test_dashboard_numbers_count_todays_deliveries_and_sales(): void
    {
        $this->order('Hot Americano'); // 18 g beans (bag of 1 kg cost $45.00 for 3 kg) + 1 cup ($30 for 1000)

        $report = new StockReport($this->company->id);
        $today = $this->branch->businessDate();
        $s = $report->summary($today, 7);

        $this->assertSame(17500, $s['purchases']);          // the seeded deliveries, all today
        $this->assertSame(27 + 3, $s['used']);              // 18 g of $45/3000 g = 27 cents, 1 cup = 3 cents
        $this->assertSame(30, $report->daily($today, 7)['now'][6]);
        $this->assertSame('Coffee beans', $report->topUsed($today, 7)[0]['name']);
    }
}

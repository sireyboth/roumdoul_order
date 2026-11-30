<?php

namespace Tests\Feature;

use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\Company;
use App\Models\DailyItemSale;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\BillService;
use App\Services\Billing\ShiftService;
use App\Services\Reports\DailySales;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ComboTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private DiningTable $table;

    private MenuItem $set;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
        // Demo: Breakfast set $3.00 = pick a drink (Khmer coffee / latte +$0.50 / lemon tea) + pick a bite (num pang).
        $this->set = MenuItem::query()->where('name->en', 'Breakfast set')->with('comboSteps.choices')->firstOrFail();
    }

    private function menuSet(): ?array
    {
        $items = collect($this->getJson('/api/public/tables/'.$this->table->qr_token)->assertOk()->json('data.categories'))->pluck('items')->flatten(1);

        return $items->firstWhere('id', $this->set->id);
    }

    private function choice(string $item): int
    {
        return $this->set->comboSteps->flatMap->choices
            ->first(fn ($c) => $c->menu_item_id === MenuItem::query()->where('name->en', $item)->value('id'))->id;
    }

    /** Option ids of an item by English name, e.g. ['Large', 'Less ice']. */
    private function optionIds(string $item, array $names): array
    {
        return MenuItem::query()->where('name->en', $item)->with('optionGroups.options')->firstOrFail()
            ->optionGroups->flatMap->options->whereIn('name_en', $names)->pluck('id')->values()->all();
    }

    /** Latte (Large, Normal sugar, Normal ice) + num pang (Not spicy). */
    private function latteSet(int $quantity = 1): array
    {
        return [
            'menu_item_id' => $this->set->id,
            'quantity' => $quantity,
            'parts' => [
                ['choice_id' => $this->choice('Iced latte'), 'option_ids' => $this->optionIds('Iced latte', ['Large', 'Normal sugar', 'Normal ice'])],
                ['choice_id' => $this->choice('Num pang (baguette)'), 'option_ids' => $this->optionIds('Num pang (baguette)', ['Not spicy'])],
            ],
        ];
    }

    private function order(array $lines)
    {
        return $this->postJson("/api/public/tables/{$this->table->qr_token}/orders", [
            'idempotency_key' => (string) Str::uuid(),
            'items' => $lines,
        ]);
    }

    public function test_the_menu_shows_a_set_with_its_steps_and_choices(): void
    {
        $set = $this->menuSet();

        $this->assertSame('combo', $set['type']);
        $this->assertSame(300, $set['price']);
        $this->assertSame([], $set['option_groups']);
        $this->assertSame(['Pick a drink', 'Pick a bite'], array_column(array_column($set['steps'], 'name'), 'en'));

        $latte = collect($set['steps'][0]['choices'])->firstWhere('name.en', 'Iced latte');
        $this->assertSame(50, $latte['extra_price']);
        $this->assertSame(225, $latte['price'], 'Its own price, so the phone can show the saving');
        $this->assertSame('Size', $latte['option_groups'][0]['name']['en']);
    }

    public function test_a_choice_not_sold_at_the_branch_disappears_and_an_empty_step_hides_the_set(): void
    {
        $branch = $this->table->branch;
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->value('id');
        BranchMenuItem::query()->where('branch_id', $branch->id)->where('menu_item_id', $latte)->update(['is_available' => false]);
        $branch->increment('menu_version');

        $this->assertNotContains('Iced latte', collect($this->menuSet()['steps'][0]['choices'])->pluck('name.en')->all());

        // The only bite is no longer sold here: the set can't be completed, so it's off the menu.
        $pang = MenuItem::query()->where('name->en', 'Num pang (baguette)')->value('id');
        BranchMenuItem::query()->where('branch_id', $branch->id)->where('menu_item_id', $pang)->update(['is_available' => false]);
        $branch->increment('menu_version');

        $this->assertNull($this->menuSet());
    }

    public function test_ordering_a_set_saves_one_priced_line_and_its_parts(): void
    {
        $response = $this->order([$this->latteSet(2)])->assertCreated();

        // $3.00 set + $0.50 latte instead of coffee + $0.50 large = $4.00, × 2
        $response->assertJsonPath('data.subtotal', 800)
            ->assertJsonPath('data.items.0.kind', 'set')
            ->assertJsonPath('data.items.0.unit_price', 400)
            ->assertJsonPath('data.items.1.kind', 'part')
            ->assertJsonPath('data.items.1.name.en', 'Iced latte')
            ->assertJsonPath('data.items.1.set.en', 'Breakfast set')
            ->assertJsonPath('data.items.1.line_total', 0)
            ->assertJsonPath('data.items.2.name.en', 'Num pang (baguette)');

        $order = Order::query()->with('items')->sole();
        [$setRow, $latte, $pang] = $order->items->sortBy('id')->values()->all();
        $this->assertSame('counter', $setRow->station);
        $this->assertSame('bar', $latte->station);
        $this->assertSame('kitchen', $pang->station);
        $this->assertSame($setRow->id, $latte->parent_id);
        $this->assertSame(2, $pang->quantity);
        $this->assertSame(['Large', 'Normal sugar', 'Normal ice'], array_column($latte->options, 'name_en'));
        $this->assertSame('placed', $order->status->value, 'The parts need the bar and the kitchen');
    }

    public function test_kitchen_and_bar_get_the_parts_not_the_set_row(): void
    {
        $order = Order::query()->find($this->order([$this->latteSet()])->assertCreated()->json('data.id'));

        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/staff/login', ['email' => 'kitchen@roumdoul.test', 'password' => 'password'])->json('data.token');
        $branchId = $this->table->branch_id;

        $kitchen = $this->withToken($token)->getJson("/api/staff/branches/{$branchId}/board?station=kitchen")->assertOk()->json('data.orders.0.items');
        $this->assertSame(['Num pang (baguette)'], array_column(array_column($kitchen, 'name'), 'en'));
        $this->assertSame('Breakfast set', $kitchen[0]['set']['en']);

        $all = $this->withToken($token)->getJson("/api/staff/branches/{$branchId}/board")->json('data.orders.0.items');
        $this->assertSame(['part', 'part'], array_column($all, 'kind'));

        $ticket = $this->withToken($token)->getJson("/api/staff/orders/{$order->id}/ticket")->assertOk()->json('data.items');
        $this->assertSame(['Iced latte', 'Num pang (baguette)'], array_column(array_column($ticket, 'name'), 'en'));
    }

    public function test_every_step_needs_exactly_one_valid_pick(): void
    {
        $line = $this->latteSet();

        // A step left out.
        $this->order([['parts' => [$line['parts'][0]]] + $line])->assertUnprocessable()->assertJsonValidationErrors('items.0');

        // Two drinks.
        $twoDrinks = $line;
        $twoDrinks['parts'][] = ['choice_id' => $this->choice('Iced Khmer coffee'), 'option_ids' => $this->optionIds('Iced Khmer coffee', ['Small', 'Normal sugar', 'Normal ice'])];
        $this->order([$twoDrinks])->assertUnprocessable();

        // The part's required choices still count (no size picked).
        $noSize = $line;
        $noSize['parts'][0]['option_ids'] = $this->optionIds('Iced latte', ['Normal sugar', 'Normal ice']);
        $this->order([$noSize])->assertUnprocessable();

        // A sold-out part.
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->value('id');
        BranchMenuItem::query()->where('branch_id', $this->table->branch_id)->where('menu_item_id', $latte)->update(['sold_out_until' => now()->addHour()]);
        $this->order([$line])->assertUnprocessable();

        $this->assertSame(0, Order::query()->count());
    }

    public function test_sets_are_a_plan_feature(): void
    {
        $plan = $this->company->subscription->plan;
        $plan->update(['features' => array_values(array_diff($plan->features, ['combos']))]);

        $this->assertNull($this->menuSet());
        $this->order([$this->latteSet()])->assertUnprocessable();
    }

    public function test_reports_count_a_set_once_and_its_parts_as_items_sold(): void
    {
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        app(ShiftService::class)->open($this->table->branch, $cashier, 0, 0);
        $order = Order::query()->find($this->order([$this->latteSet()])->assertCreated()->json('data.id'));

        $bills = app(BillService::class);
        $bill = $bills->openFor($order->session, $cashier);
        $this->assertSame(400, $bill->fresh()->subtotal);
        $bills->addPayment($bill, ['method' => 'khqr', 'idempotency_key' => (string) Str::uuid()], $cashier);

        $day = app(DailySales::class)->rebuild($this->table->branch_id, $order->business_date->toDateString());
        $this->assertSame(1, $day->items_count);
        $this->assertSame(400, $day->net);
        $sold = DailyItemSale::query()->where('branch_id', $this->table->branch_id)->get()->keyBy('name_en');
        $this->assertSame(400, $sold['Breakfast set']->amount);
        $this->assertSame(1, $sold['Iced latte']->quantity);
        $this->assertSame(0, $sold['Iced latte']->amount);
    }

    /** Back office API as this person. */
    private function officeAs(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$user->createToken('t', ['office'])->plainTextToken, 'Accept' => 'application/json']);
    }

    public function test_owner_builds_a_set_in_the_back_office(): void
    {
        $owner = User::query()->where('email', 'owner@roumdoul.test')->firstOrFail();
        $coffee = MenuItem::query()->where('name->en', 'Iced Khmer coffee')->value('id');
        $tea = MenuItem::query()->where('name->en', 'Iced lemon tea')->value('id');
        $rice = MenuItem::query()->where('name->en', 'Fried rice')->value('id');
        $version = $this->company->fresh()->menu_version;

        $this->officeAs($owner)->postJson('/api/office/c/demo-cafe/menu-items', [
            'type' => MenuItem::COMBO,
            'name' => ['km' => 'ឈុតថ្ងៃត្រង់', 'en' => 'Lunch set'],
            'category_id' => Category::query()->where('name->en', 'Sets')->value('id'),
            'price' => 450,
            'combo_steps' => [
                ['name' => ['km' => 'ម្ហូប', 'en' => 'Main'], 'choices' => [['menu_item_id' => $rice, 'extra_price' => 0]]],
                ['name' => ['km' => 'ភេសជ្ជៈ', 'en' => 'Drink'], 'choices' => [
                    ['menu_item_id' => $coffee, 'extra_price' => 0],
                    ['menu_item_id' => $tea, 'extra_price' => 25],
                ]],
            ],
        ])->assertCreated();

        $set = MenuItem::query()->where('name->en', 'Lunch set')->with('comboSteps.choices')->firstOrFail();
        $this->assertTrue($set->isCombo());
        $this->assertSame(450, $set->price);
        $this->assertSame('counter', $set->station->value);
        $this->assertSame(['Main', 'Drink'], $set->comboSteps->pluck('name_en')->all());
        $this->assertSame(['ម្ហូប', 'ភេសជ្ជៈ'], $set->comboSteps->pluck('name_km')->all());
        $this->assertSame([0, 25], $set->comboSteps[1]->choices->pluck('extra_price')->all());
        $this->assertGreaterThan($version, $this->company->fresh()->menu_version);

        // Editing keeps the steps (same ids) and their choices.
        $detail = $this->officeAs($owner)->getJson("/api/office/c/demo-cafe/menu-items/{$set->id}")->assertOk()->json('data');
        $this->assertCount(2, $detail['combo_steps']);
        $this->officeAs($owner)->postJson("/api/office/c/demo-cafe/menu-items/{$set->id}", array_merge($detail, ['price' => 500, 'recipe' => []]))->assertOk();
        $this->assertSame($set->comboSteps->pluck('id')->all(), $set->fresh()->comboSteps()->orderBy('sort_order')->pluck('id')->all());
        $this->assertSame(500, $set->fresh()->price);

        // A step needs at least one pick.
        $detail['combo_steps'][0]['choices'] = [];
        $this->officeAs($owner)->postJson("/api/office/c/demo-cafe/menu-items/{$set->id}", array_merge($detail, ['recipe' => []]))->assertStatus(422);
    }
}

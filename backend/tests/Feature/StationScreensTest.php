<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Station;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\ShiftService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A branch can switch its Kitchen / Bar screens off, and items can be "No preparation":
 * those lines skip the screens; an order with nothing for a screen is finished at once
 * and can still be cancelled while its bill is unpaid (stock back, or waste if made).
 */
class StationScreensTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private DiningTable $table;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
        $this->branch = $this->table->branch;
        app(ShiftService::class)->open($this->branch, User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail(), 0, 0);
        $this->token = $this->postJson('/api/staff/login', ['email' => 'cashier@roumdoul.test', 'password' => 'password'])->json('data.token');
    }

    /** Small iced latte (bar) + optionally fried rice (kitchen). */
    private function lines(bool $withRice = false): array
    {
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->with('optionGroups.options')->firstOrFail();
        $ids = $latte->optionGroups->flatMap->options->whereIn('name_en', ['Small', 'Normal sugar', 'Normal ice'])->pluck('id')->values()->all();
        $lines = [['menu_item_id' => $latte->id, 'quantity' => 1, 'option_ids' => $ids]];

        if ($withRice) {
            $rice = MenuItem::query()->where('name->en', 'Fried rice')->with('optionGroups.options')->firstOrFail();
            $lines[] = ['menu_item_id' => $rice->id, 'quantity' => 1, 'option_ids' => $rice->optionGroups->flatMap->options->whereIn('name_en', ['Not spicy'])->pluck('id')->values()->all()];
        }

        return $lines;
    }

    private function send(array $lines): Order
    {
        $id = $this->withToken($this->token)->postJson("/api/staff/branches/{$this->branch->id}/tables/{$this->table->id}/orders", [
            'idempotency_key' => (string) Str::uuid(), 'items' => $lines,
        ])->assertCreated()->json('data.id');

        return Order::query()->with('items')->findOrFail($id);
    }

    private function board(?string $station = null): array
    {
        return $this->withToken($this->token)->getJson("/api/staff/branches/{$this->branch->id}/board".($station ? "?station={$station}" : ''))->assertOk()->json('data.orders');
    }

    private function movements(Order $order, string $type): int
    {
        return DB::table('stock_movements')->where('order_id', $order->id)->where('type', $type)->count();
    }

    public function test_with_screens_on_orders_wait_for_the_kitchen_and_bar_as_before(): void
    {
        $order = $this->send($this->lines(withRice: true));

        $this->assertSame(OrderStatus::Placed, $order->status);
        $this->assertFalse($order->skips_screens);
        $this->assertSame(['bar', 'kitchen'], $order->items->pluck('station')->sort()->values()->all());
        $this->assertCount(1, $this->board('bar'));
    }

    public function test_bar_screen_off_sends_drinks_straight_to_the_cashier_with_stock_taken(): void
    {
        $this->branch->update(['uses_bar_screen' => false]);

        $order = $this->send($this->lines());

        $this->assertSame(OrderStatus::Served, $order->status);
        $this->assertTrue($order->skips_screens);
        $this->assertSame('counter', $order->items->first()->station);
        $this->assertNotNull($order->served_at);
        $this->assertGreaterThan(0, $this->movements($order, 'sale'), 'stock is taken when the order is sent, screen or not');

        // Not on any screen; on the bill, not "still being made".
        $this->assertSame([], $this->board());
        $this->assertSame([], $this->board('bar'));
        $session = $order->session;
        $bill = $this->withToken($this->token)->postJson("/api/staff/sessions/{$session->id}/bill")->assertOk();
        $bill->assertJsonPath('data.orders.0.can_cancel', true)->assertJsonPath('data.orders.0.status', 'served');
    }

    public function test_mixed_order_shows_only_the_lines_that_need_a_screen(): void
    {
        $this->branch->update(['uses_bar_screen' => false]);

        $order = $this->send($this->lines(withRice: true));

        $this->assertSame(OrderStatus::Placed, $order->status, 'the food still needs the kitchen');
        $this->assertFalse($order->skips_screens);
        $kitchen = $this->board('kitchen');
        $this->assertCount(1, $kitchen);
        $this->assertSame(['Fried rice'], array_map(fn ($i) => $i['name']['en'], $kitchen[0]['items']));
        $this->assertCount(1, $this->board()[0]['items'], 'the all-stations view hides counter lines too');
    }

    public function test_no_preparation_items_skip_the_screens_even_when_the_branch_uses_them(): void
    {
        MenuItem::query()->where('name->en', 'Iced latte')->update(['station' => Station::Counter->value]);

        $order = $this->send($this->lines());

        $this->assertSame(OrderStatus::Served, $order->status);
        $this->assertTrue($order->skips_screens);
    }

    public function test_a_counter_order_can_be_cancelled_while_unpaid_with_the_made_question(): void
    {
        $this->branch->update(['uses_bar_screen' => false, 'uses_kitchen_screen' => false]);

        // Not made yet: ingredients go back.
        $first = $this->send($this->lines());
        $this->withToken($this->token)->postJson("/api/staff/orders/{$first->id}/status", ['status' => 'cancelled', 'reason' => 'Wrong drink'])
            ->assertStatus(422)->assertJsonValidationErrors('made');
        $this->withToken($this->token)->postJson("/api/staff/orders/{$first->id}/status", ['status' => 'cancelled', 'reason' => 'Wrong drink', 'made' => false])->assertOk();
        $this->assertSame(OrderStatus::Cancelled, $first->fresh()->status);
        $this->assertGreaterThan(0, $this->movements($first, 'return'));
        $this->assertSame(0, $this->movements($first, 'waste'));

        // Already made: counted as waste.
        $second = $this->send($this->lines());
        $this->withToken($this->token)->postJson("/api/staff/orders/{$second->id}/status", ['status' => 'cancelled', 'reason' => 'Guest left', 'made' => true])->assertOk();
        $this->assertGreaterThan(0, $this->movements($second, 'waste'));
    }

    public function test_a_counter_order_cannot_be_cancelled_after_payment(): void
    {
        $this->branch->update(['uses_bar_screen' => false, 'uses_kitchen_screen' => false]);
        $order = $this->send($this->lines());

        $billId = $this->withToken($this->token)->postJson("/api/staff/sessions/{$order->table_session_id}/bill")->json('data.id');
        $this->withToken($this->token)->postJson("/api/staff/bills/{$billId}/payments", [
            'idempotency_key' => (string) Str::uuid(), 'method' => 'khqr', 'amount' => $order->subtotal,
        ])->assertSuccessful();

        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        $this->withToken($this->token)->postJson("/api/staff/orders/{$order->id}/status", ['status' => 'cancelled', 'reason' => 'Late', 'made' => false])
            ->assertStatus(422);
    }
}

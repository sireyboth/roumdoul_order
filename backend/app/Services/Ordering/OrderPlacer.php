<?php

namespace App\Services\Ordering;

use App\Enums\Feature;
use App\Enums\OrderStatus;
use App\Enums\Station;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\TableSession;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Stock\StockService;
use App\Support\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a cart into an order. The phone only says WHAT it wants (item ids,
 * option ids, quantities); every price is looked up here, so a tampered
 * request can never change what the restaurant charges.
 */
class OrderPlacer
{
    public const MAX_LINES = 40;

    public const MAX_QUANTITY = 50;

    /**
     * @param  array<int, array{menu_item_id:int, quantity:int, option_ids?:array<int>, parts?:array<int, array{choice_id:int, option_ids?:array<int>}>, note?:string|null}>  $lines
     */
    public function place(
        DiningTable $table,
        array $lines,
        ?string $note = null,
        ?string $idempotencyKey = null,
        ?User $placedBy = null,
    ): Order {
        // A retry of the same tap (bad signal, double tap) returns the order already made.
        if ($idempotencyKey && ($existing = $this->existing($table, $idempotencyKey))) {
            return $existing;
        }

        $branch = Branch::query()->with('company')->findOrFail($table->branch_id);
        $company = $branch->company;

        $priced = $this->priceLines($company, $branch, $lines);

        try {
            return DB::transaction(function () use ($table, $branch, $company, $priced, $note, $idempotencyKey, $placedBy) {
                // Locks serialise orders per branch: no duplicate numbers, one open session per table.
                Branch::query()->whereKey($branch->id)->lockForUpdate()->first();
                DiningTable::query()->whereKey($table->id)->lockForUpdate()->first();

                $session = TableSession::query()
                    ->where('dining_table_id', $table->id)
                    ->where('status', '!=', 'closed')
                    ->latest('id')
                    ->first()
                    ?? TableSession::query()->create([
                        'company_id' => $company->id,
                        'branch_id' => $branch->id,
                        'dining_table_id' => $table->id,
                        'status' => 'open',
                        'opened_at' => now(),
                    ]);

                // Anti-spam: a single table visit may only have so many un-served orders
                // waiting at once. The table row is locked above, so two taps can't both
                // slip past. Waiter orders ($placedBy) are trusted and never capped.
                if ($placedBy === null) {
                    $open = $session->orders()
                        ->whereIn('status', [
                            OrderStatus::Placed->value,
                            OrderStatus::Accepted->value,
                            OrderStatus::Preparing->value,
                            OrderStatus::Ready->value,
                        ])
                        ->count();

                    if ($open >= (int) config('ordering.max_open_orders')) {
                        throw new TooManyOpenOrders;
                    }
                }

                $businessDate = $branch->businessDate();
                $number = (int) Order::query()
                    ->where('branch_id', $branch->id)
                    ->whereDate('business_date', $businessDate)
                    ->max('number') + 1;

                // Lines whose screen this branch doesn't use (or "No preparation" items) skip the
                // screens. With nothing left for a screen, the order is finished right away and goes
                // straight to the cashier's bill.
                $screen = fn (array $line) => ['station' => $branch->screenFor(Station::from($line['station']))->value] + $line;
                $priced = $priced->map(fn (array $line) => $screen($line) + (isset($line['_parts']) ? ['_parts' => array_map($screen, $line['_parts'])] : []));
                $skipsScreens = $priced->every(fn (array $line) => $line['station'] === Station::Counter->value
                    && collect($line['_parts'] ?? [])->every(fn (array $part) => $part['station'] === Station::Counter->value));

                $order = Order::query()->create([
                    'company_id' => $company->id,
                    'branch_id' => $branch->id,
                    'dining_table_id' => $table->id,
                    'table_session_id' => $session->id,
                    'number' => $number,
                    'business_date' => $businessDate,
                    'status' => $skipsScreens ? OrderStatus::Served : OrderStatus::Placed,
                    'skips_screens' => $skipsScreens,
                    'ready_at' => $skipsScreens ? now() : null,
                    'served_at' => $skipsScreens ? now() : null,
                    'source' => $placedBy ? 'waiter' : 'qr',
                    'placed_by_user_id' => $placedBy?->id,
                    'idempotency_key' => $idempotencyKey,
                    'note' => $note ? mb_substr(trim($note), 0, 255) : null,
                    'currency' => $company->currency,
                    'subtotal' => $priced->sum('line_total'),
                ]);

                foreach ($priced as $line) {
                    $parts = $line['_parts'] ?? [];
                    unset($line['_parts']);
                    $row = $order->items()->create($line + ['company_id' => $company->id]);
                    // A set's parts right after it: their own screen and recipe, price 0.
                    foreach ($parts as $part) {
                        $order->items()->create($part + ['company_id' => $company->id, 'parent_id' => $row->id]);
                    }
                }

                // Recipes come out of stock now (same transaction: all or nothing).
                $order->setRelation('branch', $branch);
                app(StockService::class)->deductForOrder($order);

                AuditLogger::record('order.placed', $order, [
                    'number' => $number,
                    'subtotal' => $order->subtotal,
                    'source' => $order->source,
                ], companyId: $company->id);

                return $order->load('items');
            });
        } catch (TooManyOpenOrders) {
            // Outside the transaction, so this row survives the rollback.
            SecurityLog::record(SecurityLog::ORDER_CAP, [
                'company_id' => $company->id,
                'subject' => 'table:'.$table->id,
                'context' => ['branch_id' => $branch->id, 'table' => $table->name],
            ]);

            abort(response()->json([
                'message' => 'There are already several orders waiting for this table. Please wait for them to be served before sending more.',
                'code' => 'too_many_open_orders',
                'errors' => ['items' => ['Too many orders are still waiting for this table.']],
            ], 422));
        } catch (UniqueConstraintViolationException $e) {
            // Two identical taps raced past the first check; the other one won.
            if ($idempotencyKey && ($existing = $this->existing($table, $idempotencyKey))) {
                return $existing;
            }

            throw $e;
        }
    }

    /** Keys are unique per branch; a key reused from another table is refused, never returned. */
    public static function existing(DiningTable $table, string $key): ?Order
    {
        $order = Order::query()
            ->where('branch_id', $table->branch_id)
            ->where('idempotency_key', $key)
            ->with('items')
            ->first();

        if ($order && $order->dining_table_id !== $table->id) {
            throw ValidationException::withMessages(['idempotency_key' => 'Please try sending your order again.']);
        }

        return $order;
    }

    /**
     * Validates every line against the live menu and returns rows ready for order_items.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function priceLines(Company $company, Branch $branch, array $lines): Collection
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Your order is empty.']);
        }

        if (count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['items' => 'Too many lines in one order.']);
        }

        $itemIds = collect($lines)->pluck('menu_item_id')->map(fn ($id) => (int) $id)->unique();

        $items = MenuItem::query()
            ->where('company_id', $company->id)
            ->forBranch($branch->id) // another branch's own item is not on this menu
            ->whereIn('id', $itemIds)
            ->with(['optionGroups.options', 'comboSteps.choices'])
            ->get()
            ->keyBy('id');

        // Sets: their parts are normal items of this branch's menu, loaded the same way.
        $partIds = $items->filter->isCombo()
            ->flatMap(fn (MenuItem $set) => $set->comboSteps->flatMap->choices->pluck('menu_item_id'))
            ->map(fn ($id) => (int) $id)
            ->diff($items->keys())
            ->unique();
        if ($partIds->isNotEmpty()) {
            $items = $items->union(MenuItem::query()
                ->where('company_id', $company->id)
                ->forBranch($branch->id)
                ->whereIn('id', $partIds)
                ->with('optionGroups.options')
                ->get()
                ->keyBy('id'));
        }

        $settings = BranchMenuItem::query()
            ->where('branch_id', $branch->id)
            ->whereIn('menu_item_id', $items->keys())
            ->get()
            ->keyBy('menu_item_id');

        $combos = $company->hasFeature(Feature::Combos);

        return collect($lines)->values()->map(function (array $line, int $index) use ($items, $itemIds, $settings, $combos) {
            $key = "items.$index";
            $item = $items->get((int) ($line['menu_item_id'] ?? 0));
            $setting = $settings->get((int) ($line['menu_item_id'] ?? 0));

            // Only what the guest could order from the menu. A set without the plan feature is "not on the menu".
            if (! $item || ! $itemIds->contains($item->id) || ! $item->is_active || ($setting && ! $setting->is_available) || ($item->isCombo() && ! $combos)) {
                throw ValidationException::withMessages([$key => 'This item is not on the menu any more. Please refresh the menu.']);
            }

            if ($setting?->isSoldOut()) {
                throw ValidationException::withMessages([$key => "{$item->name_en} is sold out."]);
            }

            $quantity = (int) ($line['quantity'] ?? 0);
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw ValidationException::withMessages([$key => 'Please choose a quantity between 1 and '.self::MAX_QUANTITY.'.']);
            }

            $note = filled($line['note'] ?? null) ? mb_substr(trim($line['note']), 0, 120) : null;

            if ($item->isCombo()) {
                return $this->priceSet($item, $setting, $line, $quantity, $note, $items, $settings, $key);
            }

            $chosen = $this->chooseOptions($item, $line['option_ids'] ?? [], $key);
            $unitPrice = ($setting?->price ?? $item->price) + (int) $chosen->sum('price_delta');

            return $this->row($item, $chosen, max(0, $unitPrice), $quantity, $note);
        });
    }

    /**
     * A set: one priced row (set price + extra charges + the parts' option prices) and a
     * $0 row per chosen part, kept in "_parts" until they are saved under it.
     *
     * @return array<string, mixed>
     */
    private function priceSet(MenuItem $set, ?BranchMenuItem $setting, array $line, int $quantity, ?string $note, Collection $items, Collection $settings, string $key): array
    {
        $picked = collect($line['parts'] ?? [])->keyBy(fn ($p) => (int) ($p['choice_id'] ?? 0));
        $parts = [];
        $extra = 0;

        foreach ($set->comboSteps as $step) {
            $choices = $step->choices->keyBy('id');
            $mine = $picked->keys()->filter(fn ($id) => $choices->has($id));

            if ($mine->count() !== 1) {
                throw ValidationException::withMessages([$key => "Please choose one for \"{$step->name_en}\" in {$set->name_en}."]);
            }

            $choice = $choices->get($mine->first());
            $part = $items->get($choice->menu_item_id);
            $partSetting = $settings->get($choice->menu_item_id);

            if (! $part || $part->isCombo() || ! $part->is_active || ($partSetting && ! $partSetting->is_available)) {
                throw ValidationException::withMessages([$key => 'A choice in this set is not on the menu any more. Please choose again.']);
            }
            if ($partSetting?->isSoldOut()) {
                throw ValidationException::withMessages([$key => "{$part->name_en} is sold out. Please choose something else in {$set->name_en}."]);
            }

            $chosen = $this->chooseOptions($part, $picked->get($choice->id)['option_ids'] ?? [], $key);
            $extra += $choice->extra_price + (int) $chosen->sum('price_delta');
            $parts[] = $this->row($part, $chosen, 0, $quantity, null);
        }

        // A part for a step this set doesn't have is a stale or tampered request.
        if ($picked->count() !== count($parts)) {
            throw ValidationException::withMessages([$key => 'Some choices are no longer available. Please choose again.']);
        }

        $unitPrice = max(0, ($setting?->price ?? $set->price) + $extra);

        // The set itself needs no screen: each part goes to its own (kitchen, bar...).
        return ['station' => Station::Counter->value, '_parts' => $parts] + $this->row($set, collect(), $unitPrice, $quantity, $note);
    }

    /**
     * The options picked for one item, checked against its groups (min / max, active).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function chooseOptions(MenuItem $item, array $optionIds, string $key): Collection
    {
        $chosenIds = collect($optionIds)->map(fn ($id) => (int) $id)->unique();
        $chosen = collect();

        foreach ($item->optionGroups as $group) {
            $available = $group->options->where('is_active', true)->keyBy('id');
            $picked = $chosenIds->filter(fn ($id) => $available->has($id));

            if ($picked->count() < $group->min_select || $picked->count() > $group->max_select) {
                throw ValidationException::withMessages([
                    $key => $group->min_select === $group->max_select
                        ? "Please choose {$group->min_select} for {$group->name_en}."
                        : "Please choose {$group->min_select} to {$group->max_select} for {$group->name_en}.",
                ]);
            }

            foreach ($picked as $id) {
                $option = $available->get($id);
                $chosen->push([
                    'id' => $option->id,
                    'group_en' => $group->name_en,
                    'group_km' => $group->name_km,
                    'name_en' => $option->name_en,
                    'name_km' => $option->name_km,
                    // Every language, so the guest sees the choice in theirs.
                    'names' => $option->name,
                    'price_delta' => $option->price_delta,
                ]);
            }
        }

        // Any option id not belonging to this item's groups is a stale or tampered request.
        if ($chosen->count() !== $chosenIds->count()) {
            throw ValidationException::withMessages([$key => 'Some choices are no longer available. Please choose again.']);
        }

        return $chosen;
    }

    /** @return array<string, mixed> one order_items row (names copied: the menu may change later) */
    private function row(MenuItem $item, Collection $chosen, int $unitPrice, int $quantity, ?string $note): array
    {
        return [
            'menu_item_id' => $item->id,
            'name_km' => $item->name_km,
            'name_en' => $item->name_en,
            'names' => $item->name,
            'station' => $item->station->value,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'line_total' => $unitPrice * $quantity,
            'options' => $chosen->values()->all() ?: null,
            'note' => $note,
        ];
    }
}

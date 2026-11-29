<?php

namespace App\Services\Stock;

use App\Enums\Feature;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\StockBatch;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\StockQty;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place stock changes. Every change writes a stock_movements row, so the level of
 * any ingredient can always be explained.
 *
 * - Sales: when an order is placed its recipes are taken out (first-to-expire batch first);
 *   a cancelled order puts them back. Stock may go below zero: selling never stops.
 * - Stock in (with supplier, cost and expiry per line), waste, and counts.
 * - Value: each batch keeps its purchase cost; a branch's stock value = what is left of its
 *   batches. A sale costs what its batch cost (or the last purchase price when there is no
 *   batch left, i.e. stock below zero).
 *
 * Quantities are milli base units (StockQty), money minor units.
 */
class StockService
{
    public function __construct(private RecipeResolver $recipes) {}

    // ---------------------------------------------------------------- orders

    /** Takes an order's recipes out of stock. Safe to call twice. Call inside the order transaction. */
    public function deductForOrder(Order $order): void
    {
        $order->loadMissing(['branch.company', 'items']);

        if (! $order->branch->company->hasFeature(Feature::Inventory)) {
            return;
        }

        if (StockMovement::query()->where('order_id', $order->id)->where('type', StockMovement::SALE)->exists()) {
            return;
        }

        $rows = $this->recipes->forOrderItems($order->items);

        // Lock in ingredient order so two orders never wait on each other.
        usort($rows, fn ($a, $b) => $a['ingredient_id'] <=> $b['ingredient_id']);

        foreach ($rows as $row) {
            $this->takeOut($order->branch, $row['ingredient_id'], $row['quantity'], StockMovement::SALE, [
                'order_id' => $order->id,
                'order_item_id' => $row['order_item_id'],
                'reason' => "Order #{$order->number}",
            ]);
        }
    }

    /**
     * A cancelled order that was NOT made yet: everything it took goes back on the shelf.
     * Safe to call twice.
     *
     * Keeps "batches left = stock level" (when the level is not below zero), which the value,
     * the "use first" list and the use-by labels depend on:
     * - a part taken from a batch goes back to that batch;
     * - a part sold below zero (no batch) first cancels what is still owed; if a delivery or a
     *   count has already covered it since, it goes back into the newest batches that gave it
     *   (room = in − left), and anything still left becomes a small batch at the sale's cost.
     * Per ingredient the below-zero parts are done first, so they meet the debt before the
     * batch parts lift the level again.
     */
    public function restoreForOrder(Order $order, ?User $by = null): void
    {
        DB::transaction(function () use ($order, $by) {
            $sales = $this->salesToUndo($order);
            if ($sales === null) {
                return;
            }

            $branch = Branch::query()->with('company')->findOrFail($order->branch_id);
            $attrs = ['order_id' => $order->id, 'user_id' => $by?->id, 'reason' => "Order #{$order->number} cancelled"];

            foreach ($sales as $sale) {
                $level = $this->lockedLevel($branch, $sale->ingredient_id);
                $back = -$sale->quantity;
                $batch = $sale->stock_batch_id ? StockBatch::query()->lockForUpdate()->find($sale->stock_batch_id) : null;

                if ($batch) {
                    $batch->increment('quantity_left', $back);
                } else {
                    $this->refillBatches($branch, $sale, $level, $back);
                }

                $level->quantity += $back;
                $this->record($branch, $level, $sale->ingredient_id, StockMovement::RETURN, $back, -$sale->value, $attrs + [
                    'stock_batch_id' => $batch?->id,
                    'order_item_id' => $sale->order_item_id,
                ]);
            }
        });
    }

    /**
     * A cancelled order that WAS already made: the food or drink is gone, so nothing goes
     * back on the shelf. Each sale is turned into waste (a "return" and a "waste" of the same
     * amount and value), so reports show it as thrown away, not as sold. Safe to call twice.
     */
    public function writeOffForOrder(Order $order, ?User $by = null): void
    {
        DB::transaction(function () use ($order, $by) {
            $sales = $this->salesToUndo($order);
            if ($sales === null) {
                return;
            }

            $branch = Branch::query()->with('company')->findOrFail($order->branch_id);
            $attrs = ['order_id' => $order->id, 'user_id' => $by?->id];

            foreach ($sales as $sale) {
                $level = $this->lockedLevel($branch, $sale->ingredient_id);
                $more = ['stock_batch_id' => $sale->stock_batch_id, 'order_item_id' => $sale->order_item_id];

                // Level and batches do not change: +q then −q.
                $level->quantity -= $sale->quantity;
                $this->record($branch, $level, $sale->ingredient_id, StockMovement::RETURN, -$sale->quantity, -$sale->value, $attrs + $more + [
                    'reason' => "Order #{$order->number} cancelled",
                ]);
                $level->quantity += $sale->quantity;
                $this->record($branch, $level, $sale->ingredient_id, StockMovement::WASTE, $sale->quantity, $sale->value, $attrs + $more + [
                    'reason' => "Order #{$order->number} cancelled after it was made",
                ]);
            }
        });
    }

    /**
     * The order's sale movements, below-zero parts first per ingredient (locks in ingredient
     * order), or null when there is nothing to undo or it was already undone.
     *
     * @return Collection<int, StockMovement>|null
     */
    private function salesToUndo(Order $order): ?Collection
    {
        if (StockMovement::query()->where('order_id', $order->id)->where('type', StockMovement::RETURN)->exists()) {
            return null;
        }

        $sales = StockMovement::query()->where('order_id', $order->id)->where('type', StockMovement::SALE)->get()
            ->sortBy([['ingredient_id', 'asc'], fn ($a, $b) => ($a->stock_batch_id !== null) <=> ($b->stock_batch_id !== null), ['id', 'asc']])
            ->values();

        return $sales->isEmpty() ? null : $sales;
    }

    /** Puts back a part that was sold below zero, without a batch (see restoreForOrder). */
    private function refillBatches(Branch $branch, StockMovement $sale, StockLevel $level, int $back): void
    {
        // What only cancels a debt that is still there needs no batch.
        $rest = $back - min($back, max(0, -$level->quantity));
        if ($rest <= 0) {
            return;
        }

        $batches = StockBatch::query()->where('branch_id', $branch->id)->where('ingredient_id', $sale->ingredient_id)
            ->whereColumn('quantity_left', '<', 'quantity_in')->orderByDesc('id')->lockForUpdate()->get();

        foreach ($batches as $batch) {
            if ($rest <= 0) {
                break;
            }
            $put = min($rest, $batch->quantity_in - $batch->quantity_left);
            $batch->increment('quantity_left', $put);
            $rest -= $put;
        }

        if ($rest > 0) {
            $today = $branch->businessDate();
            StockBatch::query()->create([
                'company_id' => $branch->company_id,
                'branch_id' => $branch->id,
                'ingredient_id' => $sale->ingredient_id,
                'code' => $this->batchCode($branch, $today),
                'received_on' => $today,
                'expires_on' => null,
                'quantity_in' => $rest,
                'quantity_left' => $rest,
                // Same cost per unit as the sale was valued at.
                'cost' => $back > 0 ? intdiv(-$sale->value * $rest + intdiv($back, 2), $back) : 0,
            ]);
        }
    }

    // ---------------------------------------------------------------- stock in

    /**
     * A delivery. Each line: ingredient_id, quantity (typed, e.g. "2.5"), unit_id (null = base
     * unit), cost (minor units for the whole line, optional), expires_on (optional).
     * A retry with the same idempotency key returns the first receipt.
     *
     * @param  array<int, array{ingredient_id:int, quantity:string|int|float, unit_id?:int|null, cost?:int|null, expires_on?:string|null}>  $lines
     */
    public function receive(
        Branch $branch,
        array $lines,
        ?User $by = null,
        ?Supplier $supplier = null,
        ?string $reference = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
        string $source = 'staff',
    ): StockReceipt {
        if ($idempotencyKey && ($existing = StockReceipt::query()->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first())) {
            return $existing;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }

        if ($supplier && $supplier->company_id !== $branch->company_id) {
            throw ValidationException::withMessages(['supplier_id' => 'Unknown supplier.']);
        }

        $ingredients = $this->ingredients($branch, collect($lines)->pluck('ingredient_id'));

        try {
            return DB::transaction(function () use ($branch, $lines, $by, $supplier, $reference, $note, $idempotencyKey, $source, $ingredients) {
                $today = $branch->businessDate();

                $receipt = StockReceipt::query()->create([
                    'company_id' => $branch->company_id,
                    'branch_id' => $branch->id,
                    'supplier_id' => $supplier?->id,
                    'user_id' => $by?->id,
                    'reference' => $reference ? mb_substr(trim($reference), 0, 60) : null,
                    'note' => $note ? mb_substr(trim($note), 0, 255) : null,
                    'currency' => $branch->company->currency,
                    'business_date' => $today,
                    'source' => $source,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $total = 0;
                $sorted = collect($lines)->values()->sortBy('ingredient_id');

                foreach ($sorted as $index => $line) {
                    $ingredient = $ingredients->get((int) $line['ingredient_id']);
                    $quantity = StockQty::toMilli($line['quantity'] ?? null, $ingredient->factorFor($line['unit_id'] ?? null), "lines.$index.quantity");
                    $cost = max(0, (int) ($line['cost'] ?? 0));

                    if ($quantity <= 0) {
                        throw ValidationException::withMessages(["lines.$index.quantity" => 'The amount must be more than 0.']);
                    }

                    $expires = filled($line['expires_on'] ?? null)
                        ? Carbon::parse($line['expires_on'])->toDateString()
                        : ($ingredient->shelf_life_days ? Carbon::parse($today)->addDays($ingredient->shelf_life_days)->toDateString() : null);

                    $level = $this->lockedLevel($branch, $ingredient->id);

                    // Stock below zero was already sold: this delivery covers it first.
                    $owed = max(0, -$level->quantity);

                    $batch = StockBatch::query()->create([
                        'company_id' => $branch->company_id,
                        'branch_id' => $branch->id,
                        'ingredient_id' => $ingredient->id,
                        'stock_receipt_id' => $receipt->id,
                        'supplier_id' => $supplier?->id,
                        'code' => $this->batchCode($branch, $today),
                        'received_on' => $today,
                        'expires_on' => $expires,
                        'quantity_in' => $quantity,
                        'quantity_left' => $quantity - min($owed, $quantity),
                        'cost' => $cost,
                    ]);

                    $level->quantity += $quantity;
                    $this->record($branch, $level, $ingredient->id, StockMovement::PURCHASE, $quantity, $cost, [
                        'stock_batch_id' => $batch->id,
                        'stock_receipt_id' => $receipt->id,
                        'supplier_id' => $supplier?->id,
                        'user_id' => $by?->id,
                        'reason' => $reference ? "Invoice {$reference}" : null,
                    ]);

                    $total += $cost;
                }

                $receipt->update(['total_cost' => $total]);

                AuditLogger::record('stock.received', $receipt, ['lines' => count($lines), 'total_cost' => $total], companyId: $branch->company_id);

                return $receipt->load('batches');
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey && ($existing = StockReceipt::query()->where('branch_id', $branch->id)->where('idempotency_key', $idempotencyKey)->first())) {
                return $existing;
            }

            throw $e;
        }
    }

    // ---------------------------------------------------------------- waste and counts

    /** Thrown away, spilled, staff drink... From the picked batch (e.g. the expired one), else first-to-expire. */
    public function waste(Branch $branch, Ingredient $ingredient, int $quantity, string $reason, ?User $by = null, ?User $approvedBy = null, ?int $batchId = null): void
    {
        $this->guard($branch, $ingredient);

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'The amount must be more than 0.']);
        }

        if ($batchId && ! StockBatch::query()->whereKey($batchId)->where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->exists()) {
            throw ValidationException::withMessages(['batch_id' => 'That batch is not this item at this branch.']);
        }

        DB::transaction(fn () => $this->takeOut($branch, $ingredient->id, $quantity, StockMovement::WASTE, [
            'user_id' => $by?->id,
            'approved_by_user_id' => $approvedBy?->id,
            'reason' => mb_substr(trim($reason), 0, 255),
        ], $batchId));

        AuditLogger::record('stock.waste', $ingredient, [
            'branch_id' => $branch->id,
            'quantity' => $quantity,
            'approved_by' => $approvedBy?->id,
        ], reason: $reason, companyId: $branch->company_id);
    }

    /**
     * A stock count. Either the total ($counted) or per batch ($batches: [batch_id => counted]),
     * both milli base units. Only the difference is written (type "count").
     * Returns the difference (+ found more, − missing).
     *
     * @param  array<int, int>  $batches
     */
    public function count(Branch $branch, Ingredient $ingredient, ?int $counted, array $batches = [], ?User $by = null, ?User $approvedBy = null, ?string $reason = null): int
    {
        $this->guard($branch, $ingredient);

        $attrs = ['user_id' => $by?->id, 'approved_by_user_id' => $approvedBy?->id, 'reason' => $reason ? mb_substr(trim($reason), 0, 255) : 'Stock count'];

        $difference = DB::transaction(function () use ($branch, $ingredient, $counted, $batches, $attrs) {
            $level = $this->lockedLevel($branch, $ingredient->id);
            $before = $level->quantity;

            if ($batches !== []) {
                foreach ($batches as $batchId => $batchCounted) {
                    $batch = StockBatch::query()->lockForUpdate()->whereKey($batchId)->where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->first();

                    if (! $batch || $batchCounted < 0) {
                        throw ValidationException::withMessages(['batches' => 'Please count each batch again.']);
                    }

                    $diff = $batchCounted - $batch->quantity_left;
                    if ($diff < 0) {
                        $this->takeOut($branch, $ingredient->id, -$diff, StockMovement::COUNT, $attrs, $batch->id, onlyThatBatch: true);
                    } elseif ($diff > 0) {
                        $level = $this->lockedLevel($branch, $ingredient->id);
                        $batch->increment('quantity_left', $diff);
                        $level->quantity += $diff;
                        $this->record($branch, $level, $ingredient->id, StockMovement::COUNT, $diff, $batch->costOf($diff), $attrs + ['stock_batch_id' => $batch->id]);
                    }
                }
            } else {
                if ($counted === null || $counted < 0) {
                    throw ValidationException::withMessages(['counted' => 'Please type how much you counted.']);
                }

                $diff = $counted - max(0, $level->quantity);
                $owed = max(0, -$level->quantity); // below zero: a count resets to what is really there

                if ($diff < 0) {
                    $this->takeOut($branch, $ingredient->id, -$diff, StockMovement::COUNT, $attrs);
                } elseif ($diff > 0 || $owed > 0) {
                    // Found more than the system knew: a batch at the last purchase price.
                    $add = $counted - $level->quantity;
                    $cost = $this->lastCost($branch->id, $ingredient->id, $counted - max(0, $level->quantity));
                    $batch = $counted > 0 ? StockBatch::query()->create([
                        'company_id' => $branch->company_id,
                        'branch_id' => $branch->id,
                        'ingredient_id' => $ingredient->id,
                        'code' => $this->batchCode($branch, $branch->businessDate()),
                        'received_on' => $branch->businessDate(),
                        'expires_on' => null,
                        'quantity_in' => $counted - max(0, $level->quantity),
                        'quantity_left' => $counted - max(0, $level->quantity),
                        'cost' => $cost,
                    ]) : null;
                    $level->quantity += $add;
                    $this->record($branch, $level, $ingredient->id, StockMovement::COUNT, $add, $cost, $attrs + ['stock_batch_id' => $batch?->id]);
                }
            }

            $level = $this->lockedLevel($branch, $ingredient->id);
            $level->update(['last_counted_at' => now()]);

            return $level->quantity - $before;
        });

        AuditLogger::record('stock.count', $ingredient, ['branch_id' => $branch->id, 'difference' => $difference, 'approved_by' => $approvedBy?->id], reason: $reason, companyId: $branch->company_id);

        return $difference;
    }

    // ---------------------------------------------------------------- reading

    /** Cost of $milli at the last purchase price at this branch (any branch if none). */
    public function lastCost(int $branchId, int $ingredientId, int $milli): int
    {
        $batch = StockBatch::query()->where('ingredient_id', $ingredientId)->where('quantity_in', '>', 0)->where('cost', '>', 0)
            ->orderByRaw('branch_id = ? desc', [$branchId])->latest('id')->first();

        return $batch ? $batch->costOf($milli) : 0;
    }

    /** "B1125-03": business day + running number, short enough for a label. */
    private function batchCode(Branch $branch, string $day): string
    {
        $count = StockBatch::query()->where('branch_id', $branch->id)->whereDate('received_on', $day)->count() + 1;

        return 'B'.Carbon::parse($day)->format('md').'-'.str_pad((string) $count, 2, '0', STR_PAD_LEFT);
    }

    // ---------------------------------------------------------------- internals

    /**
     * Takes $milli out, batch by batch (the picked one first, then first-to-expire). What no
     * batch covers is still taken (stock goes below zero) at the last purchase price.
     *
     * @param  array<string, mixed>  $attrs
     */
    private function takeOut(Branch $branch, int $ingredientId, int $milli, string $type, array $attrs, ?int $batchId = null, bool $onlyThatBatch = false): void
    {
        $level = $this->lockedLevel($branch, $ingredientId);
        $remaining = $milli;

        $batches = StockBatch::query()
            ->where('branch_id', $branch->id)
            ->where('ingredient_id', $ingredientId)
            ->when($onlyThatBatch, fn ($q) => $q->whereKey($batchId))
            ->useFirst()
            ->lockForUpdate()
            ->get();

        if ($batchId && ! $onlyThatBatch) {
            $batches = $batches->sortBy(fn (StockBatch $b) => $b->id === $batchId ? 0 : 1)->values();
        }

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($batch->quantity_left, $remaining);
            $batch->decrement('quantity_left', $take);
            $level->quantity -= $take;
            $remaining -= $take;

            $this->record($branch, $level, $ingredientId, $type, -$take, -$batch->costOf($take), $attrs + ['stock_batch_id' => $batch->id]);
        }

        if ($remaining > 0) {
            $level->quantity -= $remaining;
            $this->record($branch, $level, $ingredientId, $type, -$remaining, -$this->lastCost($branch->id, $ingredientId, $remaining), $attrs);
        }
    }

    /** @param  array<string, mixed>  $attrs */
    private function record(Branch $branch, StockLevel $level, int $ingredientId, string $type, int $quantity, int $value, array $attrs): StockMovement
    {
        $level->value = $this->valueOnHand($branch->id, $ingredientId, $level->quantity);
        $level->save();

        return StockMovement::query()->create($attrs + [
            'company_id' => $branch->company_id,
            'branch_id' => $branch->id,
            'ingredient_id' => $ingredientId,
            'type' => $type,
            'quantity' => $quantity,
            'value' => $value,
            'balance_after' => $level->quantity,
            'business_date' => $branch->businessDate(),
        ]);
    }

    /** What the stock still on hand cost: the rest of each batch at its own price. */
    private function valueOnHand(int $branchId, int $ingredientId, int $quantity): int
    {
        if ($quantity <= 0) {
            return 0;
        }

        return (int) StockBatch::query()->where('branch_id', $branchId)->where('ingredient_id', $ingredientId)->where('quantity_left', '>', 0)
            ->get()->sum(fn (StockBatch $b) => $b->costOf($b->quantity_left));
    }

    private function lockedLevel(Branch $branch, int $ingredientId): StockLevel
    {
        StockLevel::query()->firstOrCreate(
            ['branch_id' => $branch->id, 'ingredient_id' => $ingredientId],
            ['company_id' => $branch->company_id, 'quantity' => 0, 'value' => 0],
        );

        return StockLevel::query()->where('branch_id', $branch->id)->where('ingredient_id', $ingredientId)->lockForUpdate()->firstOrFail();
    }

    private function guard(Branch $branch, Ingredient $ingredient): void
    {
        if ($ingredient->company_id !== $branch->company_id) {
            throw ValidationException::withMessages(['ingredient_id' => 'Unknown item.']);
        }
    }

    /** @return Collection<int, Ingredient> keyed by id */
    private function ingredients(Branch $branch, $ids)
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique();
        $found = Ingredient::query()->where('company_id', $branch->company_id)->whereIn('id', $ids)->with('units')->get()->keyBy('id');

        if ($found->count() !== $ids->count()) {
            throw ValidationException::withMessages(['lines' => 'Some items are not in your stock list. Please refresh.']);
        }

        return $found;
    }
}

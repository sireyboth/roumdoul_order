<?php

namespace App\Services\Stock;

use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\RecipeLine;
use Illuminate\Support\Collection;

/**
 * What an order line takes from stock: the item's recipe, plus what each chosen option
 * adds (or swaps: "Oat milk" instead of milk), times the quantity. Quantities in milli base
 * units (StockQty). The options are read from the order line's snapshot, so a recipe edit
 * later never changes what an old order used.
 *
 * recipe_lines: menu_item_id only = the item's recipe; option_id only = that choice on any
 * item; both = that choice on that item only ("Large" adds 60 ml milk to a latte).
 */
class RecipeResolver
{
    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, array{order_item_id:int, ingredient_id:int, quantity:int}>
     */
    public function forOrderItems(Collection $items): array
    {
        $itemIds = $items->pluck('menu_item_id')->filter()->unique()->values();
        $optionIds = $items->flatMap(fn (OrderItem $i) => collect($i->options ?? [])->pluck('id'))->filter()->unique()->values();

        $itemLines = RecipeLine::query()->whereIn('menu_item_id', $itemIds)->whereNull('option_id')->get()->groupBy('menu_item_id');
        $optionLines = $optionIds->isEmpty() ? collect() : RecipeLine::query()->whereIn('option_id', $optionIds)->get()->groupBy('option_id');

        $rows = [];

        foreach ($items as $item) {
            $chosen = collect($item->options ?? [])->pluck('id')->map(fn ($id) => $optionLines->get($id, collect())
                // An option line tied to one menu item ("Large" on a latte) counts only for that item.
                ->filter(fn (RecipeLine $l) => $l->menu_item_id === null || $l->menu_item_id === $item->menu_item_id));
            $per = $this->perOne($itemLines->get($item->menu_item_id, collect()), $chosen);

            foreach ($per as $ingredientId => $quantity) {
                if ($quantity > 0) {
                    $rows[] = ['order_item_id' => $item->id, 'ingredient_id' => $ingredientId, 'quantity' => $quantity * $item->quantity];
                }
            }
        }

        return $rows;
    }

    /**
     * One item with the given options: [ingredient_id => milli].
     *
     * @param  Collection<int, RecipeLine>  $base
     * @param  Collection<int, Collection<int, RecipeLine>>  $optionLines  one collection per chosen option
     * @return array<int, int>
     */
    public function perOne(Collection $base, Collection $optionLines): array
    {
        $uses = [];
        foreach ($base as $line) {
            $uses[$line->ingredient_id] = ($uses[$line->ingredient_id] ?? 0) + $line->quantity;
        }

        // Swaps first (so "oat milk instead of milk" + "extra milk" still adds the extra).
        $lines = $optionLines->flatten(1);
        foreach ($lines->whereNotNull('replaces_ingredient_id') as $line) {
            unset($uses[$line->replaces_ingredient_id]);
        }
        foreach ($lines as $line) {
            $uses[$line->ingredient_id] = ($uses[$line->ingredient_id] ?? 0) + $line->quantity;
        }

        return $uses;
    }

    /** One plain item (no options), for the "cost per item" hint. @return array<int, int> */
    public function forMenuItem(MenuItem $item): array
    {
        return $this->perOne($item->recipeLines()->get(), collect());
    }
}

<?php

namespace App\Services\Ordering;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\OrderItem;
use Illuminate\Support\Carbon;

/**
 * "Quick order" on the staff New order screen: item + choices combinations (e.g. Iced Khmer
 * coffee, Small, Normal sugar) staff add in one tap. Two rows of five, each slot filled from a
 * different time window so the list mixes long-time favourites with what sells right now:
 *
 *   Row 1: 3 best sellers of the last 3 months, 2 of the last 30 days
 *   Row 2: 2 of the last 14 days, 1 of the last 7 days, 2 of yesterday + today
 *
 * A combination already shown is skipped, so the next best one of that window takes the slot.
 * Days are business days of the branch. Only ids are returned; the screen matches them against
 * the current menu and fills empty slots (a new café) with menu items and their default choices.
 */
class QuickPicks
{
    /** [tier name, days back, slots]. Order = order on screen. 90 days (not all time) keeps
     *  the query small and drops items the café stopped pushing. */
    public const TIERS = [
        ['90d', 90, 3],
        ['30d', 30, 2],
        ['14d', 14, 2],
        ['7d', 7, 1],
        ['today', 2, 2], // yesterday + today
    ];

    /** @return list<array{menu_item_id: int, option_ids: list<int>, sold: int, tier: string}> */
    public static function forBranch(Branch $branch): array
    {
        $today = Carbon::parse($branch->businessDate());
        $picks = [];
        $taken = [];

        foreach (self::TIERS as [$tier, $days, $slots]) {
            $from = $days === null ? null : $today->copy()->subDays($days - 1)->toDateString();
            foreach (self::ranked($branch, $from) as $key => $pick) {
                if ($slots === 0) {
                    break;
                }
                if (isset($taken[$key])) {
                    continue;
                }
                $taken[$key] = true;
                $picks[] = $pick + ['tier' => $tier];
                $slots--;
            }
        }

        return $picks;
    }

    /**
     * Combinations sold since the business date $from (null = ever), best first.
     * SQL groups by item + options snapshot; PHP merges snapshots that have the same option ids
     * (a renamed option has a different snapshot but is the same choice).
     *
     * @return array<string, array{menu_item_id: int, option_ids: list<int>, sold: int}>
     */
    private static function ranked(Branch $branch, ?string $from): array
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.branch_id', $branch->id)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->when($from, fn ($query) => $query->whereDate('orders.business_date', '>=', $from))
            ->whereNotNull('order_items.menu_item_id')
            // Parts of a set were not chosen on their own; sets need their parts picked (the screen skips them).
            ->whereNull('order_items.parent_id')
            ->groupBy('order_items.menu_item_id', 'order_items.options')
            ->selectRaw('order_items.menu_item_id, order_items.options, SUM(order_items.quantity) as sold')
            ->toBase()
            ->get();

        $picks = [];
        foreach ($rows as $row) {
            $options = is_string($row->options) ? json_decode($row->options, true) : ($row->options ?? []);
            $optionIds = collect($options ?? [])->pluck('id')->filter()->map(fn ($id) => (int) $id)->sort()->values()->all();
            $key = $row->menu_item_id.':'.implode(',', $optionIds);
            $picks[$key] ??= ['menu_item_id' => (int) $row->menu_item_id, 'option_ids' => $optionIds, 'sold' => 0];
            $picks[$key]['sold'] += (int) $row->sold;
        }

        // Most sold first; ties: the same order every time.
        uksort($picks, fn ($a, $b) => [$picks[$b]['sold'], $a] <=> [$picks[$a]['sold'], $b]);

        return $picks;
    }
}

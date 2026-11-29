<?php

namespace App\Services\Ordering;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ServiceRequest;
use App\Support\MenuLanguages;

/** JSON shapes for orders, shared by the customer and staff APIs. */
class OrderPresenter
{
    /** @return array<string, mixed> */
    public static function order(Order $order, bool $forStaff = false): array
    {
        $data = [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'currency' => $order->currency,
            'subtotal' => $order->subtotal,
            'note' => $order->note,
            'placed_at' => $order->created_at?->toIso8601String(),
            'ready_at' => $order->ready_at?->toIso8601String(),
            'items' => self::items($order->items, $forStaff),
        ];

        if ($forStaff) {
            $data += [
                'table' => $order->table?->name,
                'table_id' => $order->dining_table_id,
                'area' => $order->table?->area?->name,
                'source' => $order->source,
                // Who typed it in (staff orders); null for orders from the customer's QR menu.
                'placed_by' => $order->placed_by_user_id ? $order->placedBy?->name : null,
                'accepted_at' => $order->accepted_at?->toIso8601String(),
                'preparing_at' => $order->preparing_at?->toIso8601String(),
                'served_at' => $order->served_at?->toIso8601String(),
                'cancel_reason' => $order->cancel_reason,
                // Skipped the Kitchen/Bar screens (made at the counter): finished at once, and
                // can_cancel says it may still be cancelled while the bill is unpaid.
                'skips_screens' => (bool) $order->skips_screens,
                'can_cancel' => $order->cancelsAfterCounter(),
            ];
        }

        return $data;
    }

    /**
     * Lines in order, each with its kind: "item", "set" (a set menu, carries the price) or
     * "part" (a chosen part of the set just above it, price 0, with `set` = the set's name).
     *
     * @param  iterable<OrderItem>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function items(iterable $items, bool $forStaff = false): array
    {
        $items = collect($items)->sortBy('id')->values();
        $byId = $items->keyBy('id');
        $sets = $items->pluck('parent_id')->filter()->flip();

        return $items->map(function (OrderItem $item) use ($byId, $sets, $forStaff) {
            $data = self::item($item, $forStaff);
            $parent = $item->parent_id ? $byId->get($item->parent_id) : null;
            $data['kind'] = match (true) {
                $item->parent_id !== null => 'part',
                $sets->has($item->id) => 'set',
                default => 'item',
            };
            if ($parent) {
                $data['set'] = self::names($parent->names, $parent->name_km, $parent->name_en);
            }

            return $data;
        })->all();
    }

    /** @return array<string, mixed> */
    public static function item(OrderItem $item, bool $forStaff = false): array
    {
        return [
            'kind' => $item->parent_id ? 'part' : 'item',
            'name' => self::names($item->names, $item->name_km, $item->name_en),
            'quantity' => $item->quantity,
            'unit_price' => $item->unit_price,
            'line_total' => $item->line_total,
            'options' => collect($item->options ?? [])->map(fn ($o) => self::names($o['names'] ?? null, $o['name_km'], $o['name_en']))->all(),
            'note' => $item->note,
        ] + ($forStaff ? ['station' => $item->station, 'menu_item_id' => $item->menu_item_id] : []);
    }

    /**
     * Every language of an order line. Orders from before menus had more languages only
     * stored Khmer and English.
     *
     * @return array<string, string|null>
     */
    private static function names(?array $snapshot, ?string $km, ?string $en): array
    {
        return MenuLanguages::all(($snapshot ?: []) + array_filter(['km' => $km, 'en' => $en]));
    }

    /** @return array<string, mixed> */
    public static function request(ServiceRequest $request): array
    {
        return [
            'id' => $request->id,
            'type' => $request->type,
            'status' => $request->status,
            'table' => $request->table?->name,
            'table_id' => $request->dining_table_id,
            'created_at' => $request->created_at?->toIso8601String(),
        ];
    }
}

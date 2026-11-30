<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Customer ordering limits (anti-spam)
    |--------------------------------------------------------------------------
    |
    | A QR token is printed on the table and sits in the menu URL, so anyone who
    | sees it can send orders. These caps keep a prankster (or a bored guest)
    | from flooding the kitchen screen and the owner's Telegram. Waiter-placed
    | orders are never capped.
    |
    | - writes_per_minute: POST orders / requests / feedback allowed per table
    |   per minute (the `public-write` rate limiter).
    | - max_open_orders: how many un-served orders a single table visit may have
    |   waiting at once before new ones are refused (422 too_many_open_orders).
    | - telegram_debounce_seconds: at most one "new order" Telegram push per
    |   branch in this window; the kitchen screen stays the live view.
    |
    */

    'writes_per_minute' => (int) env('ORDERING_WRITES_PER_MINUTE', 8),

    'max_open_orders' => (int) env('ORDERING_MAX_OPEN_ORDERS', 12),

    'telegram_debounce_seconds' => (int) env('ORDERING_TELEGRAM_DEBOUNCE', 25),

];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attack alerts (security:watch, every 5 minutes)
    |--------------------------------------------------------------------------
    |
    | Refused requests are written to `security_events` (App\Support\SecurityLog).
    | Every 5 minutes `security:watch` counts them over the last `window_minutes`
    | and sends the Roumdoul team Telegram group (PLATFORM_TELEGRAM_CHAT_ID) a
    | message when a count reaches its threshold. The same pattern (e.g. the same
    | account) is reported at most once per `repeat_after_minutes`.
    |
    | Thresholds are counts inside the window, except voids_refunds_per_day
    | (bill voids + refunds per restaurant in the last 24 hours: staff fraud).
    |
    */

    'window_minutes' => (int) env('SECURITY_WINDOW_MINUTES', 10),

    'repeat_after_minutes' => (int) env('SECURITY_REPEAT_AFTER_MINUTES', 60),

    'thresholds' => [
        // Someone guessing one account's password.
        'login_failed_per_account' => (int) env('SECURITY_LOGIN_FAILED_PER_ACCOUNT', 10),
        // One address trying many accounts (a list of stolen passwords).
        'login_failed_per_ip' => (int) env('SECURITY_LOGIN_FAILED_PER_IP', 20),
        // Wrong passwords on the whole platform, from any address (many addresses at once).
        'login_failed_everywhere' => (int) env('SECURITY_LOGIN_FAILED_EVERYWHERE', 60),
        // Guessing the owner/manager PIN on a cashier screen (5 = one full lockout).
        'pin_failed_per_restaurant' => (int) env('SECURITY_PIN_FAILED_PER_RESTAURANT', 5),
        // Opening branches or back offices they don't belong to.
        'access_denied_per_ip' => (int) env('SECURITY_ACCESS_DENIED_PER_IP', 10),
        // Hitting a rate limit again and again (order spam, sign-in hammering).
        'rate_limited_per_target' => (int) env('SECURITY_RATE_LIMITED_PER_TARGET', 5),
        // Orders / waiter calls sent from outside the shop.
        'location_refused_per_branch' => (int) env('SECURITY_LOCATION_REFUSED_PER_BRANCH', 15),
        // A table repeatedly hitting the open-order cap.
        'order_cap_per_table' => (int) env('SECURITY_ORDER_CAP_PER_TABLE', 3),
        // Bill voids + refunds at one restaurant in 24 hours.
        'voids_refunds_per_day' => (int) env('SECURITY_VOIDS_REFUNDS_PER_DAY', 10),
    ],

];

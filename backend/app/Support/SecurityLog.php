<?php

namespace App\Support;

use App\Models\SecurityEvent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Writes down refused or suspicious requests so attacks are not silent.
 * `security:watch` (every 5 minutes) reads these and tells the Roumdoul team on
 * Telegram when a pattern looks like an attack (App\Services\Security\SecurityWatch).
 *
 * Never breaks the request: a failed write is only logged. Each event is capped
 * per IP per minute, so someone hammering the API cannot flood this table.
 */
final class SecurityLog
{
    /** Wrong email or password (staff screens or back office). */
    public const LOGIN_FAILED = 'login_failed';

    /** Kept trying after the sign-in limit. */
    public const LOGIN_LOCKED = 'login_locked';

    /** Wrong owner/manager PIN on the cashier screen (discount, void, refund). */
    public const PIN_FAILED = 'pin_failed';

    /** Tried to open a branch or back office they don't belong to, or an action their role can't do. */
    public const ACCESS_DENIED = 'access_denied';

    /** Blocked by a rate limit (too many orders, sign-ins, password resets...). */
    public const RATE_LIMITED = 'rate_limited';

    /** Order or waiter call refused: location missing or outside the shop. */
    public const LOCATION_REFUSED = 'location_refused';

    /** Order refused: too many orders still waiting for this table. */
    public const ORDER_CAP = 'order_cap';

    /** Rows kept per event per IP per minute; the rest are dropped (the alert has fired by then). */
    private const MAX_PER_MINUTE = 20;

    /**
     * @param  array{company_id?:int|null, user_id?:int|null, email?:string|null, subject?:string|null, context?:array<string,mixed>|null}  $fields
     */
    public static function record(string $event, array $fields = []): void
    {
        try {
            $request = request();
            $ip = $request?->ip();

            if (! RateLimiter::attempt('seclog|'.$event.'|'.($ip ?? '-'), self::MAX_PER_MINUTE, fn () => true, 60)) {
                return;
            }

            $row = [
                'event' => $event,
                'company_id' => $fields['company_id'] ?? null,
                'user_id' => $fields['user_id'] ?? Auth::id(),
                'email' => filled($fields['email'] ?? null) ? mb_strtolower(mb_substr((string) $fields['email'], 0, 255)) : null,
                'ip' => $ip,
                'subject' => filled($fields['subject'] ?? null) ? mb_substr((string) $fields['subject'], 0, 120) : null,
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255) ?: null,
                'context' => $fields['context'] ?? null,
            ];

            SecurityEvent::query()->create($row);

            // Also in the app log, for log shipping (Laravel Cloud keeps stdout, not files).
            Log::warning('security.'.$event, array_filter($row, fn ($v) => $v !== null));
        } catch (\Throwable $e) {
            Log::error('Security log write failed: '.$e->getMessage());
        }
    }
}

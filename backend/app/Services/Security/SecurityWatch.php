<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Subscriptions\PlatformAlerts;
use App\Support\SecurityLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Looks for attack patterns in `security_events` (and staff fraud in `audit_logs`)
 * and tells the Roumdoul team on Telegram. Run by `security:watch` every 5 minutes.
 *
 * Alerts are about patterns, never single events: one wrong password is normal,
 * fifteen in ten minutes on one account is not. Each pattern is reported at most
 * once per `security.repeat_after_minutes`, so a long attack is one message an hour.
 */
class SecurityWatch
{
    public function __construct(private PlatformAlerts $alerts) {}

    /**
     * What we look for. `event` = one event or several counted together (sign-in tries
     * made while locked still count: the person is still guessing). `by` = the column
     * that identifies one attack (the account, the address, the restaurant...), null = all together.
     * Titles and advice are what the team reads.
     *
     * @return array<int, array{key:string, event:string|array<int,string>, by:string|null, threshold:string, title:string, target:string, todo:string}>
     */
    public static function rules(): array
    {
        return [
            [
                'key' => 'login-account', 'event' => [SecurityLog::LOGIN_FAILED, SecurityLog::LOGIN_LOCKED], 'by' => 'email',
                'threshold' => 'login_failed_per_account',
                'title' => '🚨 <b>Someone is guessing a password</b>',
                'target' => 'Account',
                'todo' => 'If this is not the person themselves, call them and ask them to change the password. The account is locked for 15 minutes after 20 wrong tries, from any address.',
            ],
            [
                // Wrong tries only: one address gets 8 a minute per account, so reaching this means many accounts.
                'key' => 'login-ip', 'event' => SecurityLog::LOGIN_FAILED, 'by' => 'ip',
                'threshold' => 'login_failed_per_ip',
                'title' => '🚨 <b>One address is trying many accounts</b>',
                'target' => 'Address',
                'todo' => 'Looks like a list of stolen passwords. If it keeps going, block this address at the hosting firewall (Laravel Cloud / Cloudflare).',
            ],
            [
                // Spread over many addresses, no single one reaches the rule above.
                'key' => 'login-all', 'event' => [SecurityLog::LOGIN_FAILED, SecurityLog::LOGIN_LOCKED], 'by' => null,
                'threshold' => 'login_failed_everywhere',
                'title' => '🚨 <b>Wrong passwords from everywhere at once</b>',
                'target' => 'All sign-ins',
                'todo' => 'Many addresses guessing at the same time (a botnet). Each account locks itself after 20 tries; if it goes on, turn on bot protection at the hosting firewall.',
            ],
            [
                'key' => 'pin', 'event' => SecurityLog::PIN_FAILED, 'by' => 'company_id',
                'threshold' => 'pin_failed_per_restaurant',
                'title' => '⚠️ <b>Many wrong manager PINs at a cashier</b>',
                'target' => 'Restaurant',
                'todo' => 'Someone may be trying to give discounts, voids or refunds without the manager. Tell the owner; they can change the PIN on the Staff page.',
            ],
            [
                'key' => 'access', 'event' => SecurityLog::ACCESS_DENIED, 'by' => 'ip',
                'threshold' => 'access_denied_per_ip',
                'title' => '🚨 <b>Someone is trying to open other restaurants\' data</b>',
                'target' => 'Address',
                'todo' => 'All were refused. Check who the account is (above); if it is not a mistake (an old screen), block it in /admin → Users.',
            ],
            [
                'key' => 'rate', 'event' => SecurityLog::RATE_LIMITED, 'by' => 'subject',
                'threshold' => 'rate_limited_per_target',
                'title' => '⚠️ <b>Too many requests, again and again</b>',
                'target' => 'Target',
                'todo' => 'Blocked automatically. If it is a table QR ("token:"), the restaurant can print a new QR for that table (Tables → New QR).',
            ],
            [
                'key' => 'location', 'event' => SecurityLog::LOCATION_REFUSED, 'by' => 'subject',
                'threshold' => 'location_refused_per_branch',
                'title' => '⚠️ <b>Orders sent from outside the shop</b>',
                'target' => 'Branch',
                'todo' => 'All were refused. A QR photo may be shared online; the restaurant can print new QRs for its tables.',
            ],
            [
                'key' => 'order-cap', 'event' => SecurityLog::ORDER_CAP, 'by' => 'subject',
                'threshold' => 'order_cap_per_table',
                'title' => '⚠️ <b>A table keeps sending orders</b>',
                'target' => 'Table',
                'todo' => 'Extra orders were refused. Tell the restaurant to check that table; if it is a prank, print a new QR for it.',
            ],
        ];
    }

    /**
     * Checks every rule and sends what is new. Returns what was sent (for the command and tests).
     *
     * @return array<int, string>
     */
    public function run(): array
    {
        $window = max(1, (int) config('security.window_minutes'));
        $since = now()->subMinutes($window);
        $sent = [];

        foreach (self::rules() as $rule) {
            $threshold = max(1, (int) config('security.thresholds.'.$rule['threshold']));

            $recent = fn () => SecurityEvent::query()
                ->whereIn('event', (array) $rule['event'])
                ->where('created_at', '>=', $since);

            $groups = $rule['by'] === null
                // One count over everything (e.g. all sign-ins, whatever the account or address).
                ? collect([(object) ['target' => 'all', 'hits' => $recent()->count(), 'ips' => $recent()->distinct()->count('ip')]])
                    ->filter(fn ($group) => $group->hits >= $threshold)
                : $recent()
                    ->whereNotNull($rule['by'])
                    ->selectRaw($rule['by'].' as target, count(*) as hits, count(distinct ip) as ips')
                    ->groupBy($rule['by'])
                    ->havingRaw('count(*) >= ?', [$threshold])
                    ->get();

            foreach ($groups as $group) {
                if (! $this->firstTime($rule['key'].'|'.$group->target)) {
                    continue;
                }

                $events = $recent()
                    ->when($rule['by'] !== null, fn ($query) => $query->where($rule['by'], $group->target))
                    ->latest('id')
                    ->limit(50)
                    ->get();

                $this->alerts->security(
                    $rule['title'],
                    $this->companyOf($events),
                    $this->lines($rule, (string) $group->target, (int) $group->hits, (int) $group->ips, $window, $events),
                    $rule['todo'],
                );
                $sent[] = $rule['key'].':'.$group->target;
            }
        }

        return [...$sent, ...$this->voidsAndRefunds()];
    }

    /**
     * Staff fraud: many voided bills and refunds at one restaurant in a day. These are
     * allowed actions (with the manager PIN), so they live in the audit log, not here.
     *
     * @return array<int, string>
     */
    private function voidsAndRefunds(): array
    {
        $threshold = max(1, (int) config('security.thresholds.voids_refunds_per_day'));
        $sent = [];

        $rows = AuditLog::query()
            ->whereIn('event', ['bill.voided', 'payment.refunded'])
            ->where('created_at', '>=', now()->subDay())
            ->whereNotNull('company_id')
            ->selectRaw('company_id, count(*) as hits')
            ->groupBy('company_id')
            ->havingRaw('count(*) >= ?', [$threshold])
            ->get();

        foreach ($rows as $row) {
            if (! $this->firstTime('voids|'.$row->company_id, 24 * 60)) {
                continue;
            }

            $logs = AuditLog::query()
                ->whereIn('event', ['bill.voided', 'payment.refunded'])
                ->where('company_id', $row->company_id)
                ->where('created_at', '>=', now()->subDay())
                ->get();

            $byEvent = $logs->countBy('event');
            $byPerson = $logs->countBy('user_id')->sortDesc()->take(3);
            $names = User::query()->whereIn('id', $byPerson->keys()->filter())->pluck('name', 'id');

            $this->alerts->security(
                '🧾 <b>Many voids and refunds today</b>',
                Company::query()->find($row->company_id),
                [
                    '<b>'.$row->hits.'</b> in the last 24 hours: '.($byEvent['bill.voided'] ?? 0).' voided bills, '.($byEvent['payment.refunded'] ?? 0).' refunds',
                    'Done by: '.$byPerson->map(fn ($n, $id) => e($names[$id] ?? 'unknown').' ('.$n.')')->implode(', '),
                ],
                'Each one needed a manager PIN and has a reason. Ask the owner to look at them in the back office; a PIN may be known by a cashier.',
            );
            $sent[] = 'voids:'.$row->company_id;
        }

        return $sent;
    }

    /** True the first time a pattern is seen in the repeat window (then quiet until it ends). */
    private function firstTime(string $key, ?int $minutes = null): bool
    {
        $minutes ??= max(1, (int) config('security.repeat_after_minutes'));

        return Cache::add('secwatch|'.$key, true, now()->addMinutes($minutes));
    }

    /** @param  Collection<int, SecurityEvent>  $events */
    private function companyOf(Collection $events): ?Company
    {
        $id = $events->pluck('company_id')->filter()->countBy()->sortDesc()->keys()->first();

        return $id ? Company::query()->find($id) : null;
    }

    /**
     * The message body: what was targeted, how often, from where, with what.
     *
     * @param  array{target:string, by:string}  $rule
     * @param  Collection<int, SecurityEvent>  $events
     * @return array<int, string|null>
     */
    private function lines(array $rule, string $target, int $hits, int $ips, int $window, Collection $events): array
    {
        $shown = match ($rule['by']) {
            'company_id' => Company::query()->find((int) $target)?->name ?? '#'.$target,
            null => 'every account',
            default => $target,
        };

        $addresses = $events->pluck('ip')->filter()->unique()->take(5);
        $accounts = $events->pluck('email')->filter()->unique()->take(5);
        $device = $events->pluck('user_agent')->filter()->first();

        return [
            e($rule['target']).': <b>'.e($shown).'</b>',
            '<b>'.$hits.'</b> times in '.$window.' min'.($ips > 1 ? ' from '.$ips.' addresses' : ''),
            $rule['by'] !== 'ip' && $addresses->isNotEmpty() ? 'From: '.e($addresses->implode(', ')) : null,
            $rule['by'] !== 'email' && $accounts->isNotEmpty() ? 'Accounts: '.e($accounts->implode(', ')) : null,
            $device ? 'Device: '.e(mb_substr($device, 0, 90)) : null,
            'Details: /admin → Security events',
        ];
    }
}

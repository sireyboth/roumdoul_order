<?php

namespace App\Providers;

use App\Support\ReadOnlyGuard;
use App\Support\SecurityLog;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Who may listen to which live-update channel (staff screens, Reverb).
        require base_path('routes/channels.php');

        // Catch typos in mass-assignment during development instead of losing data silently.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Plan payment overdue: the back office can't save anything except paying (docs/roadmap.md C2).
        ReadOnlyGuard::register();

        // Customer traffic arrives through the Next.js server, so limits are per table
        // (the QR token), not per IP address, which would be shared by every customer.
        // A blocked request is written to the security log (security:watch alerts on repeats).
        $blocked = fn (string $limiter) => function (Request $request, array $headers) use ($limiter) {
            $token = $request->route('token');
            SecurityLog::record(SecurityLog::RATE_LIMITED, [
                'subject' => $token ? 'token:'.mb_substr((string) $token, 0, 8).'…' : $limiter,
                'context' => ['limiter' => $limiter, 'path' => $request->path()],
            ]);

            return response()->json(['message' => 'Too many requests. Please wait a minute and try again.'], 429, $headers);
        };

        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(240)->by('r|'.$request->route('token'))->response($blocked('public-read')));
        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute((int) config('ordering.writes_per_minute'))->by('w|'.$request->route('token'))->response($blocked('public-write')));
        // Start page data (price list): read on every start page visit, always through the Next.js server, so one shared bucket.
        RateLimiter::for('public-site', fn () => Limit::perMinute(600)->by('site')->response($blocked('public-site')));
        // Back-office sign-in, sign-up and password reset (each email is also limited on its own).
        RateLimiter::for('office-auth', fn () => Limit::perMinute(120)->by('office-auth')->response($blocked('office-auth')));

        // Password reset links open the back office (Next.js /office/reset-password).
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn ($user, string $token) => config('tok.frontend_url').'/office/reset-password?token='.$token.'&email='.urlencode($user->email),
        );
    }
}

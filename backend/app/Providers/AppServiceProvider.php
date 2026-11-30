<?php

namespace App\Providers;

use App\Support\ReadOnlyGuard;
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
        RateLimiter::for('public-read', fn (Request $request) => Limit::perMinute(240)->by('r|'.$request->route('token')));
        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute((int) config('ordering.writes_per_minute'))->by('w|'.$request->route('token')));
        // Start page data (price list): read on every start page visit, always through the Next.js server, so one shared bucket.
        RateLimiter::for('public-site', fn () => Limit::perMinute(600)->by('site'));
        // Back-office sign-in, sign-up and password reset (each email is also limited on its own).
        RateLimiter::for('office-auth', fn () => Limit::perMinute(120)->by('office-auth'));

        // Password reset links open the back office (Next.js /office/reset-password).
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn ($user, string $token) => config('tok.frontend_url').'/office/reset-password?token='.$token.'&email='.urlencode($user->email),
        );
    }
}

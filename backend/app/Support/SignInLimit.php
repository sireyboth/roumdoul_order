<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Wrong-password limits for the staff screens and the back office, in two layers:
 *
 * - per email + address: 8 tries a minute (a person mistyping is never bothered);
 * - per account, from anywhere: 20 tries in 15 minutes. Changing (or faking) the
 *   address does not reset this one, so nobody can guess one password forever
 *   from many addresses. A password reset unlocks it.
 *
 * Every wrong try and lock is written to the security log (SecurityLog).
 */
final class SignInLimit
{
    private const PER_ADDRESS = 8;

    private const PER_ADDRESS_SECONDS = 60;

    private const PER_ACCOUNT = 20;

    private const PER_ACCOUNT_SECONDS = 15 * 60;

    /** Refuses (and records) a sign-in while this email is locked. $surface = 'staff' or 'office'. */
    public static function ensureNotLocked(string $surface, string $email): void
    {
        $email = mb_strtolower($email);

        $lock = match (true) {
            RateLimiter::tooManyAttempts(self::accountKey($email), self::PER_ACCOUNT) => ['account', 'Too many wrong passwords for this account. Please wait 15 minutes, or reset the password.'],
            RateLimiter::tooManyAttempts(self::addressKey($surface, $email), self::PER_ADDRESS) => ['address', 'Too many attempts. Please wait a minute and try again.'],
            default => null,
        };

        if ($lock) {
            SecurityLog::record(SecurityLog::LOGIN_LOCKED, ['email' => $email, 'subject' => $surface.'-login', 'context' => ['lock' => $lock[0]]]);

            throw ValidationException::withMessages(['email' => $lock[1]]);
        }
    }

    /** A wrong email or password: counts against both limits. */
    public static function failed(string $surface, string $email, ?User $user): void
    {
        $email = mb_strtolower($email);

        RateLimiter::hit(self::addressKey($surface, $email), self::PER_ADDRESS_SECONDS);
        RateLimiter::hit(self::accountKey($email), self::PER_ACCOUNT_SECONDS);

        SecurityLog::record(SecurityLog::LOGIN_FAILED, [
            'email' => $email,
            'user_id' => $user?->id,
            'subject' => $surface.'-login',
            'context' => ['known_email' => $user !== null],
        ]);
    }

    /** Right password: this address starts fresh (the account count runs out on its own). */
    public static function succeeded(string $surface, string $email): void
    {
        RateLimiter::clear(self::addressKey($surface, mb_strtolower($email)));
    }

    /** After a password reset the account is the owner's again. */
    public static function unlockAccount(string $email): void
    {
        RateLimiter::clear(self::accountKey(mb_strtolower($email)));
    }

    private static function addressKey(string $surface, string $email): string
    {
        return $surface.'-login|'.$email.'|'.request()?->ip();
    }

    private static function accountKey(string $email): string
    {
        return 'signin-account|'.$email;
    }
}

<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyProvisioner;
use App\Services\Subscriptions\PlatformAlerts;
use App\Support\SecurityLog;
use App\Support\SignInBlock;
use App\Support\Terms;
use App\Support\Uploads;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in, sign-up and the person's own account for the back office (/office). Sanctum tokens
 * with the `office` ability. A person with no restaurant yet may sign in to register one.
 */
class OfficeAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'office-login|'.strtolower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 8)) {
            SecurityLog::record(SecurityLog::LOGIN_LOCKED, ['email' => $data['email'], 'subject' => 'office-login']);
            throw ValidationException::withMessages(['email' => 'Too many attempts. Please wait a minute and try again.']);
        }

        $user = User::query()->where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            SecurityLog::record(SecurityLog::LOGIN_FAILED, [
                'email' => $data['email'],
                'user_id' => $user?->id,
                'subject' => 'office-login',
                'context' => ['known_email' => $user !== null],
            ]);
            throw ValidationException::withMessages(['email' => 'Email or password is wrong.']);
        }

        RateLimiter::clear($key);

        // Right password but not allowed in: say why and who can fix it.
        if ($reason = SignInBlock::forBackOffice($user)) {
            throw ValidationException::withMessages(['email' => $reason]);
        }

        return $this->session($user);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ], ['email.unique' => 'This email already has an account. Sign in instead, or reset the password.']);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
        ]);

        return $this->session($user, 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    /** The person's own name, phone, email and password. */
    public function profile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'current_password' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        if (filled($data['password'] ?? null) && ! Hash::check((string) $data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Your current password is wrong.']);
        }

        $user->update(array_filter([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'] ?? null,
        ], fn ($v) => $v !== null) + ['phone' => $data['phone'] ?? null]);

        return response()->json(['data' => $this->payload($user->fresh())]);
    }

    /** Sends a reset link to the back office (/office/reset-password). Always says the same, so emails can't be guessed. */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $key = 'office-forgot|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            SecurityLog::record(SecurityLog::RATE_LIMITED, ['email' => $data['email'], 'subject' => 'password-reset']);
            throw ValidationException::withMessages(['email' => 'Too many attempts. Please wait a minute and try again.']);
        }
        RateLimiter::hit($key, 60);

        Password::broker()->sendResetLink(['email' => strtolower($data['email'])]);

        return response()->json(['data' => ['ok' => true, 'message' => 'If this email has an account, a reset link is on its way.']]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker()->reset(
            ['email' => strtolower($data['email']), 'token' => $data['token'], 'password' => $data['password'], 'password_confirmation' => $data['password']],
            function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link is wrong or too old. Ask for a new one.']);
        }

        return response()->json(['data' => ['ok' => true]]);
    }

    /** "Register your restaurant": a new company with a free trial, this person as its owner. */
    public function createCompany(Request $request, CompanyProvisioner $provisioner, PlatformAlerts $alerts): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'logo' => ['required', 'image', 'max:2048'],
            'cover' => ['nullable', 'image', 'max:4096'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'contact_telegram' => ['nullable', 'string', 'max:64'],
            'branch_name' => ['required', 'string', 'max:120'],
            'currency' => ['required', 'in:USD,KHR'],
            'accept_terms' => ['accepted'],
        ], [
            'accept_terms.accepted' => 'Please read and tick the Terms to continue.',
            'logo.required' => 'Please add your logo. Guests see it at the top of the menu.',
        ]);

        $data['logo_path'] = $request->file('logo')->store('logos', Uploads::disk());
        $data['cover_path'] = $request->file('cover')?->store('covers', Uploads::disk());
        unset($data['logo'], $data['cover'], $data['accept_terms']);

        $company = $provisioner->create($data, $user);
        Terms::record($company, $user, Terms::SIGNUP, 'Registered '.$company->name.' (free trial)');

        // Tell the Roumdoul team so they can call and help with the setup.
        $alerts->newRestaurant($company, $user);

        return response()->json(['data' => ['slug' => $company->slug] + $this->payload($user)], 201);
    }

    private function session(User $user, int $status = 200): JsonResponse
    {
        $token = $user->createToken('back-office', ['office'])->plainTextToken;

        return response()->json(['data' => ['token' => $token] + $this->payload($user)], $status);
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            'companies' => $user->backOfficeCompanies()->orderBy('name')->get()->map(fn (Company $c) => [
                'slug' => $c->slug,
                'name' => $c->name,
                'logo_url' => Uploads::url($c->logo_path),
                'role' => $user->roleIn($c)?->value,
            ])->values()->all(),
            'terms_version' => Terms::version(),
        ];
    }
}

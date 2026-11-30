<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\SecurityEvents\Pages\ListSecurityEvents;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\SecurityEvent;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\CompanyProvisioner;
use App\Services\Security\SecurityWatch;
use App\Support\ManagerPin;
use App\Support\SecurityLog;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Attacks are refused AND written down (security_events), and patterns reach the
 * Roumdoul team on Telegram (security:watch). See App\Support\SecurityLog.
 */
class SecurityAlertsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private DiningTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->table = $this->company->diningTables()->where('name', 'T1')->firstOrFail();
    }

    private function events(string $event)
    {
        return SecurityEvent::query()->where('event', $event);
    }

    /** Fried rice with its required choices (e.g. spice level) picked. */
    private function friedRice(): array
    {
        $item = MenuItem::query()->where('name->en', 'Fried rice')->with('optionGroups.options')->firstOrFail();
        $options = $item->optionGroups
            ->flatMap(fn ($group) => $group->options->where('is_active', true)->take($group->min_select)->pluck('id'))
            ->values()->all();

        return ['menu_item_id' => $item->id, 'quantity' => 1, 'option_ids' => $options];
    }

    private function order(array $extra = [])
    {
        return $this->postJson("/api/public/tables/{$this->table->qr_token}/orders", [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [$this->friedRice()],
        ] + $extra);
    }

    /** A real person from another restaurant, signed in. */
    private function intruder(): User
    {
        $user = User::factory()->create(['email' => 'rival@example.test']);
        app(CompanyProvisioner::class)->create(['name' => 'Rival Café'], $user);

        return $user;
    }

    private function teamTelegram(): void
    {
        Http::fake();
        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.platform_chat_id' => '-100team',
        ]);
    }

    // ---- Writing events down -------------------------------------------------

    public function test_wrong_staff_password_is_recorded_with_email_and_address(): void
    {
        $this->postJson('/api/staff/login', ['email' => 'kitchen@roumdoul.test', 'password' => 'guess'], ['X-Forwarded-For' => '198.51.100.7'])
            ->assertStatus(422);

        $event = $this->events(SecurityLog::LOGIN_FAILED)->firstOrFail();
        $this->assertSame('kitchen@roumdoul.test', $event->email);
        $this->assertSame('198.51.100.7', $event->ip);
        $this->assertSame('staff-login', $event->subject);
        $this->assertTrue($event->context['known_email']);
    }

    public function test_back_office_lockout_is_recorded(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/office/login', ['email' => 'owner@roumdoul.test', 'password' => 'guess']);
        }

        $this->assertSame(8, $this->events(SecurityLog::LOGIN_FAILED)->count());
        $this->assertSame(1, $this->events(SecurityLog::LOGIN_LOCKED)->count());
    }

    /** Found by the live test: changing the address used to reset the count, so guessing never stopped. */
    public function test_changing_address_does_not_allow_endless_password_guessing(): void
    {
        $try = fn (int $i, string $password = 'guess') => $this->postJson(
            '/api/staff/login',
            ['email' => 'kitchen@roumdoul.test', 'password' => $password],
            ['X-Forwarded-For' => '10.9.0.'.$i],
        );

        for ($i = 1; $i <= 20; $i++) {
            $try($i)->assertStatus(422)->assertJsonPath('errors.email.0', 'Email or password is wrong.');
        }

        // The 21st, from yet another address, is refused before the password is even checked...
        $try(21)->assertStatus(422)->assertJsonPath('errors.email.0', 'Too many wrong passwords for this account. Please wait 15 minutes, or reset the password.');
        // ...even the right password, so guessing it is pointless.
        $try(22, 'password')->assertStatus(422);
        // The same account in the back office shares the lock (one account, one count).
        $this->postJson('/api/office/login', ['email' => 'kitchen@roumdoul.test', 'password' => 'password'], ['X-Forwarded-For' => '10.9.0.23'])
            ->assertJsonPath('errors.email.0', 'Too many wrong passwords for this account. Please wait 15 minutes, or reset the password.');

        $this->assertSame('account', $this->events(SecurityLog::LOGIN_LOCKED)->latest('id')->firstOrFail()->context['lock']);
    }

    public function test_a_password_reset_unlocks_the_account(): void
    {
        $owner = User::query()->where('email', 'owner@roumdoul.test')->firstOrFail();
        for ($i = 1; $i <= 20; $i++) {
            $this->postJson('/api/office/login', ['email' => $owner->email, 'password' => 'guess'], ['X-Forwarded-For' => '10.8.0.'.$i]);
        }

        $token = \Illuminate\Support\Facades\Password::broker()->createToken($owner);
        $this->postJson('/api/office/reset-password', [
            'token' => $token, 'email' => $owner->email, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertOk();

        $this->postJson('/api/office/login', ['email' => $owner->email, 'password' => 'new-secret-1'], ['X-Forwarded-For' => '10.8.1.1'])
            ->assertOk();
    }

    public function test_opening_another_restaurants_branch_is_recorded(): void
    {
        $token = $this->intruder()->createToken('screen', ['staff'])->plainTextToken;
        $branch = $this->company->branches()->firstOrFail();

        $this->withToken($token)->getJson("/api/staff/branches/{$branch->id}/board")->assertForbidden();

        $event = $this->events(SecurityLog::ACCESS_DENIED)->firstOrFail();
        $this->assertSame('rival@example.test', $event->email);
        $this->assertSame($this->company->id, $event->company_id);
        $this->assertSame('not_member', $event->context['reason']);
    }

    public function test_opening_another_restaurants_back_office_is_recorded(): void
    {
        $token = $this->intruder()->createToken('back-office', ['office'])->plainTextToken;

        $this->withToken($token)->getJson('/api/office/c/demo-cafe/context')->assertForbidden();

        $this->assertSame('office:demo-cafe', $this->events(SecurityLog::ACCESS_DENIED)->firstOrFail()->subject);
    }

    public function test_wrong_manager_pin_is_recorded(): void
    {
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();

        try {
            ManagerPin::approve($this->company->id, '9999', $cashier);
            $this->fail('A wrong PIN must be refused.');
        } catch (ValidationException) {
        }

        $event = $this->events(SecurityLog::PIN_FAILED)->firstOrFail();
        $this->assertSame($this->company->id, $event->company_id);
        $this->assertSame($cashier->id, $event->user_id);
    }

    public function test_order_from_outside_the_shop_is_recorded(): void
    {
        $this->company->branches()->firstOrFail()->update([
            'latitude' => 11.5564, 'longitude' => 104.9282, 'require_location' => true, 'order_radius_m' => 150,
        ]);

        $this->order()->assertStatus(422)->assertJsonPath('code', 'location_required');

        $this->assertSame('location_required', $this->events(SecurityLog::LOCATION_REFUSED)->firstOrFail()->context['code']);
    }

    public function test_order_cap_is_recorded_even_though_the_order_is_rolled_back(): void
    {
        config(['ordering.max_open_orders' => 1]);

        $this->order()->assertCreated();
        $this->order()->assertStatus(422)->assertJsonPath('code', 'too_many_open_orders');

        $this->assertSame('table:'.$this->table->id, $this->events(SecurityLog::ORDER_CAP)->firstOrFail()->subject);
    }

    public function test_hitting_the_table_rate_limit_is_recorded(): void
    {
        config(['ordering.writes_per_minute' => 2]);
        $call = fn () => $this->postJson("/api/public/tables/{$this->table->qr_token}/requests", ['type' => ServiceRequest::TYPES[0]]);

        $call();
        $call();
        $call()->assertStatus(429)->assertJsonPath('message', 'Too many requests. Please wait a minute and try again.');

        $event = $this->events(SecurityLog::RATE_LIMITED)->firstOrFail();
        $this->assertSame('public-write', $event->context['limiter']);
        $this->assertStringStartsWith('token:', $event->subject);
    }

    public function test_hammering_cannot_flood_the_log(): void
    {
        for ($i = 0; $i < 30; $i++) {
            SecurityLog::record(SecurityLog::LOGIN_FAILED, ['email' => 'a@example.test']);
        }

        // Capped per event per address per minute; the alert has fired long before.
        $this->assertSame(20, $this->events(SecurityLog::LOGIN_FAILED)->count());
    }

    // ---- Telegram alerts -----------------------------------------------------

    public function test_password_guessing_sends_one_alert_to_the_team(): void
    {
        $this->teamTelegram();
        for ($i = 0; $i < 10; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED, 'email' => 'owner@roumdoul.test', 'ip' => '203.0.113.5']);
        }

        $this->assertSame(['login-account:owner@roumdoul.test'], app(SecurityWatch::class)->run());

        Http::assertSent(fn (HttpRequest $r) => $r['chat_id'] === '-100team'
            && str_contains($r['text'], 'Someone is guessing a password')
            && str_contains($r['text'], 'owner@roumdoul.test')
            && str_contains($r['text'], '203.0.113.5'));

        // The same attack is not reported again within the hour.
        $this->assertSame([], app(SecurityWatch::class)->run());
        Http::assertSentCount(1);
    }

    /** Found in real use: from one address only 8 tries count as "wrong", the rest are "locked". */
    public function test_one_person_guessing_from_one_computer_is_noticed(): void
    {
        $this->teamTelegram();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/office/login', ['email' => 'owner@roumdoul.test', 'password' => 'guess'], ['X-Forwarded-For' => '203.0.113.5']);
        }
        $this->assertSame(8, $this->events(SecurityLog::LOGIN_FAILED)->count());
        $this->assertSame(2, $this->events(SecurityLog::LOGIN_LOCKED)->count());

        $this->assertSame(['login-account:owner@roumdoul.test'], app(SecurityWatch::class)->run());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'guessing a password') && str_contains($r['text'], '<b>10</b> times'));
    }

    public function test_guessing_from_many_addresses_at_once_is_noticed(): void
    {
        $this->teamTelegram();
        // 60 wrong passwords, each from its own address and on its own account: no other rule fires.
        for ($i = 0; $i < 60; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED, 'email' => "user$i@example.test", 'ip' => '10.7.0.'.$i]);
        }

        $this->assertSame(['login-all:all'], app(SecurityWatch::class)->run());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'Wrong passwords from everywhere') && str_contains($r['text'], 'every account'));
    }

    public function test_one_pin_lockout_is_enough_to_alert(): void
    {
        $this->teamTelegram();
        for ($i = 0; $i < 5; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::PIN_FAILED, 'company_id' => $this->company->id, 'ip' => '10.0.0.2']);
        }

        $this->assertSame(['pin:'.$this->company->id], app(SecurityWatch::class)->run());
    }

    public function test_below_the_threshold_nobody_is_bothered(): void
    {
        $this->teamTelegram();
        for ($i = 0; $i < 9; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED, 'email' => 'owner@roumdoul.test', 'ip' => '203.0.113.5']);
        }

        $this->assertSame([], app(SecurityWatch::class)->run());
        Http::assertNothingSent();
    }

    public function test_old_events_do_not_count(): void
    {
        $this->teamTelegram();
        for ($i = 0; $i < 10; $i++) {
            $event = SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED, 'email' => 'owner@roumdoul.test']);
            $event->forceFill(['created_at' => now()->subMinutes(30)])->save();
        }

        $this->assertSame([], app(SecurityWatch::class)->run());
    }

    public function test_many_wrong_pins_name_the_restaurant(): void
    {
        $this->teamTelegram();
        for ($i = 0; $i < 8; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::PIN_FAILED, 'company_id' => $this->company->id, 'ip' => '10.0.0.2']);
        }

        app(SecurityWatch::class)->run();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], 'wrong manager PINs') && str_contains($r['text'], 'Demo Café'));
    }

    public function test_many_voids_and_refunds_in_a_day_alert_the_team(): void
    {
        $this->teamTelegram();
        $cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        for ($i = 0; $i < 10; $i++) {
            AuditLog::query()->create(['company_id' => $this->company->id, 'user_id' => $cashier->id, 'event' => $i < 7 ? 'bill.voided' : 'payment.refunded']);
        }

        $this->assertSame(['voids:'.$this->company->id], app(SecurityWatch::class)->run());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['text'], '7 voided bills, 3 refunds') && str_contains($r['text'], $cashier->name));
    }

    public function test_without_a_team_chat_nothing_is_sent(): void
    {
        Http::fake();
        config(['services.telegram.platform_chat_id' => null]);
        for ($i = 0; $i < 10; $i++) {
            SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED, 'email' => 'x@example.test']);
        }

        app(SecurityWatch::class)->run();
        Http::assertNothingSent();
    }

    public function test_the_command_runs(): void
    {
        $this->artisan('security:watch')->expectsOutput('Nothing suspicious.')->assertSuccessful();
    }

    // ---- Keeping and viewing -------------------------------------------------

    public function test_events_older_than_90_days_are_pruned(): void
    {
        $old = SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED]);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        $recent = SecurityEvent::query()->create(['event' => SecurityLog::LOGIN_FAILED]);

        $this->artisan('model:prune', ['--model' => [SecurityEvent::class]])->assertSuccessful();

        $this->assertNull(SecurityEvent::query()->find($old->id));
        $this->assertNotNull(SecurityEvent::query()->find($recent->id));
    }

    public function test_the_team_can_read_events_in_admin(): void
    {
        $event = SecurityEvent::query()->create(['event' => SecurityLog::ACCESS_DENIED, 'email' => 'rival@example.test', 'ip' => '192.0.2.1']);

        $this->actingAs(User::query()->where('email', 'admin@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('admin');

        Livewire::test(ListSecurityEvents::class)
            ->assertCanSeeTableRecords([$event])
            ->assertSee('Access refused');
    }
}

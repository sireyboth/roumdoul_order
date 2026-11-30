<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Every customer and owner reaches Laravel through one Next.js server, so the
 * real visitor IP must arrive in X-Forwarded-For (trusted proxies) or they would
 * all share one per-IP bucket. This proves the forwarded IP is what gets counted.
 */
class RateLimitIpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
    }

    private function forgot(string $ip)
    {
        return $this->postJson(
            '/api/office/forgot-password',
            ['email' => 'nobody@example.test'],
            ['X-Forwarded-For' => $ip],
        );
    }

    public function test_password_reset_limit_is_per_forwarded_ip_not_shared(): void
    {
        // Five tries from one visitor is the cap (OfficeAuthController::forgot).
        for ($i = 0; $i < 5; $i++) {
            $this->forgot('203.0.113.10')->assertOk();
        }

        // The sixth from the SAME visitor is refused...
        $this->forgot('203.0.113.10')
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        // ...but a DIFFERENT visitor is unaffected (not one global bucket).
        $this->forgot('203.0.113.99')->assertOk();
    }
}

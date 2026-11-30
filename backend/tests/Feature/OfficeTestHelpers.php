<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

/**
 * Back office API (/api/office/...) the way the Next.js back office calls it: a Sanctum
 * token with the `office` ability, then /api/office/c/{slug}/...
 */
trait OfficeTestHelpers
{
    protected Company $company;

    protected User $owner;

    protected function seedDemo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@roumdoul.test')->firstOrFail();
    }

    /** Signs in as this person (a fresh office token each time). */
    protected function office(?User $user = null): static
    {
        $this->app['auth']->forgetGuards();
        $token = ($user ?? $this->owner)->createToken('test', ['office'])->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    protected function url(string $path, ?Company $company = null): string
    {
        return '/api/office/c/'.($company ?? $this->company)->slug.'/'.ltrim($path, '/');
    }
}

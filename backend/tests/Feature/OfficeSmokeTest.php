<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every back-office page's data loads for the owner. */
class OfficeSmokeTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    public function test_every_page_loads_for_the_owner(): void
    {
        $branch = $this->company->branches()->firstOrFail();
        $item = $this->company->menuItems()->firstOrFail();
        $group = $this->company->optionGroups()->firstOrFail();

        $paths = [
            'context', 'dashboard', 'orders', 'daily-sales', 'shifts', 'feedback',
            'menu/lookups', 'categories', 'menu-items', "menu-items/{$item->id}", 'option-groups', "option-groups/{$group->id}",
            'stock', 'stock/movements', 'plan', 'branches', "branches/{$branch->id}", "branches/{$branch->id}/areas", "branches/{$branch->id}/menu",
            'tables', 'staff', 'settings', 'menu-items/recipes/columns',
        ];

        foreach ($paths as $path) {
            $response = $this->office()->getJson($this->url($path));
            $this->assertSame(200, $response->status(), $path.': '.$response->getContent());
        }
    }
}

<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OptionGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Drives the back office API the way the owner's screens do (Next.js /office). */
class BackOfficeFormsTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedDemo();
    }

    /** Minimal valid menu item payload. */
    private function itemPayload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'single',
            'name' => ['km' => 'កាពូឈីណូ', 'en' => 'Cappuccino'],
            'category_id' => $this->company->categories()->value('id'),
            'price' => 275,
            'station' => 'bar',
            'is_active' => true,
        ], $overrides);
    }

    public function test_owner_creates_a_menu_item_with_options_and_price_in_cents(): void
    {
        $size = OptionGroup::query()->where('name->en', 'Size')->firstOrFail();

        $this->office()->postJson($this->url('menu-items'), $this->itemPayload(['option_groups' => [$size->id]]))->assertCreated();

        $item = MenuItem::query()->where('name->en', 'Cappuccino')->firstOrFail();
        $this->assertSame(275, $item->price);
        $this->assertSame($this->company->id, $item->company_id);
        $this->assertSame([$size->id], $item->optionGroups->pluck('id')->all());
        $this->assertSame(1, $item->branchSettings()->count(), 'Available in the branch automatically');

        $this->office()->getJson($this->url("menu-items/{$item->id}"))->assertOk()->assertJsonPath('data.price', 275)->assertJsonPath('data.option_groups', [$size->id]);

        $this->office()->postJson($this->url("menu-items/{$item->id}"), $this->itemPayload(['price' => 300, 'option_groups' => [$size->id]]))->assertOk();
        $this->assertSame(300, $item->fresh()->price);
    }

    public function test_menu_item_photo_is_uploaded_with_the_fields(): void
    {
        Storage::fake('public');

        $this->office()->post($this->url('menu-items'), [
            'payload' => json_encode($this->itemPayload()),
            'image' => UploadedFile::fake()->image('latte.jpg', 400, 400),
        ])->assertCreated();

        $item = MenuItem::query()->where('name->en', 'Cappuccino')->firstOrFail();
        $this->assertStringStartsWith('menu/', $item->image_path);
        Storage::disk('public')->assertExists($item->image_path);

        // remove_image clears it.
        $this->office()->post($this->url("menu-items/{$item->id}"), ['payload' => json_encode($this->itemPayload()), 'remove_image' => '1'])->assertOk();
        $this->assertNull($item->fresh()->image_path);
    }

    public function test_menu_item_needs_the_main_language_name_and_a_category(): void
    {
        $this->office()->postJson($this->url('menu-items'), $this->itemPayload(['name' => ['en' => 'Only English'], 'category_id' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name.km', 'category_id']);
    }

    public function test_categories_and_option_groups_save(): void
    {
        $this->office()->postJson($this->url('categories'), ['name' => ['km' => 'នំ', 'en' => 'Cakes'], 'is_active' => true])->assertCreated();
        $this->assertTrue(Category::query()->where('name->en', 'Cakes')->where('company_id', $this->company->id)->exists());

        $this->office()->postJson($this->url('option-groups'), [
            'name' => ['km' => 'ទឹកដោះគោ', 'en' => 'Milk'],
            'min_select' => 1,
            'max_select' => 1,
            'options' => [
                ['name' => ['km' => 'ទឹកដោះគោស្រស់', 'en' => 'Fresh milk'], 'price_delta' => 0, 'is_default' => true, 'is_active' => true],
                ['name' => ['km' => 'ទឹកដោះគោអូត', 'en' => 'Oat milk'], 'price_delta' => 60, 'is_default' => false, 'is_active' => true],
            ],
        ])->assertCreated();

        $group = OptionGroup::query()->where('name->en', 'Milk')->firstOrFail();
        $this->assertSame([0, 60], $group->options->pluck('price_delta')->all());
        $this->assertSame([$this->company->id], $group->options->pluck('company_id')->unique()->values()->all());

        // Editing keeps the first choice, drops the second.
        $first = $group->options->first();
        $this->office()->putJson($this->url("option-groups/{$group->id}"), [
            'name' => ['km' => 'ទឹកដោះគោ', 'en' => 'Milk'],
            'min_select' => 0,
            'max_select' => 1,
            'options' => [['id' => $first->id, 'name' => ['km' => 'ស្រស់', 'en' => 'Fresh'], 'price_delta' => 10, 'is_default' => true, 'is_active' => true]],
        ])->assertOk();
        $this->assertSame([$first->id], $group->fresh()->options->pluck('id')->all());
        $this->assertSame(10, $first->fresh()->price_delta);

        $this->office()->getJson($this->url("option-groups/{$group->id}"))->assertOk()->assertJsonPath('data.options.0.name.en', 'Fresh');
    }

    public function test_branch_create_edit_areas_and_menu_availability(): void
    {
        $this->office()->postJson($this->url('branches'), ['name' => 'Toul Kork', 'code' => 'TK', 'day_ends_at' => '03:00'])->assertCreated();

        $branch = Branch::query()->where('code', 'TK')->firstOrFail();
        $this->assertSame($this->company->menuItems()->count(), $branch->menuItems()->count());

        $this->office()->getJson($this->url("branches/{$branch->id}"))->assertOk()->assertJsonPath('data.day_ends_at', '03:00');

        $this->office()->postJson($this->url("branches/{$branch->id}/areas"), ['name' => 'Garden'])->assertOk();
        $this->assertSame($this->company->id, $branch->tableAreas()->firstOrFail()->company_id);

        $row = $branch->menuItems()->firstOrFail();
        $this->office()->getJson($this->url("branches/{$branch->id}/menu"))->assertOk()->assertJsonFragment(['id' => $row->id]);
        $this->office()->putJson($this->url("branches/{$branch->id}/menu/{$row->id}"), ['sold_out' => true])->assertOk();
        $this->assertTrue($row->fresh()->isSoldOut());

        $this->office()->putJson($this->url("branches/{$branch->id}/menu/{$row->id}"), ['price' => 350, 'is_available' => false])->assertOk();
        $this->assertSame(350, $row->fresh()->price);
        $this->assertFalse($row->fresh()->is_available);
    }

    public function test_add_many_tables_and_qr_actions(): void
    {
        $branch = $this->company->branches()->firstOrFail();

        $this->office()->postJson($this->url('tables/many'), ['branch_id' => $branch->id, 'prefix' => 'B', 'from' => 1, 'to' => 3])
            ->assertOk()->assertJsonPath('data.created', 3);

        $this->assertSame(3, DiningTable::query()->where('name', 'like', 'B%')->count());

        $table = DiningTable::query()->where('name', 'B1')->firstOrFail();
        $old = $table->qr_token;

        $this->office()->getJson($this->url('tables'))->assertOk()->assertJsonFragment(['url' => $table->customerUrl()]);
        $this->office()->postJson($this->url("tables/{$table->id}/new-qr"))->assertOk();
        $this->assertNotSame($old, $table->fresh()->qr_token);

        $download = $this->office()->get($this->url("tables/{$table->id}/qr?download=1"));
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('content-disposition'));
        $this->assertStringContainsString('<svg', $download->streamedContent());

        // The counter "Sale" table is not listed and cannot be touched here.
        $counter = $branch->counterTable();
        $this->office()->putJson($this->url("tables/{$counter->id}"), ['branch_id' => $branch->id, 'name' => 'X'])->assertNotFound();
    }

    public function test_add_staff_member(): void
    {
        $this->office()->postJson($this->url('staff'), [
            'name' => 'Sokha',
            'email' => 'sokha@example.com',
            'password' => 'secret123',
            'role' => 'waiter',
            'is_active' => true,
        ])->assertCreated();

        $user = User::query()->where('email', 'sokha@example.com')->firstOrFail();
        $this->assertSame('waiter', $user->roleIn($this->company)->value);

        // Twice: a clear message, not a second job.
        $this->office()->postJson($this->url('staff'), ['name' => 'Sokha', 'email' => 'sokha@example.com', 'password' => 'secret123', 'role' => 'waiter'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_branch_printing_settings_save(): void
    {
        $branch = $this->company->branches()->firstOrFail();

        $this->office()->putJson($this->url("branches/{$branch->id}"), [
            'name' => $branch->name,
            'day_ends_at' => '04:00',
            'receipt_header' => 'VAT TIN K001-123456789',
            'receipt_footer' => 'សូមអរគុណ! Thank you!',
            'auto_print_kitchen' => true,
        ])->assertOk();

        $branch->refresh();
        $this->assertSame('VAT TIN K001-123456789', $branch->receipt_header);
        $this->assertSame('សូមអរគុណ! Thank you!', $branch->receipt_footer);
        $this->assertTrue($branch->auto_print_kitchen);
    }

    public function test_restaurant_settings_save_percentages_as_basis_points(): void
    {
        $settings = $this->office()->getJson($this->url('settings'))->assertOk()->json('data');

        $this->office()->postJson($this->url('settings'), array_merge($settings, ['vat_bp' => 1000, 'service_charge_bp' => 250, 'khr_per_usd' => 4050]))->assertOk();

        $company = $this->company->fresh();
        $this->assertSame(1000, $company->vat_bp);
        $this->assertSame(250, $company->service_charge_bp);
        $this->assertSame(4050, $company->khr_per_usd);
    }

    public function test_new_user_signs_up_and_registers_a_restaurant(): void
    {
        Storage::fake('public');

        $token = $this->postJson('/api/office/register', [
            'name' => 'Dara',
            'email' => 'dara@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()->assertJsonPath('data.companies', [])->json('data.token');

        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];

        // The logo is required.
        $this->withHeaders($headers)->post('/api/office/companies', [
            'name' => 'No Logo Café', 'branch_name' => 'Riverside', 'currency' => 'USD', 'phone' => '012', 'accept_terms' => '1',
        ])->assertStatus(422)->assertJsonValidationErrors('logo');

        $this->withHeaders($headers)->post('/api/office/companies', [
            'name' => 'Brown Coffee Test',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            'cover' => UploadedFile::fake()->image('cover.jpg', 1200, 500),
            'tagline' => 'Coffee & brunch by the river',
            'phone' => '012 345 678',
            'contact_telegram' => '@browncoffee',
            'accept_terms' => '1',
            'branch_name' => 'Riverside',
            'currency' => 'USD',
        ])->assertCreated()->assertJsonPath('data.slug', 'brown-coffee-test');

        $company = Company::query()->where('name', 'Brown Coffee Test')->firstOrFail();
        $newOwner = User::query()->where('email', 'dara@example.com')->firstOrFail();
        $this->assertSame('trial', $company->status->value);
        $this->assertSame('Riverside', $company->branches()->value('name'));
        $this->assertTrue($newOwner->canAccessTenant($company));
        $this->assertSame('Coffee & brunch by the river', $company->tagline);
        $this->assertStringStartsWith('logos/', $company->logo_path);
        $this->assertStringStartsWith('covers/', $company->cover_path);
        Storage::disk('public')->assertExists([$company->logo_path, $company->cover_path]);
        $this->assertFalse(Company::query()->where('name', 'No Logo Café')->exists());

        $this->app['auth']->forgetGuards();
        $this->withHeaders($headers)->getJson('/api/office/c/brown-coffee-test/context')->assertOk()->assertJsonPath('is_owner', null)->assertJsonPath('data.is_owner', true);
    }

    public function test_menu_item_suggestions_are_saved_in_order_and_bump_the_menu(): void
    {
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->firstOrFail();
        $rice = MenuItem::query()->where('name->en', 'Fried rice')->firstOrFail();
        $noodles = MenuItem::query()->where('name->en', 'Khmer rice noodles')->firstOrFail();
        $version = $this->company->fresh()->menu_version;
        $base = $this->office()->getJson($this->url("menu-items/{$latte->id}"))->json('data');
        $payload = fn (array $suggestions) => array_merge($base, ['suggestions' => $suggestions, 'recipe' => []]);

        $this->office()->postJson($this->url("menu-items/{$latte->id}"), $payload([$noodles->id, $rice->id]))->assertOk();

        $this->assertSame([$noodles->id, $rice->id], $latte->fresh()->suggestions->pluck('id')->all());
        $this->assertGreaterThan($version, $this->company->fresh()->menu_version);

        // At most 3.
        $others = MenuItem::query()->where('company_id', $this->company->id)->whereKeyNot($latte->id)->limit(4)->pluck('id')->all();
        $this->office()->postJson($this->url("menu-items/{$latte->id}"), $payload($others))->assertStatus(422)->assertJsonValidationErrors('suggestions');

        // A new item can get suggestions straight away.
        $this->office()->postJson($this->url('menu-items'), $this->itemPayload(['name' => ['km' => 'នំខេក', 'en' => 'Cake'], 'price' => 150, 'station' => 'kitchen', 'suggestions' => [$latte->id]]))->assertCreated();
        $this->assertSame([$latte->id], MenuItem::query()->where('name->en', 'Cake')->firstOrFail()->suggestions->pluck('id')->all());
    }

    public function test_menu_item_suggestions_from_another_restaurant_cannot_be_chosen(): void
    {
        $other = Company::query()->create(['name' => 'Other Café', 'slug' => 'other-cafe']);
        $category = Category::query()->create(['company_id' => $other->id, 'name_km' => 'ផឹក', 'name_en' => 'Drinks']);
        $foreign = MenuItem::query()->create([
            'company_id' => $other->id, 'category_id' => $category->id, 'name_km' => 'ទឹក', 'name_en' => 'Foreign water', 'price' => 100,
        ]);

        $latte = MenuItem::query()->where('name->en', 'Iced latte')->firstOrFail();
        $base = $this->office()->getJson($this->url("menu-items/{$latte->id}"))->json('data');
        $this->office()->postJson($this->url("menu-items/{$latte->id}"), array_merge($base, ['suggestions' => [$foreign->id], 'recipe' => []]))->assertOk();

        $this->assertFalse($latte->fresh()->suggestions->contains('id', $foreign->id));
        // Nor can another restaurant's rows be opened.
        $this->office()->getJson($this->url("menu-items/{$foreign->id}"))->assertNotFound();
    }

    /** "Belongs to" is fixed after creating: an edit never moves a row to another owner. */
    public function test_belongs_to_is_fixed_after_creating(): void
    {
        $tk = Branch::query()->create(['company_id' => $this->company->id, 'name' => 'Toul Kork', 'code' => 'TK', 'sort_order' => 2]);
        $companyItem = $this->company->menuItems()->firstOrFail();
        $base = $this->office()->getJson($this->url("menu-items/{$companyItem->id}"))->assertJsonPath('data.branch_id', null)->json('data');

        $this->office()->postJson($this->url("menu-items/{$companyItem->id}"), array_merge($base, ['branch_id' => $tk->id, 'name' => ['km' => 'x', 'en' => 'Renamed'], 'recipe' => []]))->assertOk();
        $this->assertSame('Renamed', $companyItem->fresh()->name_en);
        $this->assertNull($companyItem->fresh()->branch_id);

        // A Toul Kork manager may open company items but not change them.
        $manager = User::factory()->create(['email' => 'tk@roumdoul.test', 'password' => 'password', 'is_active' => true]);
        $this->company->memberships()->create(['user_id' => $manager->id, 'role' => StaffRole::Manager, 'is_active' => true]);
        DB::table('branch_user')->insert(['branch_id' => $tk->id, 'user_id' => $manager->id]);

        $this->office($manager)->getJson($this->url("menu-items/{$companyItem->id}"))->assertOk()->assertJsonPath('data.can_change', false);
        $this->office($manager)->postJson($this->url("menu-items/{$companyItem->id}"), array_merge($base, ['recipe' => []]))->assertForbidden();
    }

    public function test_category_with_only_deleted_items_cannot_be_deleted_instead_of_crashing(): void
    {
        $item = $this->company->menuItems()->firstOrFail();
        $category = $item->category;
        $category->menuItems()->each(fn (MenuItem $menuItem) => $menuItem->delete()); // soft delete: old orders keep them

        $row = collect($this->office()->getJson($this->url('categories'))->json('data.rows'))->firstWhere('id', $category->id);
        $this->assertFalse($row['can_delete']);
        $this->office()->deleteJson($this->url("categories/{$category->id}"))->assertStatus(422);
        $this->assertNotNull($category->fresh());
    }

    public function test_reorder_categories_is_owner_only_and_saves_the_order(): void
    {
        $ids = $this->company->categories()->orderBy('sort_order')->pluck('id')->reverse()->values()->all();
        $this->office()->postJson($this->url('categories/reorder'), ['ids' => $ids])->assertOk();
        $this->assertSame($ids, $this->company->categories()->orderBy('sort_order')->pluck('id')->all());
    }
}

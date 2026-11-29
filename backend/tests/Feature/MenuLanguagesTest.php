<?php

namespace Tests\Feature;

use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Resources\Categories\Pages\ListCategories;
use App\Filament\App\Resources\MenuItems\Pages\ListMenuItems;
use App\Models\Category;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Ordering\OrderPresenter;
use App\Support\MenuLanguages;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class MenuLanguagesTest extends TestCase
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

    private function backOffice(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@roumdoul.test')->firstOrFail());
        Filament::setCurrentPanel('app');
        Filament::setTenant($this->company);
        Filament::bootCurrentPanel();
    }

    public function test_names_are_stored_per_language_and_fall_back(): void
    {
        $item = MenuItem::query()->where('name->en', 'Iced latte')->firstOrFail();

        $this->assertSame(['km' => 'កាហ្វេឡាតេទឹកកក', 'en' => 'Iced latte', 'zh' => '冰拿铁'], $item->name);
        $this->assertSame('冰拿铁', $item->nameIn('zh'));

        // No Chinese name: Chinese readers get English, then Khmer.
        $item->update(['name_zh' => '']);
        $this->assertSame('Iced latte', $item->fresh()->nameIn('zh'));
        $this->assertNull($item->fresh()->name_zh);

        $item->update(['name' => ['km' => 'ឡាតេ']]);
        $this->assertSame('ឡាតេ', $item->fresh()->name_en, 'English falls back to Khmer');

        // Stored as real characters, so the database stays readable and searchable.
        $this->assertStringContainsString('ឡាតេ', DB::table('menu_items')->where('id', $item->id)->value('name'));
        $this->assertTrue(MenuItem::query()->whereNameLike('ឡាតេ')->whereKey($item->id)->exists());
    }

    public function test_menu_sends_every_language_and_the_restaurants_choice(): void
    {
        $menu = $this->getJson('/api/public/tables/'.$this->table->qr_token)->assertOk();

        $menu->assertJsonPath('data.company.languages', ['km', 'en', 'zh']);
        $latte = collect($menu->json('data.categories.0.items'))->firstWhere('name.en', 'Iced latte');
        $this->assertSame('冰拿铁', $latte['name']['zh']);
        $this->assertSame('大小', $latte['option_groups'][0]['name']['zh']);
        $this->assertSame('小杯', $latte['option_groups'][0]['options'][0]['name']['zh']);
        $this->assertSame(['km' => null, 'en' => null, 'zh' => null], $latte['description']);

        // An unknown or empty list means the default Khmer + English.
        $this->company->update(['languages' => ['xx']]);
        $this->getJson('/api/public/tables/'.$this->table->qr_token)->assertJsonPath('data.company.languages', MenuLanguages::DEFAULT);
    }

    public function test_orders_keep_every_language_for_the_guest(): void
    {
        $latte = MenuItem::query()->where('name->en', 'Iced latte')->with('optionGroups.options')->firstOrFail();
        $small = $latte->optionGroups->flatMap->options->whereIn('name_en', ['Small', 'Normal sugar', 'Normal ice'])->pluck('id')->values()->all();

        $this->postJson("/api/public/tables/{$this->table->qr_token}/orders", [
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['menu_item_id' => $latte->id, 'quantity' => 1, 'option_ids' => $small]],
        ])->assertCreated()
            ->assertJsonPath('data.items.0.name.zh', '冰拿铁')
            ->assertJsonPath('data.items.0.options.0.zh', '小杯');

        // Renaming the menu later never changes the order.
        $latte->update(['name_zh' => '新名字']);
        $line = OrderItem::query()->firstOrFail();
        $this->assertSame('冰拿铁', $line->names['zh']);
        $this->assertSame('Iced latte', $line->name_en);

        $this->getJson("/api/public/tables/{$this->table->qr_token}/session")
            ->assertJsonPath('data.orders.0.items.0.name.zh', '冰拿铁');
    }

    public function test_old_orders_without_all_languages_still_show(): void
    {
        $line = new OrderItem(['name_km' => 'កាហ្វេ', 'name_en' => 'Coffee', 'quantity' => 1, 'unit_price' => 100, 'line_total' => 100, 'options' => [['name_km' => 'តូច', 'name_en' => 'Small']]]);

        $data = OrderPresenter::item($line);

        $this->assertSame(['km' => 'កាហ្វេ', 'en' => 'Coffee', 'zh' => null], $data['name']);
        $this->assertSame([['km' => 'តូច', 'en' => 'Small', 'zh' => null]], $data['options']);
    }

    public function test_owner_picks_the_menu_languages(): void
    {
        $this->backOffice();

        Livewire::test(EditCompanyProfile::class)
            ->assertSet('data.main_language', 'km')
            ->assertSet('data.more_languages', ['en', 'zh'])
            ->fillForm(['main_language' => 'en', 'more_languages' => ['en', 'km']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['en', 'km'], $this->company->fresh()->languages);
    }

    public function test_menu_forms_show_one_box_per_language_and_need_the_main_one(): void
    {
        $this->company->update(['languages' => ['en', 'km']]);
        $this->backOffice();

        Livewire::test(ListCategories::class)
            ->mountAction('create')
            ->callMountedAction()
            ->assertHasFormErrors(['name.en' => 'required']);

        Livewire::test(ListCategories::class)
            ->callAction('create', ['name.en' => 'Cakes'])
            ->assertHasNoFormErrors();

        $cakes = Category::query()->where('name->en', 'Cakes')->firstOrFail();
        $this->assertSame(['en' => 'Cakes'], $cakes->name, 'An empty Khmer box is not stored');
        $this->assertSame('Cakes', $cakes->name_km, 'Staff screens still get a name');

        // Chinese is off for this restaurant, so the form has no Chinese box.
        Livewire::test(ListMenuItems::class)
            ->mountAction('create')
            ->assertMountedActionModalSee(['Name (English)', 'Name (Khmer)'])
            ->assertMountedActionModalDontSee('Name (Chinese)');
    }

    public function test_back_office_search_finds_any_language(): void
    {
        $this->backOffice();

        Livewire::test(ListMenuItems::class)
            ->searchTable('拿铁')
            ->assertCanSeeTableRecords(MenuItem::query()->where('name->en', 'Iced latte')->get())
            ->assertCanNotSeeTableRecords(MenuItem::query()->where('name->en', 'Fried rice')->get());
    }
}

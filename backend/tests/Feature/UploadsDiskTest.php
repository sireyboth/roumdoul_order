<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\MenuItem;
use App\Services\MenuBuilder;
use App\Support\Uploads;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Pictures follow UPLOADS_DISK, so production can use a bucket (Laravel Cloud wipes the local disk on deploy). */
class UploadsDiskTest extends TestCase
{
    use OfficeTestHelpers, RefreshDatabase;

    public function test_defaults_to_the_public_disk(): void
    {
        $this->assertSame('public', Uploads::disk());
        $this->assertNull(Uploads::url(null));
    }

    public function test_logo_and_menu_links_use_the_configured_disk(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['filesystems.uploads' => 'bucket']);
        Storage::fake('bucket');

        $company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $company->update(['logo_path' => 'logos/demo.png']);

        $expected = Storage::disk('bucket')->url('logos/demo.png');
        $this->assertSame($expected, $company->fresh()->getFilamentAvatarUrl());

        $table = $company->diningTables()->firstOrFail();
        $menu = app(MenuBuilder::class)->forToken($table->qr_token);
        $this->assertSame($expected, data_get($menu, 'company.logo_url'));
    }

    public function test_s3_disk_gives_bucket_links(): void
    {
        config([
            'filesystems.uploads' => 's3',
            'filesystems.disks.s3.bucket' => 'roumdoul-pictures',
            'filesystems.disks.s3.region' => 'ap-southeast-1',
            'filesystems.disks.s3.url' => 'https://cdn.example.com',
        ]);

        $this->assertFalse(Uploads::isLocal());
        $this->assertSame('https://cdn.example.com/menu/latte.jpg', Uploads::url('menu/latte.jpg'));
    }

    public function test_replaced_and_removed_pictures_are_deleted_from_the_disk(): void
    {
        $this->seedDemo();
        config(['filesystems.uploads' => 'bucket']);
        Storage::fake('bucket');

        $item = MenuItem::query()->where('company_id', $this->company->id)->whereNull('branch_id')->firstOrFail();
        $payload = fn () => ['payload' => json_encode([
            'type' => 'single',
            'name' => ['km' => 'កាហ្វេ', 'en' => 'Coffee'],
            'category_id' => $item->category_id,
            'price' => 250,
            'station' => 'bar',
            'is_active' => true,
        ])];

        $this->office()->post($this->url("menu-items/{$item->id}"), $payload() + ['image' => UploadedFile::fake()->image('a.jpg')])->assertOk();
        $first = $item->fresh()->image_path;
        Storage::disk('bucket')->assertExists($first);

        // A new picture replaces the old one, and the old file is deleted.
        $this->office()->post($this->url("menu-items/{$item->id}"), $payload() + ['image' => UploadedFile::fake()->image('b.jpg')])->assertOk();
        $second = $item->fresh()->image_path;
        $this->assertNotSame($first, $second);
        Storage::disk('bucket')->assertExists($second);
        Storage::disk('bucket')->assertMissing($first);

        // Removing the picture deletes the file too.
        $this->office()->post($this->url("menu-items/{$item->id}"), $payload() + ['remove_image' => '1'])->assertOk();
        $this->assertNull($item->fresh()->image_path);
        Storage::disk('bucket')->assertMissing($second);
    }

    public function test_a_failed_write_shows_a_message_and_keeps_the_old_picture(): void
    {
        $this->seedDemo();

        $company = $this->company;
        $company->update(['logo_path' => 'logos/old.png']);
        $settings = $this->office()->getJson($this->url('settings'))->assertOk()->json('data');

        // A disk whose folder cannot be created (it sits under a plain file), like a refused bucket.
        $blocker = tempnam(sys_get_temp_dir(), 'ro');
        config([
            'filesystems.uploads' => 'broken',
            'filesystems.disks.broken' => ['driver' => 'local', 'root' => $blocker.'/pictures', 'throw' => false],
        ]);

        $this->office()->post($this->url('settings'), [
            'payload' => json_encode($settings),
            'logo' => UploadedFile::fake()->image('logo.png'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.logo.0', 'We could not save this picture. Please try again in a moment.');

        $this->assertSame('logos/old.png', $company->fresh()->logo_path);
        @unlink($blocker);
    }
}

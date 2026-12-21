<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VendorMediaLibraryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('media_files')) {
            Schema::create('media_files', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('url')->nullable();
                $table->string('mime_type')->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->unsignedBigInteger('folder_id')->default(0);
                $table->string('visibility')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->timestamps();
            });
        }
    }

    public function test_the_store_library_lists_only_its_own_files_and_folders(): void
    {
        // uniqid() can repeat inside one microsecond, so the two stores are given
        // fixed slugs: their upload folders must differ for the scoping assertion.
        [$vendor, $store] = $this->makeVendor(['slug' => 'store-library-a']);
        [, $otherStore] = $this->makeVendor(['slug' => 'store-library-b']);

        $this->makeMediaFile($store->upload_folder.'/main.jpg');
        $this->makeMediaFile($store->upload_folder.'/second.png');
        $this->makeMediaFile($store->upload_folder.'/products/side.jpg');
        $this->makeMediaFile($otherStore->upload_folder.'/hidden.jpg');

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $response = $this->getJson('/api/v1/vendor-mcp/media', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.name', 'second.png')
            ->assertJsonPath('data.data.0.folder', $store->upload_folder)
            ->assertJsonPath('data.data.1.name', 'main.jpg')
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.folders.0', $store->upload_folder.'/products');

        $urls = array_column($response->json('data.data'), 'url');

        $this->assertNotContains('/storage/'.$otherStore->upload_folder.'/hidden.jpg', $urls);
    }

    public function test_the_library_can_be_narrowed_to_a_subfolder_and_a_search(): void
    {
        [$vendor, $store] = $this->makeVendor(['slug' => 'store-library-c']);

        $this->makeMediaFile($store->upload_folder.'/main.jpg');
        $this->makeMediaFile($store->upload_folder.'/products/side.jpg');
        $this->makeMediaFile($store->upload_folder.'/products/other.png');

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson(
            '/api/v1/vendor-mcp/media?folder=products&search=side',
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'side.jpg')
            ->assertJsonPath('data.data.0.folder', $store->upload_folder.'/products')
            ->assertJsonPath('data.folder', $store->upload_folder.'/products');
    }

    public function test_a_file_of_another_store_is_never_returned(): void
    {
        [$vendor, $store] = $this->makeVendor(['slug' => 'store-library-d']);
        [, $otherStore] = $this->makeVendor(['slug' => 'store-library-e']);

        $own = $this->makeMediaFile($store->upload_folder.'/main.jpg');
        $foreign = $this->makeMediaFile($otherStore->upload_folder.'/hidden.jpg');

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/media/'.$own, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'main.jpg')
            ->assertJsonPath('data.mime_type', 'image/jpeg');

        $this->getJson('/api/v1/vendor-mcp/media/'.$foreign, $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'media_not_found');

        $this->getJson('/api/v1/vendor-mcp/media/999999', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'media_not_found');
    }

    public function test_browsing_needs_the_product_read_scope(): void
    {
        [$vendor] = $this->makeVendor();

        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->forgetAuthSession();

        $this->getJson('/api/v1/vendor-mcp/media', $this->authHeaders($token))
            ->assertStatus(403);
    }

    protected function makeMediaFile(string $path): int
    {
        $name = basename($path);

        return DB::table('media_files')->insertGetId([
            'name' => $name,
            'url' => '/storage/'.trim($path, '/'),
            'mime_type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg',
            'size' => 128,
            'folder_id' => 0,
            'visibility' => 'public',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class DataSyncApiTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    protected function headers(?array $abilities = null, bool $superUser = true, array $permissions = []): array
    {
        $admin = $this->makeAdmin(superUser: $superUser, permissions: $permissions);

        return $this->authHeaders($this->tokenFor($admin, $abilities ?? ['mcp:read', 'mcp:write']));
    }

    /**
     * @return array<string, string>
     */
    protected function keyed(array $headers, string $suffix = 'data-sync'): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makePage(string $name = 'About Us'): int
    {
        return (int) DB::table('pages')->insertGetId([
            'name' => $name,
            'description' => 'A page',
            'content' => '<p>Hello</p>',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function pagesCsv(): string
    {
        return "name,slug,description,content,image,template,status\n"
            ."About Us,about-us,A page,<p>Hello</p>,,default,published\n";
    }

    public function test_datasets_lists_the_panel_datasets(): void
    {
        $response = $this->getJson('/api/v1/admin-mcp/data-sync/datasets', $this->headers());

        $response->assertOk();

        $rows = collect($response->json('data.datasets'));

        $this->assertGreaterThanOrEqual(15, $rows->count());
        $this->assertTrue($rows->firstWhere('key', 'products')['can_export']);
        $this->assertTrue($rows->firstWhere('key', 'products')['can_import']);
        $this->assertFalse($rows->firstWhere('key', 'orders')['can_import']);
        $this->assertFalse($rows->firstWhere('key', 'product-license-codes')['can_export']);
        $this->assertSame(['csv', 'xlsx'], $response->json('data.formats'));
    }

    public function test_unknown_dataset_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/admin-mcp/data-sync/export', [
            'dataset' => 'nope',
            'format' => 'csv',
        ], $this->headers());

        $response->assertStatus(404)->assertJsonPath('code', 'dataset_not_found');
    }

    public function test_export_returns_the_file_as_base64(): void
    {
        $this->makePage('About Us');

        $response = $this->postJson('/api/v1/admin-mcp/data-sync/export', [
            'dataset' => 'pages',
            'format' => 'csv',
        ], $this->headers());

        $response->assertOk();
        $response->assertJsonPath('data.dataset', 'pages');
        $response->assertJsonPath('data.encoding', 'base64');

        $contents = base64_decode($response->json('data.content'), true);

        $this->assertIsString($contents);
        $this->assertStringContainsString('About Us', $contents);
    }

    public function test_export_requires_the_dataset_permission(): void
    {
        $this->makePage();

        $response = $this->postJson('/api/v1/admin-mcp/data-sync/export', [
            'dataset' => 'pages',
            'format' => 'csv',
        ], $this->headers(superUser: false));

        $response->assertStatus(403)->assertJsonPath('code', 'missing_admin_permission');
        $response->assertJsonPath('required_permission', 'pages.export');
    }

    public function test_example_returns_a_template(): void
    {
        $response = $this->postJson('/api/v1/admin-mcp/data-sync/example', [
            'dataset' => 'pages',
            'format' => 'csv',
        ], $this->headers());

        $response->assertOk();

        $contents = base64_decode($response->json('data.content'), true);

        $this->assertIsString($contents);
        $this->assertStringContainsString('name', strtolower($contents));
    }

    public function test_upload_stores_the_file_and_validate_accepts_it(): void
    {
        Storage::fake('local');

        $headers = $this->keyed($this->headers());

        $upload = $this->postJson('/api/v1/admin-mcp/data-sync/upload', [
            'dataset' => 'pages',
            'file_name' => 'pages.csv',
            'content_base64' => base64_encode($this->pagesCsv()),
        ], $headers);

        $upload->assertOk();

        $fileName = $upload->json('data.file_name');

        $this->assertNotNull($fileName);
        $this->assertTrue(Storage::disk('local')->exists('data-synchronize/'.$fileName));

        $validate = $this->postJson('/api/v1/admin-mcp/data-sync/validate', [
            'dataset' => 'pages',
            'file_name' => $fileName,
        ], $headers);

        $validate->assertOk();
        $validate->assertJsonPath('data.valid', true);
        $validate->assertJsonPath('data.count', 1);
    }

    public function test_upload_rejects_invalid_payloads(): void
    {
        Storage::fake('local');

        $headers = $this->keyed($this->headers());

        $this->postJson('/api/v1/admin-mcp/data-sync/upload', [
            'dataset' => 'pages',
            'file_name' => 'pages.csv',
            'content_base64' => '!!!not-base64!!!',
        ], $headers)->assertStatus(422)->assertJsonPath('code', 'invalid_file_content');

        $this->postJson('/api/v1/admin-mcp/data-sync/upload', [
            'dataset' => 'pages',
            'file_name' => 'pages.php',
            'content_base64' => base64_encode('<?php echo 1;'),
        ], $this->keyed($headers))->assertStatus(422)->assertJsonPath('code', 'unsupported_file_type');

        $this->postJson('/api/v1/admin-mcp/data-sync/upload', [
            'dataset' => 'pages',
            'file_name' => 'pages.csv',
            'content_base64' => base64_encode($this->pagesCsv()),
        ], $this->headers())->assertStatus(422)->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_import_dry_run_validates_and_live_needs_confirmation(): void
    {
        Storage::fake('local');

        $headers = $this->keyed($this->headers());

        $fileName = $this->postJson('/api/v1/admin-mcp/data-sync/upload', [
            'dataset' => 'pages',
            'file_name' => 'pages.csv',
            'content_base64' => base64_encode($this->pagesCsv()),
        ], $headers)->json('data.file_name');

        $dryRun = $this->postJson('/api/v1/admin-mcp/data-sync/import', [
            'dataset' => 'pages',
            'file_name' => $fileName,
        ], $this->keyed($headers));

        $dryRun->assertOk();
        $dryRun->assertJsonPath('dry_run', true);
        $dryRun->assertJsonPath('data.would_import', 1);
        $dryRun->assertJsonPath('data.imported', 0);
        $this->assertSame(0, DB::table('pages')->count());

        $this->postJson('/api/v1/admin-mcp/data-sync/import', [
            'dataset' => 'pages',
            'file_name' => $fileName,
            'dry_run' => false,
        ], $this->keyed($headers))
            ->assertStatus(422)
            ->assertJsonPath('code', 'large_change_confirmation_required');

        $this->assertSame(0, DB::table('pages')->count());
    }

    public function test_import_rejects_a_path_traversal_file_name(): void
    {
        $response = $this->postJson('/api/v1/admin-mcp/data-sync/import', [
            'dataset' => 'pages',
            'file_name' => '../../.env',
        ], $this->keyed($this->headers()));

        $response->assertStatus(422)->assertJsonValidationErrors('file_name');
    }

    public function test_inactive_plugin_datasets_answer_409(): void
    {
        $this->postJson('/api/v1/admin-mcp/data-sync/export', [
            'dataset' => 'posts',
            'format' => 'csv',
        ], $this->headers())->assertStatus(409)->assertJsonPath('code', 'dataset_unavailable');

        $this->getJson('/api/v1/admin-mcp/data-sync/ali-express/logs', $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'dataset_unavailable');

        $this->getJson('/api/v1/admin-mcp/data-sync/wordpress/categories', $this->headers())
            ->assertStatus(409)
            ->assertJsonPath('code', 'blog_not_installed');

        $this->postJson('/api/v1/admin-mcp/data-sync/locations/remote-import', [
            'country_code' => 'bd',
        ], $this->keyed($this->headers()))
            ->assertStatus(409)
            ->assertJsonPath('code', 'dataset_unavailable');
    }

    public function test_shipping_rule_items_import_rejects_invalid_base64(): void
    {
        $response = $this->postJson('/api/v1/admin-mcp/data-sync/shipping-rule-items/import', [
            'file_name' => 'items.csv',
            'content_base64' => '***',
        ], $this->keyed($this->headers()));

        $response->assertStatus(422);
        $this->assertContains($response->json('code'), ['invalid_file_content', 'dataset_unavailable']);
    }
}

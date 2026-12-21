<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Botble\Page\Models\Page;
use Botble\Setting\Supports\SettingStore;
use Composer\Autoload\ClassLoader;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class SeoTechnicalApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The redirect tests need the plugin's model and its active flag, which
        // the shared harness does not register.
        $loader = new ClassLoader;
        $loader->setPsr4('ArchiElite\\UrlRedirector\\', platform_path('plugins/url-redirector/src'));
        $loader->register(true);

        DB::table('settings')->updateOrInsert(
            ['key' => 'activated_plugins'],
            [
                'value' => json_encode(['ecommerce', 'payment', 'marketplace', 'mcp-admin-api', 'url-redirector']),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(SettingStore::class)->load(true);

        if (! Schema::hasTable('url_redirector')) {
            Schema::create('url_redirector', function (Blueprint $table): void {
                $table->id();
                $table->string('original');
                $table->string('target');
                $table->integer('visits')->default(0);
                $table->timestamps();
            });
        }
    }

    protected function makePage(string $name = 'Page'): Page
    {
        $id = DB::table('pages')->insertGetId([
            'name' => $name,
            'content' => '<p>Body</p>',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Page::query()->findOrFail($id);
    }

    public function test_technical_read_reports_robots_sitemap_and_permalinks(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/seo/technical', $this->authHeaders($token))
            ->assertStatus(200);

        $response->assertJsonPath('data.robots.served_by', 'static_file');
        $this->assertIsBool($response->json('data.sitemap.enabled'));
        $this->assertArrayHasKey('pages', $response->json('data.sitemap.content_types'));
        $this->assertTrue($response->json('data.permalink.read_only'));
        // The IndexNow key itself is never returned, only whether one is set.
        $this->assertArrayNotHasKey('indexnow_api_key', $response->json('data.sitemap'));
    }

    public function test_robots_write_that_blocks_every_bot_needs_confirmation(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->postJson(
            '/api/v1/admin-mcp/seo/technical/robots-txt',
            ['content' => "User-agent: *\nDisallow: /\n", 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'robots-1']
        )->assertStatus(422)->assertJsonPath('code', 'bots_blocked_requires_confirmation');

        $plan = $this->postJson(
            '/api/v1/admin-mcp/seo/technical/robots-txt',
            ['content' => "User-agent: *\nAllow: /\nSitemap: https://example.com/sitemap.xml\n", 'dry_run' => true],
            $this->authHeaders($token) + ['Idempotency-Key' => 'robots-2']
        )->assertStatus(200);

        $plan->assertJsonPath('dry_run', true);
        $this->assertSame([], $plan->json('data.warnings'));
    }

    public function test_disabling_the_sitemap_needs_confirmation_and_writes_the_setting(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/technical/sitemap',
            ['settings' => ['sitemap_enabled' => false], 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'sitemap-1']
        )->assertStatus(422)->assertJsonPath('code', 'sitemap_disable_requires_confirmation');

        $this->patchJson(
            '/api/v1/admin-mcp/seo/technical/sitemap',
            ['settings' => ['sitemap_items_per_page' => 5000], 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'sitemap-2']
        )->assertStatus(200)->assertJsonPath('data.sitemap.items_per_page', 5000);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/technical/sitemap',
            [
                'settings' => ['sitemap_enabled' => false],
                'confirm_sitemap_disable' => true,
                'dry_run' => false,
            ],
            $this->authHeaders($token) + ['Idempotency-Key' => 'sitemap-3']
        )->assertStatus(200)->assertJsonPath('after.sitemap_enabled', false);

        $stored = DB::table('settings')->where('key', 'sitemap_enabled')->value('value');

        $this->assertSame('0', (string) $stored);
    }

    public function test_redirect_crud_applies_the_panel_rules(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:delete', 'mcp:read']);

        $created = $this->postJson(
            '/api/v1/admin-mcp/seo/redirects',
            ['original' => '/old-page', 'target' => '/new-page', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-1']
        )->assertStatus(200);

        $id = $created->json('data.id');
        $this->assertIsInt($id);

        $this->postJson(
            '/api/v1/admin-mcp/seo/redirects',
            ['original' => '/old-page', 'target' => '/another', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-2']
        )->assertStatus(409)->assertJsonPath('code', 'redirect_exists');

        $this->postJson(
            '/api/v1/admin-mcp/seo/redirects',
            ['original' => '/new-page', 'target' => '/old-page', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-3']
        )->assertStatus(422)->assertJsonPath('code', 'redirect_loop');

        $this->postJson(
            '/api/v1/admin-mcp/seo/redirects',
            ['original' => 'not a url', 'target' => '/x', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-4']
        )->assertStatus(422)->assertJsonPath('code', 'invalid_redirect_url');

        $this->getJson('/api/v1/admin-mcp/seo/redirects', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        $this->deleteJson(
            '/api/v1/admin-mcp/seo/redirects/'.$id,
            ['dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-5']
        )->assertStatus(422)->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(
            '/api/v1/admin-mcp/seo/redirects/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->authHeaders($token) + ['Idempotency-Key' => 'redirect-6']
        )->assertStatus(200)->assertJsonPath('data.deleted', true);

        $this->assertDatabaseCount('url_redirector', 0);
    }

    public function test_page_draft_is_created_unpublished_and_published_explicitly(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $draft = $this->postJson(
            '/api/v1/admin-mcp/seo/content/pages',
            ['name' => 'Winter buying guide', 'content' => '<p>Draft body</p>', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'content-1']
        )->assertStatus(200);

        $draft->assertJsonPath('data.status', 'draft');
        $id = $draft->json('data.id');

        $this->assertDatabaseHas('pages', ['id' => $id, 'status' => 'draft']);

        $this->postJson(
            '/api/v1/admin-mcp/seo/content/pages/'.$id.'/publish',
            ['dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'content-2']
        )->assertStatus(422)->assertJsonPath('code', 'publish_confirmation_required');

        $this->postJson(
            '/api/v1/admin-mcp/seo/content/pages/'.$id.'/publish',
            ['dry_run' => false, 'confirm_publish' => true],
            $this->authHeaders($token) + ['Idempotency-Key' => 'content-3']
        )->assertStatus(200)->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('pages', ['id' => $id, 'status' => 'published']);

        $this->postJson(
            '/api/v1/admin-mcp/seo/content/pages/'.$id.'/publish',
            ['dry_run' => false, 'confirm_publish' => true],
            $this->authHeaders($token) + ['Idempotency-Key' => 'content-4']
        )->assertStatus(409)->assertJsonPath('code', 'content_already_published');

        // Blog drafts are refused while the blog plugin is inactive.
        $this->postJson(
            '/api/v1/admin-mcp/seo/content/blog_posts',
            ['name' => 'Post', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'content-5']
        )->assertStatus(404)->assertJsonPath('code', 'seo_target_unavailable');
    }

    public function test_structured_data_is_read_only_and_reports_product_checks(): void
    {
        $product = $this->makeProduct();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson(
            '/api/v1/admin-mcp/seo/structured-data/products/'.$product->getKey(),
            $this->authHeaders($token)
        )->assertStatus(200);

        $response->assertJsonPath('data.overrides_supported', false);
        $this->assertContains('Product', $response->json('data.schema_types'));
        $this->assertContains('Offer', $response->json('data.schema_types'));
        $this->assertNotEmpty($response->json('data.sources.Product'));
    }
}

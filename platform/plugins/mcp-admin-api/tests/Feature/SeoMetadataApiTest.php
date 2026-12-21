<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Seo\SeoAuditService;
use Botble\McpAdminApi\Seo\SeoMetadataService;
use Botble\McpAdminApi\Seo\SeoTargetRegistry;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Page\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class SeoMetadataApiTest extends TestCase
{
    protected function makePage(array $overrides = []): Page
    {
        $id = DB::table('pages')->insertGetId(array_merge([
            'name' => 'About us',
            'description' => 'Company page',
            'content' => '<p>Hello</p>',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return Page::query()->findOrFail($id);
    }

    protected function seoRow(Page $page): ?array
    {
        $row = DB::table('meta_boxes')
            ->where('meta_key', 'seo_meta')
            ->where('reference_id', $page->getKey())
            ->where('reference_type', Page::class)
            ->first();

        return $row ? json_decode((string) $row->meta_value, true) : null;
    }

    public function test_targets_discovery_reports_available_and_unavailable_targets(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/seo/targets', $this->authHeaders($token))
            ->assertStatus(200);

        $targets = collect($response->json('data.targets'))->keyBy('target');

        $this->assertTrue($targets['pages']['available']);
        $this->assertTrue($targets['products']['available']);
        // The blog plugin is not activated in this suite.
        $this->assertFalse($targets['blog_posts']['available']);
        $this->assertSame('seo_meta', $response->json('data.meta_box'));
        $this->assertSame(70, $response->json('data.limits.seo_title'));
    }

    public function test_show_returns_stored_and_falls_back_to_the_record_name(): void
    {
        $page = $this->makePage();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            $this->authHeaders($token)
        )->assertStatus(200);

        $this->assertNull($response->json('data.stored.seo_title'));
        $this->assertSame('About us', $response->json('data.effective.title'));
        $this->assertSame('index, follow', $response->json('data.effective.robots'));
        $this->assertSame('Company page', $response->json('data.effective.description'));
        $this->assertSame(8, $response->json('data.lengths.title'));

        $this->getJson('/api/v1/admin-mcp/seo/metadata/nope/1', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'seo_target_unknown');
    }

    public function test_dry_run_plans_the_box_without_writing_it(): void
    {
        $page = $this->makePage();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $response = $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['seo_title' => 'First title', 'dry_run' => true],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-dry-1']
        )->assertStatus(200);

        $response->assertJsonPath('dry_run', true);
        $response->assertJsonPath('after.seo_title', 'First title');
        $this->assertNull($this->seoRow($page));
    }

    public function test_live_update_writes_the_panel_meta_box_and_is_audited(): void
    {
        $page = $this->makePage();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            [
                'seo_title' => 'Live title',
                'seo_description' => 'Live description',
                'index' => 'noindex',
                'dry_run' => false,
            ],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-live-1']
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.stored.seo_title', 'Live title')
            ->assertJsonPath('data.stored.index', 'noindex');

        $stored = $this->seoRow($page);

        $this->assertEquals([['seo_title' => 'Live title', 'seo_description' => 'Live description', 'index' => 'noindex']], $stored);

        $this->assertDatabaseHas('mcp_admin_audit_logs', [
            'target_type' => 'seo_metadata',
            'target_id' => (string) $page->getKey(),
            'http_status' => 200,
            'dry_run' => false,
        ]);

        // The same key must not run a second write.
        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['seo_title' => 'Different', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-live-1']
        )->assertStatus(200)->assertHeader('Idempotency-Replayed', 'true');

        $this->assertSame('Live title', $this->seoRow($page)[0]['seo_title']);
    }

    public function test_index_is_removed_when_it_returns_to_the_default_state(): void
    {
        $page = $this->makePage();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['index' => 'noindex', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-index-1']
        )->assertStatus(200);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['index' => 'index', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-index-2']
        )->assertStatus(200)->assertJsonPath('data.stored.index', 'index');

        // With no other stored key the whole box is deleted, exactly like the panel.
        $this->assertNull($this->seoRow($page));
    }

    public function test_write_requires_an_idempotency_key_and_rejects_unknown_fields(): void
    {
        $page = $this->makePage();
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['seo_title' => 'x', 'dry_run' => false],
            $this->authHeaders($token)
        )->assertStatus(422)->assertJsonPath('code', 'idempotency_key_required');

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['og_title' => 'x'],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-unknown-1']
        )->assertStatus(422)->assertJsonPath('code', 'unknown_seo_field');

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            [],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-empty-1']
        )->assertStatus(422)->assertJsonPath('code', 'nothing_to_update');
    }

    public function test_permission_is_checked_per_action(): void
    {
        $page = $this->makePage();
        $reader = $this->makeAdmin();
        // Botble stores permissions as a flag => bool map.
        DB::table('users')->where('id', $reader->id)->update([
            'permissions' => json_encode(['pages.index' => true]),
        ]);
        $reader = User::query()->findOrFail($reader->id);
        $readerToken = $this->tokenFor($reader, ['mcp:read', 'mcp:write']);

        $this->getJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            $this->authHeaders($readerToken)
        )->assertStatus(200);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['seo_title' => 'x'],
            $this->authHeaders($readerToken) + ['Idempotency-Key' => 'seo-perm-1']
        )->assertStatus(403)->assertJsonPath('code', 'missing_admin_permission');
    }

    protected function makeSlug(Model $model, string $key, string $prefix = ''): void
    {
        DB::table('slugs')->insert([
            'key' => $key,
            'reference_id' => $model->getKey(),
            'reference_type' => $model::class,
            'prefix' => $prefix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $model->unsetRelation('slugable');
        $model->refresh();
    }

    public function test_storefront_url_resolves_through_the_slug_macro(): void
    {
        // The second page avoids the homepage id of a fresh install.
        $this->makePage(['name' => 'First']);
        $page = $this->makePage(['name' => 'Contact']);

        $this->makeSlug($page, 'contact-us');

        $this->assertNotNull(SeoTargetRegistry::url($page));
        $this->assertStringEndsWith('/contact-us', (string) SeoTargetRegistry::url($page));
        $this->assertNull(SeoTargetRegistry::resolveUrl($page)['reason']);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            $this->authHeaders($token)
        )->assertStatus(200);

        $this->assertNotNull($response->json('data.url'));
        $this->assertSame($response->json('data.url'), $response->json('data.effective.canonical'));
        $this->assertNull($response->json('data.url_reason'));
    }

    public function test_missing_slug_is_unresolved_and_never_claims_the_homepage(): void
    {
        $this->makePage(['name' => 'First']);
        $page = $this->makePage(['name' => 'Orphan page']);

        $resolved = SeoTargetRegistry::resolveUrl($page);

        $this->assertNull($resolved['url']);
        $this->assertContains($resolved['reason'], ['url_missing', 'url_slug_missing']);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson(
            '/api/v1/admin-mcp/seo/audit/pages/'.$page->getKey(),
            $this->authHeaders($token)
        )->assertStatus(200);

        $codes = array_column($response->json('data.issues'), 'code');

        $this->assertContains('url_unresolved', $codes);
        $this->assertNull($response->json('data.url'));
        $this->assertContains($response->json('data.url_reason'), ['url_missing', 'url_slug_missing']);
    }

    public function test_effective_image_falls_back_to_the_record_image(): void
    {
        $page = $this->makePage(['image' => 'products/widget.jpg']);

        $read = app(SeoMetadataService::class)->read($page, SeoTargetRegistry::get('pages'));

        $this->assertSame('record_image', $read['effective']['image_source']);
        $this->assertNotNull($read['effective']['image']);
        $this->assertStringContainsString('products/widget.jpg', (string) $read['effective']['image']);
        $this->assertSame($read['effective']['image'], $read['derived']['open_graph']['image']);
        $this->assertTrue($read['derived']['open_graph']['image_emitted']);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(), $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.effective.image_source', 'record_image');
    }

    public function test_explicit_seo_image_wins_and_bad_references_are_refused(): void
    {
        $page = $this->makePage(['image' => 'products/widget.jpg']);
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
            ['seo_image' => 'https://cdn.example.com/social.jpg', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-image-1']
        )
            ->assertStatus(200)
            ->assertJsonPath('data.effective.image', 'https://cdn.example.com/social.jpg')
            ->assertJsonPath('data.effective.image_source', 'seo_image');

        foreach (['javascript:alert(1)', 'products/../secret.jpg', '//evil.example.com/x.jpg'] as $index => $bad) {
            $this->patchJson(
                '/api/v1/admin-mcp/seo/metadata/pages/'.$page->getKey(),
                ['seo_image' => $bad, 'dry_run' => true],
                $this->authHeaders($token) + ['Idempotency-Key' => 'seo-image-bad-'.$index]
            )
                ->assertStatus(422)
                ->assertJsonPath('code', 'validation_failed');
        }

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages',
            [
                'ids' => [$page->getKey()],
                'changes' => ['seo_image' => 'data:image/png;base64,AAAA'],
                'dry_run' => true,
            ],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-image-bulk-bad']
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed');
    }

    public function test_variation_rows_are_excluded_from_the_product_target(): void
    {
        DB::table('ec_products')->insert([
            'name' => 'Widget',
            'price' => 10,
            'is_variation' => false,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $variationId = DB::table('ec_products')->insertGetId([
            'name' => 'Widget - Red',
            'price' => 10,
            'is_variation' => true,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // A variation is a buyable option, not a page: Botble's own url accessor
        // returns an empty string for it, so it must never be scored as a page.
        $variation = Product::query()->findOrFail($variationId);

        $this->assertSame(['url' => null, 'reason' => 'url_missing'], SeoTargetRegistry::resolveUrl($variation));

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $site = $this->getJson(
            '/api/v1/admin-mcp/seo/audit?targets[]=products&per_page=10',
            $this->authHeaders($token)
        )->assertStatus(200);

        $this->assertSame(1, $site->json('meta.scanned.products'));
    }

    public function test_site_audit_query_count_is_constant_in_record_count(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->makePage(['name' => 'Small '.$i]);
        }

        $service = app(SeoAuditService::class);

        // Warm the settings/theme caches so both measurements start equal.
        $service->site(['pages'], [], 20, 1, 100);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->site(['pages'], [], 20, 1, 100);
        $small = count(DB::getQueryLog());

        for ($i = 0; $i < 17; $i++) {
            $this->makePage(['name' => 'Large '.$i]);
        }

        DB::flushQueryLog();
        $service->site(['pages'], [], 20, 1, 100);
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();

        $sql = array_map(
            static fn (array $entry): string => (string) $entry['query'],
            array_slice(DB::getQueryLog(), 0, 25)
        );

        $this->assertGreaterThanOrEqual(20, Page::query()->count());
        $this->assertGreaterThan(0, $small);
        $this->assertLessThanOrEqual($small + 2, $large, implode("\n", $sql));
    }

    public function test_twitter_image_is_reported_as_not_rendered(): void
    {
        $page = $this->makePage(['image' => 'products/widget.jpg']);

        $read = app(SeoMetadataService::class)->read($page, SeoTargetRegistry::get('pages'));

        $this->assertNull($read['derived']['twitter']['image']);
        $this->assertFalse($read['derived']['twitter']['image_emitted']);
    }

    public function test_bulk_update_reports_each_item(): void
    {
        $first = $this->makePage(['name' => 'One']);
        $second = $this->makePage(['name' => 'Two']);
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $response = $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages',
            [
                'ids' => [$first->getKey(), $second->getKey(), 999999],
                'changes' => ['seo_description' => 'Shared description'],
                'dry_run' => true,
            ],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-bulk-1']
        )->assertStatus(200);

        $this->assertSame(2, $response->json('data.summary.updated'));
        $this->assertSame(1, $response->json('data.summary.failed'));
        $this->assertNull($this->seoRow($first));

        $live = $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages',
            [
                'ids' => [$first->getKey(), $second->getKey()],
                'changes' => ['seo_description' => 'Shared description'],
                'dry_run' => false,
            ],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-bulk-2']
        )->assertStatus(200);

        $this->assertSame(2, $live->json('data.summary.updated'));
        $this->assertSame('Shared description', $this->seoRow($first)[0]['seo_description']);
    }

    public function test_audit_scores_and_site_scan_are_bounded_and_filterable(): void
    {
        $clean = $this->makePage([
            'name' => 'Clean page',
            'description' => 'Plenty of description',
            'status' => 'published',
        ]);
        $missing = $this->makePage([
            'name' => '',
            'description' => null,
            'content' => null,
            'status' => 'draft',
        ]);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:write', 'mcp:read']);

        $this->patchJson(
            '/api/v1/admin-mcp/seo/metadata/pages/'.$clean->getKey(),
            ['seo_image' => 'https://example.com/image.jpg', 'dry_run' => false],
            $this->authHeaders($token) + ['Idempotency-Key' => 'seo-audit-1']
        )->assertStatus(200);

        $single = $this->getJson(
            '/api/v1/admin-mcp/seo/audit/pages/'.$missing->getKey(),
            $this->authHeaders($token)
        )->assertStatus(200);

        $codes = array_column($single->json('data.issues'), 'code');

        $this->assertContains('title_missing', $codes);
        $this->assertContains('description_missing', $codes);
        $this->assertContains('not_published', $codes);
        $this->assertLessThan(100, $single->json('data.score'));

        $site = $this->getJson(
            '/api/v1/admin-mcp/seo/audit?targets[]=pages&issue=title_missing&per_page=10',
            $this->authHeaders($token)
        )->assertStatus(200);

        $this->assertSame(2, $site->json('meta.scanned.pages'));
        $this->assertSame(1, $site->json('meta.total'));
        $this->assertSame($missing->getKey(), $site->json('data.0.id'));
    }
}

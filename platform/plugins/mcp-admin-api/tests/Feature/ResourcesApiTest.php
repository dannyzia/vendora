<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Page\Models\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

// The plugin intentionally has no composer.json, so its test namespace is not
// in Composer's autoload map. Load the test support classes explicitly.
require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class ResourcesApiTest extends TestCase
{
    protected function makePage(array $overrides = []): Page
    {
        $id = DB::table('pages')->insertGetId(array_merge([
            'name' => 'About us',
            'content' => '<p>Hello</p>',
            'status' => 'published',
            'description' => 'Company page',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return Page::query()->findOrFail($id);
    }

    public function test_resources_discovery_lists_the_registry_with_read_only_flags(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/resources', $this->authHeaders($token))
            ->assertStatus(200);

        $resources = collect($response->json('data'))->keyBy('key');

        $this->assertTrue($resources->has('pages'));
        $this->assertTrue($resources->has('product_categories'));
        $this->assertTrue($resources->has('mcp_audit_logs'));
        $this->assertSame('cms', $resources['pages']['group']);
        $this->assertTrue($resources['pages']['available']);
        $this->assertTrue($resources['mcp_audit_logs']['read_only']);

        // The default payload is the compact summary: the write contract is only
        // included when it is asked for, per resource.
        $this->assertArrayNotHasKey('writable_fields', $resources['pages']);
        $this->assertArrayNotHasKey('searchable_columns', $resources['pages']);

        $full = $this->getJson(
            '/api/v1/admin-mcp/resources?resource=pages',
            $this->authHeaders($token)
        )->assertStatus(200);

        $page = collect($full->json('data'))->firstWhere('key', 'pages');

        $this->assertSame(['published', 'draft', 'pending'], $page['allowed_statuses']);
        $this->assertArrayHasKey('name', $page['writable_fields']);
        $this->assertContains('name', $page['searchable_columns']);
    }

    public function test_resource_discovery_can_be_filtered_by_group(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $response = $this->getJson('/api/v1/admin-mcp/resources?group=audit', $this->authHeaders($token))
            ->assertStatus(200);

        $groups = array_values(array_unique(array_column($response->json('data'), 'group')));

        $this->assertSame(['audit'], $groups);
    }

    public function test_unknown_and_inactive_plugin_resources_return_404(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/resources/does_not_exist', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'unknown_resource');

        // The blog plugin is not in the activated_plugins test setting.
        $this->getJson('/api/v1/admin-mcp/resources/blog_posts', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'resource_unavailable');
    }

    public function test_resource_list_supports_search_filters_sorting_and_pagination(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->makePage(['name' => 'About us', 'status' => 'published']);
        $this->makePage(['name' => 'Privacy policy', 'status' => 'draft']);
        $this->makePage(['name' => 'Terms', 'status' => 'published']);

        $this->getJson(
            '/api/v1/admin-mcp/resources/pages?filter[status]=published&sort_by=name&sort_dir=asc&per_page=1',
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'About us')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1);

        $this->getJson('/api/v1/admin-mcp/resources/pages?search=Privacy', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Privacy policy')
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/admin-mcp/resources/pages?filter[status]=archived', $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_filter_value');

        $this->getJson('/api/v1/admin-mcp/resources/pages?filter[password]=x', $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_filter');

        $this->getJson('/api/v1/admin-mcp/resources/pages?sort_by=password', $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_sort_column');
    }

    public function test_resource_show_returns_one_record_and_404_for_a_missing_id(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read']);
        $page = $this->makePage(['name' => 'Contact']);

        $this->getJson('/api/v1/admin-mcp/resources/pages/'.$page->id, $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.id', $page->id)
            ->assertJsonPath('data.name', 'Contact');

        $this->getJson('/api/v1/admin-mcp/resources/pages/999999', $this->authHeaders($token))
            ->assertStatus(404)
            ->assertJsonPath('code', 'resource_not_found');
    }

    public function test_create_dry_run_then_live_with_the_same_idempotency_key(): void
    {
        Event::fake([CreatedContentEvent::class]);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);
        $headers = array_merge($this->authHeaders($token), ['Idempotency-Key' => 'create-page-1']);

        $this->postJson(
            '/api/v1/admin-mcp/resources/pages',
            ['name' => 'New landing page', 'status' => 'published'],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before', null)
            ->assertJsonPath('after.name', 'New landing page');

        $this->assertSame(0, DB::table('pages')->count());

        $this->postJson(
            '/api/v1/admin-mcp/resources/pages',
            ['name' => 'New landing page', 'status' => 'published', 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertHeaderMissing('Idempotency-Replayed')
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.name', 'New landing page')
            ->assertJsonPath('data.status', 'published');

        $this->assertSame(1, DB::table('pages')->count());
        $this->assertSame(1, DB::table('slugs')->where('reference_type', Page::class)->count());

        Event::assertDispatched(CreatedContentEvent::class);

        // Replaying the same key returns the cached live response, no second row.
        $this->postJson(
            '/api/v1/admin-mcp/resources/pages',
            ['name' => 'Ignored on replay', 'status' => 'published', 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('data.name', 'New landing page');

        $this->assertSame(1, DB::table('pages')->count());
    }

    public function test_update_dry_run_then_live_with_the_same_idempotency_key(): void
    {
        Event::fake([UpdatedContentEvent::class]);

        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);
        $page = $this->makePage(['name' => 'Old name', 'status' => 'draft']);
        $headers = array_merge($this->authHeaders($token), ['Idempotency-Key' => 'update-page-1']);

        $this->patchJson(
            '/api/v1/admin-mcp/resources/pages/'.$page->id,
            ['name' => 'New name'],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('before.name', 'Old name')
            ->assertJsonPath('after.name', 'New name');

        $this->assertSame('Old name', DB::table('pages')->where('id', $page->id)->value('name'));

        $this->patchJson(
            '/api/v1/admin-mcp/resources/pages/'.$page->id,
            ['name' => 'New name', 'dry_run' => false],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.name', 'New name');

        $this->assertSame('New name', DB::table('pages')->where('id', $page->id)->value('name'));
        Event::assertDispatched(UpdatedContentEvent::class);
    }

    public function test_validation_rejects_a_missing_required_field(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/resources/pages',
            ['status' => 'published'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'validation-key'])
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['name']]);
    }

    public function test_read_only_resources_reject_writes(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->postJson(
            '/api/v1/admin-mcp/resources/mcp_audit_logs',
            ['status' => 'published'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-key'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'resource_read_only');

        $this->deleteJson(
            '/api/v1/admin-mcp/resources/mcp_audit_logs/1',
            ['dry_run' => true],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'read-only-delete-key'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'resource_read_only');
    }

    public function test_delete_requires_the_delete_ability_then_confirmation_then_audits(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $page = $this->makePage(['name' => 'Delete me']);

        $writeOnlyToken = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->deleteJson(
            '/api/v1/admin-mcp/resources/pages/'.$page->id,
            ['dry_run' => true],
            array_merge($this->authHeaders($writeOnlyToken), ['Idempotency-Key' => 'delete-no-ability'])
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability')
            ->assertJsonPath('required_ability', 'mcp:delete');

        // Sanctum's request guard caches the first resolved user inside one test,
        // so reset it before switching to a token with different abilities.
        $this->app['auth']->forgetGuards();

        $deleteToken = $this->tokenFor($admin, ['mcp:read', 'mcp:delete']);
        $headers = array_merge($this->authHeaders($deleteToken), ['Idempotency-Key' => 'delete-page-1']);

        $unconfirmed = $this->deleteJson(
            '/api/v1/admin-mcp/resources/pages/'.$page->id,
            ['dry_run' => false],
            $headers
        );

        $this->assertSame(422, $unconfirmed->status(), $unconfirmed->getContent());
        $unconfirmed->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('pages')->where('id', $page->id)->count());

        $this->deleteJson(
            '/api/v1/admin-mcp/resources/pages/'.$page->id,
            ['dry_run' => false, 'confirm_delete' => true],
            $headers
        )
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('pages')->where('id', $page->id)->count());

        $audit = DB::table('mcp_admin_audit_logs')
            ->where('target_type', 'pages')
            ->where('target_id', $page->id)
            ->where('method', 'DELETE')
            ->where('http_status', 200)
            ->where('dry_run', false)
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringContainsString('Delete me', (string) $audit->before_state);
    }

    public function test_every_resource_write_is_audited(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson(
            '/api/v1/admin-mcp/resources/pages',
            ['name' => 'Audited page', 'status' => 'published'],
            array_merge($this->authHeaders($token), ['Idempotency-Key' => 'audit-key'])
        )->assertStatus(200);

        $this->assertSame(1, DB::table('mcp_admin_audit_logs')->where('target_type', 'pages')->count());

        $audit = DB::table('mcp_admin_audit_logs')->where('target_type', 'pages')->first();

        $this->assertSame('POST', $audit->method);
        $this->assertSame('audit-key', $audit->idempotency_key);
        $this->assertSame(1, (int) $audit->dry_run);
    }
}

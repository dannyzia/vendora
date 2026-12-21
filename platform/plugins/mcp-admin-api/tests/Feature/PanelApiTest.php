<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\Concerns\CreatesPanelSchema;
use Botble\McpAdminApi\Tests\TestCase;
use Composer\Autoload\ClassLoader;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesPanelSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Workstreams D3 and D6 to D9: the panel screens that had no endpoint before.
 *
 * Each test drives the HTTP surface the bridge calls, so a pass means the route
 * exists, keeps the write pipeline (Idempotency-Key, dry_run default, the
 * confirmation gate, an audit row) and changes the row the panel changes.
 * Endpoints whose plugin is absent from the test kernel are covered by their
 * route registration and their bridge schema, not here.
 */
class PanelApiTest extends TestCase
{
    use CreatesPanelSchema;

    protected const BASE = '/api/v1/admin-mcp/panel';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPanelSchema();
        $this->loadPanelModelNamespaces();
    }

    /**
     * The panel endpoints use the models of plugins the test kernel does not
     * boot; their source is on disk, so the namespaces are registered here.
     */
    protected function loadPanelModelNamespaces(): void
    {
        $loader = new ClassLoader;
        $loader->setPsr4('Botble\\AuditLog\\', platform_path('plugins/audit-log/src'));
        $loader->setPsr4('Botble\\SimpleSlider\\', platform_path('plugins/simple-slider/src'));
        $loader->setPsr4('Botble\\Theme\\', platform_path('packages/theme/src'));
        $loader->setPsr4('Botble\\Backup\\', platform_path('plugins/backup/src'));
        $loader->setPsr4('Botble\\Translation\\', platform_path('plugins/translation/src'));
        $loader->setPsr4('FriendsOfBotble\\RequestQuote\\', platform_path('plugins/fob-request-quote/src'));
        $loader->register(true);
    }

    /** @return array<string, string> */
    protected function headers(bool $superUser = true, array $permissions = [], array $abilities = ['mcp:read', 'mcp:write', 'mcp:delete', 'mcp:system']): array
    {
        $admin = $this->makeAdmin(superUser: $superUser, permissions: $permissions);

        return $this->authHeaders($this->tokenFor($admin, $abilities));
    }

    /** @return array<string, string> */
    protected function keyed(array $headers, string $suffix = 'panel'): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function makeAuditRow(): int
    {
        return (int) DB::table('audit_histories')->insertGetId([
            'user_id' => 1,
            'module' => 'products',
            'action' => 'created',
            'reference_user' => 1,
            'reference_id' => 5,
            'reference_name' => 'Product',
            'type' => 'info',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ D9

    public function test_audit_log_delete_needs_the_idempotency_key_and_the_delete_confirmation(): void
    {
        $id = $this->makeAuditRow();
        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/audit-logs/'.$id, ['dry_run' => false], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->deleteJson(self::BASE.'/audit-logs/'.$id, ['dry_run' => true], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(1, DB::table('audit_histories')->where('id', $id)->count());

        $this->deleteJson(self::BASE.'/audit-logs/'.$id, ['dry_run' => false], $this->keyed($headers))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(self::BASE.'/audit-logs/'.$id, ['dry_run' => false, 'confirm_delete' => true], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('audit_histories')->where('id', $id)->count());
    }

    public function test_audit_log_clear_reports_the_row_count_and_refuses_without_confirmation(): void
    {
        $this->makeAuditRow();
        $this->makeAuditRow();
        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/audit-logs', ['dry_run' => true], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('before.rows', 2);

        $this->deleteJson(self::BASE.'/audit-logs', ['dry_run' => false], $this->keyed($headers))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(self::BASE.'/audit-logs', ['dry_run' => false, 'confirm_delete' => true], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('after.rows', 0);
    }

    public function test_audit_log_needs_the_delete_ability(): void
    {
        $id = $this->makeAuditRow();
        $headers = $this->headers(abilities: ['mcp:read', 'mcp:write', 'mcp:system']);

        $this->deleteJson(self::BASE.'/audit-logs/'.$id, ['dry_run' => true], $this->keyed($headers))
            ->assertStatus(403)
            ->assertJsonPath('required_ability', 'mcp:delete');
    }

    public function test_contact_reply_is_a_dry_run_then_a_send_gate(): void
    {
        $contactId = (int) DB::table('contacts')->insertGetId([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'subject' => 'Question',
            'content' => 'Is this in stock?',
            'status' => 'unread',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->postJson(self::BASE.'/contacts/'.$contactId.'/reply', ['message' => 'Yes.'], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('contact_replies')->count());

        $this->postJson(
            self::BASE.'/contacts/'.$contactId.'/reply',
            ['message' => 'Yes.', 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'send_confirmation_required');

        $this->assertSame(0, DB::table('contact_replies')->count());
    }

    public function test_contact_reply_refuses_a_contact_without_a_valid_address(): void
    {
        $contactId = (int) DB::table('contacts')->insertGetId([
            'name' => 'Buyer',
            'email' => 'not-an-email',
            'content' => 'Question',
            'status' => 'unread',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson(
            self::BASE.'/contacts/'.$contactId.'/reply',
            ['message' => 'Yes.', 'dry_run' => false, 'confirm_send' => true],
            $this->keyed($this->headers())
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'contact_email_invalid');
    }

    public function test_request_quote_list_show_notes_and_status(): void
    {
        $quoteId = (int) DB::table('fob_request_quotes')->insertGetId([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'quantity' => 25,
            'message' => 'Bulk order',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->getJson(self::BASE.'/request-quotes', $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->getJson(self::BASE.'/request-quotes/'.$quoteId, $headers)
            ->assertOk()
            ->assertJsonPath('data.quantity', 25);

        $this->patchJson(
            self::BASE.'/request-quotes/'.$quoteId.'/notes',
            ['admin_notes' => 'Called the buyer.'],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->patchJson(
            self::BASE.'/request-quotes/'.$quoteId.'/status',
            ['status' => 'completed', 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('after.status', 'completed');

        $this->assertSame('completed', DB::table('fob_request_quotes')->where('id', $quoteId)->value('status'));

        $this->patchJson(
            self::BASE.'/request-quotes/'.$quoteId.'/status',
            ['status' => 'bogus', 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_request_quote_status');
    }

    public function test_request_quote_delete_is_gated(): void
    {
        $quoteId = (int) DB::table('fob_request_quotes')->insertGetId([
            'name' => 'Buyer',
            'email' => 'buyer@example.com',
            'quantity' => 1,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/request-quotes/'.$quoteId, ['dry_run' => false], $this->keyed($headers))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(
            self::BASE.'/request-quotes/'.$quoteId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers)
        )->assertOk();

        $this->assertSame(0, DB::table('fob_request_quotes')->where('id', $quoteId)->count());
    }

    public function test_role_assignment_needs_a_system_change_and_super_users_are_refused(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $roleId = (int) DB::table('roles')->insertGetId([
            'slug' => 'editor',
            'name' => 'Editor',
            'permissions' => json_encode(['products.index' => true]),
            'is_default' => 0,
            'created_by' => $admin->getKey(),
            'updated_by' => $admin->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $target = $this->makeAdmin(superUser: false);

        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/roles/assign',
            ['user_id' => $target->getKey(), 'role_id' => $roleId, 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->postJson(
            self::BASE.'/roles/assign',
            ['user_id' => $target->getKey(), 'role_id' => $roleId, 'dry_run' => false, 'confirm_system_change' => true],
            $this->keyed($headers)
        )->assertOk();

        $this->assertSame(
            1,
            DB::table('role_users')->where('user_id', $target->getKey())->where('role_id', $roleId)->count()
        );

        $this->postJson(
            self::BASE.'/roles/assign',
            ['user_id' => $admin->getKey(), 'role_id' => $roleId, 'dry_run' => false, 'confirm_system_change' => true],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'super_user_role_immutable');
    }

    public function test_role_assignment_needs_the_roles_edit_permission(): void
    {
        $roleId = (int) DB::table('roles')->insertGetId([
            'slug' => 'editor',
            'name' => 'Editor',
            'permissions' => json_encode([]),
            'is_default' => 0,
            'created_by' => 1,
            'updated_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $target = $this->makeAdmin(superUser: false);
        $headers = $this->headers(superUser: false, permissions: ['products.index' => true]);

        $this->postJson(
            self::BASE.'/roles/assign',
            ['user_id' => $target->getKey(), 'role_id' => $roleId, 'dry_run' => true],
            $this->keyed($headers)
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_slider_sorting_dry_run_and_write(): void
    {
        $sliderId = (int) DB::table('simple_sliders')->insertGetId([
            'name' => 'Home',
            'key' => 'home',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ids = [];

        foreach ([1, 2, 3] as $order) {
            $ids[] = (int) DB::table('simple_slider_items')->insertGetId([
                'simple_slider_id' => $sliderId,
                'image' => 'slide-'.$order.'.jpg',
                'order' => $order,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $headers = $this->headers();
        $reversed = array_reverse($ids);

        $this->postJson(self::BASE.'/simple-sliders/sorting', ['items' => $reversed], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(1, DB::table('simple_slider_items')->where('id', $ids[0])->value('order'));

        $this->postJson(
            self::BASE.'/simple-sliders/sorting',
            ['items' => $reversed, 'dry_run' => false],
            $this->keyed($headers)
        )->assertOk();

        $this->assertSame(3, DB::table('simple_slider_items')->where('id', $ids[0])->value('order'));
        $this->assertSame(1, DB::table('simple_slider_items')->where('id', $ids[2])->value('order'));
    }

    // ------------------------------------------------------------------ D6

    public function test_cache_clear_is_a_dry_run_until_confirmed(): void
    {
        $headers = $this->headers();

        $this->patchJson(self::BASE.'/settings/cache', [], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.cache', 'cleared');

        $this->patchJson(self::BASE.'/settings/cache', ['dry_run' => false], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', false);
    }

    public function test_system_settings_need_the_system_ability(): void
    {
        $headers = $this->headers(abilities: ['mcp:read', 'mcp:write']);

        $this->patchJson(self::BASE.'/settings/cache', [], $this->keyed($headers))
            ->assertStatus(403);
    }

    // ------------------------------------------------------------------ D8

    public function test_media_permission_user_search_returns_matching_admins(): void
    {
        $this->makeAdmin(superUser: true);
        $headers = $this->headers(abilities: ['mcp:read', 'mcp:write']);

        $response = $this->getJson(self::BASE.'/media/folder-permissions/users?search=admin', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['users']]);

        $this->assertNotEmpty($response->json('data.users'));
    }

    public function test_folder_permission_grant_is_a_dry_run_by_default(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));

        $this->postJson(
            self::BASE.'/media/folder-permissions/1',
            ['user_id' => $admin->getKey(), 'permission' => 'view'],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/media/folder-permissions/1',
            ['user_id' => $admin->getKey(), 'permission' => 'bogus'],
            $this->keyed($headers)
        )->assertStatus(422);
    }
}

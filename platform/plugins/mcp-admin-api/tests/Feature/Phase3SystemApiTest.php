<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class Phase3SystemApiTest extends TestCase
{
    /**
     * Maintenance mode writes real files into storage/framework; the suite must
     * leave the working tree exactly as it found it.
     *
     * @var array<string, string|false>
     */
    protected array $maintenanceSnapshot = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach ($this->maintenanceFiles() as $file) {
            $this->maintenanceSnapshot[$file] = is_file($file) ? (string) file_get_contents($file) : false;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->maintenanceSnapshot as $file => $contents) {
            if ($contents === false) {
                if (is_file($file)) {
                    @unlink($file);
                }

                continue;
            }

            file_put_contents($file, $contents);
        }

        parent::tearDown();
    }

    /**
     * @return string[]
     */
    protected function maintenanceFiles(): array
    {
        return [
            storage_path('framework/down'),
            storage_path('framework/maintenance.php'),
        ];
    }

    /**
     * A token minted with all four abilities: system work always needs the method
     * ability on top of mcp:system.
     *
     * @return array<string, string>
     */
    protected function systemHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, [
            'mcp:system',
            'mcp:read',
            'mcp:write',
            'mcp:delete',
        ]));
    }

    /**
     * Each request needs its own Idempotency-Key: the cache is scoped per user
     * and path, so reusing one would replay the earlier response.
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    /**
     * Botble stores permissions as a flag => bool map; an admin created through
     * the harness needs that shape before hasPermission() finds anything.
     */
    protected function makeAdminWithPermissions(array $permissions): User
    {
        $user = $this->makeAdmin(false);

        DB::table('users')->where('id', $user->id)->update([
            'permissions' => json_encode(array_fill_keys($permissions, true)),
        ]);

        return User::query()->findOrFail($user->id);
    }

    protected function storeSetting(string $key, mixed $value): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            ['value' => is_string($value) ? $value : (string) json_encode($value), 'created_at' => now(), 'updated_at' => now()]
        );

        app(SettingStore::class)->load(true);
    }

    protected function settingValue(string $key): mixed
    {
        return DB::table('settings')->where('key', $key)->value('value');
    }

    /**
     * The auth guard keeps the first authenticated user for the app instance, so
     * a second token for the same admin is only reliable in its own test method.
     */
    public function test_platform_routes_reject_catalog_tokens_without_the_system_ability(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $catalog = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->getJson('/api/v1/admin-mcp/system/info', $this->authHeaders($catalog))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_system_ability')
            ->assertJsonPath('required_ability', 'mcp:system');

        $this->getJson('/api/v1/admin-mcp/system/settings', $this->authHeaders($catalog))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_system_ability');

        $this->deleteJson('/api/v1/admin-mcp/system/users/1', ['dry_run' => false], $this->keyed($this->authHeaders($catalog), 'catalog-delete'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_system_ability');
    }

    public function test_a_system_token_still_needs_the_method_ability(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $systemOnly = $this->tokenFor($admin, ['mcp:system']);

        $this->getJson('/api/v1/admin-mcp/system/info', $this->authHeaders($systemOnly))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_system_ability')
            ->assertJsonPath('required_ability', 'mcp:read');
    }

    public function test_health_reports_the_system_capability_and_info_exposes_no_secrets(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $token = $this->tokenFor($admin, ['mcp:system', 'mcp:read']);

        $this->getJson('/api/v1/admin-mcp/health', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.capabilities.system', true)
            ->assertJsonPath('data.capabilities.write', false);

        $info = $this->getJson('/api/v1/admin-mcp/system/info', $this->authHeaders($token))->assertStatus(200);

        $data = $info->json('data');

        $this->assertSame(PHP_VERSION, $data['php_version']);
        $this->assertSame('sqlite', $data['database_driver']);
        $this->assertArrayNotHasKey('env', $data);
        $this->assertArrayNotHasKey('database_password', $data);
    }

    public function test_settings_reads_mask_secrets_and_a_returned_mask_never_overwrites_one(): void
    {
        $headers = $this->systemHeaders();

        $this->storeSetting('email_smtp_password', 'hunter2-secret');
        $this->storeSetting('email_from_name', 'Vendora');

        $read = $this->getJson('/api/v1/admin-mcp/system/settings?group=email', $headers)->assertStatus(200);
        $this->assertNotEmpty($read->json('settings'), $read->getContent());

        $rows = collect($read->json('settings'))->keyBy('key');

        $this->assertSame('********', $rows['email_smtp_password']['value']);
        $this->assertTrue($rows['email_smtp_password']['is_secret']);
        $this->assertTrue($rows['email_smtp_password']['is_set']);
        $this->assertSame('Vendora', $rows['email_from_name']['value']);
        $this->assertFalse($rows['email_from_name']['is_secret']);
        $this->assertStringNotContainsString('hunter2-secret', $read->getContent());

        $this->getJson('/api/v1/admin-mcp/system/settings?group=not-a-group', $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_group');

        // A dry run is the default and reports the masked diff without writing.
        $dry = $this->patchJson('/api/v1/admin-mcp/system/settings', [
            'settings' => [
                'email_from_name' => 'Vendora BD',
                'email_smtp_password' => 'rotated-secret',
            ],
        ], $this->keyed($headers, 'settings-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->assertSame('[REDACTED]', $dry->json('after.email_smtp_password'));
        $this->assertSame('Vendora', $this->settingValue('email_from_name'));
        $this->assertSame('hunter2-secret', $this->settingValue('email_smtp_password'));

        // A live write needs an explicit human confirmation flag.
        $this->patchJson('/api/v1/admin-mcp/system/settings', [
            'settings' => ['email_from_name' => 'Vendora BD'],
            'dry_run' => false,
        ], $this->keyed($headers, 'settings-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->assertSame('Vendora', $this->settingValue('email_from_name'));

        // Sending the mask back is a no-op rather than a blank credential.
        $masked = $this->patchJson('/api/v1/admin-mcp/system/settings', [
            'settings' => ['email_smtp_password' => '********'],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'settings-masked'))->assertStatus(200);

        $this->assertContains('email_smtp_password', $masked->json('skipped_masked_secrets'));
        $this->assertSame('hunter2-secret', $this->settingValue('email_smtp_password'));

        $live = $this->patchJson('/api/v1/admin-mcp/system/settings', [
            'settings' => [
                'email_from_name' => 'Vendora BD',
                'email_smtp_password' => 'rotated-secret',
            ],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'settings-live'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false);

        $this->assertSame('Vendora BD', $this->settingValue('email_from_name'));
        $this->assertSame('rotated-secret', $this->settingValue('email_smtp_password'));
        $this->assertContains('email_from_name', $live->json('written'));

        // The audit row keeps the masked diff, never the secret itself.
        $audit = DB::table('mcp_admin_audit_logs')
            ->where('target_type', 'settings')
            ->where('dry_run', 0)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('rotated-secret', (string) $audit->after_state);
        $this->assertStringContainsString('[REDACTED]', (string) $audit->after_state);
    }

    public function test_settings_that_decide_plugins_and_theme_are_protected(): void
    {
        $headers = $this->systemHeaders();

        foreach (['activated_plugins' => '["ecommerce"]', 'theme' => 'vendora'] as $key => $value) {
            $this->patchJson('/api/v1/admin-mcp/system/settings', [
                'settings' => [$key => $value],
                'dry_run' => false,
                'confirm_system_change' => true,
            ], $this->keyed($headers, 'protected-'.$key))
                ->assertStatus(409)
                ->assertJsonPath('code', 'protected_setting');
        }
    }

    public function test_settings_writes_check_the_botble_permission_of_each_group(): void
    {
        $actor = $this->makeAdminWithPermissions(['settings.index']);
        $headers = $this->authHeaders($this->tokenFor($actor, ['mcp:system', 'mcp:read', 'mcp:write']));

        $this->patchJson('/api/v1/admin-mcp/system/settings', [
            'settings' => ['email_from_name' => 'Nope'],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'settings-email-permission'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission');
    }

    public function test_appearance_theme_options_and_custom_code_round_trip(): void
    {
        $this->storeSetting('theme', 'martfury');

        $headers = $this->systemHeaders();

        $read = $this->getJson('/api/v1/admin-mcp/system/appearance/theme-options', $headers)->assertStatus(200);
        $prefix = (string) $read->json('prefix');

        $this->assertNotSame('', $prefix);

        $this->patchJson('/api/v1/admin-mcp/system/appearance/theme-options', [
            'options' => [
                'site_title' => 'Vendora Bangladesh',
                'payment_secret_key' => 'sk-live-123',
            ],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'theme-options-live'))->assertStatus(200);

        $this->assertSame('Vendora Bangladesh', $this->settingValue($prefix.'site_title'));
        $this->assertSame('sk-live-123', $this->settingValue($prefix.'payment_secret_key'));

        $masked = $this->getJson('/api/v1/admin-mcp/system/appearance/theme-options', $headers)->assertStatus(200);

        $this->assertSame('********', $masked->json('options.payment_secret_key.value'));
        $this->assertTrue($masked->json('options.payment_secret_key.is_secret'));
        $this->assertSame('Vendora Bangladesh', $masked->json('options.site_title.value'));
        $this->assertStringNotContainsString('sk-live-123', $masked->getContent());

        // Custom code: aliases are normalised, unknown keys are refused.
        $this->patchJson('/api/v1/admin-mcp/system/appearance/custom-code', [
            'code' => ['css' => 'body{color:red}', 'header_js' => 'console.log(1)'],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'custom-code-live'))->assertStatus(200);

        $this->assertSame('body{color:red}', $this->settingValue('custom_css'));
        $this->assertSame('console.log(1)', $this->settingValue('custom_header_js'));

        $this->patchJson('/api/v1/admin-mcp/system/appearance/custom-code', [
            'code' => ['unknown_code' => 'x'],
        ], $this->keyed($headers, 'custom-code-unknown'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_code_key');

        $code = $this->getJson('/api/v1/admin-mcp/system/appearance/custom-code', $headers)->assertStatus(200);

        $this->assertSame('body{color:red}', $code->json('code.custom_css.value'));
        $this->assertTrue($code->json('code.custom_css.is_set'));
    }

    public function test_menu_writes_replace_the_node_tree_and_locations(): void
    {
        $headers = $this->systemHeaders();

        $created = $this->postJson('/api/v1/admin-mcp/system/appearance/menus', [
            'name' => 'Main menu',
            'locations' => ['main-menu'],
            'items' => [
                ['title' => 'Home', 'url' => '/'],
                ['title' => 'Shop', 'url' => '/shop', 'children' => [
                    ['title' => 'All products', 'url' => '/shop/all'],
                ]],
            ],
            'dry_run' => false,
        ], $this->keyed($headers, 'menu-create'));

        $this->assertSame(200, $created->status(), $created->getContent());

        $menuId = (int) $created->json('data.id');
        $homeId = (int) $created->json('data.items.0.id');

        $this->assertGreaterThan(0, $menuId);
        $this->assertSame(2, count($created->json('data.items')));
        $this->assertSame(3, DB::table('menu_nodes')->where('menu_id', $menuId)->count());
        $this->assertSame(1, DB::table('menu_locations')->where('menu_id', $menuId)->count());

        $this->patchJson("/api/v1/admin-mcp/system/appearance/menus/{$menuId}", [
            'items' => [
                ['id' => $homeId, 'title' => 'Start', 'url' => '/'],
            ],
            'dry_run' => false,
        ], $this->keyed($headers, 'menu-update'))->assertStatus(200);

        $this->assertSame(1, DB::table('menu_nodes')->where('menu_id', $menuId)->count());
        $this->assertSame('Start', DB::table('menu_nodes')->where('id', $homeId)->value('title'));

        $this->deleteJson("/api/v1/admin-mcp/system/appearance/menus/{$menuId}", [
            'dry_run' => false,
        ], $this->keyed($headers, 'menu-delete-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson("/api/v1/admin-mcp/system/appearance/menus/{$menuId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'menu-delete'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('menus')->where('id', $menuId)->count());
        $this->assertSame(0, DB::table('menu_nodes')->where('menu_id', $menuId)->count());
    }

    public function test_widget_create_update_and_reorder(): void
    {
        $headers = $this->systemHeaders();

        $first = $this->postJson('/api/v1/admin-mcp/system/appearance/widgets', [
            'sidebar_id' => 'main-sidebar',
            'widget_id' => 'text',
            'data' => ['content' => 'Hello'],
            'dry_run' => false,
        ], $this->keyed($headers, 'widget-first'))->assertStatus(200);

        $second = $this->postJson('/api/v1/admin-mcp/system/appearance/widgets', [
            'sidebar_id' => 'main-sidebar',
            'widget_id' => 'recent-posts',
            'data' => ['limit' => 5],
            'dry_run' => false,
        ], $this->keyed($headers, 'widget-second'))->assertStatus(200);

        $firstId = (int) $first->json('data.id');
        $secondId = (int) $second->json('data.id');

        $this->assertSame(0, (int) DB::table('widgets')->where('id', $firstId)->value('position'));
        $this->assertSame(1, (int) DB::table('widgets')->where('id', $secondId)->value('position'));

        $this->patchJson('/api/v1/admin-mcp/system/appearance/widgets/reorder', [
            'order' => [$secondId, $firstId],
            'dry_run' => false,
        ], $this->keyed($headers, 'widget-reorder'))->assertStatus(200);

        $this->assertSame(0, (int) DB::table('widgets')->where('id', $secondId)->value('position'));
        $this->assertSame(1, (int) DB::table('widgets')->where('id', $firstId)->value('position'));

        $this->patchJson("/api/v1/admin-mcp/system/appearance/widgets/{$firstId}", [
            'data' => ['content' => 'Updated'],
            'dry_run' => false,
        ], $this->keyed($headers, 'widget-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.data.content', 'Updated');

        $list = $this->getJson('/api/v1/admin-mcp/system/appearance/widgets', $headers)->assertStatus(200);

        $this->assertSame(2, $list->json('count'));
    }

    public function test_plugins_listing_marks_this_plugin_and_blocks_self_deactivation(): void
    {
        $headers = $this->systemHeaders();

        $list = $this->getJson('/api/v1/admin-mcp/system/plugins', $headers)->assertStatus(200);

        $this->assertContains('mcp-admin-api', $list->json('protected_aliases'));
        $this->assertContains('mcp-admin-api', array_column((array) $list->json('plugins'), 'alias'));

        $this->postJson('/api/v1/admin-mcp/system/plugins/mcp-admin-api/deactivate', [
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'plugin-self'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'self_lockout_blocked');

        $this->postJson('/api/v1/admin-mcp/system/plugins/not-a-plugin/activate', [
            'dry_run' => false,
        ], $this->keyed($headers, 'plugin-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'plugin_not_found');
    }

    public function test_plugin_routes_accept_dotted_aliases_but_reject_path_traversal(): void
    {
        $headers = $this->systemHeaders();

        // A dotted alias must reach the controller instead of falling through to
        // the router's generic 404: a versioned folder such as
        // fob-plugin-manager-1.0.1 has to be deactivatable from the API.
        $this->postJson('/api/v1/admin-mcp/system/plugins/fob-plugin-manager-1.0.1/activate', [
            'dry_run' => true,
        ], $this->keyed($headers, 'plugin-dotted'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.alias', 'fob-plugin-manager-1.0.1')
            ->assertJsonPath('data.active', true);

        $this->postJson('/api/v1/admin-mcp/system/plugins/some-plugin-2.0.5/deactivate', [
            'dry_run' => true,
        ], $this->keyed($headers, 'plugin-dotted-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'plugin_not_found');

        // `..` stays unroutable, so no plugin route can be asked to walk outside
        // the plugins directory.
        $traversal = $this->postJson('/api/v1/admin-mcp/system/plugins/../deactivate', [
            'dry_run' => true,
        ], $this->keyed($headers, 'plugin-traversal'));

        $traversal->assertStatus(404);
        $this->assertNotSame('plugin_not_found', $traversal->json('code'));
    }

    public function test_maintenance_mode_keeps_the_admin_api_reachable(): void
    {
        $headers = $this->systemHeaders();

        $enabled = $this->postJson('/api/v1/admin-mcp/system/maintenance/enable', [
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'maintenance-enable'))->assertStatus(200);

        $this->assertTrue((bool) $enabled->json('data.is_down'));
        $this->assertNotSame('', (string) $enabled->json('data.secret'));
        $this->assertTrue(is_file(storage_path('framework/down')));

        // This GET is the anti-lockout proof: it still answers while the site is down.
        $this->getJson('/api/v1/admin-mcp/system/maintenance', $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.is_down', true);

        $this->getJson('/api/v1/admin-mcp/health', $headers)->assertStatus(200);

        $audit = DB::table('mcp_admin_audit_logs')
            ->where('target_type', 'maintenance')
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringNotContainsString((string) $enabled->json('data.secret'), (string) $audit->after_state);

        $disabled = $this->postJson('/api/v1/admin-mcp/system/maintenance/disable', [
            'dry_run' => false,
        ], $this->keyed($headers, 'maintenance-disable'))->assertStatus(200);

        $this->assertFalse((bool) $disabled->json('data.is_down'));
        $this->assertFalse(is_file(storage_path('framework/down')));
    }

    public function test_cache_clear_dry_run_validation_and_confirmation(): void
    {
        $headers = $this->systemHeaders();

        $this->postJson('/api/v1/admin-mcp/system/cache/clear', [
            'types' => ['application'],
        ], $this->keyed($headers, 'cache-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->postJson('/api/v1/admin-mcp/system/cache/clear', [
            'types' => ['nonsense'],
            'dry_run' => false,
        ], $this->keyed($headers, 'cache-invalid'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_cache_type');

        $this->postJson('/api/v1/admin-mcp/system/cache/clear', [
            'types' => ['application'],
            'dry_run' => false,
        ], $this->keyed($headers, 'cache-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->postJson('/api/v1/admin-mcp/system/cache/clear', [
            'types' => ['application'],
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'cache-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.cleared', true);
    }

    public function test_user_and_role_crud_round_trip(): void
    {
        $headers = $this->systemHeaders();

        $permissions = $this->getJson('/api/v1/admin-mcp/system/permissions', $headers)->assertStatus(200);
        $flag = (string) array_key_first((array) $permissions->json('permissions'));

        $this->assertNotSame('', $flag);

        $role = $this->postJson('/api/v1/admin-mcp/system/roles', [
            'name' => 'Editor',
            'description' => 'Content editor',
            'permissions' => [$flag => true],
            'dry_run' => false,
        ], $this->keyed($headers, 'role-create'))->assertStatus(200);

        $roleId = (int) $role->json('data.id');

        $this->assertGreaterThan(0, $roleId);
        $this->assertSame(1, DB::table('roles')->where('id', $roleId)->count());

        $this->postJson('/api/v1/admin-mcp/system/roles', [
            'name' => 'Broken role',
            'permissions' => ['not.a.real.flag' => true],
        ], $this->keyed($headers, 'role-unknown-flag'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'unknown_permissions');

        $user = $this->postJson('/api/v1/admin-mcp/system/users', [
            'email' => 'editor@example.com',
            'password' => 'secret-password',
            'first_name' => 'Ed',
            'last_name' => 'Itor',
            'roles' => [$roleId],
            'dry_run' => false,
        ], $this->keyed($headers, 'user-create'))->assertStatus(200);

        $userId = (int) $user->json('data.id');

        $this->assertGreaterThan(0, $userId);
        $this->assertArrayNotHasKey('password', $user->json('data'));
        $this->assertSame('editor@example.com', $user->json('data.email'));
        $this->assertSame(1, DB::table('role_users')->where('user_id', $userId)->count());

        $this->postJson('/api/v1/admin-mcp/system/users', [
            'email' => 'editor@example.com',
            'password' => 'secret-password',
        ], $this->keyed($headers, 'user-duplicate'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'email_taken');

        $this->patchJson("/api/v1/admin-mcp/system/users/{$userId}", [
            'phone' => '01700000000',
            'dry_run' => false,
        ], $this->keyed($headers, 'user-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.phone', '01700000000');

        $this->deleteJson("/api/v1/admin-mcp/system/users/{$userId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'user-delete'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('users')->where('id', $userId)->count());

        $this->deleteJson("/api/v1/admin-mcp/system/roles/{$roleId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'role-delete'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('roles')->where('id', $roleId)->count());
    }

    public function test_last_super_admin_self_account_and_current_token_are_protected(): void
    {
        $actor = $this->makeAdminWithPermissions([
            'users.index',
            'users.create',
            'users.edit',
            'users.destroy',
        ]);

        $headers = $this->authHeaders($this->tokenFor($actor, [
            'mcp:system',
            'mcp:read',
            'mcp:write',
            'mcp:delete',
        ]));

        $super = $this->makeAdmin(superUser: true);

        $this->deleteJson("/api/v1/admin-mcp/system/users/{$super->id}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'last-super-delete'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'last_super_admin_protected');

        $this->patchJson("/api/v1/admin-mcp/system/users/{$super->id}", [
            'super_user' => false,
            'dry_run' => false,
        ], $this->keyed($headers, 'last-super-demote'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'last_super_admin_protected');

        $this->assertSame(1, (int) DB::table('users')->where('id', $super->id)->value('super_user'));

        $this->deleteJson("/api/v1/admin-mcp/system/users/{$actor->id}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'self-delete'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'self_user_protected');

        $tokenId = (int) DB::table('personal_access_tokens')
            ->where('tokenable_id', $actor->id)
            ->orderByDesc('id')
            ->value('id');

        $this->deleteJson("/api/v1/admin-mcp/system/tokens/{$tokenId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'self-token'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'self_token_protected');

        $this->assertSame(1, DB::table('personal_access_tokens')->where('id', $tokenId)->count());
    }

    public function test_token_mint_is_confirmed_listed_and_never_logged(): void
    {
        $headers = $this->systemHeaders();
        $target = $this->makeAdminWithPermissions(['products.index']);

        $this->postJson('/api/v1/admin-mcp/system/tokens', [
            'user_id' => $target->id,
            'name' => 'catalog-client',
            'abilities' => ['mcp:read'],
            'days' => 30,
            'dry_run' => false,
        ], $this->keyed($headers, 'token-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $minted = $this->postJson('/api/v1/admin-mcp/system/tokens', [
            'user_id' => $target->id,
            'name' => 'catalog-client',
            'abilities' => ['mcp:read'],
            'days' => 30,
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'token-live'))->assertStatus(200);

        $plain = (string) $minted->json('data.token');

        $this->assertStringContainsString('|', $plain);
        $this->assertSame('[NOT LOGGED]', $minted->json('after.token'));

        $audit = DB::table('mcp_admin_audit_logs')
            ->where('target_type', 'token')
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($plain, (string) $audit->after_state);

        $list = $this->getJson('/api/v1/admin-mcp/system/tokens?admin_user_id='.$target->id, $headers)->assertStatus(200);

        $this->assertSame(1, $list->json('count'));
        $this->assertSame('catalog-client', $list->json('tokens.0.name'));

        $tokenId = (int) $minted->json('data.token_id');

        $this->deleteJson("/api/v1/admin-mcp/system/tokens/{$tokenId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'token-revoke'))
            ->assertStatus(200)
            ->assertJsonPath('data.revoked', true);

        $this->assertSame(0, DB::table('personal_access_tokens')->where('id', $tokenId)->count());
    }

    public function test_backup_plugin_absence_is_reported_instead_of_failing(): void
    {
        $headers = $this->systemHeaders();

        if (is_plugin_active('backup')) {
            $this->getJson('/api/v1/admin-mcp/system/backups', $headers)->assertStatus(200);

            return;
        }

        $this->getJson('/api/v1/admin-mcp/system/backups', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'backup_unavailable');
    }

    public function test_default_language_cannot_be_deleted(): void
    {
        $headers = $this->systemHeaders();

        $this->getJson('/api/v1/admin-mcp/system/languages', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'language_unavailable');

        $this->storeSetting('activated_plugins', ['ecommerce', 'marketplace', 'mcp-admin-api', 'language']);

        $created = $this->postJson('/api/v1/admin-mcp/system/languages', [
            'lang_name' => 'English',
            'lang_locale' => 'en',
            'lang_code' => 'en',
            'lang_is_default' => true,
            'dry_run' => false,
        ], $this->keyed($headers, 'language-create'))->assertStatus(200);

        $languageId = (int) $created->json('data.id');

        $this->assertGreaterThan(0, $languageId);
        $this->assertSame(1, (int) DB::table('languages')->where('lang_id', $languageId)->value('lang_is_default'));

        $this->postJson('/api/v1/admin-mcp/system/languages', [
            'lang_name' => 'Bangla',
            'lang_locale' => 'bn',
            'lang_code' => 'bn',
            'dry_run' => false,
        ], $this->keyed($headers, 'language-duplicate-locale'))->assertStatus(200);

        $this->deleteJson("/api/v1/admin-mcp/system/languages/{$languageId}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'language-delete-default'))
            ->assertStatus(409)
            ->assertJsonPath('code', 'default_language_protected');

        $this->assertSame(1, DB::table('languages')->where('lang_id', $languageId)->count());
    }

    public function test_test_email_previews_and_gates_the_live_send(): void
    {
        $headers = $this->systemHeaders();

        $this->postJson('/api/v1/admin-mcp/system/settings/email/test', [
            'email' => 'owner@example.com',
        ], $this->keyed($headers, 'test-email-dry-run'))
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.sent', false)
            ->assertJsonPath('data.email', 'owner@example.com');

        $this->postJson('/api/v1/admin-mcp/system/settings/email/test', [
            'email' => 'owner@example.com',
            'dry_run' => false,
        ], $this->keyed($headers, 'test-email-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->postJson('/api/v1/admin-mcp/system/settings/email/test', [
            'email' => 'not-an-email',
        ], $this->keyed($headers, 'test-email-validation'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/v1/admin-mcp/system/settings/email/test', [
            'email' => 'owner@example.com',
        ], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');
    }

    public function test_test_email_requires_the_email_settings_permission(): void
    {
        $admin = $this->makeAdminWithPermissions(['settings.email' => false]);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:system', 'mcp:write']));

        $this->postJson('/api/v1/admin-mcp/system/settings/email/test', [
            'email' => 'owner@example.com',
        ], $this->keyed($headers, 'test-email-permission'))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'settings.email');
    }
}

<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class NotificationApiTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    protected function headers(?array $abilities = null): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, $abilities ?? ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    /**
     * @return array<string, string>
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function notification(array $overrides = []): int
    {
        return (int) DB::table('admin_notifications')->insertGetId(array_merge([
            'title' => 'New order',
            'description' => 'Order #1001 was placed.',
            'action_label' => 'View',
            'action_url' => '/admin/ecommerce/orders/edit/1001',
            'permission' => null,
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_list_and_count_follow_the_admin_permission_filter(): void
    {
        $this->notification();
        $this->notification([
            'title' => 'Restricted',
            'permission' => 'products.index',
            'created_at' => now()->addMinute(),
        ]);

        $headers = $this->headers();

        $list = $this->getJson('/api/v1/admin-mcp/notifications', $headers)->assertStatus(200);

        $this->assertSame(2, $list->json('meta.total'));
        $this->assertSame(2, $list->json('unread_count'));
        $this->assertSame('Restricted', $list->json('data.0.title'));
        $this->assertFalse($list->json('data.0.is_read'));

        $this->getJson('/api/v1/admin-mcp/notifications/count-unread', $headers)
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 2);
    }

    public function test_a_non_super_admin_sees_only_notifications_they_may_access(): void
    {
        $this->notification();
        $this->notification([
            'title' => 'Restricted',
            'permission' => 'products.index',
            'created_at' => now()->addMinute(),
        ]);

        $admin = $this->makeAdmin(superUser: false);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read']));

        $visible = $this->getJson('/api/v1/admin-mcp/notifications', $headers)->assertStatus(200);

        $this->assertSame(1, $visible->json('meta.total'));
        $this->assertSame('New order', $visible->json('data.0.title'));
        $this->assertSame(1, $visible->json('unread_count'));
    }

    public function test_read_marks_one_row_and_read_all_marks_the_inbox(): void
    {
        $first = $this->notification();
        $this->notification();
        $headers = $this->headers();

        $read = $this->postJson("/api/v1/admin-mcp/notifications/{$first}/read", [], $this->keyed($headers, 'notif-read'))
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        $this->assertNotNull($read->json('data.read_at'));
        $this->assertSame(1, DB::table('admin_notifications')->whereNotNull('read_at')->count());

        $this->postJson('/api/v1/admin-mcp/notifications/read-all', [], $this->keyed($headers, 'notif-read-all'))
            ->assertStatus(200)
            ->assertJsonPath('data.marked_read', 1)
            ->assertJsonPath('data.unread_count', 0);

        $this->assertSame(0, DB::table('admin_notifications')->whereNull('read_at')->count());

        $this->getJson('/api/v1/admin-mcp/notifications/count-unread', $headers)
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_delete_is_dry_by_default_and_needs_confirmation(): void
    {
        $id = $this->notification();
        $headers = $this->headers();

        $this->deleteJson("/api/v1/admin-mcp/notifications/{$id}", [], $this->keyed($headers, 'notif-delete-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.deleted', false);

        $this->assertSame(1, DB::table('admin_notifications')->where('id', $id)->count());

        $this->deleteJson("/api/v1/admin-mcp/notifications/{$id}", ['dry_run' => false], $this->keyed($headers, 'notif-delete-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('admin_notifications')->where('id', $id)->count());

        $this->deleteJson("/api/v1/admin-mcp/notifications/{$id}", [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'notif-delete'))->assertStatus(200)->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('admin_notifications')->where('id', $id)->count());
    }

    public function test_delete_all_clears_only_visible_rows_and_is_confirmed(): void
    {
        $this->notification();
        $this->notification(['permission' => 'products.index']);

        $admin = $this->makeAdmin(superUser: false);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));

        $this->deleteJson('/api/v1/admin-mcp/notifications', [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'notif-delete-all'))->assertStatus(200)->assertJsonPath('data.deleted', 1);

        // The restricted row belongs to a permission this admin does not hold.
        $this->assertSame(1, DB::table('admin_notifications')->count());
        $this->assertSame('products.index', DB::table('admin_notifications')->value('permission'));
    }

    public function test_an_unknown_or_invisible_notification_is_a_404(): void
    {
        $restricted = $this->notification(['permission' => 'products.index']);

        $admin = $this->makeAdmin(superUser: false);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write']));

        $this->postJson("/api/v1/admin-mcp/notifications/{$restricted}/read", [], $this->keyed($headers, 'notif-foreign-read'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'notification_not_found');

        $this->assertNull(DB::table('admin_notifications')->where('id', $restricted)->value('read_at'));

        $this->postJson('/api/v1/admin-mcp/notifications/999999/read', [], $this->keyed($this->headers(), 'notif-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'notification_not_found');
    }
}

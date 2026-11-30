<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Ecommerce\Models\Customer;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

class VendorSpecificationTest extends TestCase
{
    public function test_a_group_can_be_created_listed_and_renamed(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $id = $this->postJson('/api/v1/vendor-mcp/specifications/groups', [
            'name' => 'Display',
            'description' => 'Screen details',
        ], $this->authHeaders($token))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Display')
            ->assertJsonPath('data.attributes_count', 0)
            ->json('data.id');

        // The row is owned by the vendor through the author columns, as in the
        // dashboard, so it is invisible to the admin catalogue and to other vendors.
        $row = DB::table('ec_specification_groups')->where('id', $id)->first();
        $this->assertSame((int) $vendor->getKey(), (int) $row->author_id);
        $this->assertSame(Customer::class, $row->author_type);

        $this->getJson('/api/v1/vendor-mcp/specifications/groups', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Display')
            ->assertJsonPath('data.meta.total', 1);

        $this->patchJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$id,
            ['name' => 'Screen'],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.name', 'Screen');

        $this->patchJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$id,
            [],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'nothing_to_update');
    }

    public function test_a_group_of_another_vendor_is_invisible_and_unwritable(): void
    {
        [$vendor] = $this->makeVendor();
        $foreignOwner = $this->makeCustomer();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $foreignGroupId = DB::table('ec_specification_groups')->insertGetId([
            'name' => 'Foreign group',
            'author_type' => Customer::class,
            'author_id' => $foreignOwner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $groupId = $this->postJson(
            '/api/v1/vendor-mcp/specifications/groups',
            ['name' => 'Own group'],
            $this->authHeaders($token)
        )->json('data.id');

        // Only the vendor's own group is listed, never the row owned by somebody else.
        $this->getJson('/api/v1/vendor-mcp/specifications/groups', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $groupId);

        $this->patchJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$foreignGroupId,
            ['name' => 'Stolen'],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'specification_group_not_found');

        $this->deleteJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$foreignGroupId.'?confirm_delete=1',
            [],
            $this->authHeaders($token)
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'specification_group_not_found');

        // Referencing a foreign group by id is refused instead of attaching it.
        $this->postJson('/api/v1/vendor-mcp/specifications/attributes', [
            'group_id' => $foreignGroupId,
            'name' => 'Colour',
            'type' => 'text',
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_group_id')
            ->assertJsonPath('group_id', $foreignGroupId);

        $this->assertSame('Foreign group', DB::table('ec_specification_groups')->where('id', $foreignGroupId)->value('name'));
        $this->assertSame(0, DB::table('ec_specification_attributes')->count());
    }

    public function test_a_select_attribute_needs_options_and_stores_them_with_ids(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $groupId = $this->postJson(
            '/api/v1/vendor-mcp/specifications/groups',
            ['name' => 'Display'],
            $this->authHeaders($token)
        )->json('data.id');

        $this->postJson('/api/v1/vendor-mcp/specifications/attributes', [
            'group_id' => $groupId,
            'name' => 'Panel',
            'type' => 'select',
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'options_required')
            ->assertJsonPath('field', 'options');

        $attributeId = $this->postJson('/api/v1/vendor-mcp/specifications/attributes', [
            'group_id' => $groupId,
            'name' => 'Panel',
            'type' => 'select',
            'options' => ['IPS', 'OLED'],
        ], $this->authHeaders($token))
            ->assertCreated()
            ->assertJsonPath('data.type', 'select')
            ->assertJsonPath('data.requires_options', true)
            ->assertJsonPath('data.options.0.value', 'IPS')
            ->assertJsonPath('data.options.1.value', 'OLED')
            ->json('data.id');

        // An option without an id gets one generated, and both are stored as pairs.
        $stored = json_decode((string) DB::table('ec_specification_attributes')->where('id', $attributeId)->value('options'), true);
        $this->assertCount(2, $stored);
        $this->assertNotEmpty($stored[0]['id']);
        $this->assertSame('OLED', $stored[1]['value']);

        $this->patchJson(
            '/api/v1/vendor-mcp/specifications/attributes/'.$attributeId,
            ['type' => 'text', 'default_value' => 'IPS'],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.type', 'text')
            ->assertJsonPath('data.default_value', 'IPS')
            ->assertJsonPath('data.requires_options', false);

        $this->getJson(
            '/api/v1/vendor-mcp/specifications/attributes?group_id='.$groupId,
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.group_name', 'Display');
    }

    public function test_a_table_orders_only_groups_of_the_same_vendor(): void
    {
        [$vendor] = $this->makeVendor();
        $foreignOwner = $this->makeCustomer();

        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $first = $this->postJson(
            '/api/v1/vendor-mcp/specifications/groups',
            ['name' => 'Display'],
            $this->authHeaders($token)
        )->json('data.id');

        $second = $this->postJson(
            '/api/v1/vendor-mcp/specifications/groups',
            ['name' => 'Battery'],
            $this->authHeaders($token)
        )->json('data.id');

        $foreign = DB::table('ec_specification_groups')->insertGetId([
            'name' => 'Foreign',
            'author_type' => Customer::class,
            'author_id' => $foreignOwner->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tableId = $this->postJson('/api/v1/vendor-mcp/specifications/tables', [
            'name' => 'Phone specs',
            'groups' => [$first, $second],
            'order' => [$first => 1, $second => 0],
        ], $this->authHeaders($token))
            ->assertCreated()
            ->assertJsonPath('data.groups.0.id', $second)
            ->assertJsonPath('data.groups.1.id', $first)
            ->json('data.id');

        $this->postJson('/api/v1/vendor-mcp/specifications/tables', [
            'name' => 'Mixed',
            'groups' => [$first, $foreign],
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_group_ids')
            ->assertJsonPath('invalid_ids', [$foreign]);

        $this->patchJson(
            '/api/v1/vendor-mcp/specifications/tables/'.$tableId,
            ['groups' => [$second]],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data.groups');

        $this->deleteJson(
            '/api/v1/vendor-mcp/specifications/tables/'.$tableId,
            [],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(
            '/api/v1/vendor-mcp/specifications/tables/'.$tableId.'?confirm_delete=1',
            [],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        // The pivot rows go with the table instead of being left behind.
        $this->assertSame(0, DB::table('ec_specification_table_group')->count());
    }

    public function test_deleting_a_group_needs_confirmation_and_removes_its_attributes(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $groupId = $this->postJson(
            '/api/v1/vendor-mcp/specifications/groups',
            ['name' => 'Display'],
            $this->authHeaders($token)
        )->json('data.id');

        $this->postJson('/api/v1/vendor-mcp/specifications/attributes', [
            'group_id' => $groupId,
            'name' => 'Panel',
            'type' => 'text',
        ], $this->authHeaders($token))->assertCreated();

        $this->deleteJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$groupId,
            [],
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson(
            '/api/v1/vendor-mcp/specifications/groups/'.$groupId.'?confirm_delete=1',
            [],
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('data.deleted_attributes', 1);

        $this->assertSame(0, DB::table('ec_specification_groups')->count());
        $this->assertSame(0, DB::table('ec_specification_attributes')->count());
    }
}

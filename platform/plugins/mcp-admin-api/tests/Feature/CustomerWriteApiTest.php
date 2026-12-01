<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Notifications\ConfirmEmailNotification;
use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class CustomerWriteApiTest extends TestCase
{
    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    /**
     * One key per request: the cache is scoped per user and path, so a reused key
     * would replay the earlier response.
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function customerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nadia Rahman',
            'email' => 'nadia'.uniqid().'@example.com',
            'phone' => '01711111111',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'private_notes' => 'Prefers phone calls',
            'dry_run' => false,
        ], $overrides);
    }

    protected function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nadia Rahman',
            'email' => 'nadia@example.com',
            'phone' => '01711111111',
            'country' => 'US',
            'state' => 'California',
            'city' => 'Los Angeles',
            'address' => '12 Sunset Boulevard',
            'zip_code' => '90001',
        ], $overrides);
    }

    public function test_a_customer_create_needs_the_botble_permission(): void
    {
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']);

        $this->postJson('/api/v1/admin-mcp/customers', $this->customerPayload(['dry_run' => false]), $this->keyed($this->authHeaders($token), 'cust-perm'))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'customers.create');

        $this->assertSame(0, DB::table('ec_customers')->count());
    }

    public function test_customer_writes_need_the_write_ability_and_an_idempotency_key(): void
    {
        $admin = $this->makeAdmin(superUser: true);

        $readOnly = $this->tokenFor($admin, ['mcp:read']);

        $this->postJson('/api/v1/admin-mcp/customers', $this->customerPayload(), array_merge(
            $this->authHeaders($readOnly),
            ['Idempotency-Key' => 'read-only-'.uniqid()]
        ))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability')
            ->assertJsonPath('required_ability', 'mcp:write');

        // The auth guard remembers the first token's user for the rest of the test.
        $this->app['auth']->forgetGuards();

        $writer = $this->tokenFor($admin, ['mcp:read', 'mcp:write']);

        $this->postJson('/api/v1/admin-mcp/customers', $this->customerPayload(), $this->authHeaders($writer))
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, DB::table('ec_customers')->count());
    }

    public function test_a_customer_create_dry_run_writes_nothing(): void
    {
        $this->postJson('/api/v1/admin-mcp/customers', $this->customerPayload(['dry_run' => true]), $this->keyed($this->adminHeaders(), 'cust-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.name', 'Nadia Rahman')
            ->assertJsonPath('after.password', '***');

        $this->assertSame(0, DB::table('ec_customers')->count());
    }

    public function test_a_customer_create_hashes_the_password_and_marks_it_verified(): void
    {
        $payload = $this->customerPayload(['dob' => '1994-05-04']);

        $response = $this->postJson('/api/v1/admin-mcp/customers', $payload, $this->keyed($this->adminHeaders(), 'cust-live'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false)
            ->assertJsonPath('data.name', 'Nadia Rahman')
            ->assertJsonPath('data.dob', '1994-05-04')
            ->assertJsonPath('data.status', 'activated');

        $id = (int) $response->json('data.id');
        $row = DB::table('ec_customers')->find($id);

        $this->assertNotNull($row);
        $this->assertNotSame('secret123', $row->password);
        $this->assertTrue(Hash::check('secret123', $row->password));
        $this->assertNotNull($row->confirmed_at);
        $this->assertSame('Prefers phone calls', $row->private_notes);
    }

    public function test_a_customer_create_without_a_password_is_refused(): void
    {
        $payload = $this->customerPayload();
        unset($payload['password'], $payload['password_confirmation']);

        $this->postJson('/api/v1/admin-mcp/customers', $payload, $this->keyed($this->adminHeaders(), 'cust-nopass'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'password_required');

        $this->assertSame(0, DB::table('ec_customers')->count());
    }

    public function test_a_customer_update_changes_fields_and_can_reset_the_password(): void
    {
        $customer = $this->makeCustomer();

        $this->patchJson('/api/v1/admin-mcp/customers/'.$customer->id, [
            'name' => 'Renamed Customer',
            'is_change_password' => true,
            'password' => 'newsecret1',
            'password_confirmation' => 'newsecret1',
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'cust-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Renamed Customer');

        $row = DB::table('ec_customers')->find($customer->id);

        $this->assertSame('Renamed Customer', $row->name);
        $this->assertTrue(Hash::check('newsecret1', $row->password));
    }

    public function test_a_customer_update_cannot_take_an_email_that_belongs_to_someone_else(): void
    {
        $first = $this->makeCustomer();
        $second = $this->makeCustomer();

        $this->patchJson('/api/v1/admin-mcp/customers/'.$second->id, [
            'email' => $first->email,
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'cust-dup-email'))
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    public function test_the_email_action_updates_only_the_address(): void
    {
        $customer = $this->makeCustomer();

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/email', [
            'email' => 'moved'.uniqid().'@example.com',
            'dry_run' => false,
        ], $this->keyed($this->adminHeaders(), 'cust-email'))
            ->assertStatus(200)
            ->assertJsonPath('data.id', $customer->id);

        $this->assertStringContainsString('moved', (string) DB::table('ec_customers')->where('id', $customer->id)->value('email'));
    }

    public function test_a_customer_delete_needs_confirmation_and_removes_dependent_rows(): void
    {
        $customer = $this->makeCustomer();

        DB::table('ec_customer_addresses')->insert([
            'name' => 'Old address',
            'address' => '1 Somewhere',
            'customer_id' => $customer->id,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->adminHeaders();

        $this->deleteJson('/api/v1/admin-mcp/customers/'.$customer->id, ['dry_run' => false], $this->keyed($headers, 'cust-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/customers/'.$customer->id, [], $this->keyed($headers, 'cust-del-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->assertSame(1, DB::table('ec_customers')->where('id', $customer->id)->count());

        $this->deleteJson('/api/v1/admin-mcp/customers/'.$customer->id, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'cust-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_customers')->where('id', $customer->id)->count());
        $this->assertSame(0, DB::table('ec_customer_addresses')->where('customer_id', $customer->id)->count());
    }

    public function test_verify_email_dry_run_writes_nothing_and_a_live_call_confirms_the_account(): void
    {
        $customer = $this->makeCustomer();

        $this->assertNull(DB::table('ec_customers')->where('id', $customer->id)->value('confirmed_at'));

        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/verify-email', ['dry_run' => true], $this->keyed($headers, 'verify-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true);

        $this->assertNull(DB::table('ec_customers')->where('id', $customer->id)->value('confirmed_at'));

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/verify-email', ['dry_run' => false], $this->keyed($headers, 'verify-live'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', false);

        $this->assertNotNull(DB::table('ec_customers')->where('id', $customer->id)->value('confirmed_at'));

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/verify-email', ['dry_run' => false], $this->keyed($headers, 'verify-again'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'email_already_verified');
    }

    public function test_resending_the_verification_email_needs_an_unverified_customer_and_only_sends_when_live(): void
    {
        Notification::fake();

        $customer = $this->makeCustomer();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/resend-verification-email', ['dry_run' => true], $this->keyed($headers, 'resend-dry'))
            ->assertStatus(200)
            ->assertJsonPath('data.email_would_be_sent_to', $customer->email);

        Notification::assertNothingSent();

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/resend-verification-email', ['dry_run' => false], $this->keyed($headers, 'resend-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.verification_email_queued', true);

        Notification::assertSentTo($customer, ConfirmEmailNotification::class);

        DB::table('ec_customers')->where('id', $customer->id)->update(['confirmed_at' => now()]);

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/resend-verification-email', ['dry_run' => false], $this->keyed($headers, 'resend-verified'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'email_already_verified');
    }

    public function test_addresses_list_create_and_only_one_default(): void
    {
        $customer = $this->makeCustomer();
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses', $this->addressPayload([
            'is_default' => true,
            'dry_run' => false,
        ]), $this->keyed($headers, 'addr-a'))
            ->assertStatus(200)
            ->assertJsonPath('data.is_default', 1);

        $second = $this->postJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses', $this->addressPayload([
            'address' => '99 Second Street',
            'is_default' => true,
            'dry_run' => false,
        ]), $this->keyed($headers, 'addr-b'))
            ->assertStatus(200);

        $secondId = (int) $second->json('data.id');

        $this->assertSame(1, DB::table('ec_customer_addresses')->where('customer_id', $customer->id)->where('is_default', 1)->count());
        $this->assertSame($secondId, (int) DB::table('ec_customer_addresses')->where('customer_id', $customer->id)->where('is_default', 1)->value('id'));

        $this->getJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses', $headers)
            ->assertStatus(200)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('data.0.id', $secondId);
    }

    public function test_an_address_update_and_delete_stay_inside_the_customer(): void
    {
        $customer = $this->makeCustomer();
        $other = $this->makeCustomer();

        $addressId = DB::table('ec_customer_addresses')->insertGetId([
            'name' => 'Old',
            'address' => '1 Somewhere',
            'customer_id' => $customer->id,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->adminHeaders();

        $this->patchJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses/'.$addressId, $this->addressPayload([
            'city' => 'San Diego',
            'dry_run' => false,
        ]), $this->keyed($headers, 'addr-update'))
            ->assertStatus(200)
            ->assertJsonPath('data.city', 'San Diego');

        // Another customer's id must not reach this address.
        $this->patchJson('/api/v1/admin-mcp/customers/'.$other->id.'/addresses/'.$addressId, $this->addressPayload([
            'dry_run' => false,
        ]), $this->keyed($headers, 'addr-foreign'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'address_not_found');

        $this->deleteJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses/'.$addressId, ['dry_run' => false], $this->keyed($headers, 'addr-del-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->deleteJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses/'.$addressId, [
            'dry_run' => false,
            'confirm_delete' => true,
        ], $this->keyed($headers, 'addr-del-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('ec_customer_addresses')->where('id', $addressId)->count());
    }

    public function test_the_address_list_requires_the_read_permission(): void
    {
        $customer = $this->makeCustomer();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/customers/'.$customer->id.'/addresses', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'customers.index');
    }
}

<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Marketplace\Models\Withdrawal;
use Botble\Marketplace\Repositories\Interfaces\WithdrawalInterface;
use Botble\McpAdminApi\Tests\Concerns\CreatesPanelSchema;
use Botble\McpAdminApi\Tests\Concerns\RegistersPanelNamespaces;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\PayPal\Services\Gateways\PayPalPaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

require_once __DIR__.'/../Concerns/CreatesPanelSchema.php';
require_once __DIR__.'/../Concerns/RegistersPanelNamespaces.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Workstreams D7, the media half of D8 and the marketplace half of D9: payment
 * paperwork, PayPal payouts, the media library, vendor profiles and the RFQ
 * tables.
 *
 * Every test asserts the row, the setting or the file the write leaves behind.
 * PayPal is stubbed; nothing calls a real gateway.
 */
class PanelCommerceApiTest extends TestCase
{
    use CreatesPanelSchema;
    use RegistersPanelNamespaces;

    protected const BASE = '/api/v1/admin-mcp/panel';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPanelSchema();
        $this->registerPanelNamespaces();

        $withdrawals = $this->createStub(WithdrawalInterface::class);
        $withdrawals->method('findById')->willReturnCallback(
            static fn ($id) => Withdrawal::query()->find($id)
        );
        $this->app->instance(WithdrawalInterface::class, $withdrawals);

        $payPal = $this->createStub(PayPalPaymentService::class);
        $payPal->method('getClient')->willThrowException(new RuntimeException('PayPal is not configured in the test kernel.'));
        $this->app->instance(PayPalPaymentService::class, $payPal);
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

    protected function makePaymentLog(string $method = 'stripe'): int
    {
        return (int) DB::table('payment_logs')->insertGetId([
            'payment_method' => $method,
            'request' => json_encode(['amount' => 10]),
            'response' => json_encode(['ok' => true]),
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makePayment(array $overrides = []): int
    {
        return (int) DB::table('payments')->insertGetId(array_merge([
            'amount' => 50,
            'currency' => 'USD',
            'payment_channel' => 'stripe',
            'charge_id' => 'ch_'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeWithdrawal(array $overrides = []): int
    {
        return (int) DB::table('mp_customer_withdrawals')->insertGetId(array_merge([
            'customer_id' => 1,
            'amount' => 25,
            'currency' => 'USD',
            'payment_channel' => 'paypal',
            'bank_info' => json_encode(['paypal_id' => 'vendor@example.com']),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeStore(): array
    {
        $customer = $this->makeCustomer();

        $storeId = (int) DB::table('mp_stores')->insertGetId([
            'name' => 'Vendor '.uniqid(),
            'customer_id' => $customer->getKey(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$storeId, (int) $customer->getKey()];
    }

    // ------------------------------------------------------------------ D7

    public function test_payment_logs_are_listed_filtered_and_read(): void
    {
        $stripe = $this->makePaymentLog('stripe');
        $this->makePaymentLog('cod');

        $headers = $this->headers();

        $this->getJson(self::BASE.'/payments/logs', $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);

        $this->getJson(self::BASE.'/payments/logs?payment_method=stripe', $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.logs.0.id', $stripe);

        $this->getJson(self::BASE.'/payments/logs/'.$stripe, $headers)
            ->assertOk()
            ->assertJsonPath('data.log.id', $stripe);

        $this->getJson(self::BASE.'/payments/logs/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'payment_log_not_found');
    }

    public function test_payment_log_delete_is_gated_and_removes_the_row(): void
    {
        $id = $this->makePaymentLog();
        $headers = $this->headers();

        $this->deleteJson(self::BASE.'/payments/logs/'.$id, ['dry_run' => false], $this->keyed($headers, 'log'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('payment_logs')->where('id', $id)->count());

        $this->deleteJson(
            self::BASE.'/payments/logs/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'log')
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('payment_logs')->where('id', $id)->count());
    }

    public function test_transactions_are_listed_with_their_refunds(): void
    {
        $paymentId = $this->makePayment([
            'metadata' => json_encode(['refunds' => [['_refund_id' => 're_1', 'amount' => 5]]]),
        ]);

        $headers = $this->headers();

        $this->getJson(self::BASE.'/payments/transactions', $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1);

        $this->getJson(self::BASE.'/payments/transactions/'.$paymentId, $headers)
            ->assertOk()
            ->assertJsonPath('data.transaction.id', $paymentId)
            ->assertJsonPath('data.refunds.0._refund_id', 're_1');

        $this->getJson(self::BASE.'/payments/transactions/'.$paymentId.'/refund-detail/re_1', $headers)
            ->assertOk()
            ->assertJsonPath('data.refund._refund_id', 're_1');

        $this->getJson(self::BASE.'/payments/transactions/'.$paymentId.'/refund-detail/re_missing', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'refund_not_found');
    }

    public function test_payment_status_change_is_gated_and_persisted(): void
    {
        $paymentId = $this->makePayment();
        $headers = $this->headers();

        $this->patchJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['status' => 'nonsense'],
            $this->keyed($headers, 'payment')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_payment_status');

        $this->patchJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['status' => 'completed'],
            $this->keyed($headers, 'payment')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame('pending', DB::table('payments')->where('id', $paymentId)->value('status'));

        $this->patchJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['status' => 'completed', 'dry_run' => false],
            $this->keyed($headers, 'payment')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->patchJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['status' => 'completed', 'dry_run' => false, 'confirm_financial_action' => true],
            $this->keyed($headers, 'payment')
        )
            ->assertOk()
            ->assertJsonPath('after.status', 'completed');

        $this->assertSame('completed', DB::table('payments')->where('id', $paymentId)->value('status'));
    }

    public function test_payment_delete_needs_both_flags(): void
    {
        $paymentId = $this->makePayment();
        $headers = $this->headers();

        $this->deleteJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'payment-delete')
        )->assertStatus(422);

        $this->assertSame(1, DB::table('payments')->where('id', $paymentId)->count());

        $this->deleteJson(
            self::BASE.'/payments/transactions/'.$paymentId,
            ['dry_run' => false, 'confirm_delete' => true, 'confirm_financial_action' => true],
            $this->keyed($headers, 'payment-delete')
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('payments')->where('id', $paymentId)->count());
    }

    public function test_payment_method_status_and_sort_order_write_the_settings(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/payments/methods/update-status',
            ['type' => 'cod', 'dry_run' => false],
            $this->keyed($headers, 'method')
        )
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        $this->assertSame('0', (string) setting('payment_cod_status'));

        $this->postJson(
            self::BASE.'/payments/methods/sort-order',
            ['order' => ['cod' => 2, 'bank_transfer' => 1], 'default_payment_method' => 'bank_transfer'],
            $this->keyed($headers, 'method')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/payments/methods/sort-order',
            ['order' => ['cod' => 2, 'bank_transfer' => 1], 'default_payment_method' => 'bank_transfer', 'dry_run' => false],
            $this->keyed($headers, 'method')
        )
            ->assertOk()
            ->assertJsonPath('after.payment_cod_sort_order', 2);

        $this->assertSame('2', (string) setting('payment_cod_sort_order'));
        $this->assertSame('bank_transfer', setting('default_payment_method'));
    }

    public function test_paypal_payout_is_gated_and_rejects_other_channels(): void
    {
        $paypal = $this->makeWithdrawal();
        $bank = $this->makeWithdrawal(['payment_channel' => 'bank_transfer']);
        $noAddress = $this->makeWithdrawal(['bank_info' => json_encode([])]);

        $headers = $this->headers();

        $this->postJson(self::BASE.'/paypal-payout/'.$bank, [], $this->keyed($headers, 'payout'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'payout_method_not_accepted');

        $this->postJson(self::BASE.'/paypal-payout/'.$noAddress, [], $this->keyed($headers, 'payout'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'paypal_id_not_set');

        $this->postJson(self::BASE.'/paypal-payout/'.$paypal, [], $this->keyed($headers, 'payout'))
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.would_pay', 25);

        $this->postJson(
            self::BASE.'/paypal-payout/'.$paypal,
            ['dry_run' => false],
            $this->keyed($headers, 'payout')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertSame('pending', DB::table('mp_customer_withdrawals')->where('id', $paypal)->value('status'));
    }

    public function test_paypal_payout_lookup_reports_a_gateway_failure(): void
    {
        $this->getJson(self::BASE.'/paypal-payout/BATCH-1', $this->headers())
            ->assertStatus(502)
            ->assertJsonPath('code', 'payout_lookup_failed');
    }

    // ------------------------------------------------------------------ D8 media

    public function test_media_upload_defaults_to_a_dry_run_and_validates_the_payload(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/media/files/upload',
            ['file_name' => 'hello.txt', 'content' => base64_encode('hello')],
            $this->keyed($headers, 'media')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.bytes', 5);

        $this->assertSame(
            0,
            DB::table('media_files')->where('name', 'hello.txt')->count()
        );

        $this->postJson(
            self::BASE.'/media/files/upload',
            ['file_name' => 'broken.txt', 'content' => 'not base64 at all!!'],
            $this->keyed($headers, 'media')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_base64');

        $this->postJson(
            self::BASE.'/media/files/upload',
            ['file_name' => 'huge.bin', 'content' => base64_encode(str_repeat('a', 10485761))],
            $this->keyed($headers, 'media')
        )
            ->assertStatus(413)
            ->assertJsonPath('code', 'file_too_large');
    }

    public function test_media_editor_upload_and_remote_url_download_are_dry_runs_first(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/media/files/upload-from-editor',
            ['name' => 'editor.png', 'content' => base64_encode('png-bytes')],
            $this->keyed($headers, 'editor')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.name', 'editor.png');

        $this->postJson(
            self::BASE.'/media/files/download-url',
            ['url' => 'https://cdn.example.test/picture.png'],
            $this->keyed($headers, 'url')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.url', 'https://cdn.example.test/picture.png');

        $this->postJson(
            self::BASE.'/media/files/download-url',
            ['url' => 'not-a-url'],
            $this->keyed($headers, 'url')
        )->assertStatus(422);
    }

    public function test_media_folder_creation_writes_a_folder_row(): void
    {
        $headers = $this->headers();
        $name = 'Test-folder-'.uniqid();

        $this->postJson(
            self::BASE.'/media/folders/create',
            ['name' => $name],
            $this->keyed($headers, 'folder')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('media_folders')->where('name', $name)->count());

        $response = $this->postJson(
            self::BASE.'/media/folders/create',
            ['name' => $name, 'dry_run' => false],
            $this->keyed($headers, 'folder')
        )->assertOk();

        $this->assertSame(
            1,
            DB::table('media_folders')->where('id', $response->json('data.id'))->count()
        );
    }

    public function test_media_download_refuses_a_folder_and_returns_file_bytes(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/media/download',
            ['selected' => [['id' => 1, 'is_folder' => true]]],
            $this->keyed($headers, 'download')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'folder_download_not_supported');

        $relative = 'media-download-'.uniqid().'.txt';
        Storage::disk('public')->put($relative, 'file-bytes');

        $fileId = (int) DB::table('media_files')->insertGetId([
            'name' => basename($relative),
            'url' => $relative,
            'size' => 10,
            'user_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $response = $this->postJson(
                self::BASE.'/media/download',
                ['selected' => [['id' => $fileId, 'is_folder' => false]]],
                $this->keyed($headers, 'download')
            )->assertOk();

            $this->assertSame('file-bytes', base64_decode((string) $response->json('data.content')));
        } finally {
            Storage::disk('public')->delete($relative);
        }
    }

    public function test_media_global_action_defaults_to_dry_run_and_gates_a_permanent_delete(): void
    {
        $fileId = (int) DB::table('media_files')->insertGetId([
            'name' => 'trash-me.txt',
            'url' => 'media-download-trash.txt',
            'size' => 1,
            'user_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/media/global-actions',
            ['action' => 'trash', 'selected' => [['id' => $fileId, 'is_folder' => false]]],
            $this->keyed($headers, 'media-action')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertNull(DB::table('media_files')->where('id', $fileId)->value('deleted_at'));

        $this->postJson(
            self::BASE.'/media/global-actions',
            ['action' => 'destroy', 'selected' => [['id' => $fileId, 'is_folder' => false]], 'dry_run' => false],
            $this->keyed($headers, 'media-action')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('media_files')->where('id', $fileId)->count());
    }

    public function test_folder_permissions_are_granted_listed_and_revoked(): void
    {
        $admin = $this->makeAdmin(superUser: true);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
        $folderId = 424242;

        $this->postJson(
            self::BASE.'/media/folder-permissions/'.$folderId,
            ['user_id' => $admin->getKey(), 'permission' => 'upload'],
            $this->keyed($headers, 'perm')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('media_folder_permissions')->where('folder_id', $folderId)->count());

        $this->postJson(
            self::BASE.'/media/folder-permissions/'.$folderId,
            ['user_id' => $admin->getKey(), 'permission' => 'upload', 'dry_run' => false],
            $this->keyed($headers, 'perm')
        )->assertOk();

        $this->assertSame(
            1,
            DB::table('media_folder_permissions')->where('folder_id', $folderId)->where('user_id', $admin->getKey())->count()
        );

        $this->getJson(self::BASE.'/media/folder-permissions/'.$folderId, $headers)
            ->assertOk()
            ->assertJsonPath('data.permissions.0.user_id', $admin->getKey())
            ->assertJsonPath('data.permissions.0.permission', 'upload');

        $this->deleteJson(
            self::BASE.'/media/folder-permissions/'.$folderId.'/'.$admin->getKey(),
            ['dry_run' => false],
            $this->keyed($headers, 'perm')
        )->assertOk();

        $this->assertSame(0, DB::table('media_folder_permissions')->where('folder_id', $folderId)->count());
    }

    // ------------------------------------------------------------------ D9 marketplace

    public function test_vendor_payout_and_tax_profiles_are_written(): void
    {
        [$storeId, $customerId] = $this->makeStore();
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/marketplaces/stores/'.$storeId.'/payout-info',
            ['vendor_info' => ['not_a_field' => 'x']],
            $this->keyed($headers, 'vendor')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_writable_fields');

        $this->postJson(
            self::BASE.'/marketplaces/stores/'.$storeId.'/payout-info',
            ['vendor_info' => ['bank_info' => ['bank_name' => 'BRAC']]],
            $this->keyed($headers, 'vendor')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertSame(0, DB::table('mp_vendor_info')->where('customer_id', $customerId)->count());

        $this->postJson(
            self::BASE.'/marketplaces/stores/'.$storeId.'/payout-info',
            ['vendor_info' => ['bank_info' => ['bank_name' => 'BRAC']], 'dry_run' => false],
            $this->keyed($headers, 'vendor')
        )->assertOk();

        $info = DB::table('mp_vendor_info')->where('customer_id', $customerId)->first();
        $this->assertNotNull($info);
        $this->assertSame('BRAC', json_decode((string) $info->bank_info, true)['bank_name']);

        $this->postJson(
            self::BASE.'/marketplaces/stores/'.$storeId.'/tax-info',
            ['vendor_info' => ['tax_info' => ['vat' => '123']], 'dry_run' => false],
            $this->keyed($headers, 'vendor')
        )->assertOk();

        $this->assertSame(
            '123',
            json_decode((string) DB::table('mp_vendor_info')->where('customer_id', $customerId)->value('tax_info'), true)['vat']
        );

        $this->postJson(
            self::BASE.'/marketplaces/stores/999999/payout-info',
            ['vendor_info' => ['bank_info' => []]],
            $this->keyed($headers, 'vendor')
        )->assertStatus(404);
    }

    public function test_vendor_subscription_delete_is_gated_and_removes_the_row(): void
    {
        $id = (int) DB::table('mp_vendor_subscriptions')->insertGetId([
            'customer_id' => 1,
            'amount' => 10,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->deleteJson(
            self::BASE.'/marketplaces/vendor-subscriptions/'.$id,
            ['dry_run' => false],
            $this->keyed($headers, 'subscription')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('mp_vendor_subscriptions')->where('id', $id)->count());

        $this->deleteJson(
            self::BASE.'/marketplaces/vendor-subscriptions/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'subscription')
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('mp_vendor_subscriptions')->where('id', $id)->count());
    }

    public function test_withdrawal_delete_is_gated_and_removes_the_row(): void
    {
        $id = $this->makeWithdrawal();
        $headers = $this->headers();

        $this->deleteJson(
            self::BASE.'/marketplaces/withdrawals/'.$id,
            ['dry_run' => false],
            $this->keyed($headers, 'withdrawal')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');

        $this->assertSame(1, DB::table('mp_customer_withdrawals')->where('id', $id)->count());

        $this->deleteJson(
            self::BASE.'/marketplaces/withdrawals/'.$id,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'withdrawal')
        )
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSame(0, DB::table('mp_customer_withdrawals')->where('id', $id)->count());
    }

    public function test_marketplace_invoices_are_only_issued_for_real_and_completed_records(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/marketplaces/vendor-subscriptions/invoices/999999', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'invoice_not_found');

        $pending = $this->makeWithdrawal(['status' => 'pending']);

        $this->getJson(self::BASE.'/marketplaces/withdrawals/'.$pending.'/invoice', $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'withdrawal_not_completed');

        $this->getJson(self::BASE.'/marketplaces/withdrawals/999999/invoice', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'withdrawal_not_found');
    }

    // ------------------------------------------------------------------ D9 quotes

    public function test_rfq_board_and_quotes_are_listed(): void
    {
        $rfqId = (int) DB::table('rfqs')->insertGetId([
            'reference_number' => 'RFQ-'.uniqid(),
            'title' => 'Steel sheets',
            'customer_id' => 1,
            'quantity' => 100,
            'currency' => 'BDT',
            'status' => 'published',
            'quote_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $storeId = (int) DB::table('mp_stores')->insertGetId([
            'name' => 'Vendor RFQ',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('rfq_quotes')->insert([
            'rfq_id' => $rfqId,
            'store_id' => $storeId,
            'unit_price' => 12.5,
            'total_price' => 1250,
            'currency' => 'BDT',
            'lead_time_days' => 7,
            'status' => 'submitted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $headers = $this->headers();

        $this->getJson(self::BASE.'/rfq', $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $rfqId);

        $this->getJson(self::BASE.'/rfq/quotes?rfq_id='.$rfqId, $headers)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.unit_price', 12.5)
            ->assertJsonPath('data.data.0.lead_time_days', 7);
    }
}

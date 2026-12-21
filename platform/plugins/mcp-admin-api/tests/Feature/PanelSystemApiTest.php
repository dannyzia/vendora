<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Backup\Supports\Backup;
use Botble\McpAdminApi\Tests\Concerns\CreatesPanelSchema;
use Botble\McpAdminApi\Tests\Concerns\RegistersPanelNamespaces;
use Botble\McpAdminApi\Tests\TestCase;
use Botble\Shippo\Shippo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Concerns/CreatesPanelSchema.php';
require_once __DIR__.'/../Concerns/RegistersPanelNamespaces.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Workstreams D3, D6 and the system half of D8: Shippo shipment screens, the
 * settings/backup/maintenance screens, themes, robots.txt, locales and
 * per-language content.
 *
 * Each test drives the HTTP surface the tool calls and asserts the row, the
 * setting, the file or the audit entry the write leaves behind. External
 * services (Shippo, Google, a webhook endpoint) are stubbed.
 */
class PanelSystemApiTest extends TestCase
{
    use CreatesPanelSchema;
    use RegistersPanelNamespaces;

    protected const BASE = '/api/v1/admin-mcp/panel';

    protected Shippo $shippo;

    protected string $robotsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPanelSchema();
        $this->registerPanelNamespaces();

        $this->shippo = $this->createStub(Shippo::class);
        $this->app->instance(Shippo::class, $this->shippo);

        $backup = $this->createStub(Backup::class);
        $backup->method('getBackupPath')->willReturnCallback(
            static fn (?string $folder = null): string => storage_path('app/backup'.($folder ? '/'.$folder : ''))
        );
        $this->app->instance(Backup::class, $backup);

        // The translation manager reads this group when the plugin is not booted.
        config(['plugins.translation.general' => ['exclude_groups' => []]]);

        $this->robotsPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'robots-'.uniqid().'.txt';

        if (function_exists('add_filter')) {
            add_filter(FILTER_ROBOTS_TXT_PATH, fn (): string => $this->robotsPath);
        }
    }

    protected function tearDown(): void
    {
        File::delete($this->robotsPath);

        parent::tearDown();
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

    protected function makeShipment(): int
    {
        $orderId = (int) DB::table('ec_orders')->insertGetId([
            'code' => 'ORD-'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'amount' => 100,
            'shipping_option' => null,
            'is_finished' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('ec_shipments')->insertGetId([
            'order_id' => $orderId,
            'status' => 'pending',
            'shipment_id' => 'shp_123',
            'rate_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ D3

    public function test_shippo_shipment_and_rates_read_the_remote_shipment(): void
    {
        $shipmentId = $this->makeShipment();

        $this->shippo->method('retrieveShipment')->willReturn([
            'object_id' => 'shp_123',
            'status' => 'SUCCESS',
            'rates' => [['object_id' => 'rate_1', 'amount' => '9.50']],
        ]);
        $this->shippo->method('sortRates')->willReturn([['object_id' => 'rate_1', 'amount' => '9.50']]);

        $headers = $this->headers();

        $this->getJson(self::BASE.'/shipments/shippo/'.$shipmentId, $headers)
            ->assertOk()
            ->assertJsonPath('data.shipment.id', $shipmentId)
            ->assertJsonPath('data.shipment.shipment_id', 'shp_123')
            ->assertJsonPath('data.shippo.object_id', 'shp_123');

        $this->getJson(self::BASE.'/shipments/shippo/'.$shipmentId.'/rates', $headers)
            ->assertOk()
            ->assertJsonPath('data.rates.0.object_id', 'rate_1');

        $this->getJson(self::BASE.'/shipments/shippo/987654', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'shipment_not_found');
    }

    public function test_shippo_rate_update_writes_the_shipment_and_the_order(): void
    {
        $shipmentId = $this->makeShipment();
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/shipments/shippo/'.$shipmentId.'/update-rate',
            ['shipping_option' => 'shippo:usps', 'rate_id' => 'rate_1'],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertNull(DB::table('ec_shipments')->where('id', $shipmentId)->value('rate_id'));

        $this->postJson(
            self::BASE.'/shipments/shippo/'.$shipmentId.'/update-rate',
            ['shipping_option' => 'shippo:usps', 'rate_id' => 'rate_1', 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('after.rate_id', 'rate_1');

        $this->assertSame('rate_1', DB::table('ec_shipments')->where('id', $shipmentId)->value('rate_id'));

        $orderId = (int) DB::table('ec_shipments')->where('id', $shipmentId)->value('order_id');
        $this->assertSame('shippo:usps', DB::table('ec_orders')->where('id', $orderId)->value('shipping_option'));

        $this->assertSame(
            1,
            DB::table('mcp_admin_audit_logs')
                ->where('target_type', 'shipment')
                ->where('target_id', $shipmentId)
                ->where('dry_run', false)
                ->count()
        );
    }

    public function test_shippo_label_purchase_is_gated_and_records_the_tracking(): void
    {
        $shipmentId = $this->makeShipment();
        DB::table('ec_shipments')->where('id', $shipmentId)->update(['rate_id' => 'rate_1']);

        $this->shippo->method('createTransaction')->willReturn([
            'status' => 'SUCCESS',
            'object_id' => 'trk_1',
            'tracking_number' => 'TRK-1',
            'label_url' => 'https://labels.example/1.pdf',
            'tracking_url_provider' => 'https://track.example/1',
        ]);

        $headers = $this->headers();

        $this->postJson(self::BASE.'/shipments/shippo/'.$shipmentId.'/transactions', [], $this->keyed($headers))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/shipments/shippo/'.$shipmentId.'/transactions',
            ['dry_run' => false],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'financial_confirmation_required');

        $this->assertNull(DB::table('ec_shipments')->where('id', $shipmentId)->value('tracking_id'));

        $this->postJson(
            self::BASE.'/shipments/shippo/'.$shipmentId.'/transactions',
            ['dry_run' => false, 'confirm_financial_action' => true],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('data.tracking_number', 'TRK-1');

        $this->assertSame('trk_1', DB::table('ec_shipments')->where('id', $shipmentId)->value('tracking_id'));
        $this->assertSame(1, DB::table('ec_shipment_histories')->where('shipment_id', $shipmentId)->count());
    }

    public function test_shippo_settings_refuse_api_keys_and_write_the_rest(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/shipments/shippo/settings',
            ['settings' => ['shipping_shippo_test_key' => 'shippo_test_abc'], 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'secret_setting_not_exposable')
            ->assertJsonPath('rejected_keys.0', 'shipping_shippo_test_key');

        $this->postJson(
            self::BASE.'/shipments/shippo/settings',
            ['settings' => ['shipping_shippo_sandbox' => '1', 'unrelated_key' => 'x']],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('data.ignored_keys.0', 'unrelated_key');

        $this->postJson(
            self::BASE.'/shipments/shippo/settings',
            ['settings' => ['shipping_shippo_sandbox' => '1'], 'dry_run' => false],
            $this->keyed($headers)
        )
            ->assertOk()
            ->assertJsonPath('after.shipping_shippo_sandbox', '1');

        $this->assertSame('1', setting('shipping_shippo_sandbox'));
    }

    public function test_shippo_log_view_rejects_a_non_log_name_and_reads_a_log(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/shipments/shippo/logs/secrets.txt', $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_log_file');

        $this->getJson(self::BASE.'/shipments/shippo/logs/missing.log', $headers)
            ->assertStatus(404)
            ->assertJsonPath('code', 'log_not_found');

        $name = 'shippo-test-'.uniqid().'.log';
        $path = storage_path('logs'.DIRECTORY_SEPARATOR.$name);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "line one\nline two");

        try {
            $this->getJson(self::BASE.'/shipments/shippo/logs/'.$name, $headers)
                ->assertOk()
                ->assertJsonPath('data.file', $name)
                ->assertJsonPath('data.content', "line one\nline two");
        } finally {
            File::delete($path);
        }
    }

    // ------------------------------------------------------------------ D6

    public function test_each_settings_group_writes_only_its_own_prefix(): void
    {
        $headers = $this->headers();

        foreach ([
            'optimize' => ['optimize_page_speed' => '1'],
            'permalink' => ['permalink_category' => 'category'],
            'sitemap' => ['sitemap_enabled' => '1'],
        ] as $group => $settings) {
            $this->patchJson(
                self::BASE.'/settings/'.$group,
                ['settings' => $settings + ['foreign_key' => 'nope'], 'dry_run' => false],
                $this->keyed($headers, $group)
            )
                ->assertOk()
                ->assertJsonPath('data.ignored_keys.0', 'foreign_key');

            foreach ($settings as $key => $value) {
                $this->assertSame($value, setting($key));
            }
        }

        $this->assertSame(
            3,
            DB::table('mcp_admin_audit_logs')->where('target_type', 'system_settings')->count()
        );
    }

    public function test_sitemap_key_file_and_generated_key(): void
    {
        $headers = $this->headers();
        $fileName = 'sitemap-key-'.uniqid().'.txt';

        try {
            $this->postJson(
                self::BASE.'/settings/sitemap/create-key-file',
                ['file_name' => $fileName, 'content' => 'google-site-verification=abc'],
                $this->keyed($headers, 'key-file')
            )
                ->assertOk()
                ->assertJsonPath('dry_run', true);

            $this->assertFileDoesNotExist(public_path($fileName));

            $this->postJson(
                self::BASE.'/settings/sitemap/create-key-file',
                ['file_name' => $fileName, 'content' => 'google-site-verification=abc', 'dry_run' => false],
                $this->keyed($headers, 'key-file')
            )
                ->assertOk()
                ->assertJsonPath('data.file', $fileName);

            $this->assertSame('google-site-verification=abc', File::get(public_path($fileName)));
            $this->assertSame($fileName, setting('sitemap_key_file'));
        } finally {
            File::delete(public_path($fileName));
        }

        $this->postJson(self::BASE.'/settings/sitemap/generate-key', ['dry_run' => false], $this->keyed($headers, 'gen-key'))
            ->assertOk()
            ->assertJsonPath('data.generated', true);

        $this->assertSame(48, strlen((string) setting('sitemap_key')));
    }

    public function test_sitemap_submission_is_gated_and_reports_google(): void
    {
        Http::fake(['www.google.com/*' => Http::response('', 200)]);

        $headers = $this->headers();

        $this->postJson(self::BASE.'/settings/sitemap/submit', ['url' => 'https://shop.test/sitemap.xml'], $this->keyed($headers, 'ping'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/settings/sitemap/submit',
            ['url' => 'https://shop.test/sitemap.xml', 'dry_run' => false],
            $this->keyed($headers, 'ping')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'send_confirmation_required');

        $this->postJson(
            self::BASE.'/settings/sitemap/submit',
            ['url' => 'https://shop.test/sitemap.xml', 'dry_run' => false, 'confirm_send' => true],
            $this->keyed($headers, 'ping')
        )
            ->assertOk()
            ->assertJsonPath('after.google_status', 200);

        Http::assertSentCount(1);
    }

    public function test_cleanup_reports_old_logs_and_runs_a_safe_live_pass(): void
    {
        $name = 'cleanup-test-'.uniqid().'.log';
        $path = storage_path('logs'.DIRECTORY_SEPARATOR.$name);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, 'old');
        touch($path, time() - (40 * 86400));

        $headers = $this->headers();

        try {
            $this->postJson(
                self::BASE.'/system/cleanup',
                ['older_than_days' => 30],
                $this->keyed($headers, 'cleanup')
            )
                ->assertOk()
                ->assertJsonPath('dry_run', true);

            $this->assertFileExists($path);

            // A live run with a window no file can be older than clears the cache
            // and still leaves every log in place.
            $this->postJson(
                self::BASE.'/system/cleanup',
                ['older_than_days' => 3650, 'dry_run' => false],
                $this->keyed($headers, 'cleanup')
            )
                ->assertOk()
                ->assertJsonPath('after.cache', 'cleared');

            $this->assertFileExists($path);
        } finally {
            File::delete($path);
        }
    }

    public function test_webhook_test_is_gated_and_reports_the_endpoint_status(): void
    {
        Http::fake([
            'hooks.example.test/*' => Http::response('received', 200),
            'broken.example.test/*' => Http::response('nope', 500),
        ]);

        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/ecommerce/settings/webhook/test',
            ['url' => 'https://hooks.example.test/orders'],
            $this->keyed($headers, 'webhook')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/ecommerce/settings/webhook/test',
            ['url' => 'https://hooks.example.test/orders', 'dry_run' => false],
            $this->keyed($headers, 'webhook')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'send_confirmation_required');

        $this->postJson(
            self::BASE.'/ecommerce/settings/webhook/test',
            ['url' => 'https://hooks.example.test/orders', 'dry_run' => false, 'confirm_send' => true],
            $this->keyed($headers, 'webhook')
        )
            ->assertOk()
            ->assertJsonPath('after.status', 200);

        $this->postJson(
            self::BASE.'/ecommerce/settings/webhook/test',
            ['url' => 'https://broken.example.test/orders', 'dry_run' => false, 'confirm_send' => true],
            $this->keyed($headers, 'webhook')
        )
            ->assertStatus(502)
            ->assertJsonPath('code', 'webhook_rejected');

        Http::assertSentCount(2);
    }

    public function test_update_check_is_read_only_and_needs_the_system_ability(): void
    {
        config(['core.base.general.enable_system_updater' => false]);

        $this->getJson(self::BASE.'/system/check-update', $this->headers())
            ->assertOk()
            ->assertJsonPath('data.enabled', false);

        // Sanctum keeps the first user it resolved for the test app.
        $this->app['auth']->forgetGuards();

        // An empty permissions map means unrestricted in Botble, so the token
        // has to carry an unrelated permission to prove the route is gated.
        $this->getJson(
            self::BASE.'/system/check-update',
            $this->headers(
                superUser: false,
                permissions: ['products.index' => true],
                abilities: ['mcp:read', 'mcp:write']
            )
        )->assertStatus(403);
    }

    public function test_email_templates_list_and_reject_an_unknown_template(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/settings/email-templates', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['templates', 'count']]);

        $this->getJson(
            self::BASE.'/settings/email-templates?type=plugins&module=unknown&template=missing',
            $headers
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'email_template_not_found');

        $this->patchJson(
            self::BASE.'/settings/email-templates/plugins/unknown/missing',
            ['email_content' => 'Hello'],
            $this->keyed($headers, 'template')
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'email_template_not_found');

        $this->postJson(
            self::BASE.'/settings/email-templates/plugins/unknown/missing/restore',
            ['dry_run' => false],
            $this->keyed($headers, 'template')
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'email_template_not_found');
    }

    public function test_email_template_settings_need_a_template_key_and_status_only_toggles_email_settings(): void
    {
        $headers = $this->headers();

        $this->patchJson(
            self::BASE.'/settings/email-templates',
            ['settings' => ['not_an_email_key' => 'x']],
            $this->keyed($headers, 'template-settings')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'no_writable_settings');

        $this->patchJson(
            self::BASE.'/settings/email-templates',
            ['settings' => ['email_template_logo' => 'logo.png'], 'dry_run' => false],
            $this->keyed($headers, 'template-settings')
        )
            ->assertOk()
            ->assertJsonPath('data.written_keys.0', 'email_template_logo');

        $this->assertSame('logo.png', setting('email_template_logo'));

        $this->postJson(
            self::BASE.'/settings/email-templates/plugins/ecommerce/order-confirmation/status',
            ['setting_key' => 'not_email', 'enabled' => true],
            $this->keyed($headers, 'template-status')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_setting_key');

        $this->postJson(
            self::BASE.'/settings/email-templates/plugins/ecommerce/order-confirmation/status',
            ['setting_key' => 'email_template_order_confirmation_status', 'enabled' => false, 'dry_run' => false],
            $this->keyed($headers, 'template-status')
        )
            ->assertOk()
            ->assertJsonPath('after.enabled', false);

        $this->assertSame('0', (string) setting('email_template_order_confirmation_status'));
    }

    public function test_backup_download_refuses_bad_names_missing_parts_and_oversized_archives(): void
    {
        $folder = '2026-12-03-10-15-00';
        $path = storage_path('app/backup/'.$folder);
        File::ensureDirectoryExists($path);
        File::put($path.'/database.sql', 'dump-bytes');

        $headers = $this->headers();

        try {
            // The route only accepts a date stamp, so a non-date folder is not a route at all.
            $this->getJson(self::BASE.'/system/backups/not-a-date/database', $headers)
                ->assertStatus(404);

            $this->getJson(self::BASE.'/system/backups/1999-01-01-00-00-00/database', $headers)
                ->assertStatus(404)
                ->assertJsonPath('code', 'backup_not_found');

            $this->getJson(self::BASE.'/system/backups/'.$folder.'/uploads', $headers)
                ->assertStatus(404)
                ->assertJsonPath('code', 'backup_part_not_found');

            $response = $this->getJson(self::BASE.'/system/backups/'.$folder.'/database', $headers)
                ->assertOk()
                ->assertJsonPath('data.bytes', 10);

            $this->assertSame('dump-bytes', base64_decode((string) $response->json('data.content')));

            File::put($path.'/big-database.sql.gz', str_repeat('x', 5242881));

            $this->getJson(self::BASE.'/system/backups/'.$folder.'/database', $headers)
                ->assertStatus(413)
                ->assertJsonPath('code', 'backup_too_large');
        } finally {
            File::deleteDirectory($path);
        }
    }

    // ------------------------------------------------------------------ D8

    public function test_theme_list_and_activation_are_gated(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/theme/all', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['active_theme', 'themes']]);

        $this->postJson(self::BASE.'/theme/active', ['theme' => 'vendora'], $this->keyed($headers, 'theme'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/theme/active',
            ['theme' => 'vendora', 'dry_run' => false],
            $this->keyed($headers, 'theme')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');
    }

    public function test_the_active_theme_cannot_be_removed(): void
    {
        $active = (string) $this->getJson(self::BASE.'/theme/all', $this->headers())->json('data.active_theme');

        $this->postJson(
            self::BASE.'/theme/remove',
            ['theme' => $active, 'dry_run' => false, 'confirm_delete' => true, 'confirm_system_change' => true],
            $this->keyed($this->headers(), 'theme-remove')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'active_theme_not_removable');
    }

    public function test_robots_txt_reads_and_writes_the_filtered_path(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/theme/robots-txt', $headers)
            ->assertOk()
            ->assertJsonPath('data.exists', false);

        $this->postJson(
            self::BASE.'/theme/robots-txt',
            ['content' => "User-agent: *\nDisallow: /admin"],
            $this->keyed($headers, 'robots')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->assertFileDoesNotExist($this->robotsPath);

        $this->postJson(
            self::BASE.'/theme/robots-txt',
            ['content' => "User-agent: *\nDisallow: /admin", 'dry_run' => false],
            $this->keyed($headers, 'robots')
        )
            ->assertOk()
            ->assertJsonPath('after.bytes', strlen("User-agent: *\nDisallow: /admin"));

        $this->assertSame("User-agent: *\nDisallow: /admin", File::get($this->robotsPath));

        $this->getJson(self::BASE.'/theme/robots-txt', $headers)
            ->assertOk()
            ->assertJsonPath('data.exists', true);
    }

    public function test_locales_are_listed_and_the_default_locale_is_protected(): void
    {
        $headers = $this->headers();

        $locales = $this->getJson(self::BASE.'/translations/locales', $headers)
            ->assertOk();

        $default = (string) $locales->json('data.default_locale');
        $this->assertNotSame('', $default);

        $this->deleteJson(
            self::BASE.'/translations/locales/'.$default,
            ['dry_run' => false, 'confirm_delete' => true],
            $this->keyed($headers, 'locale')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'default_locale_protected');

        $this->postJson(
            self::BASE.'/translations/locales',
            ['locale' => 'NOT_A_LOCALE'],
            $this->keyed($headers, 'locale')
        )->assertStatus(422);

        $this->postJson(
            self::BASE.'/translations/locales',
            ['locale' => 'de'],
            $this->keyed($headers, 'locale')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true);
    }

    public function test_a_non_default_locale_downloads_and_deletes_behind_the_gate(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/translations/locales/en/download', $headers)
            ->assertOk()
            ->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('data.encoding', 'base64');

        $this->deleteJson(
            self::BASE.'/translations/locales/zz',
            ['dry_run' => false],
            $this->keyed($headers, 'locale-delete')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'delete_confirmation_required');
    }

    public function test_translation_string_update_defaults_to_a_dry_run(): void
    {
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/translations/edit',
            ['locale' => 'en', 'group' => 'messages', 'key' => 'greeting', 'value' => 'Hello'],
            $this->keyed($headers, 'string')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.key', 'greeting');

        $this->postJson(
            self::BASE.'/translations/edit',
            ['locale' => 'en', 'key' => 'greeting'],
            $this->keyed($headers, 'string')
        )->assertStatus(422);
    }

    public function test_theme_translations_reject_an_unknown_key_and_gate_the_reimport(): void
    {
        $headers = $this->headers();

        $this->getJson(self::BASE.'/translations/theme', $headers)
            ->assertOk()
            ->assertJsonStructure(['data' => ['locale', 'translations', 'meta']]);

        $this->postJson(
            self::BASE.'/translations/theme',
            ['locale' => 'en', 'key' => 'definitely-not-a-theme-key', 'value' => 'x'],
            $this->keyed($headers, 'theme-translation')
        )
            ->assertStatus(404)
            ->assertJsonPath('code', 'translation_key_not_found');

        $this->postJson(self::BASE.'/translations/theme/re-import', [], $this->keyed($headers, 'reimport'))
            ->assertOk()
            ->assertJsonPath('dry_run', true);

        $this->postJson(
            self::BASE.'/translations/theme/re-import',
            ['dry_run' => false],
            $this->keyed($headers, 'reimport')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');
    }

    public function test_language_content_requires_a_botble_model_and_defaults_to_a_dry_run(): void
    {
        $product = $this->makeProduct();
        $headers = $this->headers();

        $this->postJson(
            self::BASE.'/language-advanced/'.$product->getKey(),
            ['model' => 'App\\Models\\User', 'language' => 'de', 'fields' => ['name' => 'x']],
            $this->keyed($headers, 'language')
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_content_model');

        $this->postJson(
            self::BASE.'/language-advanced/'.$product->getKey(),
            ['model' => 'Botble\\Ecommerce\\Models\\Product', 'language' => 'de', 'fields' => ['name' => 'Produkt']],
            $this->keyed($headers, 'language')
        )
            ->assertOk()
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.fields.name', 'Produkt');

        $this->postJson(
            self::BASE.'/language-advanced/999999',
            ['model' => 'Botble\\Ecommerce\\Models\\Product', 'language' => 'de', 'fields' => ['name' => 'x']],
            $this->keyed($headers, 'language')
        )->assertStatus(404);
    }
}

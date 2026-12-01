<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\File;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

class InvoiceSettingsApiTest extends TestCase
{
    protected function tearDown(): void
    {
        $path = storage_path('app/templates/ecommerce/invoice.tpl');

        if (File::exists($path)) {
            File::delete($path);
        }

        parent::tearDown();
    }

    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    protected function templatePath(): string
    {
        return storage_path('app/templates/ecommerce/invoice.tpl');
    }

    public function test_invoice_settings_are_read_with_the_permission(): void
    {
        $this->getJson('/api/v1/admin-mcp/invoice-settings', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['company_name_for_invoicing', 'enable_invoice_stamp', 'invoice_date_format', 'invoice_processing_library'],
                'supported' => ['fonts', 'date_formats', 'processing_libraries'],
            ])
            ->assertJsonPath('supported.processing_libraries', ['dompdf', 'mpdf']);

        $this->app['auth']->forgetGuards();
        $admin = $this->makeAdmin(superUser: false);
        $token = $this->tokenFor($admin, ['mcp:read']);

        $this->getJson('/api/v1/admin-mcp/invoice-settings', $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('required_permission', 'ecommerce.settings.invoices');
    }

    public function test_a_settings_write_previews_then_saves_and_normalises_booleans(): void
    {
        $headers = $this->adminHeaders();

        $this->patchJson('/api/v1/admin-mcp/invoice-settings', [
            'company_name_for_invoicing' => 'ACME Ltd',
            'enable_invoice_stamp' => false,
            'invoice_date_format' => 'Y-m-d',
            'dry_run' => true,
        ], $this->keyed($headers, 'invoice-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.company_name_for_invoicing', 'ACME Ltd')
            ->assertJsonPath('after.enable_invoice_stamp', '0');

        $this->assertNull(setting('ecommerce_company_name_for_invoicing'));

        $this->patchJson('/api/v1/admin-mcp/invoice-settings', [
            'company_name_for_invoicing' => 'ACME Ltd',
            'enable_invoice_stamp' => false,
            'invoice_date_format' => 'Y-m-d',
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'invoice-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.company_name_for_invoicing', 'ACME Ltd')
            ->assertJsonPath('data.enable_invoice_stamp', '0');

        $this->assertSame('ACME Ltd', setting('ecommerce_company_name_for_invoicing'));
        $this->assertSame('0', setting('ecommerce_enable_invoice_stamp'));
        $this->assertSame('Y-m-d', setting('ecommerce_invoice_date_format'));
    }

    public function test_a_settings_write_needs_a_key_and_the_confirmation(): void
    {
        $payload = ['company_name_for_invoicing' => 'ACME Ltd', 'dry_run' => false];

        $this->patchJson('/api/v1/admin-mcp/invoice-settings', $payload, $this->adminHeaders())
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->patchJson('/api/v1/admin-mcp/invoice-settings', $payload, $this->keyed($this->adminHeaders(), 'invoice-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->assertNull(setting('ecommerce_company_name_for_invoicing'));
    }

    public function test_the_template_list_and_content_are_readable(): void
    {
        $this->getJson('/api/v1/admin-mcp/invoice-templates', $this->adminHeaders())
            ->assertStatus(200)
            ->assertJsonPath('data.0.key', 'order')
            ->assertJsonPath('data.0.is_customized', false)
            ->assertJsonPath('template.key', 'order')
            ->assertJsonStructure(['data' => [['key', 'label', 'is_customized']], 'template' => ['key', 'label', 'is_customized', 'content', 'variables'], 'settings']);

        $this->getJson('/api/v1/admin-mcp/invoice-templates?template=missing', $this->adminHeaders())
            ->assertStatus(404)
            ->assertJsonPath('code', 'invoice_template_not_found');
    }

    public function test_a_template_save_previews_then_writes_the_file_and_css(): void
    {
        $headers = $this->adminHeaders();
        $content = '<html><body>{{ invoice.code }}</body></html>';

        $this->patchJson('/api/v1/admin-mcp/invoice-templates/order', [
            'content' => $content,
            'invoice_template_custom_css' => 'body { font-size: 12px; }',
            'dry_run' => true,
        ], $this->keyed($headers, 'template-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('after.content_length', strlen($content));

        $this->assertFalse(File::exists($this->templatePath()));

        $this->patchJson('/api/v1/admin-mcp/invoice-templates/order', [
            'content' => $content,
            'invoice_template_custom_css' => 'body { font-size: 12px; }',
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'template-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.is_customized', true);

        $this->assertTrue(File::exists($this->templatePath()));
        $this->assertSame($content, File::get($this->templatePath()));
        $this->assertSame('body { font-size: 12px; }', setting('invoice_template_custom_css'));

        $this->getJson('/api/v1/admin-mcp/invoice-templates', $headers)
            ->assertStatus(200)
            ->assertJsonPath('template.is_customized', true);
    }

    public function test_a_template_reset_is_gated_then_deletes_the_custom_file(): void
    {
        File::ensureDirectoryExists(dirname($this->templatePath()));
        File::put($this->templatePath(), '<html>custom</html>');

        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/invoice-templates/order/reset', [
            'dry_run' => false,
        ], $this->keyed($headers, 'reset-gate'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'system_confirmation_required');

        $this->assertTrue(File::exists($this->templatePath()));

        $this->postJson('/api/v1/admin-mcp/invoice-templates/order/reset', [], $this->keyed($headers, 'reset-dry'))
            ->assertStatus(200)
            ->assertJsonPath('before.is_customized', true)
            ->assertJsonPath('data.reset', false);

        $this->assertTrue(File::exists($this->templatePath()));

        $this->postJson('/api/v1/admin-mcp/invoice-templates/order/reset', [
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($headers, 'reset-live'))
            ->assertStatus(200)
            ->assertJsonPath('data.reset', true);

        $this->assertFalse(File::exists($this->templatePath()));
    }

    public function test_an_unknown_template_cannot_be_saved(): void
    {
        $this->patchJson('/api/v1/admin-mcp/invoice-templates/nope', [
            'content' => '<html></html>',
            'dry_run' => false,
            'confirm_system_change' => true,
        ], $this->keyed($this->adminHeaders(), 'template-missing'))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invoice_template_not_found');
    }
}

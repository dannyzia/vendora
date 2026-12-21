<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Bulk catalogue transfer: the export is the shape the import accepts, the import
 * writes only this store's rows, and nothing is written without an explicit approval.
 */
class VendorProductTransferTest extends TestCase
{
    public function test_the_export_contains_only_this_stores_products_in_import_columns(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:products']);

        $this->makeProduct($store, ['name' => 'Own product', 'sku' => 'OWN-1']);
        $this->makeProduct($otherStore, ['name' => 'Foreign product', 'sku' => 'FOR-1']);

        $this->getJson('/api/v1/vendor-mcp/products/export', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.columns.0', 'sku')
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'OWN-1')
            ->assertJsonPath('data.data.0.name', 'Own product')
            ->assertJsonPath('data.meta.total', 1);
    }

    public function test_the_export_honours_the_status_filter(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:products']);

        $this->makeProduct($store, ['sku' => 'PUB-1', 'status' => 'published']);
        $this->makeProduct($store, ['sku' => 'DRAFT-1', 'status' => 'draft']);

        $this->getJson('/api/v1/vendor-mcp/products/export?status=draft', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'DRAFT-1');
    }

    public function test_a_dry_run_reports_what_would_change_and_writes_nothing(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'NEW-1', 'name' => 'New product', 'price' => 10]],
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.dry_run', true)
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.summary.updated', 0)
            ->assertJsonPath('data.data.0.action', 'created');

        $this->assertSame(0, DB::table('ec_products')->where('sku', 'NEW-1')->count());
    }

    public function test_a_real_write_needs_the_confirmation_flag(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'NEW-1', 'name' => 'New product']],
            'dry_run' => false,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'write_confirmation_required');

        $this->assertSame(0, DB::table('ec_products')->where('sku', 'NEW-1')->count());
    }

    public function test_an_approved_import_creates_then_updates_by_sku(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [[
                'sku' => 'IMP-1',
                'name' => 'Imported',
                'price' => 25,
                'quantity' => 7,
                'status' => 'published',
                'stock_status' => 'in_stock',
            ]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.data.0.action', 'created');

        $row = DB::table('ec_products')->where('sku', 'IMP-1')->first();
        $this->assertNotNull($row);
        // The store is taken from the token, never from the payload.
        $this->assertSame((int) $store->getKey(), (int) $row->store_id);
        $this->assertSame(0, (int) $row->is_variation);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'IMP-1', 'price' => 30]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.summary.updated', 1)
            ->assertJsonPath('data.data.0.action', 'updated')
            ->assertJsonPath('data.data.0.id', (int) $row->id);

        $this->assertSame(1, DB::table('ec_products')->where('sku', 'IMP-1')->count());
        $this->assertSame(30.0, (float) DB::table('ec_products')->where('id', $row->id)->value('price'));
    }

    public function test_a_sale_price_above_the_price_is_cleared_on_import(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [[
                'sku' => 'SALE-1',
                'name' => 'On sale',
                'price' => 100,
                'sale_price' => 150,
                'sale_type' => 1,
            ]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))->assertOk();

        $row = DB::table('ec_products')->where('sku', 'SALE-1')->first();

        // The shared sale rule wins over the payload: a sale that costs more is no sale.
        $this->assertNull($row->sale_price);
        $this->assertSame(0, (int) $row->sale_type);
    }

    public function test_a_row_naming_another_stores_product_fails_without_writing(): void
    {
        [$vendor] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $foreign = $this->makeProduct($otherStore, ['sku' => 'FOR-2', 'price' => 99]);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['id' => $foreign->getKey(), 'price' => 1]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed')
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.data.0.code', 'product_not_found');

        $this->assertSame(99.0, (float) DB::table('ec_products')->where('id', $foreign->getKey())->value('price'));
    }

    public function test_a_new_row_without_a_sku_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['name' => 'No sku', 'price' => 5]],
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.data.0.code', 'sku_required');
    }

    public function test_an_explicit_null_price_fails_the_row_instead_of_clearing_it(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);
        $product = $this->makeProduct($store, ['sku' => 'NULL-1', 'price' => 40]);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'NULL-1', 'price' => null]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed')
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.data.0.code', 'invalid_row');

        $this->assertSame(40.0, (float) DB::table('ec_products')->where('id', $product->getKey())->value('price'));
    }

    public function test_one_invalid_row_does_not_reject_the_rest_of_the_batch(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [
                ['sku' => 'OK-1', 'name' => 'Good row', 'price' => 10],
                ['sku' => 'BAD-1', 'name' => 'Bad row', 'price' => '12,50'],
            ],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.data.1.code', 'invalid_row');

        $this->assertSame(1, DB::table('ec_products')->where('sku', 'OK-1')->count());
        $this->assertSame(0, DB::table('ec_products')->where('sku', 'BAD-1')->count());
    }

    public function test_a_batch_where_every_row_failed_is_not_reported_as_success(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['name' => 'No sku', 'price' => 5]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed')
            ->assertJsonPath('data.summary.failed', 1);
    }

    public function test_the_same_sku_twice_in_one_request_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [
                ['sku' => 'DUP-1', 'name' => 'First', 'price' => 10],
                ['sku' => 'DUP-1', 'name' => 'Second', 'price' => 20],
            ],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('data.data.0.code', 'duplicate_sku_in_request')
            ->assertJsonPath('data.data.1.code', 'duplicate_sku_in_request');

        $this->assertSame(0, DB::table('ec_products')->where('sku', 'DUP-1')->count());
    }

    public function test_a_sku_that_matches_more_than_one_product_is_refused(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $first = $this->makeProduct($store, ['sku' => 'AMB-1', 'price' => 10]);
        $second = $this->makeProduct($store, ['sku' => 'AMB-1', 'price' => 20]);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'AMB-1', 'price' => 5]],
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('data.data.0.code', 'sku_ambiguous');

        // Neither duplicate is guessed at, so neither price moves.
        $this->assertSame(10.0, (float) DB::table('ec_products')->where('id', $first->getKey())->value('price'));
        $this->assertSame(20.0, (float) DB::table('ec_products')->where('id', $second->getKey())->value('price'));
    }

    public function test_a_dry_run_warns_when_the_sale_would_be_cleared(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [[
                'sku' => 'WARN-1',
                'name' => 'Sale preview',
                'price' => 100,
                'sale_price' => 150,
                'sale_type' => 1,
            ]],
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.data.0.warnings.0', 'sale_would_be_cleared');
    }

    public function test_a_new_row_without_a_name_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'products' => [['sku' => 'NO-NAME', 'price' => 5]],
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.data.0.code', 'name_required');
    }

    public function test_the_new_tools_are_listed_with_their_abilities(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:write', 'vendor:products']);

        $tools = collect($this->postJson('/api/v1/vendor-mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], $this->authHeaders($token))->assertOk()->json('result.tools'));

        foreach (['vendor_export_products', 'vendor_import_products', 'vendor_download_product_template', 'vendor_validate_import_products'] as $name) {
            $this->assertTrue($tools->contains(fn (array $tool): bool => $tool['name'] === $name), $name.' is missing');
        }
    }

    public function test_the_template_is_a_header_accurate_csv(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:products']);

        $response = $this->postJson('/api/v1/vendor-mcp/products/template', [], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.filename', 'products.csv')
            ->assertJsonPath('data.format', 'csv')
            ->assertJsonPath('data.columns.sku', 'SKU');

        $csv = (string) $response->json('data.csv');
        $lines = preg_split('/\r\n/', trim($csv));

        // The header row uses the same labels the response describes, so a caller
        // filling the template knows exactly what each column means.
        $this->assertSame(implode(',', array_values($response->json('data.columns'))), $lines[0]);
        $this->assertSame(2, count($lines));
        $this->assertStringContainsString('published', $lines[1]);
    }

    public function test_the_xlsx_format_is_refused_instead_of_pretended(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/template', ['format' => 'xlsx'], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('format');
    }

    public function test_validation_reports_the_action_per_row_and_writes_nothing(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/validate-import', [
            'csv' => "SKU,Name,Price,Quantity\nCSV-1,From csv,15,3\n",
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.summary.failed', 0)
            ->assertJsonPath('data.data.0.action', 'created')
            ->assertJsonPath('data.data.0.dry_run', true);

        // The validate endpoint runs the import's planner, forced into preview.
        $this->assertSame(0, DB::table('ec_products')->where('sku', 'CSV-1')->count());
    }

    public function test_validation_rejects_a_bad_row_with_the_import_error_code(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/validate-import', [
            'products' => [['sku' => 'BAD-CSV', 'name' => 'Bad', 'price' => '12,50']],
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.summary.failed', 1)
            ->assertJsonPath('data.data.0.code', 'invalid_row');

        $this->assertSame(0, DB::table('ec_products')->count());
    }

    public function test_validation_needs_the_product_write_scope(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->postJson('/api/v1/vendor-mcp/products/validate-import', [
            'products' => [['sku' => 'X', 'name' => 'X']],
        ], $this->authHeaders($token))
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_token_ability');
    }

    public function test_a_validated_csv_imports_and_the_store_is_forced(): void
    {
        [$vendor, $store] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'csv' => "ID,SKU,Name,Price,Status\n,CSV-2,Imported from csv,40,published\n",
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.summary.created', 1)
            ->assertJsonPath('data.data.0.action', 'created');

        $row = DB::table('ec_products')->where('sku', 'CSV-2')->first();
        $this->assertNotNull($row);
        $this->assertSame((int) $store->getKey(), (int) $row->store_id);
        $this->assertNotSame((int) $otherStore->getKey(), (int) $row->store_id);
    }

    public function test_an_unknown_csv_column_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/products/import', [
            'csv' => "SKU,Name,Weight (kg)\nCSV-3,Thing,1\n",
            'dry_run' => false,
            'confirm_write' => true,
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_csv');

        $this->assertSame(0, DB::table('ec_products')->where('sku', 'CSV-3')->count());
    }
}

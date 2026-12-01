<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Mcp\ToolCatalog;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Tax and payout settings: the two dashboard settings screens the MCP gained in
 * Phase C. The stored payout values are financial data, so the read tool may
 * report which fields are filled in but never their content.
 */
class VendorSettingsTest extends TestCase
{
    public function test_the_snapshot_reports_tax_information_and_hides_stored_payout_values(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->getJson(
            '/api/v1/vendor-mcp/settings',
            $this->authHeaders($this->tokenFor($vendor, ['vendor:read']))
        )->assertStatus(200);

        // makeVendor() stores bank_info.number = SECRET-ACCOUNT.
        $this->assertStringNotContainsString('SECRET-ACCOUNT', $response->getContent());

        $response
            ->assertJsonPath('data.payout.payment_method', 'bank_transfer')
            ->assertJsonPath('data.payout.has_information', true)
            ->assertJsonPath('data.payout.configured_fields.0', 'number')
            ->assertJsonPath('data.tax_information', []);

        $this->assertArrayHasKey('bank_transfer', $response->json('data.available_payout_methods'));
        $this->assertArrayHasKey('paypal', $response->json('data.available_payout_methods'));
    }

    public function test_tax_information_is_merged_so_a_second_write_keeps_the_first_fields(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/settings/tax-information', [
            'business_name' => 'Vendora Test Ltd',
            'tax_id' => 'VAT-123',
        ], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.tax_information.business_name', 'Vendora Test Ltd')
            ->assertJsonPath('data.tax_information.tax_id', 'VAT-123');

        $this->patchJson('/api/v1/vendor-mcp/settings/tax-information', [
            'address' => '12 Test Road, Dhaka',
        ], $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonPath('data.tax_information.business_name', 'Vendora Test Ltd')
            ->assertJsonPath('data.tax_information.tax_id', 'VAT-123')
            ->assertJsonPath('data.tax_information.address', '12 Test Road, Dhaka');

        $stored = json_decode(
            (string) DB::table('mp_vendor_info')->where('customer_id', $vendor->getKey())->value('tax_info'),
            true
        );

        $this->assertSame('Vendora Test Ltd', $stored['business_name']);
        $this->assertSame('12 Test Road, Dhaka', $stored['address']);
    }

    public function test_an_empty_tax_payload_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();

        $this->patchJson(
            '/api/v1/vendor-mcp/settings/tax-information',
            [],
            $this->authHeaders($this->tokenFor($vendor, ['vendor:write']))
        )
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');
    }

    public function test_payout_information_is_stored_for_the_chosen_method_only(): void
    {
        [$vendor] = $this->makeVendor();

        $response = $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'bank_transfer',
            'bank_info' => [
                'name' => 'Dutch-Bangla Bank',
                'number' => '01700000999',
                'full_name' => 'MCP Test Vendor',
            ],
        ], $this->authHeaders($this->tokenFor($vendor, ['vendor:write', 'vendor:payouts'])))
            ->assertStatus(200)
            ->assertJsonPath('data.payout.payment_method', 'bank_transfer')
            ->assertJsonPath('data.payout.has_information', true);

        // The response names the fields that are filled in, never their values.
        $this->assertStringNotContainsString('01700000999', $response->getContent());

        $stored = json_decode(
            (string) DB::table('mp_vendor_info')->where('customer_id', $vendor->getKey())->value('bank_info'),
            true
        );

        $this->assertSame('01700000999', $stored['bank_transfer']['number']);
        $this->assertArrayNotHasKey('paypal', $stored);
    }

    public function test_switching_payout_method_keeps_the_other_methods_details(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:payouts']);

        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'bank_transfer',
            'bank_info' => [
                'name' => 'Dutch-Bangla Bank',
                'number' => '01700000999',
                'full_name' => 'MCP Test Vendor',
            ],
        ], $this->authHeaders($token))->assertStatus(200);

        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'paypal',
            'bank_info' => ['paypal_id' => 'vendor@example.com'],
        ], $this->authHeaders($token))->assertStatus(200);

        $stored = json_decode(
            (string) DB::table('mp_vendor_info')->where('customer_id', $vendor->getKey())->value('bank_info'),
            true
        );

        // Switching method must not discard what the vendor already stored.
        $this->assertSame('01700000999', $stored['bank_transfer']['number']);
        $this->assertSame('vendor@example.com', $stored['paypal']['paypal_id']);
    }

    public function test_an_unknown_payout_field_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();

        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'bank_transfer',
            'bank_info' => ['iban' => 'DE89370400440532013000'],
        ], $this->authHeaders($this->tokenFor($vendor, ['vendor:write', 'vendor:payouts'])))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bank_info');
    }

    public function test_a_disabled_payout_method_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();

        // Cash is disabled unless the platform enables it.
        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'cash',
            'bank_info' => ['pickup_location' => 'Dhaka office'],
        ], $this->authHeaders($this->tokenFor($vendor, ['vendor:write', 'vendor:payouts'])))
            ->assertStatus(422)
            ->assertJsonValidationErrors('payout_payment_method');
    }

    public function test_a_payout_value_longer_than_the_field_allows_is_rejected(): void
    {
        [$vendor] = $this->makeVendor();

        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'bank_transfer',
            'bank_info' => ['number' => str_repeat('9', 60)],
        ], $this->authHeaders($this->tokenFor($vendor, ['vendor:write', 'vendor:payouts'])))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bank_info');
    }

    public function test_a_read_only_token_cannot_change_settings(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->patchJson('/api/v1/vendor-mcp/settings/tax-information', [
            'tax_id' => 'VAT-999',
        ], $this->authHeaders($token))->assertStatus(403);

        $this->patchJson('/api/v1/vendor-mcp/settings/payout-information', [
            'payout_payment_method' => 'paypal',
            'bank_info' => ['paypal_id' => 'test@example.com'],
        ], $this->authHeaders($token))->assertStatus(403);
    }

    public function test_the_catalogue_exposes_the_settings_tools(): void
    {
        $catalog = app(ToolCatalog::class);
        $names = array_column($catalog->all(), 'name');

        foreach ([
            'vendor_get_settings',
            'vendor_update_tax_information',
            'vendor_update_payout_information',
        ] as $tool) {
            $this->assertContains($tool, $names);
        }

        $this->assertCount(69, $names);
        $this->assertSame(['vendor:read'], $catalog->abilitiesFor('vendor_get_settings'));
        $this->assertSame(['vendor:write'], $catalog->abilitiesFor('vendor_update_tax_information'));
        $this->assertSame(
            ['vendor:write', 'vendor:payouts'],
            $catalog->abilitiesFor('vendor_update_payout_information')
        );
    }
}

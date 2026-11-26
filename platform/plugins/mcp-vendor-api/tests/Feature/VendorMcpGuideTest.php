<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The published guide: it has to render for a vendor, be reachable from the setup
 * page, and describe only the scopes and tools that actually exist.
 */
class VendorMcpGuideTest extends TestCase
{
    public function test_setup_page_links_to_the_guide_and_the_guide_renders(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->get('/vendor/mcp')
            ->assertOk()
            ->assertSee(route('mcp-vendor-api.vendor.guide'));

        $this->get('/vendor/mcp/guide')
            ->assertOk()
            ->assertSee('Vendor MCP guide')
            ->assertSee(url('/api/v1/vendor-mcp'))
            ->assertSee('vendor:read')
            ->assertSee('vendor:products')
            ->assertSee('vendor:inventory')
            ->assertSee('vendor:orders')
            ->assertSee('vendor:write')
            ->assertSee('vendor:payouts')
            ->assertSee('Connected apps')
            ->assertSee('vendor_list_products')
            ->assertSee('vendor_update_inventory')
            ->assertSee('vendor_update_shipment')
            ->assertSee('vendora-vendor-mcp');
    }

    public function test_guide_offers_the_https_redirect_uris_a_connector_may_ask_for(): void
    {
        [$vendor] = $this->makeVendor();
        $this->actingAs($vendor, 'customer');

        $this->get('/vendor/mcp/guide')
            ->assertOk()
            ->assertSee('https://claude.ai/api/mcp/auth_callback')
            ->assertSee('https://chatgpt.com/connector_platform_oauth_redirect');
    }

    public function test_guide_is_not_reachable_without_a_vendor_session(): void
    {
        $this->get('/vendor/mcp/guide')->assertRedirect(route('customer.login'));
    }
}

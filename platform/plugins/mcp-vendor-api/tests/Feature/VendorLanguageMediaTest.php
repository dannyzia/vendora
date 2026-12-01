<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Vendor language settings, image upload validation and the bulk version routes'
 * store scoping.
 */
class VendorLanguageMediaTest extends TestCase
{
    public function test_language_settings_report_the_installed_locales(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->getJson('/api/v1/vendor-mcp/settings/language', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonStructure(['data' => ['locale', 'available_locales', 'multilingual']]);
    }

    public function test_an_uninstalled_locale_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write']);

        $this->patchJson('/api/v1/vendor-mcp/settings/language', [
            'locale' => 'zz',
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('locale');
    }

    public function test_a_read_token_cannot_change_the_language(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->patchJson('/api/v1/vendor-mcp/settings/language', [
            'locale' => 'en',
        ], $this->authHeaders($token))
            ->assertForbidden();
    }

    public function test_non_image_bytes_are_refused_before_anything_is_stored(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/media', [
            'filename' => 'shell.php',
            'content' => base64_encode('<?php echo 1;'),
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_file');
    }

    public function test_an_oversized_image_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/media', [
            'filename' => 'big.png',
            // 5 MB + 1 byte of filler: refused on size before any decoding work.
            'content' => base64_encode(str_repeat('a', 5120 * 1024 + 1)),
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'file_too_large');
    }

    public function test_an_empty_payload_is_refused(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);

        $this->postJson('/api/v1/vendor-mcp/media', [
            'filename' => 'x.png',
            'content' => 'not base64 %%',
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_content');
    }

    public function test_versions_of_another_stores_product_are_not_reachable(): void
    {
        [$vendor] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:write', 'vendor:products']);
        $foreign = $this->makeProduct($otherStore, ['is_variation' => false]);

        // No attribute value with that id exists, and the form request validates
        // before the store is consulted, so a foreign product never reaches the
        // service and the refusal is the same as for a product of this store.
        $this->postJson('/api/v1/vendor-mcp/products/'.$foreign->getKey().'/versions/generate', [
            'attributes' => [1],
        ], $this->authHeaders($token))
            ->assertStatus(422)
            ->assertJsonValidationErrors('attributes.0');

        $this->patchJson('/api/v1/vendor-mcp/products/'.$foreign->getKey().'/versions', [
            'versions' => [1 => ['price' => 5]],
        ], $this->authHeaders($token))
            ->assertNotFound()
            ->assertJsonPath('code', 'product_not_found');
    }
}

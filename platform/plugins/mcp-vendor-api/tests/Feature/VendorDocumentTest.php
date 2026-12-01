<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Order documents: the payment proof is returned as base64 bytes, and a document
 * that does not exist is a typed refusal rather than an empty 200.
 */
class VendorDocumentTest extends TestCase
{
    public function test_a_payment_proof_is_returned_base64_encoded(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);

        Storage::fake('local');

        $bytes = "%PDF-1.4 proof bytes\n";
        Storage::disk('local')->put('proofs/slip.pdf', $bytes);

        $order = $this->makeOrder($store, ['proof_file' => 'proofs/slip.pdf', 'is_finished' => true]);

        $response = $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/documents/payment_proof',
            $this->authHeaders($token)
        )
            ->assertOk()
            ->assertJsonPath('data.document', 'payment_proof')
            ->assertJsonPath('data.file_name', 'slip.pdf')
            ->assertJsonPath('data.encoding', 'base64');

        $this->assertSame($bytes, base64_decode($response->json('data.content'), true));
        $this->assertSame(strlen($bytes), $response->json('data.size'));
    }

    public function test_an_order_without_a_proof_is_refused(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        $order = $this->makeOrder($store, ['proof_file' => null]);

        $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/documents/payment_proof',
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'proof_missing');
    }

    public function test_an_order_without_an_invoice_is_refused(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        $order = $this->makeOrder($store);

        $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/documents/invoice',
            $this->authHeaders($token)
        )
            ->assertStatus(422)
            ->assertJsonPath('code', 'invoice_missing');
    }

    public function test_an_order_without_a_shipment_has_no_label(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        $order = $this->makeOrder($store);

        $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/documents/shipping_label',
            $this->authHeaders($token)
        )
            ->assertNotFound()
            ->assertJsonPath('code', 'shipment_not_found');
    }

    public function test_another_stores_order_is_not_reachable(): void
    {
        [$vendor] = $this->makeVendor();
        [, $otherStore] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        $foreign = $this->makeOrder($otherStore);

        $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$foreign.'/documents/payment_proof',
            $this->authHeaders($token)
        )
            ->assertNotFound()
            ->assertJsonPath('code', 'order_not_found');
    }

    public function test_an_unknown_document_name_is_not_a_route(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        $order = $this->makeOrder($store);

        $this->getJson(
            '/api/v1/vendor-mcp/orders/'.$order.'/documents/passport',
            $this->authHeaders($token)
        )->assertNotFound();
    }

    public function test_the_proof_file_column_is_not_exposed_in_the_order_payload(): void
    {
        [$vendor, $store] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read', 'vendor:orders']);
        Storage::fake('local');
        Storage::disk('local')->put('proofs/private.pdf', 'bytes');

        $order = $this->makeOrder($store, ['proof_file' => 'proofs/private.pdf', 'is_finished' => true]);

        $this->getJson('/api/v1/vendor-mcp/orders/'.$order, $this->authHeaders($token))
            ->assertOk()
            ->assertJsonMissingPath('data.proof_file');

        $this->assertSame('proofs/private.pdf', DB::table('ec_orders')->where('id', $order)->value('proof_file'));
    }
}

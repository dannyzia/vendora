<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorSubscriptionInvoice;
use Botble\McpVendorApi\Tests\TestCase;

require_once __DIR__.'/../../../mcp-admin-api/tests/Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../Concerns/CreatesVendorSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * Subscription plans and invoices: a vendor sees the published offers and only their
 * own billing history.
 */
class VendorSubscriptionBillingTest extends TestCase
{
    public function test_only_published_plans_are_listed(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->makePlan(['name' => 'Gold', 'price' => 25]);
        $this->makePlan(['name' => 'Hidden', 'status' => 'draft']);

        $this->getJson('/api/v1/vendor-mcp/subscription/plans', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Gold')
            ->assertJsonPath('data.0.price', 25)
            ->assertJsonPath('data.0.is_free', false)
            ->assertJsonPath('data.0.duration.unit', 'month');
    }

    public function test_invoices_are_scoped_to_the_authenticated_vendor(): void
    {
        [$vendor] = $this->makeVendor();
        [$other] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $own = $this->makeInvoice($vendor, ['code' => 'SUB-000001', 'amount' => 10, 'paid_at' => now()]);
        $foreign = $this->makeInvoice($other, ['code' => 'SUB-000002', 'amount' => 99]);

        $this->getJson('/api/v1/vendor-mcp/subscription/invoices', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.code', 'SUB-000001')
            ->assertJsonPath('data.meta.total', 1);

        $this->getJson('/api/v1/vendor-mcp/subscription/invoices/'.$own->getKey(), $this->authHeaders($token))
            ->assertOk()
            ->assertJsonPath('data.amount', 10)
            ->assertJsonPath('data.billing.name', 'Billing name');

        // Another vendor's invoice is not merely hidden from the list: it cannot be fetched.
        $this->getJson('/api/v1/vendor-mcp/subscription/invoices/'.$foreign->getKey(), $this->authHeaders($token))
            ->assertNotFound()
            ->assertJsonPath('code', 'invoice_not_found');
    }

    public function test_invoices_can_be_filtered_by_status(): void
    {
        [$vendor] = $this->makeVendor();
        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->makeInvoice($vendor, ['code' => 'SUB-000003', 'status' => 'paid']);
        $this->makeInvoice($vendor, ['code' => 'SUB-000004', 'status' => 'pending']);

        $this->getJson('/api/v1/vendor-mcp/subscription/invoices?status=paid', $this->authHeaders($token))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.code', 'SUB-000003');
    }

    /**
     * The real table makes vendor_subscription_id required, so the fixture creates
     * the subscription an invoice belongs to instead of inventing a bare row.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeInvoice(Vendor $vendor, array $overrides = []): VendorSubscriptionInvoice
    {
        $subscription = $this->makeSubscription($vendor, ['status' => 'active']);

        return VendorSubscriptionInvoice::query()->create(array_merge([
            'vendor_subscription_id' => $subscription->getKey(),
            'customer_id' => (int) $vendor->getKey(),
            'title' => 'Subscription charge',
            'sub_total' => 10,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'amount' => 10,
            'currency' => 'BDT',
            'status' => 'paid',
            'billing_name' => 'Billing name',
            'billing_email' => 'billing@example.com',
        ], $overrides));
    }
}

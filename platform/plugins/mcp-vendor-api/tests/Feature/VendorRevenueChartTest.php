<?php

namespace Botble\McpVendorApi\Tests\Feature;

use Botble\Marketplace\Enums\RevenueTypeEnum;
use Botble\McpVendorApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class VendorRevenueChartTest extends TestCase
{
    public function test_the_chart_buckets_revenue_per_day_and_currency(): void
    {
        [$vendor] = $this->makeVendor();
        [$otherVendor] = $this->makeVendor();

        $today = now()->format('Y-m-d');

        $this->makeRevenue($vendor->getKey(), 100, RevenueTypeEnum::ADD_AMOUNT, 'USD', $today);
        $this->makeRevenue($vendor->getKey(), 20, RevenueTypeEnum::SUBTRACT_AMOUNT, 'USD', $today);
        $this->makeRevenue($vendor->getKey(), 50, RevenueTypeEnum::ADD_AMOUNT, 'BDT', $today);
        $this->makeRevenue($otherVendor->getKey(), 999, RevenueTypeEnum::ADD_AMOUNT, 'USD', $today);

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $response = $this->getJson('/api/v1/vendor-mcp/chart/month', $this->authHeaders($token))
            ->assertStatus(200)
            ->assertJsonCount(30, 'data.dates')
            ->assertJsonPath('data.dates.29', $today)
            ->assertJsonCount(2, 'data.series');

        $series = collect($response->json('data.series'))->keyBy('name');

        // Credit revenues add, debit revenues subtract, exactly like the panel.
        $this->assertSame(80.0, (float) $series['USD']['total']);
        $this->assertSame(50.0, (float) $series['BDT']['total']);
        $this->assertSame(80.0, (float) $series['USD']['data'][29]);
    }

    public function test_the_chart_honours_the_date_range(): void
    {
        [$vendor] = $this->makeVendor();

        $this->makeRevenue($vendor->getKey(), 40, RevenueTypeEnum::ADD_AMOUNT, 'USD', '2026-01-05');
        $this->makeRevenue($vendor->getKey(), 60, RevenueTypeEnum::ADD_AMOUNT, 'USD', '2026-02-05');

        $token = $this->tokenFor($vendor, ['vendor:read']);

        $this->forgetAuthSession();

        $this->getJson(
            '/api/v1/vendor-mcp/chart/month?date_from=2026-01-01&date_to=2026-01-31',
            $this->authHeaders($token)
        )
            ->assertStatus(200)
            ->assertJsonPath('data.from', '2026-01-01')
            ->assertJsonPath('data.to', '2026-01-31')
            ->assertJsonCount(31, 'data.dates')
            ->assertJsonPath('data.series.0.total', 40)
            ->assertJsonPath('data.series.0.data.4', 40);
    }

    protected function makeRevenue(int $vendorId, float $amount, string $type, string $currency, string $date): void
    {
        DB::table('mp_customer_revenues')->insert([
            'customer_id' => $vendorId,
            'order_id' => null,
            'sub_amount' => $amount,
            'fee' => 0,
            'amount' => $amount,
            'current_balance' => $amount,
            'currency' => $currency,
            'description' => 'Test revenue',
            'user_id' => 0,
            'type' => $type,
            'created_at' => $date.' 10:00:00',
            'updated_at' => $date.' 10:00:00',
        ]);
    }
}

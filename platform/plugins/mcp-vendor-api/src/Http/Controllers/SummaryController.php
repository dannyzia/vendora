<?php

namespace Botble\McpVendorApi\Http\Controllers;

use BackedEnum;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Product;
use Botble\Marketplace\Models\Revenue;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Http\Resources\SummaryResource;
use Botble\McpVendorApi\Support\VendorContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class SummaryController extends Controller
{
    public function index(Request $request): SummaryResource
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $vendor = VendorContext::vendor($request);
        $store = VendorContext::store($request);

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : now()->subDays(29)->startOfDay();

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->endOfDay()
            : now()->endOfDay();

        $ordersQuery = Order::query()
            ->where('store_id', $store->getKey())
            ->whereBetween('created_at', [$from, $to]);

        $statusRows = (clone $ordersQuery)
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->get();

        $orderStatuses = [];

        foreach ($statusRows as $row) {
            $status = $row->status;

            if ($status instanceof BackedEnum) {
                $status = $status->value;
            }

            $orderStatuses[(string) $status] = (int) $row->aggregate;
        }

        $lowStockThreshold = (int) config('plugins.mcp-vendor-api.general.inventory.low_stock_threshold', 5);

        $subscription = VendorSubscription::query()
            ->where('customer_id', $vendor->getKey())
            ->orderByDesc('id')
            ->first();

        return new SummaryResource([
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'store' => [
                'id' => (int) $store->getKey(),
                'name' => (string) $store->name,
                'status' => $store->status?->getValue(),
            ],
            'orders_count' => (clone $ordersQuery)->count(),
            'orders_total' => (float) (clone $ordersQuery)->sum('amount'),
            'order_statuses' => $orderStatuses,
            'revenue' => (float) Revenue::query()
                ->where('customer_id', $vendor->getKey())
                ->whereBetween('created_at', [$from, $to])
                ->sum('amount'),
            'low_stock_count' => Product::query()
                ->where('store_id', $store->getKey())
                ->where('is_variation', false)
                ->where('with_storehouse_management', true)
                ->where('quantity', '<=', $lowStockThreshold)
                ->count(),
            'subscription' => $subscription ? [
                'id' => (int) $subscription->getKey(),
                'plan_name' => $subscription->planName(),
                'status' => $subscription->status?->getValue(),
                'is_active' => $subscription->isActive(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
            ] : null,
        ]);
    }
}

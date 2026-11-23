<?php

namespace Botble\McpAdminApi\Http\Controllers;

use BackedEnum;
use Botble\Ecommerce\Models\Order;
use Botble\McpAdminApi\Http\Resources\SummaryResource;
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

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : now()->subDays(29)->startOfDay();

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->endOfDay()
            : now()->endOfDay();

        $ordersQuery = Order::query()->whereBetween('created_at', [$from, $to]);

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

        return new SummaryResource([
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'revenue' => (float) Order::countRevenueByDateRange($from, $to),
            'orders_count' => (clone $ordersQuery)->count(),
            'order_statuses' => $orderStatuses,
        ]);
    }
}

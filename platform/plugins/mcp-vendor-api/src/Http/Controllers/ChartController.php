<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Marketplace\Enums\RevenueTypeEnum;
use Botble\Marketplace\Models\Revenue;
use Botble\McpVendorApi\Support\VendorContext;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The chart on the vendor dashboard, `GET /chart/month` in the panel
 * (`Fronts\RevenueController@getMonthChart`).
 *
 * The panel's query is mirrored line for line: one point per day, per currency,
 * credit revenues added and debit revenues subtracted. The panel answers with the
 * same series plus formatted "earning sales" labels for its chart widget; this
 * endpoint returns the raw totals and the same colour palette instead, because a
 * JSON tool result has no price formatter or chart wrapper to render.
 */
class ChartController extends Controller
{
    /**
     * @var array<int, string>
     */
    protected const COLORS = ['#fcb800', '#80bc00'];

    public function month(Request $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        [$startDate, $endDate] = EcommerceHelper::getDateRangeInReport($request);

        $revenues = Revenue::query()
            ->selectRaw(
                'SUM(CASE WHEN type IS NULL OR type = ? THEN amount WHEN type = ? THEN amount * -1 ELSE 0 END) as amount,
                DATE(created_at) as date,
                currency',
                [RevenueTypeEnum::ADD_AMOUNT, RevenueTypeEnum::SUBTRACT_AMOUNT]
            )
            ->where('customer_id', $vendor->getKey())
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->groupBy('date', 'currency')
            ->get();

        $dates = [];
        $series = [];
        $colors = [];
        $period = CarbonPeriod::create($startDate, $endDate);

        foreach ($period as $date) {
            $dates[] = $date->format('Y-m-d');
        }

        foreach ($revenues->groupBy('currency') as $currency => $rows) {
            $data = [];

            foreach ($period as $date) {
                $data[] = (float) $rows->where('date', $date->format('Y-m-d'))->sum('amount');
            }

            $series[] = [
                'name' => (string) $currency,
                'data' => $data,
                'total' => (float) array_sum($data),
            ];

            $colors[] = self::COLORS[count($colors)] ?? self::COLORS[0];
        }

        return response()->json([
            'data' => [
                'from' => $startDate->toDateString(),
                'to' => $endDate->toDateString(),
                'dates' => $dates,
                'series' => $series,
                'colors' => $colors,
            ],
        ]);
    }
}

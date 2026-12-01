<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Base\Helpers\ChartHelper;
use Botble\Marketplace\Enums\RevenueTypeEnum;
use Botble\Marketplace\Models\Revenue;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Widgets\AverageCommissionCard;
use Botble\Marketplace\Widgets\ProductDistributionChart;
use Botble\Marketplace\Widgets\StoreGrowthChart;
use Botble\Marketplace\Widgets\WithdrawalStatusChart;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\ReportRequest;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/**
 * The panels of the marketplace report screen, as JSON.
 *
 * Every report reuses the widget class the panel renders, so a change to the
 * marketplace report page moves both surfaces together. Two reports need more than
 * the widget's chart options and are mirrored on purpose, with a note on each:
 * the commission card only exposes its chart series, and the top-stores card drops
 * the store names from its series.
 */
class ReportController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var array<string, string>
     */
    protected const REPORTS = [
        'store-growth' => 'Stores created in the period.',
        'commissions' => 'Commission rate, total commission and the change against the previous period.',
        'top-stores' => 'The five stores with the most finished-order revenue in the period.',
        'product-distribution' => 'Product count per store, top ten.',
        'withdrawal-status' => 'Withdrawals in the period, grouped by status.',
    ];

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.reports', 'marketplace_report')) {
            return $denied;
        }

        [$startDate, $endDate] = ChartHelper::getDateRange();

        return response()->json([
            'data' => [
                'reports' => self::REPORTS,
                'date_from' => $startDate->toDateString(),
                'date_to' => $endDate->toDateString(),
            ],
        ]);
    }

    public function show(ReportRequest $request, string $report): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.reports', 'marketplace_report')) {
            return $denied;
        }

        if (! array_key_exists($report, self::REPORTS)) {
            return $this->errorResponse(
                'report_not_found',
                sprintf('Unknown report [%s]. Known reports: %s.', $report, implode(', ', array_keys(self::REPORTS))),
                404
            );
        }

        [$startDate, $endDate] = ChartHelper::getDateRange();

        $payload = [
            'report' => $report,
            'date_from' => $startDate->toDateString(),
            'date_to' => $endDate->toDateString(),
        ];

        return match ($report) {
            'store-growth' => response()->json($payload + ['data' => (new StoreGrowthChart)->getOptions()]),
            'product-distribution' => response()->json($payload + ['data' => (new ProductDistributionChart)->getOptions()]),
            'withdrawal-status' => response()->json($payload + ['data' => (new WithdrawalStatusChart)->getOptions()]),
            'commissions' => response()->json($payload + ['data' => (new AverageCommissionCard)->getOptions() + $this->commissionSummary()]),
            'top-stores' => response()->json($payload + ['data' => $this->topStores()]),
        };
    }

    /**
     * The commission card's own view data is a rendered Blade view, so the numbers
     * behind it are computed here with the widget's query. The rate is commission
     * fees over revenue for finished orders; the change compares the previous
     * window of the same length, exactly as the card does.
     *
     * @return array<string, mixed>
     */
    protected function commissionSummary(): array
    {
        [$startDate, $endDate] = ChartHelper::getDateRange();

        $current = $this->commissionTotals($startDate, $endDate);

        $days = (int) $startDate->diffInDays($endDate);
        $previous = $this->commissionTotals($startDate->copy()->subDays($days), $startDate->copy()->subDay());

        $rate = $current['total_amount'] > 0 ? ($current['total_fee'] / $current['total_amount']) * 100 : 0.0;
        $previousRate = $previous['total_amount'] > 0 ? ($previous['total_fee'] / $previous['total_amount']) * 100 : 0.0;

        return [
            'rate' => round($rate, 2),
            'previous_rate' => round($previousRate, 2),
            'change' => round($rate - $previousRate, 2),
            'total_fee' => round($current['total_fee'], 2),
            'total_amount' => round($current['total_amount'], 2),
        ];
    }

    /**
     * @return array{total_fee: float, total_amount: float}
     */
    protected function commissionTotals(CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $row = Revenue::query()
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->where(function ($query): void {
                $query->whereNull('type')->orWhere('type', RevenueTypeEnum::ADD_AMOUNT);
            })
            ->whereHas('order', function ($query): void {
                $query->where('is_finished', true);
            })
            ->select([
                DB::raw('SUM(fee) as total_fee'),
                DB::raw('SUM(amount) as total_amount'),
            ])
            ->first();

        return [
            'total_fee' => (float) ($row->total_fee ?? 0),
            'total_amount' => (float) ($row->total_amount ?? 0),
        ];
    }

    /**
     * The card's chart options carry revenue values only, which is useless without
     * the store they belong to, so this mirrors its query and keeps the names.
     *
     * @return array<string, mixed>
     */
    protected function topStores(): array
    {
        [$startDate, $endDate] = ChartHelper::getDateRange();

        $stores = Store::query()
            ->join('ec_orders', 'ec_orders.store_id', '=', 'mp_stores.id')
            ->whereDate('ec_orders.created_at', '>=', $startDate)
            ->whereDate('ec_orders.created_at', '<=', $endDate)
            ->where('ec_orders.is_finished', true)
            ->select([
                'mp_stores.id',
                'mp_stores.name',
                DB::raw('COUNT(ec_orders.id) as total_orders'),
                DB::raw('SUM(ec_orders.amount) as total_revenue'),
            ])
            ->groupBy('mp_stores.id', 'mp_stores.name')
            ->orderByDesc('total_revenue')
            ->limit(5)
            ->get();

        return [
            'stores' => $stores->map(fn ($store): array => [
                'store_id' => (int) $store->id,
                'name' => $store->name,
                'total_orders' => (int) $store->total_orders,
                'total_revenue' => round((float) $store->total_revenue, 2),
            ])->all(),
        ];
    }
}

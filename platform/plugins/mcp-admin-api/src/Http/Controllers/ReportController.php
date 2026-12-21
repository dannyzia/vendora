<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Analytics\Abstracts\AnalyticsAbstract;
use Botble\Analytics\Exceptions\InvalidConfiguration;
use Botble\Analytics\Facades\Analytics;
use Botble\Analytics\Period;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Enums\StockStatusEnum;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductView;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Payment\Enums\PaymentStatusEnum;
use Botble\Setting\Facades\Setting;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * The admin report screens as JSON.
 *
 * The panel renders these as Blade widgets and DataTables over AJAX. Each action
 * here returns the numbers behind one of those screens, computed with the same
 * query so a change to the panel's report page moves both surfaces together.
 *
 * Analytics is the exception in one respect: it reads Google Analytics over the
 * network, and the credentials are an admin secret (H1). When they are missing
 * this endpoint answers 409 and never echoes them.
 */
class ReportController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var array<string, string>
     */
    protected const ANALYTICS_REPORTS = [
        'general' => 'Visitors and page views for the period, with the country split.',
        'pages' => 'The ten most visited pages in the period.',
        'browsers' => 'Visitors grouped by browser.',
        'referrers' => 'The ten largest referrers in the period.',
    ];

    /**
     * @var array<string, string>
     */
    protected const ANALYTICS_PERMISSIONS = [
        'general' => 'analytics.general',
        'pages' => 'analytics.page',
        'browsers' => 'analytics.browser',
        'referrers' => 'analytics.referrer',
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * The dashboard report widgets shown on /admin/ecommerce/reports (the general
     * card endpoint the panel polls).
     */
    public function dashboardGeneral(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        $startOfMonth = Carbon::now()->startOfMonth();
        $today = Carbon::now();

        $processingOrders = Order::query()
            ->where(function ($query): void {
                $query
                    ->whereNotIn('status', [OrderStatusEnum::CANCELED, OrderStatusEnum::COMPLETED])
                    ->orWhereNull('completed_at');
            })
            ->whereDate('created_at', '>=', $startOfMonth)
            ->whereDate('created_at', '<=', $today)
            ->count();

        $completedOrders = Order::query()
            ->where(function ($query): void {
                $query
                    ->where('status', OrderStatusEnum::COMPLETED)
                    ->orWhereNotNull('completed_at');
            })
            ->where(function ($query) use ($startOfMonth, $today): void {
                $query
                    ->where(function ($q) use ($startOfMonth, $today): void {
                        $q->whereDate('completed_at', '>=', $startOfMonth)
                            ->whereDate('completed_at', '<=', $today);
                    })
                    ->orWhere(function ($q) use ($startOfMonth, $today): void {
                        $q->whereNull('completed_at')
                            ->whereDate('created_at', '>=', $startOfMonth)
                            ->whereDate('created_at', '<=', $today);
                    });
            })
            ->count();

        $lowStockProducts = Product::query()
            ->where('with_storehouse_management', 1)
            ->where('quantity', '<', 2)
            ->where('quantity', '>', 0)
            ->count();

        $outOfStockProducts = Product::query()
            ->where(function ($query): void {
                $query
                    ->where(function ($q): void {
                        $q->where('with_storehouse_management', 1)
                            ->where('quantity', '<', 1);
                    })
                    ->orWhere(function ($q): void {
                        $q->where('with_storehouse_management', 0)
                            ->where('stock_status', StockStatusEnum::OUT_OF_STOCK);
                    });
            })
            ->count();

        return response()->json([
            'data' => [
                'from' => $startOfMonth->toDateString(),
                'to' => $today->toDateString(),
                'revenue' => (float) Order::countRevenueByDateRange($startOfMonth, $today),
                'processing_orders' => $processingOrders,
                'completed_orders' => $completedOrders,
                'low_stock_products' => $lowStockProducts,
                'out_of_stock_products' => $outOfStockProducts,
            ],
        ]);
    }

    /**
     * The top-selling products table: quantity sold per product for finished
     * orders in the period, ten rows, exactly as the panel's report table.
     */
    public function topSellingProducts(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        [$from, $to] = $this->dateRange($request);

        $query = Product::query()
            ->join('ec_order_product', 'ec_products.id', '=', 'ec_order_product.product_id')
            ->join('ec_orders', 'ec_orders.id', '=', 'ec_order_product.order_id');

        if (is_plugin_active('payment')) {
            $query = $query
                ->leftJoin('payments', 'payments.order_id', '=', 'ec_orders.id')
                ->where(function ($q): void {
                    $q->where('payments.status', PaymentStatusEnum::COMPLETED)
                        ->orWhereNull('ec_orders.payment_id');
                });
        }

        $rows = $query
            ->whereDate('ec_orders.created_at', '>=', $from)
            ->whereDate('ec_orders.created_at', '<=', $to)
            ->where('ec_orders.is_finished', true)
            ->selectRaw('ec_products.id as id, ec_products.is_variation as is_variation, ec_products.name as name, SUM(ec_order_product.qty) as qty')
            ->groupBy('ec_products.id', 'ec_products.is_variation', 'ec_products.name')
            ->orderByDesc('qty')
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'products' => $rows->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'is_variation' => (bool) $row->is_variation,
                    'quantity' => (int) $row->qty,
                ])->all(),
            ],
        ]);
    }

    /**
     * The most viewed published products in the period (the trending table).
     */
    public function trendingProducts(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        [$from, $to] = $this->dateRange($request);

        $rows = Product::query()
            ->select([
                'id',
                'name',
                'views_count' => ProductView::query()
                    ->selectRaw('SUM(views) as views_count')
                    ->whereColumn('product_id', 'ec_products.id')
                    ->whereDate('date', '>=', $from)
                    ->whereDate('date', '<=', $to)
                    ->groupBy('product_id'),
            ])
            ->wherePublished()
            ->where('is_variation', false)
            ->orderByDesc('views_count')
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'products' => $rows->map(fn ($row): array => [
                    'id' => (int) $row->id,
                    'name' => $row->name,
                    'views' => (int) $row->views_count,
                ])->all(),
            ],
        ]);
    }

    /**
     * The recent finished orders table, ten newest in the period.
     */
    public function recentOrders(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        [$from, $to] = $this->dateRange($request);

        $with = ['user'];

        if (is_plugin_active('payment')) {
            $with[] = 'payment';
        }

        $orders = Order::query()
            ->select(['id', 'status', 'code', 'user_id', 'created_at', 'amount', 'tax_amount', 'payment_id'])
            ->with($with)
            ->where('is_finished', true)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->latest()
            ->limit(10)
            ->get();

        return response()->json([
            'data' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'orders' => $orders->map(fn (Order $order): array => [
                    'id' => (int) $order->id,
                    'code' => $order->code,
                    'status' => $this->enumValue($order->status),
                    'amount' => (float) $order->amount,
                    'tax_amount' => (float) $order->tax_amount,
                    'paid' => (bool) $order->is_confirmed,
                    'payment_status' => $order->payment ? $this->enumValue($order->payment->status) : null,
                    'customer' => $order->user?->name,
                    'created_at' => $order->created_at?->toIso8601String(),
                ])->all(),
            ],
        ]);
    }

    /**
     * The report widget configuration screen: the widget catalogue plus this
     * admin's saved selection.
     */
    public function widgets(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        return response()->json([
            'data' => [
                'available_widgets' => $this->availableWidgets(),
                'selected_widgets' => $this->selectedWidgets(),
            ],
        ]);
    }

    /**
     * Save this admin's widget selection. The panel stores it as a per-user
     * setting, so the write is scoped to the caller and never touches another
     * admin's choice.
     */
    public function saveWidgets(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'report_widgets');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($denied = $this->denyMissingPermission($request, 'ecommerce.report.index', 'report')) {
            return $denied;
        }

        $validated = $request->validate([
            'widgets' => ['required', 'array'],
            'widgets.*' => ['string', 'max:255'],
        ]);

        $before = $this->selectedWidgets();
        $dryRun = $request->boolean('dry_run', true);

        $payload = [
            'dry_run' => $dryRun,
            'before' => $before,
            'after' => $validated['widgets'],
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'report_widgets', null, $key, true, ['widgets' => $before], ['widgets' => $validated['widgets']]);

            return response()->json($payload + ['data' => ['saved' => false]]);
        }

        Setting::set($this->widgetSettingKey(), json_encode(array_values($validated['widgets'])))->save();

        $this->auditSuccess($request, 'report_widgets', null, $key, false, ['widgets' => $before], ['widgets' => $validated['widgets']]);

        $payload['data'] = ['saved' => true, 'widgets' => $this->selectedWidgets()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The blog report screen: post, view, category and tag counts with the top
     * viewed and newest posts.
     */
    public function blog(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'blog.reports', 'report')) {
            return $denied;
        }

        $postModel = 'Botble\\Blog\\Models\\Post';

        if (! class_exists($postModel)) {
            return $this->errorResponse(
                'blog_not_installed',
                'The blog plugin is not installed on this instance.',
                409
            );
        }

        $categoryModel = 'Botble\\Blog\\Models\\Category';
        $tagModel = 'Botble\\Blog\\Models\\Tag';

        $topViewed = $postModel::query()
            ->orderByDesc('views')
            ->limit(10)
            ->get(['id', 'name', 'views', 'status', 'created_at']);

        $recent = $postModel::query()
            ->latest()
            ->limit(10)
            ->get(['id', 'name', 'views', 'status', 'created_at']);

        $perCategory = $categoryModel::query()
            ->withCount('posts')
            ->orderByDesc('posts_count')
            ->limit(10)
            ->get(['id', 'name']);

        return response()->json([
            'data' => [
                'total_posts' => $postModel::query()->count(),
                'total_views' => (int) $postModel::query()->sum('views'),
                'total_categories' => $categoryModel::query()->count(),
                'total_tags' => $tagModel::query()->count(),
                'published_posts' => $postModel::query()->wherePublished()->count(),
                'draft_posts' => $postModel::query()->where('status', 'draft')->count(),
                'pending_posts' => $postModel::query()->where('status', 'pending')->count(),
                'top_viewed_posts' => $topViewed->map(fn ($post): array => $this->postRow($post))->all(),
                'recent_posts' => $recent->map(fn ($post): array => $this->postRow($post))->all(),
                'posts_per_category' => $perCategory->map(fn ($category): array => [
                    'id' => (int) $category->id,
                    'name' => $category->name,
                    'posts_count' => (int) $category->posts_count,
                ])->all(),
            ],
        ]);
    }

    /**
     * One Google Analytics report. The panel renders each of these as a dashboard
     * widget; the numbers are the same, and missing credentials answer 409 rather
     * than 500 so a caller can tell "not configured" from "broken".
     */
    public function analytics(Request $request, string $report): JsonResponse
    {
        if (! array_key_exists($report, self::ANALYTICS_REPORTS)) {
            return $this->errorResponse(
                'report_not_found',
                sprintf('Unknown analytics report [%s]. Known reports: %s.', $report, implode(', ', array_keys(self::ANALYTICS_REPORTS))),
                404
            );
        }

        if ($denied = $this->denyMissingPermission($request, self::ANALYTICS_PERMISSIONS[$report], 'report')) {
            return $denied;
        }

        if (! class_exists(AnalyticsAbstract::class)) {
            return $this->analyticsUnavailable('The analytics plugin is not installed on this instance.');
        }

        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $days = (int) ($validated['days'] ?? 30);

        try {
            $period = Period::days($days);
        } catch (Throwable $exception) {
            return $this->errorResponse('invalid_period', $exception->getMessage(), 422);
        }

        try {
            $data = match ($report) {
                'general' => $this->analyticsGeneral($period),
                'pages' => ['pages' => $this->analyticsPages($request, $period)],
                'browsers' => ['browsers' => Analytics::fetchTopBrowsers($period)->toArray()],
                'referrers' => ['referrers' => $this->analyticsReferrers($period)],
            };
        } catch (InvalidConfiguration $exception) {
            return $this->analyticsUnavailable(
                $exception->getMessage() ?: 'Google Analytics credentials are not configured.'
            );
        } catch (Throwable $exception) {
            return $this->errorResponse('analytics_query_failed', $exception->getMessage(), 502);
        }

        return response()->json([
            'data' => array_merge([
                'report' => $report,
                'date_from' => $period->startDate->toDateString(),
                'date_to' => $period->endDate->toDateString(),
            ], $data),
        ]);
    }

    /**
     * The "test connection" button on the analytics settings screen: one row of
     * sessions. Read-only against Google; it never changes the stored credentials.
     */
    public function testAnalyticsConnection(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'analytics.settings', 'report')) {
            return $denied;
        }

        if (! class_exists(AnalyticsAbstract::class)) {
            return $this->analyticsUnavailable('The analytics plugin is not installed on this instance.');
        }

        try {
            $row = Analytics::dateRange(Period::days(1))->metrics('sessions')->limit(1)->get();
        } catch (InvalidConfiguration $exception) {
            return $this->analyticsUnavailable(
                $exception->getMessage() ?: 'Google Analytics credentials are not configured.'
            );
        } catch (Throwable $exception) {
            return $this->errorResponse('analytics_connection_failed', $exception->getMessage(), 502);
        }

        return response()->json([
            'data' => [
                'connected' => true,
                'sample_rows' => $row->count(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function analyticsGeneral(Period $period): array
    {
        $totals = Analytics::performQuery($period, ['sessions', 'totalUsers', 'screenPageViews', 'bounceRate'])
            ->first() ?: [];

        $visitorData = [];

        foreach (Analytics::performQuery($period, ['totalUsers', 'screenPageViews'], 'date')->toArray() as $dateRow) {
            $dateRow = array_values($dateRow);

            $visitorData[$dateRow[0]] = [
                'date' => $dateRow[0],
                'visitors' => $dateRow[1],
                'page_views' => $dateRow[2],
            ];
        }

        ksort($visitorData);

        $countries = [];

        foreach (Analytics::performQuery($period, 'sessions', 'countryIsoCode')->toArray() as $item) {
            $item = array_values($item);

            $countries[] = [
                'country' => $item[0],
                'sessions' => $item[1],
            ];
        }

        return [
            'totals' => [
                'sessions' => (int) Arr::get($totals, 'sessions', 0),
                'users' => (int) Arr::get($totals, 'totalUsers', 0),
                'page_views' => (int) Arr::get($totals, 'screenPageViews', 0),
                'bounce_rate' => (float) Arr::get($totals, 'bounceRate', 0),
            ],
            'daily' => array_values($visitorData),
            'countries' => $countries,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function analyticsPages(Request $request, Period $period): array
    {
        $schema = $request->getScheme().'://';

        $pages = [];

        foreach (Analytics::fetchMostVisitedPages($period, 10) as $item) {
            if (empty($item['fullPageUrl'])) {
                continue;
            }

            $pageUrl = $item['fullPageUrl'];

            if (! Str::startsWith($pageUrl, $schema)) {
                $pageUrl = $schema.$pageUrl;
            }

            $pages[] = [
                'title' => $item['pageTitle'],
                'url' => $pageUrl,
                'page_views' => $item['screenPageViews'] ?? $item['pageViews'],
            ];
        }

        return $pages;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function analyticsReferrers(Period $period): array
    {
        $referrers = [];

        foreach (Analytics::fetchTopReferrers($period, 10) as $item) {
            $referrers[] = [
                'url' => $item['sessionSource'] ?? $item['url'],
                'page_views' => $item['screenPageViews'] ?? $item['pageViews'],
            ];
        }

        return $referrers;
    }

    protected function analyticsUnavailable(string $message): JsonResponse
    {
        return $this->errorResponse(
            'analytics_not_configured',
            $message,
            409
        );
    }

    /**
     * The widget catalogue the panel's configuration screen lists.
     *
     * @return array<string, array<string, string>>
     */
    protected function availableWidgets(): array
    {
        return [
            'Botble\Ecommerce\Widgets\RevenueCard' => [
                'name' => 'Revenue',
                'category' => 'financial',
            ],
            'Botble\Ecommerce\Widgets\ProfitCard' => [
                'name' => 'Profit',
                'category' => 'financial',
            ],
            'Botble\Ecommerce\Widgets\ExpensesCard' => [
                'name' => 'Expenses',
                'category' => 'financial',
            ],
            'Botble\Ecommerce\Widgets\AverageOrderValueCard' => [
                'name' => 'Average order value',
                'category' => 'financial',
            ],
            'Botble\Ecommerce\Widgets\NewOrderCard' => [
                'name' => 'Orders',
                'category' => 'activity',
            ],
            'Botble\Ecommerce\Widgets\TopSellingProductsTable' => [
                'name' => 'Top selling products',
                'category' => 'activity',
            ],
            'Botble\Ecommerce\Widgets\RecentOrdersTable' => [
                'name' => 'Recent orders',
                'category' => 'activity',
            ],
            'Botble\Ecommerce\Widgets\TrendingProductsTable' => [
                'name' => 'Trending products',
                'category' => 'activity',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function selectedWidgets(): array
    {
        $stored = setting($this->widgetSettingKey());

        if (! is_string($stored) || $stored === '') {
            return [];
        }

        $decoded = json_decode($stored, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    protected function widgetSettingKey(): string
    {
        return 'ecommerce_report_widgets_user_'.(int) Auth::id();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function dateRange(Request $request): array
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

        return [$from, $to];
    }

    /**
     * @return array<string, mixed>
     */
    protected function postRow(mixed $post): array
    {
        return [
            'id' => (int) $post->id,
            'name' => $post->name,
            'views' => (int) $post->views,
            'status' => $this->enumValue($post->status),
            'created_at' => $post->created_at?->toIso8601String(),
        ];
    }

    /**
     * Botble's enums are not PHP backed enums, they expose a public $value.
     */
    protected function enumValue(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_object($value) && method_exists($value, 'getValue')) {
            return $value->getValue();
        }

        if (is_object($value) && property_exists($value, 'value')) {
            return $value->value;
        }

        return $value;
    }
}

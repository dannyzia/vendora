<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Enums\RevenueTypeEnum;
use Botble\Marketplace\Models\Revenue;
use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\CreateStoreRevenueRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The marketplace revenue ledger (mp_customer_revenues).
 *
 * Read endpoints back the panel's revenue screens. The write mirrors
 * StoreRevenueController::store: one ledger row plus the vendor balance move, in a
 * transaction. MONEY PATH — every live write needs confirm_financial_action.
 */
class RevenueController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.view', 'store_revenue')) {
            return $denied;
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', 'string'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Revenue::query()->with(['customer', 'order']);

        if (! empty($validated['customer_id'])) {
            $query->where('customer_id', (int) $validated['customer_id']);
        }

        if (! empty($validated['store_id'])) {
            $customerId = Store::query()->whereKey((int) $validated['store_id'])->value('customer_id');

            if ($customerId === null) {
                return response()->json([
                    'data' => [],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $this->perPage($request), 'total' => 0],
                ]);
            }

            $query->where('customer_id', (int) $customerId);
        }

        if (! empty($validated['type'])) {
            $query->where('type', (string) $validated['type']);
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }

        $revenues = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->through(fn (Revenue $revenue): array => $this->snapshot($revenue));

        return response()->json([
            'data' => $revenues->items(),
            'meta' => [
                'current_page' => $revenues->currentPage(),
                'last_page' => $revenues->lastPage(),
                'per_page' => $revenues->perPage(),
                'total' => $revenues->total(),
            ],
            'types' => EnumValues::of(RevenueTypeEnum::class),
        ]);
    }

    public function forStore(Request $request, string|int $storeId): JsonResponse
    {
        $storeId = (int) $storeId;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.view', 'store', $storeId)) {
            return $denied;
        }

        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            return response()->json(['message' => sprintf('No store with id %d.', $storeId), 'code' => 'store_not_found'], 404);
        }

        $customer = $store->customer;

        if (! $customer instanceof Customer || ! $customer->getKey()) {
            return response()->json(['message' => 'The store has no customer account.', 'code' => 'store_customer_missing'], 404);
        }

        $validated = $request->validate([
            'type' => ['nullable', 'string'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Revenue::query()->where('customer_id', $customer->getKey());

        if (! empty($validated['type'])) {
            $query->where('type', (string) $validated['type']);
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }

        $revenues = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->through(fn (Revenue $revenue): array => $this->snapshot($revenue));

        return response()->json([
            'data' => $revenues->items(),
            'meta' => [
                'current_page' => $revenues->currentPage(),
                'last_page' => $revenues->lastPage(),
                'per_page' => $revenues->perPage(),
                'total' => $revenues->total(),
            ],
            'store' => [
                'id' => (int) $store->getKey(),
                'name' => (string) $store->name,
            ],
            'balance' => [
                'balance' => (float) $customer->balance,
                'total_revenue' => (float) $customer->total_revenue,
                'currency' => $this->currencyTitle(),
            ],
            'types' => EnumValues::of(RevenueTypeEnum::class),
        ]);
    }

    public function store(CreateStoreRevenueRequest $request, string|int $storeId): JsonResponse
    {
        $storeId = (int) $storeId;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.revenue.create', 'store', $storeId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store_revenue', $storeId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            return $this->reject($request, 'store_revenue', $storeId, 'store_not_found', sprintf('No store with id %d.', $storeId), 404, [], $key);
        }

        $customer = $store->customer;

        if (! $customer instanceof Customer || ! $customer->getKey()) {
            return $this->reject($request, 'store_revenue', $storeId, 'store_customer_missing', 'The store has no customer account, so there is no ledger to write to.', 422, [], $key);
        }

        $validated = $request->validated();
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'store_revenue',
                $storeId,
                'financial_confirmation_required',
                'This writes to a vendor balance. Re-run with dry_run=false and confirm_financial_action=true after a human approved it.',
                422,
                ['amount' => (float) $validated['amount'], 'type' => $validated['type']],
                $key
            );
        }

        $amount = (float) $validated['amount'];
        $type = (string) $validated['type'];
        $adds = $type === RevenueTypeEnum::ADD_AMOUNT;
        $signed = $adds ? $amount : -$amount;

        $before = [
            'balance' => (float) $customer->balance,
            'total_revenue' => (float) $customer->total_revenue,
        ];

        $after = [
            'balance' => round($before['balance'] + $signed, 2),
            'total_revenue' => round($before['total_revenue'] + $signed, 2),
        ];

        $entry = [
            'customer_id' => (int) $customer->getKey(),
            'type' => $type,
            'amount' => $amount,
            'sub_amount' => $amount,
            'fee' => 0,
            'currency' => $this->currencyTitle(),
            'current_balance' => $before['balance'],
            'description' => $validated['description'] ?? null,
            'order_id' => 0,
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'store_revenue', $storeId, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'would_create' => $entry,
                'data' => $after,
            ]);
        }

        try {
            $revenue = DB::transaction(function () use ($customer, $entry, $signed): Revenue {
                $revenue = Revenue::query()->create(array_merge($entry, [
                    'user_id' => Auth::id() ?? 0,
                ]));

                $customer->balance = (float) $customer->balance + $signed;
                $customer->total_revenue = (float) $customer->total_revenue + $signed;
                $customer->save();

                return $revenue;
            });
        } catch (Throwable $exception) {
            return $this->reject($request, 'store_revenue', $storeId, 'store_revenue_write_failed', $exception->getMessage(), 500, [], $key);
        }

        $state = [
            'balance' => (float) $customer->refresh()->balance,
            'total_revenue' => (float) $customer->total_revenue,
        ];

        $this->auditSuccess($request, 'store_revenue', $storeId, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => array_merge($this->snapshot($revenue), $state),
            'revenue' => $this->snapshot($revenue),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The active currency title, or the configured code when the currency tables
     * are not booted (the panel reads the same value for the ledger row).
     */
    protected function currencyTitle(): string
    {
        try {
            return (string) get_application_currency()->title;
        } catch (Throwable) {
            return (string) setting('ecommerce_currency', 'USD');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Revenue $revenue): array
    {
        return [
            'id' => (int) $revenue->getKey(),
            'customer_id' => $revenue->customer_id !== null ? (int) $revenue->customer_id : null,
            'order_id' => $revenue->order_id !== null ? (int) $revenue->order_id : null,
            'type' => $revenue->type?->getValue(),
            'amount' => (float) $revenue->amount,
            'sub_amount' => (float) $revenue->sub_amount,
            'fee' => (float) $revenue->fee,
            'current_balance' => (float) $revenue->current_balance,
            'currency' => $revenue->currency,
            'description' => $revenue->description !== null ? (string) $revenue->description : null,
            'customer_name' => $revenue->customer?->name !== null ? (string) $revenue->customer->name : null,
            'created_at' => (string) $revenue->created_at,
        ];
    }
}

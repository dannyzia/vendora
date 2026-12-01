<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Enums\SubscriptionStatusEnum;
use Botble\Marketplace\Models\SubscriptionPlan;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\Marketplace\Services\ManageVendorSubscriptionService;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\ExtendVendorSubscriptionRequest;
use Botble\McpAdminApi\Http\Requests\RejectVendorSubscriptionRequest;
use Botble\McpAdminApi\Http\Requests\SaveVendorSubscriptionRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Marketplace vendor subscriptions: the approval queue and the admin actions that
 * move a vendor between plans.
 *
 * Every state transition is delegated to Botble's ManageVendorSubscriptionService,
 * so an approval through this API behaves exactly like an approval in the panel:
 * same payment update, same invoice, same notification, same logs. This is a P0
 * money path: dry runs never call the service.
 */
class VendorSubscriptionController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected ManageVendorSubscriptionService $subscriptions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.index', 'vendor_subscription')) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(SubscriptionStatusEnum::class))],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'subscription_plan_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = VendorSubscription::query()->with([
            'customer' => fn ($customer) => $customer->select(['id', 'name', 'email']),
            'plan' => fn ($plan) => $plan->select(['id', 'name', 'price', 'duration_unit', 'duration_value']),
        ]);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['customer_id'])) {
            $query->where('customer_id', (int) $validated['customer_id']);
        }

        if (! empty($validated['subscription_plan_id'])) {
            $query->where('subscription_plan_id', (int) $validated['subscription_plan_id']);
        }

        if (! empty($validated['search'])) {
            $search = (string) $validated['search'];
            $query->whereHas('customer', function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $subscriptions = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->through(fn (VendorSubscription $subscription): array => $this->snapshot($subscription));

        return response()->json([
            'data' => $subscriptions->items(),
            'meta' => [
                'current_page' => $subscriptions->currentPage(),
                'last_page' => $subscriptions->lastPage(),
                'per_page' => $subscriptions->perPage(),
                'total' => $subscriptions->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.index', 'vendor_subscription', $id)) {
            return $denied;
        }

        $subscription = $this->find($id);

        if (! $subscription instanceof VendorSubscription) {
            return $this->errorResponse('vendor_subscription_not_found', sprintf('No vendor subscription with id %d.', $id), 404);
        }

        $subscription->load([
            'customer',
            'plan',
            'invoices' => fn ($invoices) => $invoices->select(['id', 'vendor_subscription_id', 'code', 'amount', 'status', 'created_at']),
        ]);

        return response()->json([
            'data' => $this->snapshot($subscription) + [
                'invoices' => $subscription->invoices->map(fn ($invoice): array => [
                    'id' => (int) $invoice->getKey(),
                    'code' => $invoice->code,
                    'amount' => (float) $invoice->amount,
                    'status' => $invoice->status?->getValue() ?? $invoice->status,
                    'created_at' => (string) $invoice->created_at,
                ])->all(),
            ],
        ]);
    }

    /**
     * Grant a plan to a vendor with no payment. This is the admin "add subscription" screen.
     */
    public function store(SaveVendorSubscriptionRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.create', 'vendor_subscription')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'vendor_subscription');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = $request->validated();

        $vendor = Customer::query()->find((int) $data['customer_id']);
        $plan = SubscriptionPlan::query()->find((int) $data['subscription_plan_id']);

        if (! $vendor instanceof Customer) {
            return $this->reject($request, 'vendor_subscription', null, 'vendor_not_found', 'No customer with that id.', 404, [], $key);
        }

        if (! $plan instanceof SubscriptionPlan) {
            return $this->reject($request, 'vendor_subscription', null, 'subscription_plan_not_found', 'No subscription plan with that id.', 404, [], $key);
        }

        $preview = [
            'customer_id' => (int) $vendor->getKey(),
            'vendor' => ['id' => (int) $vendor->getKey(), 'name' => $vendor->name, 'email' => $vendor->email],
            'subscription_plan_id' => (int) $plan->getKey(),
            'plan_name' => $plan->name,
            'amount' => 0.0,
            'ends_at' => $data['ends_at'] ?? null,
            'auto_renew' => (bool) ($data['auto_renew'] ?? false),
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'vendor_subscription', null, $key, true, [], $preview);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $preview,
                'data' => $preview,
            ]);
        }

        try {
            $subscription = $this->subscriptions->assign(
                $vendor,
                $plan,
                isset($data['ends_at']) && $data['ends_at'] ? Carbon::parse((string) $data['ends_at']) : null
            );

            if (array_key_exists('auto_renew', $data)) {
                $subscription->fill(['auto_renew' => (bool) $data['auto_renew']])->save();
            }
        } catch (LogicException $exception) {
            return $this->reject($request, 'vendor_subscription', null, 'subscription_not_allowed', $exception->getMessage(), 422, [], $key);
        }

        $subscription->refresh();
        $after = $this->snapshot($subscription);

        $this->auditSuccess($request, 'vendor_subscription', (int) $subscription->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $subscription = $this->find($id);

        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.approve', 'vendor_subscription', $id)) {
            return $denied;
        }

        if (! $subscription instanceof VendorSubscription) {
            return $this->errorResponse('vendor_subscription_not_found', sprintf('No vendor subscription with id %d.', $id), 404);
        }

        if (! $subscription->isPending()) {
            return $this->errorResponse(
                'subscription_not_pending',
                'Only a pending subscription can be approved.',
                422,
                ['status' => $subscription->status?->getValue()]
            );
        }

        return $this->transition(
            $request,
            $subscription,
            'approved',
            fn (VendorSubscription $model): VendorSubscription => $this->subscriptions->approve($model)
        );
    }

    public function reject(RejectVendorSubscriptionRequest $request, int $id): JsonResponse
    {
        $subscription = $this->find($id);

        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.approve', 'vendor_subscription', $id)) {
            return $denied;
        }

        if (! $subscription instanceof VendorSubscription) {
            return $this->errorResponse('vendor_subscription_not_found', sprintf('No vendor subscription with id %d.', $id), 404);
        }

        if (! $subscription->isPending()) {
            return $this->errorResponse(
                'subscription_not_pending',
                'Only a pending subscription can be rejected.',
                422,
                ['status' => $subscription->status?->getValue()]
            );
        }

        $reason = (string) $request->validated()['reason'];

        return $this->transition(
            $request,
            $subscription,
            'rejected',
            fn (VendorSubscription $model): VendorSubscription => $this->subscriptions->reject($model, $reason),
            ['rejected_reason' => $reason]
        );
    }

    public function extend(ExtendVendorSubscriptionRequest $request, int $id): JsonResponse
    {
        $subscription = $this->find($id);

        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.edit', 'vendor_subscription', $id)) {
            return $denied;
        }

        if (! $subscription instanceof VendorSubscription) {
            return $this->errorResponse('vendor_subscription_not_found', sprintf('No vendor subscription with id %d.', $id), 404);
        }

        if ($subscription->isLifetime()) {
            return $this->errorResponse(
                'lifetime_subscription',
                'A lifetime subscription has no end date, so there is nothing to extend.',
                422
            );
        }

        $days = (int) $request->validated()['days'];

        return $this->transition(
            $request,
            $subscription,
            'extended',
            fn (VendorSubscription $model): VendorSubscription => $this->subscriptions->extend($model, $days),
            ['days' => $days]
        );
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $subscription = $this->find($id);

        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendor-subscriptions.edit', 'vendor_subscription', $id)) {
            return $denied;
        }

        if (! $subscription instanceof VendorSubscription) {
            return $this->errorResponse('vendor_subscription_not_found', sprintf('No vendor subscription with id %d.', $id), 404);
        }

        if ($subscription->status?->getValue() === SubscriptionStatusEnum::CANCELLED) {
            return $this->errorResponse(
                'subscription_already_cancelled',
                'This subscription is already cancelled.',
                422
            );
        }

        return $this->transition(
            $request,
            $subscription,
            'cancelled',
            fn (VendorSubscription $model): VendorSubscription => $this->subscriptions->cancel($model)
        );
    }

    /**
     * The approval queue and the plan actions are money: a dry run reports the
     * current state without calling the service at all.
     */
    protected function transition(
        Request $request,
        VendorSubscription $subscription,
        string $action,
        callable $apply,
        array $meta = []
    ): JsonResponse {
        $id = (int) $subscription->getKey();
        $key = $this->idempotencyKeyOrFail($request, 'vendor_subscription', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $before = $this->snapshot($subscription);

        if ($dryRun) {
            $this->auditSuccess($request, 'vendor_subscription', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'action' => $action,
                'data' => $before + $meta,
            ]);
        }

        try {
            $result = $apply($subscription);
        } catch (LogicException $exception) {
            return $this->reject($request, 'vendor_subscription', $id, 'subscription_transition_rejected', $exception->getMessage(), 422, [], $key);
        }

        $result->refresh();
        $after = $this->snapshot($result) + $meta;

        $this->auditSuccess($request, 'vendor_subscription', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'action' => $action,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function find(int $id): ?VendorSubscription
    {
        $subscription = VendorSubscription::query()->find($id);

        return $subscription instanceof VendorSubscription ? $subscription : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(VendorSubscription $subscription): array
    {
        $vendor = $subscription->customer;

        return [
            'id' => (int) $subscription->getKey(),
            'status' => $subscription->status?->getValue(),
            'customer_id' => (int) $subscription->customer_id,
            'vendor' => $vendor ? [
                'id' => (int) $vendor->getKey(),
                'name' => $vendor->name,
                'email' => $vendor->email,
            ] : null,
            'subscription_plan_id' => $subscription->subscription_plan_id !== null ? (int) $subscription->subscription_plan_id : null,
            'plan_name' => $subscription->planName(),
            'amount' => (float) $subscription->amount,
            'currency' => $subscription->currency,
            'starts_at' => $subscription->starts_at?->toDateTimeString(),
            'ends_at' => $subscription->ends_at?->toDateTimeString(),
            'auto_renew' => (bool) $subscription->auto_renew,
            'is_lifetime' => $subscription->isLifetime(),
            'is_active' => $subscription->isActive(),
            'rejected_reason' => $subscription->rejected_reason,
            'cancelled_at' => $subscription->cancelled_at?->toDateTimeString(),
        ];
    }
}

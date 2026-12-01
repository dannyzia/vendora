<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Marketplace\Models\SubscriptionPlan;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\SaveSubscriptionPlanRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Marketplace subscription plans: the catalogue every vendor buys from.
 *
 * A plan's options carry quotas and, in hybrid mode, commission rates, so every
 * write here goes through the same permission, idempotency, dry-run and audit
 * pipeline as the rest of the API.
 */
class SubscriptionPlanController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.subscription-plans.index', 'subscription_plan')) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(BaseStatusEnum::class))],
            'search' => ['nullable', 'string', 'max:120'],
            'is_default' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = SubscriptionPlan::query();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (array_key_exists('is_default', $validated) && $validated['is_default'] !== null) {
            $query->where('is_default', (bool) $validated['is_default']);
        }

        if (! empty($validated['search'])) {
            $search = (string) $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%');
            });
        }

        $plans = $query
            ->orderBy('order')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->through(fn (SubscriptionPlan $plan): array => $this->snapshot($plan));

        return response()->json([
            'data' => $plans->items(),
            'meta' => [
                'current_page' => $plans->currentPage(),
                'last_page' => $plans->lastPage(),
                'per_page' => $plans->perPage(),
                'total' => $plans->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.subscription-plans.index', 'subscription_plan', $id)) {
            return $denied;
        }

        $plan = SubscriptionPlan::query()->find($id);

        if (! $plan instanceof SubscriptionPlan) {
            return $this->errorResponse('subscription_plan_not_found', sprintf('No subscription plan with id %d.', $id), 404);
        }

        return response()->json(['data' => $this->snapshot($plan)]);
    }

    public function store(SaveSubscriptionPlanRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveSubscriptionPlanRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.subscription-plans.destroy', 'subscription_plan', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'subscription_plan', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $plan = SubscriptionPlan::query()->find($id);

        if (! $plan instanceof SubscriptionPlan) {
            return $this->reject($request, 'subscription_plan', $id, 'subscription_plan_not_found', sprintf('No subscription plan with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'subscription_plan',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $before = $this->snapshot($plan);

        if ($dryRun) {
            $this->auditSuccess($request, 'subscription_plan', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        $activeSubscriptions = $plan->subscriptions()->active()->count();

        try {
            $plan->delete();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'subscription_plan',
                $id,
                'subscription_plan_delete_failed',
                'The plan could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'subscription_plan', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => [
                'id' => $id,
                'deleted' => true,
                'active_subscriptions' => $activeSubscriptions,
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Shared create/update pipeline.
     */
    protected function write(SaveSubscriptionPlanRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;
        $permission = $isCreate ? 'marketplace.subscription-plans.create' : 'marketplace.subscription-plans.edit';

        if ($denied = $this->denyMissingPermission($request, $permission, 'subscription_plan', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'subscription_plan', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        $plan = null;

        if (! $isCreate) {
            $plan = SubscriptionPlan::query()->find($id);

            if (! $plan instanceof SubscriptionPlan) {
                return $this->reject($request, 'subscription_plan', $id, 'subscription_plan_not_found', sprintf('No subscription plan with id %d.', $id), 404, [], $key);
            }
        }

        $before = $plan instanceof SubscriptionPlan ? $this->snapshot($plan) : null;

        // A paid default plan would silently charge every vendor without a subscription,
        // so the merged (stored + incoming) values are checked, not just the payload.
        $effectivePrice = (float) ($data['price'] ?? $plan?->price ?? 0);
        $effectiveDefault = (bool) ($data['is_default'] ?? $plan?->is_default ?? false);

        if ($effectiveDefault && $effectivePrice > 0) {
            return $this->reject(
                $request,
                'subscription_plan',
                $id,
                'default_plan_must_be_free',
                'A default plan must be free: every vendor without a subscription receives it automatically.',
                422,
                ['price' => $effectivePrice],
                $key
            );
        }

        $after = $this->plan($before ?? [], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'subscription_plan', $id, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            if (! $plan instanceof SubscriptionPlan) {
                $plan = new SubscriptionPlan;
            }

            $options = $data['options'] ?? null;

            $plan->fill(Arr::except($data, ['options']));

            if (is_array($options)) {
                $plan->fillOptions($options);
            }

            $plan->save();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'subscription_plan',
                $id,
                'subscription_plan_write_failed',
                'The plan could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $plan->refresh();
        $afterState = $this->snapshot($plan);

        $this->auditSuccess($request, 'subscription_plan', (int) $plan->getKey(), $key, false, $before ?? [], $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(SubscriptionPlan $plan): array
    {
        return [
            'id' => (int) $plan->getKey(),
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => (float) $plan->price,
            'duration_value' => (int) $plan->duration_value,
            'duration_unit' => (string) $plan->duration_unit,
            'is_default' => (bool) $plan->is_default,
            'is_free' => $plan->isFree(),
            'is_lifetime' => $plan->isLifetime(),
            'order' => (int) $plan->order,
            'status' => $plan->status?->getValue(),
            'options' => $plan->getOptions(),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function plan(array $before, array $data): array
    {
        $after = array_merge($before, $data);

        if (isset($data['options']) && is_array($data['options'])) {
            $options = array_merge(
                (array) ($before['options'] ?? SubscriptionPlan::defaultOptions()),
                $data['options']
            );

            $after['options'] = array_intersect_key($options, SubscriptionPlan::defaultOptions());
        }

        unset($after['dry_run']);

        return $after;
    }
}

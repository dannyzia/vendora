<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Enums\ShippingRuleTypeEnum;
use Botble\Ecommerce\Models\Shipping;
use Botble\Ecommerce\Models\ShippingRule;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveShippingRuleRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Shipping methods (regions) and their rules.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\ShippingMethodController: creating a
 * region also creates its default `based_on_price` rule, copied from the catch-all
 * region, and deleting the last rule of a region deletes the region.
 *
 * The per-location adjustments (`shipping_rule_items`) of a location-based rule are
 * not part of this controller.
 */
class ShippingMethodController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_delete', 'idempotency_key'];

    /**
     * @var string[]
     */
    protected const LOCATION_TYPES = [
        ShippingRuleTypeEnum::BASED_ON_ZIPCODE,
        ShippingRuleTypeEnum::BASED_ON_ZIPCODE_AND_WEIGHT,
        ShippingRuleTypeEnum::BASED_ON_LOCATION,
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping')) {
            return $denied;
        }

        $regions = Shipping::query()
            ->with(['rules' => fn ($query) => $query->orderBy('id')])
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $regions->map(fn (Shipping $region): array => [
                'id' => (int) $region->getKey(),
                'title' => $region->title,
                'country' => $region->country,
                'rules' => $region->rules->map(fn (ShippingRule $rule): array => $this->ruleSnapshot($rule))->all(),
            ])->all(),
            'meta' => ['total' => $regions->count()],
        ]);
    }

    /**
     * Mirror of postCreateRegion: the region is created together with its default
     * `based_on_price` rule, and the rule copies the price band of the catch-all region.
     */
    public function createRegion(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping', null);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'country' => ['required', 'string', 'max:120'],
            'title' => ['sometimes', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        $country = $validated['country'];
        $title = $validated['title'] ?? $country;
        $dryRun = $request->boolean('dry_run', true);

        $default = DB::table('ec_shipping')
            ->whereNull('country')
            ->join('ec_shipping_rules', 'ec_shipping_rules.shipping_id', '=', 'ec_shipping.id')
            ->select(['ec_shipping_rules.from', 'ec_shipping_rules.to', 'ec_shipping_rules.price'])
            ->first();

        $after = [
            'title' => $title,
            'country' => $country,
            'rule' => [
                'name' => 'Delivery',
                'type' => ShippingRuleTypeEnum::BASED_ON_PRICE,
                'price' => (float) ($default->price ?? 0),
                'from' => (float) ($default->from ?? 0),
                'to' => $default->to === null ? null : (float) $default->to,
            ],
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping', null, $key, true, [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $payload = DB::transaction(function () use ($title, $country, $after, $request): array {
                $region = Shipping::query()->create(['title' => $title, 'country' => $country]);

                $rule = ShippingRule::query()->create([
                    'name' => $after['rule']['name'],
                    'type' => ShippingRuleTypeEnum::BASED_ON_PRICE,
                    'price' => $after['rule']['price'],
                    'from' => $after['rule']['from'],
                    'to' => $after['rule']['to'],
                    'shipping_id' => $region->getKey(),
                ]);

                CreatedContentEvent::dispatch(Shipping::class, $request, $region);

                return [
                    'id' => (int) $region->getKey(),
                    'title' => $region->title,
                    'country' => $region->country,
                    'rules' => [$this->ruleSnapshot($rule)],
                ];
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping',
                null,
                'shipping_region_write_failed',
                'The shipping region could not be created: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'shipping', $payload['id'], $key, false, [], $payload);

        $body = ['dry_run' => false, 'before' => null, 'after' => $payload, 'data' => $payload];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    public function destroyRegion(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $region = Shipping::query()->with('rules')->find($id);

        if (! $region) {
            return $this->reject($request, 'shipping', $id, 'shipping_region_not_found', sprintf('No shipping region with id %d.', $id), 404, [], $key);
        }

        $before = [
            'id' => (int) $region->getKey(),
            'title' => $region->title,
            'country' => $region->country,
            'rules_count' => $region->rules->count(),
        ];
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'shipping',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved it. Every rule of the region goes with it.',
                422,
                ['id' => $id],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping', $id, $key, true, $before, []);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => null, 'data' => null]);
        }

        try {
            DB::transaction(fn () => $region->delete());
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping',
                $id,
                'shipping_region_delete_failed',
                'The shipping region could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'shipping', $id, $key, false, $before, []);

        $body = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    public function storeRule(SaveShippingRuleRequest $request): JsonResponse
    {
        return $this->writeRule($request, null);
    }

    public function updateRule(SaveShippingRuleRequest $request, int $id): JsonResponse
    {
        return $this->writeRule($request, $id);
    }

    /**
     * Mirror of deleteRegionRule: deleting the last rule of a region deletes the region.
     */
    public function destroyRule(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $rule = ShippingRule::query()->find($id);

        if (! $rule) {
            return $this->reject($request, 'shipping_rule', $id, 'shipping_rule_not_found', sprintf('No shipping rule with id %d.', $id), 404, [], $key);
        }

        $before = $this->ruleSnapshot($rule);
        $dryRun = $request->boolean('dry_run', true);
        $remaining = ShippingRule::query()->where('shipping_id', $rule->shipping_id)->count() - 1;

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'shipping_rule',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved it.',
                422,
                ['id' => $id],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping_rule', $id, $key, true, $before, ['remaining_rules' => $remaining]);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => ['remaining_rules' => $remaining, 'region_deleted' => $remaining === 0],
                'data' => null,
            ]);
        }

        try {
            $payload = DB::transaction(function () use ($rule, $remaining): array {
                $shippingId = $rule->shipping_id;
                $rule->delete();

                $deleted = false;

                if ($remaining === 0) {
                    Shipping::query()->where('id', $shippingId)->delete();
                    $deleted = true;
                }

                return [
                    'id' => (int) $rule->getKey(),
                    'deleted' => true,
                    'remaining_rules' => $remaining,
                    'region_deleted' => $deleted,
                ];
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping_rule',
                $id,
                'shipping_rule_delete_failed',
                'The shipping rule could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'shipping_rule', $id, $key, false, $before, $payload);

        $body = ['dry_run' => false, 'before' => $before, 'after' => $payload, 'data' => $payload];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    protected function writeRule(SaveShippingRuleRequest $request, ?int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $isCreate = $id === null;
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $type = $data['type'] ?? null;

        $rule = null;

        if (! $isCreate) {
            $rule = ShippingRule::query()->find($id);

            if (! $rule) {
                return $this->reject($request, 'shipping_rule', $id, 'shipping_rule_not_found', sprintf('No shipping rule with id %d.', $id), 404, [], $key);
            }

            $type = $type ?? $rule->type?->getValue();

            // A regenerated catch-all rule never carries a shipping_id change.
            unset($data['shipping_id']);
        }

        $shippingId = $isCreate ? ($data['shipping_id'] ?? null) : (int) $rule->shipping_id;

        if (! $shippingId) {
            return $this->reject($request, 'shipping_rule', $id, 'shipping_region_required', 'shipping_id is required to create a rule.', 422, [], $key);
        }

        $region = Shipping::query()->find($shippingId);

        if (! $region) {
            return $this->reject($request, 'shipping_rule', $id, 'shipping_region_not_found', sprintf('No shipping region with id %d.', $shippingId), 404, [], $key);
        }

        // Mirror of postCreateRule: a location, zip or location+zip rule needs a region
        // with a country; the catch-all region has none.
        if (in_array($type, self::LOCATION_TYPES, true) && ! $region->country) {
            return $this->reject(
                $request,
                'shipping_rule',
                $id,
                'rule_type_needs_country_region',
                'A location-based, zip-based or zip-and-weight rule can only live in a region with a country. Create the region for that country first.',
                422,
                ['shipping_id' => $shippingId, 'type' => $type],
                $key
            );
        }

        $before = $rule ? $this->ruleSnapshot($rule) : null;
        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($before ?? ['shipping_id' => (int) $shippingId], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping_rule', $id, $key, true, $before ?? [], $after);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => $after, 'data' => $after]);
        }

        try {
            $saved = DB::transaction(function () use (&$rule, $data, $request, $shippingId, $isCreate): ShippingRule {
                if ($isCreate) {
                    $rule = ShippingRule::query()->create(array_merge($data, ['shipping_id' => $shippingId]));

                    CreatedContentEvent::dispatch(ShippingRule::class, $request, $rule);

                    return $rule;
                }

                $rule->fill($data);
                $rule->save();

                UpdatedContentEvent::dispatch(ShippingRule::class, $request, $rule);

                return $rule;
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping_rule',
                $id,
                'shipping_rule_write_failed',
                'The shipping rule could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $saved->refresh();
        $afterState = $this->ruleSnapshot($saved);

        $this->auditSuccess($request, 'shipping_rule', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

        $body = ['dry_run' => false, 'before' => $before, 'after' => $afterState, 'data' => $afterState];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * @return array<string, mixed>
     */
    protected function ruleSnapshot(ShippingRule $rule): array
    {
        return [
            'id' => (int) $rule->getKey(),
            'shipping_id' => (int) $rule->shipping_id,
            'name' => $rule->name,
            'type' => $rule->type?->getValue(),
            'from' => $rule->from === null ? null : (float) $rule->from,
            'to' => $rule->to === null ? null : (float) $rule->to,
            'price' => (float) $rule->price,
        ];
    }
}

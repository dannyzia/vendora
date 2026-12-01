<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Enums\ShippingRuleTypeEnum;
use Botble\Ecommerce\Models\ShippingRule;
use Botble\Ecommerce\Models\ShippingRuleItem;
use Botble\Ecommerce\Services\HandleShippingFeeService;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveShippingRuleItemRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Throwable;

/**
 * The per-location / per-zip adjustments of a shipping rule (`ec_shipping_rule_items`).
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\ShippingRuleItemController:
 *
 * - the panel's `items($ruleId)` action returns rendered HTML only, so the query
 *   itself is mirrored here: the same order_by whitelist, the same ASC default,
 *   the same newest-first fallback and the same 12-per-page default;
 * - store and update force `country` to the country of the rule's shipping region;
 * - every write clears the HandleShippingFeeService cache, because a cached quote
 *   for an address would otherwise keep the old adjustment for up to ten minutes.
 *   The panel forgets that flush on delete; this controller clears it on delete
 *   too. That is the one deliberate divergence: leaving the charge cached after
 *   its item is gone would quote a price the panel can no longer show.
 */
class ShippingRuleItemController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected HandleShippingFeeService $shippingFeeService,
    ) {}

    public function index(Request $request, int $ruleId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule_item')) {
            return $denied;
        }

        $rule = ShippingRule::query()->with('shipping')->find($ruleId);

        if (! $rule) {
            return $this->errorResponse(
                'shipping_rule_not_found',
                sprintf('No shipping rule with id %d.', $ruleId),
                404
            );
        }

        $orderBy = $request->input('order_by');

        if (! is_string($orderBy) || ! in_array($orderBy, $this->orderableColumns(), true)) {
            $orderBy = null;
        }

        $orderDir = strtoupper((string) $request->input('order_dir')) === 'DESC' ? 'DESC' : 'ASC';
        $perPage = min(max($request->integer('per_page', 12), 1), 100);

        $query = ShippingRuleItem::query()->where('shipping_rule_id', $rule->getKey());

        if ($orderBy) {
            $query->orderBy($orderBy, $orderDir);
        }

        if (! in_array($orderBy, ['created_at', 'id'], true)) {
            $query->latest()->latest('id');
        }

        $items = $query->paginate($perPage);

        return response()->json([
            'data' => $items->getCollection()
                ->map(fn (ShippingRuleItem $item): array => $this->itemSnapshot($item))
                ->all(),
            'meta' => [
                'total' => $items->total(),
                'per_page' => $items->perPage(),
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
            ],
            'shipping_rule' => [
                'id' => (int) $rule->getKey(),
                'name' => $rule->name,
                'type' => $rule->type?->getValue(),
                'country' => $rule->shipping?->country,
            ],
        ]);
    }

    public function store(SaveShippingRuleItemRequest $request, int $ruleId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule_item')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule_item');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $rule = ShippingRule::query()->with('shipping')->find($ruleId);

        if (! $rule) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                null,
                'shipping_rule_not_found',
                sprintf('No shipping rule with id %d.', $ruleId),
                404,
                [],
                $key
            );
        }

        if (! in_array($rule->type?->getValue(), ShippingRuleTypeEnum::keysAllowRuleItems(), true)) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                null,
                'shipping_rule_items_not_supported',
                sprintf(
                    'A rule of type [%s] has no per-location items. The panel only offers items on based_on_zipcode, based_on_location and based_on_zipcode_and_weight rules.',
                    (string) $rule->type?->getValue()
                ),
                422,
                ['shipping_rule_id' => $ruleId],
                $key
            );
        }

        if (! $rule->shipping?->country) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                null,
                'shipping_rule_region_has_no_country',
                'The rule belongs to the catch-all region, which has no country, so an item cannot carry one. Move the rule into a country region first.',
                422,
                ['shipping_rule_id' => $ruleId],
                $key
            );
        }

        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($data, ['shipping_rule_id' => (int) $rule->getKey()]);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping_rule_item', null, $key, true, [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $item = ShippingRuleItem::query()->create($after);

            CreatedContentEvent::dispatch(ShippingRuleItem::class, $request, $item);

            $this->shippingFeeService->clearCache();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                null,
                'shipping_rule_item_write_failed',
                'The shipping rule item could not be created: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $payload = $this->itemSnapshot($item->refresh());

        $this->auditSuccess($request, 'shipping_rule_item', (int) $item->getKey(), $key, false, [], $payload);

        $body = ['dry_run' => false, 'before' => null, 'after' => $payload, 'data' => $payload];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    public function update(SaveShippingRuleItemRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule_item', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule_item', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $item = ShippingRuleItem::query()->find($id);

        if (! $item) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                $id,
                'shipping_rule_item_not_found',
                sprintf('No shipping rule item with id %d.', $id),
                404,
                [],
                $key
            );
        }

        // The rule an item belongs to is fixed: the panel form can resubmit
        // shipping_rule_id, but moving an item between regions is not a path this
        // API offers, and country is re-derived from the existing rule.
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $before = $this->itemSnapshot($item);
        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($before, $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping_rule_item', $id, $key, true, $before, $after);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => $after, 'data' => $after]);
        }

        try {
            $item->fill($data);
            $item->save();

            UpdatedContentEvent::dispatch(ShippingRuleItem::class, $request, $item);

            $this->shippingFeeService->clearCache();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                $id,
                'shipping_rule_item_write_failed',
                'The shipping rule item could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $payload = $this->itemSnapshot($item->refresh());

        $this->auditSuccess($request, 'shipping_rule_item', $id, $key, false, $before, $payload);

        $body = ['dry_run' => false, 'before' => $before, 'after' => $payload, 'data' => $payload];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.shipping', 'shipping_rule_item', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'shipping_rule_item', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $item = ShippingRuleItem::query()->find($id);

        if (! $item) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                $id,
                'shipping_rule_item_not_found',
                sprintf('No shipping rule item with id %d.', $id),
                404,
                [],
                $key
            );
        }

        $before = $this->itemSnapshot($item);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved it. The rule itself stays; only this adjustment goes.',
                422,
                ['id' => $id],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'shipping_rule_item', $id, $key, true, $before, []);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => null, 'data' => null]);
        }

        try {
            $item->delete();

            DeletedContentEvent::dispatch(ShippingRuleItem::class, $request, $item);

            $this->shippingFeeService->clearCache();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'shipping_rule_item',
                $id,
                'shipping_rule_item_delete_failed',
                'The shipping rule item could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'shipping_rule_item', $id, $key, false, $before, []);

        $body = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * @return string[]
     */
    protected function orderableColumns(): array
    {
        return array_merge(
            (new ShippingRuleItem)->getFillable(),
            ['id', 'created_at', 'updated_at']
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function itemSnapshot(ShippingRuleItem $item): array
    {
        return [
            'id' => (int) $item->getKey(),
            'shipping_rule_id' => (int) $item->shipping_rule_id,
            'name' => $item->name,
            'country' => $item->country,
            'state' => $item->state,
            'city' => $item->city,
            'zip_code' => $item->zip_code,
            'zip_code_from' => $item->zip_code_from,
            'zip_code_to' => $item->zip_code_to,
            'adjustment_price' => (float) $item->adjustment_price,
            'is_enabled' => (bool) $item->is_enabled,
        ];
    }
}

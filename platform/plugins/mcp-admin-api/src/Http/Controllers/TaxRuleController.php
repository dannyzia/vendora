<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Tax;
use Botble\Ecommerce\Models\TaxRule;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\SaveTaxRuleRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Location rules for one tax: list, create, update and delete.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\TaxRuleController. The panel guards the
 * whole tax-rule group with `ecommerce.settings.taxes`, so these routes do too, and
 * the tax id always comes from the path so a rule cannot be moved between taxes.
 */
class TaxRuleController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_delete', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request, int $taxId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.taxes', 'tax_rule', $taxId)) {
            return $denied;
        }

        $tax = Tax::query()->find($taxId);

        if (! $tax) {
            return $this->errorResponse('tax_not_found', sprintf('No tax with id %d.', $taxId), 404);
        }

        $rules = TaxRule::query()
            ->where('tax_id', $taxId)
            ->orderByDesc('priority')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return response()->json([
            'data' => collect($rules->items())->map(fn (TaxRule $rule): array => $this->snapshot($rule))->all(),
            'meta' => [
                'current_page' => $rules->currentPage(),
                'last_page' => $rules->lastPage(),
                'per_page' => $rules->perPage(),
                'total' => $rules->total(),
            ],
        ]);
    }

    public function store(SaveTaxRuleRequest $request, int $taxId): JsonResponse
    {
        return $this->write($request, $taxId, null);
    }

    public function update(SaveTaxRuleRequest $request, int $taxId, int $id): JsonResponse
    {
        return $this->write($request, $taxId, $id);
    }

    public function destroy(Request $request, int $taxId, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.taxes', 'tax_rule', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'tax_rule', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $rule = $this->findRule($taxId, $id);

        if (! $rule) {
            return $this->reject(
                $request,
                'tax_rule',
                $id,
                'tax_rule_not_found',
                sprintf('No rule with id %d on tax %d.', $id, $taxId),
                404,
                [],
                $key
            );
        }

        $before = $this->snapshot($rule);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'tax_rule',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'tax_rule', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($rule, $request): void {
                $rule->delete();

                DeletedContentEvent::dispatch(TaxRule::class, $request, $rule);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'tax_rule',
                $id,
                'tax_rule_delete_failed',
                'The rule could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'tax_rule', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveTaxRuleRequest $request, int $taxId, ?int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.taxes', 'tax_rule', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'tax_rule', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $tax = Tax::query()->find($taxId);

        if (! $tax) {
            return $this->reject($request, 'tax', $taxId, 'tax_not_found', sprintf('No tax with id %d.', $taxId), 404, [], $key);
        }

        $rule = null;

        if ($id !== null) {
            $rule = $this->findRule($taxId, $id);

            if (! $rule) {
                return $this->reject(
                    $request,
                    'tax_rule',
                    $id,
                    'tax_rule_not_found',
                    sprintf('No rule with id %d on tax %d.', $id, $taxId),
                    404,
                    [],
                    $key
                );
            }
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        $before = $rule ? $this->snapshot($rule) : null;
        $after = array_merge($before ?? ['tax_id' => $taxId], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'tax_rule', $id, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $saved = DB::transaction(function () use (&$rule, $data, $request, $taxId, $id): TaxRule {
                if ($id === null) {
                    $rule = TaxRule::query()->create(array_merge($data, ['tax_id' => $taxId]));

                    CreatedContentEvent::dispatch(TaxRule::class, $request, $rule);

                    return $rule;
                }

                $rule->fill($data);
                $rule->save();

                UpdatedContentEvent::dispatch(TaxRule::class, $request, $rule);

                return $rule;
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'tax_rule',
                $id,
                'tax_rule_write_failed',
                'The rule could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $saved->refresh();
        $afterState = $this->snapshot($saved);

        $this->auditSuccess($request, 'tax_rule', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function findRule(int $taxId, int $id): ?TaxRule
    {
        return TaxRule::query()
            ->where('tax_id', $taxId)
            ->where('id', $id)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(TaxRule $rule): array
    {
        return [
            'id' => (int) $rule->getKey(),
            'tax_id' => (int) $rule->tax_id,
            'country' => $rule->country,
            'state' => $rule->state,
            'city' => $rule->city,
            'zip_code' => $rule->zip_code,
            'percentage' => (float) $rule->percentage,
            'priority' => (int) $rule->priority,
            'is_enabled' => (bool) $rule->is_enabled,
        ];
    }
}

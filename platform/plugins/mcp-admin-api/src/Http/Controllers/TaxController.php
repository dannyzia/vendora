<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Models\Tax;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\SaveTaxRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Setting\Facades\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tax rates: list, create, update, delete and set-default.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\TaxController. The panel's default tax
 * is a setting (`ecommerce_default_tax_rate`), so setting it is a setting write
 * exactly as in the panel, not a column on the row.
 */
class TaxController extends Controller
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

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'tax.index', 'tax')) {
            return $denied;
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:60'],
        ]);

        $query = Tax::query()->withCount('rules');

        if (! empty($validated['search'])) {
            $query->where('title', 'like', '%'.$validated['search'].'%');
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $taxes = $query
            ->orderByDesc('priority')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return response()->json([
            'data' => collect($taxes->items())->map(fn (Tax $tax): array => $this->snapshot($tax))->all(),
            'meta' => [
                'current_page' => $taxes->currentPage(),
                'last_page' => $taxes->lastPage(),
                'per_page' => $taxes->perPage(),
                'total' => $taxes->total(),
            ],
        ]);
    }

    public function store(SaveTaxRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveTaxRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'tax.destroy', 'tax', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'tax', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'tax',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete. Deleting a tax also deletes its rules.',
                422,
                ['id' => $id],
                $key
            );
        }

        $tax = Tax::query()->withCount('rules')->find($id);

        if (! $tax) {
            return $this->reject($request, 'tax', $id, 'tax_not_found', sprintf('No tax with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($tax);

        if ($dryRun) {
            $this->auditSuccess($request, 'tax', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($tax, $request): void {
                $tax->delete();

                DeletedContentEvent::dispatch(Tax::class, $request, $tax);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'tax',
                $id,
                'tax_delete_failed',
                'The tax could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'tax', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Mirror of TaxController::setDefault: the default tax is a setting value, so a
     * dry run shows the change and a live call writes the setting.
     */
    public function setDefault(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.taxes', 'tax', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'tax', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $tax = Tax::query()->find($id);

        if (! $tax) {
            return $this->reject($request, 'tax', $id, 'tax_not_found', sprintf('No tax with id %d.', $id), 404, [], $key);
        }

        // The panel writes this setting by its stored key, so it is read the same way:
        // get_ecommerce_setting() prefixes the key with the plugin config prefix, which
        // is `ecommerce_` in production but is not loaded in every test app.
        $previousId = (int) setting('ecommerce_default_tax_rate', 0);

        $before = ['default_tax_id' => $previousId > 0 ? $previousId : null];
        $after = ['default_tax_id' => $id, 'title' => $tax->title, 'percentage' => (float) $tax->percentage];
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'tax', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            Setting::set('ecommerce_default_tax_rate', (string) $id)->save();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'tax',
                $id,
                'tax_default_write_failed',
                'The default tax could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'tax', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveTaxRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;
        $permission = $isCreate ? 'tax.create' : 'tax.edit';

        if ($denied = $this->denyMissingPermission($request, $permission, 'tax', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'tax', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        $tax = null;

        if (! $isCreate) {
            $tax = Tax::query()->withCount('rules')->find($id);

            if (! $tax) {
                return $this->reject($request, 'tax', $id, 'tax_not_found', sprintf('No tax with id %d.', $id), 404, [], $key);
            }
        }

        $before = $tax ? $this->snapshot($tax) : null;
        $after = array_merge($before ?? [], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'tax', $id, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $saved = DB::transaction(function () use (&$tax, $data, $request, $isCreate): Tax {
                if ($isCreate) {
                    $tax = Tax::query()->create($data);

                    CreatedContentEvent::dispatch(Tax::class, $request, $tax);

                    return $tax;
                }

                $tax->fill($data);
                $tax->save();

                UpdatedContentEvent::dispatch(Tax::class, $request, $tax);

                return $tax;
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'tax',
                $id,
                'tax_write_failed',
                'The tax could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $saved->refresh();
        $saved->loadCount('rules');
        $afterState = $this->snapshot($saved);

        $this->auditSuccess($request, 'tax', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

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
    protected function snapshot(Tax $tax): array
    {
        return [
            'id' => (int) $tax->getKey(),
            'title' => $tax->title,
            'percentage' => (float) $tax->percentage,
            'priority' => (int) $tax->priority,
            'status' => $tax->status?->getValue(),
            'rules_count' => (int) ($tax->rules_count ?? $tax->rules()->count()),
            'is_default' => (int) setting('ecommerce_default_tax_rate', 0) === (int) $tax->getKey(),
        ];
    }
}

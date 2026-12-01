<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Facades\FlashSale as FlashSaleFacade;
use Botble\Ecommerce\Models\FlashSale;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\SaveFlashSaleRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Flash sales: list, detail, create, update and delete.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\FlashSaleController. The panel returns 404
 * for the whole screen when flash sales are switched off in the settings, so these
 * routes answer 404 flash_sale_disabled too.
 *
 * One deliberate difference: the panel detaches every product and re-attaches it on
 * save, which resets the `sold` counter of every product in the sale. This controller
 * syncs the pivot instead, so `sold` survives an edit of the name, the end date or a
 * single price. The quantities and prices still come from the request, exactly as in
 * the panel.
 */
class FlashSaleController extends Controller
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
        if ($denied = $this->guard($request, 'flash-sale.index')) {
            return $denied;
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:60'],
            'expired' => ['nullable', 'boolean'],
        ]);

        $query = FlashSale::query()->withCount('products');

        if (! empty($validated['search'])) {
            $query->where('name', 'like', '%'.$validated['search'].'%');
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (isset($validated['expired'])) {
            $validated['expired'] ? $query->expired() : $query->notExpired();
        }

        $sales = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return response()->json([
            'data' => collect($sales->items())->map(fn (FlashSale $sale): array => $this->snapshot($sale))->all(),
            'meta' => [
                'current_page' => $sales->currentPage(),
                'last_page' => $sales->lastPage(),
                'per_page' => $sales->perPage(),
                'total' => $sales->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->guard($request, 'flash-sale.index')) {
            return $denied;
        }

        $sale = FlashSale::query()->with('products')->find($id);

        if (! $sale) {
            return $this->errorResponse('flash_sale_not_found', sprintf('No flash sale with id %d.', $id), 404);
        }

        return response()->json(['data' => $this->detail($sale)]);
    }

    public function store(SaveFlashSaleRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveFlashSaleRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->guard($request, 'flash-sale.destroy', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'flash_sale', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $sale = FlashSale::query()->withCount('products')->find($id);

        if (! $sale) {
            return $this->reject($request, 'flash_sale', $id, 'flash_sale_not_found', sprintf('No flash sale with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($sale);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'flash_sale',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete. The sale prices end with the sale; the products stay.',
                422,
                ['id' => $id],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'flash_sale', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($sale, $request): void {
                $sale->delete();

                DeletedContentEvent::dispatch(FlashSale::class, $request, $sale);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'flash_sale',
                $id,
                'flash_sale_delete_failed',
                'The flash sale could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'flash_sale', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveFlashSaleRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;

        if ($denied = $this->guard($request, $isCreate ? 'flash-sale.create' : 'flash-sale.edit', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'flash_sale', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $sale = null;

        if (! $isCreate) {
            $sale = FlashSale::query()->with('products')->find($id);

            if (! $sale) {
                return $this->reject($request, 'flash_sale', $id, 'flash_sale_not_found', sprintf('No flash sale with id %d.', $id), 404, [], $key);
            }
        }

        $dryRun = $request->boolean('dry_run', true);
        $validated = $request->validated();
        $products = Arr::pull($validated, 'products');
        $data = Arr::except($validated, self::CONTROL_KEYS);

        $before = $sale ? $this->detail($sale) : null;
        $after = array_merge($before ?? [], $data, $products === null ? [] : ['products' => $products]);

        if ($dryRun) {
            $this->auditSuccess($request, 'flash_sale', $id, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $saved = DB::transaction(function () use (&$sale, $data, $products, $request, $isCreate): FlashSale {
                if ($isCreate) {
                    $sale = FlashSale::query()->create($data);

                    CreatedContentEvent::dispatch(FlashSale::class, $request, $sale);
                } else {
                    $sale->fill($data);
                    $sale->save();

                    UpdatedContentEvent::dispatch(FlashSale::class, $request, $sale);
                }

                if ($products !== null) {
                    $pivot = [];

                    foreach ($products as $product) {
                        $pivot[(int) $product['id']] = [
                            'price' => (float) $product['price'],
                            'quantity' => (int) $product['quantity'],
                        ];
                    }

                    $sale->products()->sync($pivot);
                }

                return $sale;
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'flash_sale',
                $id,
                'flash_sale_write_failed',
                'The flash sale could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $saved->refresh();
        $saved->load('products');
        $afterState = $this->detail($saved);

        $this->auditSuccess($request, 'flash_sale', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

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
     * The panel hides the whole flash-sale screen when the feature is switched off.
     */
    protected function guard(Request $request, string $permission, ?int $id = null): ?JsonResponse
    {
        if (! FlashSaleFacade::isEnabled()) {
            return $this->errorResponse(
                'flash_sale_disabled',
                'Flash sales are switched off in the ecommerce settings, so the panel does not show this screen. Enable them under Ecommerce → Settings → Flash sale first.',
                404
            );
        }

        return $this->denyMissingPermission($request, $permission, 'flash_sale', $id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(FlashSale $sale): array
    {
        return [
            'id' => (int) $sale->getKey(),
            'name' => $sale->name,
            'end_date' => $sale->end_date?->toDateString(),
            'status' => $sale->status?->getValue(),
            'expired' => (bool) $sale->expired,
            'is_available' => (bool) $sale->is_available,
            'products_count' => (int) ($sale->products_count ?? $sale->products()->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function detail(FlashSale $sale): array
    {
        return array_merge($this->snapshot($sale), [
            'products' => $sale->products->map(fn ($product): array => [
                'id' => (int) $product->getKey(),
                'name' => $product->name,
                'price' => (float) $product->pivot->price,
                'quantity' => (int) $product->pivot->quantity,
                'sold' => (int) $product->pivot->sold,
            ])->all(),
        ]);
    }
}

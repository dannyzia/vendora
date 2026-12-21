<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Models\Cart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Reports → Abandoned carts (the panel's customer-carts screen).
 *
 * A cart row is one identifier/instance pair, so the screen groups them; the
 * tool returns the same grouping (line count, quantity and value) instead of the
 * raw rows. Deleting follows the admin pipeline and needs confirm_delete.
 */
class AbandonedCartController extends OpsController
{
    protected const PERMISSION_READ = 'ecommerce.customer-carts.index';

    protected const PERMISSION_DELETE = 'ecommerce.customer-carts.destroy';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'abandoned_cart')) {
            return $denied;
        }

        $filters = $request->validate([
            'identifier' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Cart::query()
            ->select(['identifier', 'instance'])
            ->selectRaw('max(customer_id) as customer_id, max(updated_at) as updated_at, max(created_at) as created_at, count(*) as rows_count')
            ->when(! empty($filters['identifier']), fn ($query) => $query->where('identifier', 'like', '%'.$filters['identifier'].'%'))
            ->groupBy(['identifier', 'instance'])
            ->orderByDesc('updated_at');

        $pagination = $this->pagination($request);
        $total = (clone $query)->get()->count();

        $groups = $query->forPage($pagination['page'], $pagination['per_page'])->get();

        $carts = $groups->map(function (Cart $group): array {
            $rows = Cart::query()
                ->where('identifier', $group->identifier)
                ->where('instance', $group->instance)
                ->get(['content']);

            [$lines, $quantity, $total] = $this->summarise($rows);

            return [
                'identifier' => $group->identifier,
                'instance' => $group->instance,
                'customer_id' => $group->customer_id ? (int) $group->customer_id : null,
                'lines' => $lines,
                'quantity' => $quantity,
                'total' => $total,
                'rows' => (int) $group->rows_count,
                'updated_at' => $group->updated_at,
            ];
        })->values()->all();

        return response()->json([
            'data' => ['carts' => $carts],
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
            ],
        ]);
    }

    public function destroy(Request $request, string $identifier, string $instance): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_DELETE, 'abandoned_cart')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'abandoned_cart');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'abandoned_cart',
                null,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['identifier' => $identifier, 'instance' => $instance],
                $key
            );
        }

        $rows = Cart::query()->where('identifier', $identifier)->where('instance', $instance)->count();

        if ($rows === 0) {
            return $this->reject(
                $request,
                'abandoned_cart',
                null,
                'cart_not_found',
                sprintf('No cart rows for identifier [%s] and instance [%s].', $identifier, $instance),
                404,
                ['identifier' => $identifier, 'instance' => $instance],
                $key
            );
        }

        $before = ['identifier' => $identifier, 'instance' => $instance, 'rows' => $rows];

        if ($dryRun) {
            $this->auditSuccess($request, 'abandoned_cart', null, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        Cart::query()->where('identifier', $identifier)->where('instance', $instance)->delete();

        $this->auditSuccess($request, 'abandoned_cart', null, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => [],
            'data' => ['deleted' => true, 'rows' => $rows],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  Collection<int, Cart>  $rows
     * @return array{0: int, 1: int, 2: float}
     */
    protected function summarise(Collection $rows): array
    {
        $lines = 0;
        $quantity = 0;
        $total = 0.0;

        foreach ($rows as $row) {
            $content = $row->content;

            if (is_string($content)) {
                $content = json_decode($content, true) ?: [];
            }

            foreach ((array) $content as $item) {
                $lines++;
                $quantity += (int) ($item['qty'] ?? 0);
                $total += ((float) ($item['price'] ?? 0)) * (int) ($item['qty'] ?? 0);
            }
        }

        return [$lines, $quantity, round($total, 2)];
    }
}

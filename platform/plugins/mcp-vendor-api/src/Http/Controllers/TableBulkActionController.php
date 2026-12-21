<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\DeletedContentEvent;
use Botble\Ecommerce\Models\Discount;
use Botble\Ecommerce\Models\Product;
use Botble\Marketplace\Models\Message;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\BulkActionRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mirror of the vendor panel's delete-many modal (`POST vendor/tables/bulk-actions`).
 * The shared core controller instantiates any `TableAbstract` class named in the
 * request; this endpoint accepts one of three fixed vendor tables instead, and
 * every id is read back through the store-scoped query, so an id from another
 * store is reported in `skipped` and never deleted.
 *
 * Deletion is each model's own `delete()`, inside a transaction, followed by
 * DeletedContentEvent, exactly as DeleteBulkAction does in the panel.
 */
class TableBulkActionController extends Controller
{
    use HandlesVendorWrite;

    /**
     * The only tables this endpoint will act on, keyed by the name in the body.
     * BulkActionRequest derives its allow-list from these keys.
     *
     * @var array<string, class-string<Model>>
     */
    public const MODELS = [
        'products' => Product::class,
        'coupons' => Discount::class,
        'messages' => Message::class,
    ];

    public function __invoke(BulkActionRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);
        $data = $request->validated();
        $table = $data['table'];
        $ids = array_values(array_map('intval', $data['ids']));

        if (! ($data['confirm_delete'] ?? false)) {
            return $this->errorResponse(
                'bulk_action_confirmation_required',
                sprintf(
                    'Deleting %d %s permanently removes the rows; there is no undo. Resend with confirm_delete=true after a human approved the delete.',
                    count($ids),
                    $table
                ),
                422,
                ['table' => $table, 'ids' => $ids]
            );
        }

        /** @var class-string<Model> $model */
        $model = self::MODELS[$table];
        $deleted = [];

        try {
            DB::transaction(function () use ($model, $store, $table, $ids, $request, &$deleted): void {
                $this->scoped($model, (int) $store->getKey(), $table, $ids)
                    ->each(function (Model $item) use ($request, &$deleted): void {
                        $item->delete();

                        $deleted[] = (int) $item->getKey();

                        DeletedContentEvent::dispatch($item::class, $request, $item);
                    });
            });
        } catch (Throwable $exception) {
            return $this->errorResponse(
                'bulk_action_failed',
                'The rows could not be deleted: '.$exception->getMessage(),
                500,
                ['table' => $table]
            );
        }

        if ($deleted === []) {
            return $this->errorResponse(
                'bulk_action_none_found',
                sprintf('None of the requested ids belongs to a %s row of your store, so nothing was deleted.', $table),
                404,
                ['table' => $table, 'skipped' => $ids]
            );
        }

        return $this->dataResponse([
            'table' => $table,
            'deleted' => $deleted,
            'skipped' => array_values(array_diff($ids, $deleted)),
        ]);
    }

    /**
     * The store-scoped query the matching vendor table lists: products exclude
     * variation rows, as ProductTable does; coupons and messages are the store's.
     *
     * @param  class-string<Model>  $model
     * @param  array<int, int>  $ids
     */
    protected function scoped(string $model, int $storeId, string $table, array $ids): Builder
    {
        $query = $model::query()->where('store_id', $storeId)->whereKey($ids);

        if ($table === 'products') {
            $query->where('is_variation', false);
        }

        return $query;
    }
}

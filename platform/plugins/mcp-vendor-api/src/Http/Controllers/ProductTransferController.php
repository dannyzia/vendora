<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Enums\ProductTypeEnum;
use Botble\Ecommerce\Enums\StockStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Marketplace\Models\Store;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\ImportProductsRequest;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\ProductSaleRules;
use Botble\McpVendorApi\Support\SerializesValues;
use Botble\McpVendorApi\Support\SlugSync;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Bulk catalogue movement for a JSON-only caller.
 *
 * The dashboard moves products through a spreadsheet upload, which an MCP client
 * cannot send. The same columns are accepted as JSON rows instead: `export` renders
 * them (so a vendor can read the catalogue out and edit it), `import` matches each row
 * on its id or sku and writes it. Every row is a normal product write — the store comes
 * from the token, prices are validated, and the shared sale rules apply — so nothing
 * here reaches a column the single-product endpoint refuses.
 */
class ProductTransferController extends Controller
{
    use HandlesVendorWrite;
    use SerializesValues;

    /**
     * Columns that travel both ways, so an exported row can be edited and sent back
     * unchanged.
     *
     * @var string[]
     */
    public const COLUMNS = [
        'sku',
        'name',
        'description',
        'price',
        'sale_price',
        'sale_type',
        'quantity',
        'status',
        'stock_status',
        'with_storehouse_management',
        'barcode',
        'weight',
    ];

    /**
     * Owned by the variation rows once a product has variations, exactly as in
     * ProductWriteController: writing them on the parent would be silently overwritten
     * by the variation totals.
     *
     * @var string[]
     */
    protected const VARIATION_OWNED_COLUMNS = [
        'sku',
        'quantity',
        'price',
        'sale_price',
        'sale_type',
        'stock_status',
        'with_storehouse_management',
    ];

    public function export(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(BaseStatusEnum::class))],
            'stock_status' => ['nullable', 'string', Rule::in(EnumValues::of(StockStatusEnum::class))],
            'updated_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Product::query()
            ->where('store_id', $store->getKey())
            ->where('is_variation', false);

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%');
            });
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['stock_status'])) {
            $query->where('stock_status', $validated['stock_status']);
        }

        if (! empty($validated['updated_since'])) {
            $query->where('updated_at', '>=', $validated['updated_since']);
        }

        $products = $query
            ->orderBy('id')
            ->paginate((int) ($validated['per_page'] ?? 100), array_merge(['id', 'updated_at'], self::COLUMNS))
            ->withQueryString();

        return $this->dataResponse([
            'columns' => self::COLUMNS,
            'data' => $products->getCollection()
                ->map(fn (Product $product): array => [
                    'id' => (int) $product->getKey(),
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'description' => $product->description,
                    'price' => (float) $product->price,
                    'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
                    'sale_type' => (int) $product->sale_type,
                    'quantity' => (int) $product->quantity,
                    'status' => $this->enumValue($product->status),
                    'stock_status' => $this->enumValue($product->stock_status),
                    'with_storehouse_management' => (bool) $product->with_storehouse_management,
                    'barcode' => $product->barcode,
                    'weight' => $product->weight !== null ? (float) $product->weight : null,
                    'updated_at' => $this->dateValue($product->updated_at),
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
        ]);
    }

    public function import(ImportProductsRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);
        $rows = array_values((array) $request->validated()['products']);
        $dryRun = $request->boolean('dry_run', true);

        // dry_run defaults to true, so an accidental call cannot write a catalogue.
        // Turning it off is not enough on its own: a human has to have approved it.
        if (! $dryRun && ! $request->boolean('confirm_write', false)) {
            return $this->errorResponse(
                'write_confirmation_required',
                'A bulk catalogue write needs dry_run=false together with confirm_write=true, after a human approved the change.',
                422,
                ['rows' => count($rows)]
            );
        }

        $summary = ['created' => 0, 'updated' => 0, 'failed' => 0];
        $results = [];

        foreach ($rows as $index => $row) {
            $result = $this->importRow($request, $store, $index, (array) $row, $dryRun);
            $summary[$result['action']]++;
            $results[] = $result;
        }

        return $this->dataResponse([
            'dry_run' => $dryRun,
            'summary' => $summary,
            'data' => $results,
        ]);
    }

    /**
     * One row, resolved and written independently, so a bad row does not discard the
     * batch around it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function importRow(Request $request, Store $store, int $index, array $row, bool $dryRun): array
    {
        $existing = $this->matchExisting($store, $row);

        if (! empty($row['id']) && ! $existing) {
            return $this->rowFailure($dryRun, $index, $row, 'product_not_found', sprintf('No product with id %d in your store.', (int) $row['id']));
        }

        if (! $existing && blank($row['sku'] ?? null)) {
            return $this->rowFailure($dryRun, $index, $row, 'sku_required', 'A row that creates a product needs a sku, so later imports can match it.');
        }

        if (! $existing && blank($row['name'] ?? null)) {
            return $this->rowFailure($dryRun, $index, $row, 'name_required', 'A row that creates a product needs a name.');
        }

        $payload = Arr::only($row, self::COLUMNS);
        $ignored = [];

        if ($existing && $existing->variations()->exists()) {
            foreach (self::VARIATION_OWNED_COLUMNS as $column) {
                if (array_key_exists($column, $payload)) {
                    $ignored[] = $column;
                    unset($payload[$column]);
                }
            }
        }

        if ($dryRun) {
            return [
                'index' => $index,
                'sku' => $row['sku'] ?? $existing?->sku,
                'id' => $existing?->getKey(),
                'action' => $existing ? 'updated' : 'created',
                'dry_run' => true,
                'fields' => array_keys($payload),
                'ignored_fields' => $ignored,
            ];
        }

        try {
            $product = DB::transaction(function () use ($store, $existing, $payload, $request): Product {
                if ($existing instanceof Product) {
                    $existing->forceFill($payload);
                    ProductSaleRules::apply($existing);
                    $existing->save();

                    if (array_key_exists('name', $payload)) {
                        SlugSync::ensure($existing, 'name', null);
                    }

                    event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $existing));

                    return $existing;
                }

                $product = new Product;

                // forceFill for the same reason as ProductWriteController: the model is
                // guarded with ["*"] and status is not fillable.
                $product->forceFill($payload);
                $product->store_id = $store->getKey();
                $product->is_variation = false;
                $product->product_type = ProductTypeEnum::PHYSICAL;
                $product->images = '[]';
                $product->status = $payload['status'] ?? BaseStatusEnum::PUBLISHED;
                ProductSaleRules::apply($product);
                $product->save();

                SlugSync::ensure($product, 'name', null);

                event(new CreatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

                return $product;
            });
        } catch (Throwable $exception) {
            return $this->rowFailure($dryRun, $index, $row, 'product_write_failed', $exception->getMessage());
        }

        return [
            'index' => $index,
            'sku' => $product->sku,
            'id' => (int) $product->getKey(),
            'action' => $existing ? 'updated' : 'created',
            'dry_run' => false,
            'ignored_fields' => $ignored,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function matchExisting(Store $store, array $row): ?Product
    {
        if (! empty($row['id'])) {
            return Product::query()
                ->where('store_id', $store->getKey())
                ->where('is_variation', false)
                ->find((int) $row['id']);
        }

        if (blank($row['sku'] ?? null)) {
            return null;
        }

        return Product::query()
            ->where('store_id', $store->getKey())
            ->where('is_variation', false)
            ->where('sku', (string) $row['sku'])
            ->first();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function rowFailure(bool $dryRun, int $index, array $row, string $code, string $message): array
    {
        return [
            'index' => $index,
            'sku' => $row['sku'] ?? null,
            'id' => isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null,
            'action' => 'failed',
            'dry_run' => $dryRun,
            'code' => $code,
            'message' => $message,
        ];
    }
}

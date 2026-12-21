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
use Botble\McpVendorApi\Http\Requests\ValidateProductImportRequest;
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
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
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
     * The downloadable template's header row, labelled the way the panel labels
     * its import columns so the same file is readable in both dashboards.
     *
     * @var array<string, string>
     */
    public const TEMPLATE_COLUMNS = [
        'id' => 'ID',
        'name' => 'Name',
        'description' => 'Description',
        'sku' => 'SKU',
        'price' => 'Price',
        'sale_price' => 'Sale price',
        'sale_type' => 'Sale type',
        'quantity' => 'Quantity',
        'status' => 'Status',
        'stock_status' => 'Stock status',
        'with_storehouse_management' => 'With storehouse management',
        'barcode' => 'Barcode',
        'weight' => 'Weight',
    ];

    /**
     * One row showing what a filled template looks like, mirroring the panel's
     * example row for the columns this endpoint accepts.
     *
     * @var array<string, string>
     */
    protected const TEMPLATE_EXAMPLE = [
        'id' => '',
        'name' => 'Product name',
        'description' => 'Product description',
        'sku' => 'product-sku',
        'price' => '100',
        'sale_price' => '',
        'sale_type' => '0',
        'quantity' => '100',
        'status' => 'published',
        'stock_status' => 'in_stock',
        'with_storehouse_management' => '1',
        'barcode' => '',
        'weight' => '1',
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

        try {
            $rows = $this->requestRows($request);
        } catch (InvalidArgumentException $exception) {
            return $this->errorResponse('invalid_csv', $exception->getMessage(), 422);
        }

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

        $duplicateSkus = $this->duplicateSkus($rows);

        $summary = ['created' => 0, 'updated' => 0, 'failed' => 0];
        $results = [];

        foreach ($rows as $index => $row) {
            $result = $this->importRow($request, $store, $index, (array) $row, $dryRun, $duplicateSkus);
            $summary[$result['action']]++;
            $results[] = $result;
        }

        $payload = [
            'dry_run' => $dryRun,
            'summary' => $summary,
            'data' => $results,
        ];

        // A real write in which nothing was written is not a success. The rows are
        // still returned so the caller can see why each one failed.
        if (! $dryRun && $summary['failed'] === count($rows)) {
            return response()->json(array_merge([
                'message' => 'No row could be written. See data for the reason each row failed.',
                'code' => 'import_failed',
            ], ['data' => $payload]), 422);
        }

        return $this->dataResponse($payload);
    }

    /**
     * The panel's download-example route, reached as JSON: the panel streams a
     * spreadsheet, a tool result is JSON, so the CSV the exporter would write is
     * returned as text together with its column labels. xlsx is refused rather
     * than pretended to be available.
     */
    public function template(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', 'string', Rule::in(['csv'])],
        ]);

        if (($validated['format'] ?? 'csv') !== 'csv') {
            return $this->errorResponse('format_not_supported', 'The MCP template is returned as csv text only.', 422);
        }

        $rows = [
            array_values(self::TEMPLATE_COLUMNS),
            array_values(self::TEMPLATE_EXAMPLE),
        ];

        $csv = implode("\r\n", array_map(fn (array $row): string => $this->csvLine($row), $rows))."\r\n";

        return $this->dataResponse([
            'filename' => 'products.csv',
            'format' => 'csv',
            'columns' => self::TEMPLATE_COLUMNS,
            'example' => self::TEMPLATE_EXAMPLE,
            'csv' => $csv,
        ]);
    }

    /**
     * The panel's validate step: the same per-row planner the import runs, forced
     * into preview for every row. This endpoint has no dry_run switch because it
     * never writes anything, not even when the caller asks it to.
     */
    public function validateImport(ValidateProductImportRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);

        try {
            $rows = $this->requestRows($request);
        } catch (InvalidArgumentException $exception) {
            return $this->errorResponse('invalid_csv', $exception->getMessage(), 422);
        }

        $duplicateSkus = $this->duplicateSkus($rows);
        $summary = ['created' => 0, 'updated' => 0, 'failed' => 0];
        $results = [];

        foreach ($rows as $index => $row) {
            // importRow is the import's only planner, so a row that imports cleanly
            // today is reported clean here by the same rules and the same lookups.
            $result = $this->importRow($request, $store, $index, (array) $row, true, $duplicateSkus);
            $summary[$result['action']]++;
            $results[] = $result;
        }

        return $this->dataResponse([
            'valid' => $summary['failed'] === 0,
            'summary' => $summary,
            'data' => $results,
        ]);
    }

    /**
     * The rows a batch names: JSON rows, or the CSV text the template endpoint
     * hands back after the vendor filled it in.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function requestRows(Request $request): array
    {
        $csv = $request->input('csv');

        if (is_string($csv) && trim($csv) !== '') {
            return $this->rowsFromCsv($csv);
        }

        return array_values((array) $request->input('products', []));
    }

    /**
     * Parse the CSV the template endpoint emits: the first line is the labelled
     * header row, every other non-empty line is one import row. A heading this
     * endpoint does not know fails the whole file rather than being ignored, so a
     * caller editing the panel's full file sees the extra columns instead of
     * silently importing a subset.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rowsFromCsv(string $csv): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));

        if (! is_array($lines) || count($lines) < 2) {
            throw new InvalidArgumentException('The csv needs a header row and at least one product row.');
        }

        $headings = str_getcsv(array_shift($lines));
        $columns = [];

        foreach ($headings as $position => $heading) {
            // Label, not model key: "Sale price" becomes sale_price and "SKU"
            // becomes sku. Str::snake() splits acronyms (SKU -> s_k_u), so it is
            // not used here.
            $key = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $heading))), '_');

            if (! array_key_exists($key, self::TEMPLATE_COLUMNS)) {
                throw new InvalidArgumentException(sprintf('Unknown column "%s" in the csv header.', trim((string) $heading)));
            }

            $columns[$position] = $key;
        }

        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = str_getcsv($line);
            $row = [];

            foreach ($columns as $position => $key) {
                $value = $cells[$position] ?? '';

                // Blank cells are omitted, not written as null or an empty string:
                // a row validates and writes exactly as if it had been JSON.
                if ($value !== '') {
                    $row[$key] = $value;
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $cells
     */
    protected function csvLine(array $cells): string
    {
        return implode(',', array_map(
            fn (string $cell): string => preg_match('/[,"\r\n]/', $cell) === 1
                ? '"'.str_replace('"', '""', $cell).'"'
                : $cell,
            $cells
        ));
    }

    /**
     * One row, resolved and written independently, so a bad row does not discard the
     * batch around it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function importRow(Request $request, Store $store, int $index, array $row, bool $dryRun, array $duplicateSkus = []): array
    {
        $validator = Validator::make($row, ImportProductsRequest::rowRules());

        if ($validator->fails()) {
            return $this->rowFailure(
                $dryRun,
                $index,
                $row,
                'invalid_row',
                'This row has a field the product endpoint would reject.',
                ['errors' => $validator->errors()->toArray()]
            );
        }

        $sku = (string) ($row['sku'] ?? '');

        if ($sku !== '' && isset($duplicateSkus[$sku])) {
            return $this->rowFailure(
                $dryRun,
                $index,
                $row,
                'duplicate_sku_in_request',
                'This sku appears more than once in the request. Send one row per sku.',
                ['sku' => $sku]
            );
        }

        $match = $this->matchExisting($store, $row);
        $existing = $match['product'];

        if ($match['code'] !== null) {
            return $this->rowFailure($dryRun, $index, $row, $match['code'], (string) $match['message']);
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
                'warnings' => $this->previewWarnings($existing, $payload),
            ];
        }

        try {
            $product = DB::transaction(function () use ($store, $existing, $payload, $row, $request): Product {
                // Serialise catalogue writes for this store until commit: two imports
                // that both resolved "no such sku" must not both insert it. The store row
                // is the lock everyone writing this store's products already owns.
                Store::query()->whereKey($store->getKey())->lockForUpdate()->first();

                if (! $existing instanceof Product) {
                    $resolved = $this->matchExisting($store, $row);

                    if ($resolved['product'] instanceof Product) {
                        $existing = $resolved['product'];

                        if ($existing->variations()->exists()) {
                            $payload = Arr::except($payload, self::VARIATION_OWNED_COLUMNS);
                        }
                    }
                }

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
            // A message from the database can carry SQL and bound values. It belongs
            // in the log, not in a vendor-facing response.
            report($exception);

            return $this->rowFailure($dryRun, $index, $row, 'product_write_failed', 'The product could not be saved.', ['retryable' => false]);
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
     * Resolve the row's target inside this store.
     *
     * An id is authoritative: when it is supplied and not found in the store the row
     * fails, and it is never silently resolved back to the sku. A sku that matches
     * more than one product is ambiguous and also fails, because updating either one
     * would be a guess.
     *
     * @param  array<string, mixed>  $row
     * @return array{product: ?Product, code: ?string, message: ?string}
     */
    protected function matchExisting(Store $store, array $row): array
    {
        if (! empty($row['id'])) {
            $product = Product::query()
                ->where('store_id', $store->getKey())
                ->where('is_variation', false)
                ->find((int) $row['id']);

            return $product
                ? ['product' => $product, 'code' => null, 'message' => null]
                : [
                    'product' => null,
                    'code' => 'product_not_found',
                    'message' => sprintf('No product with id %d in your store.', (int) $row['id']),
                ];
        }

        if (blank($row['sku'] ?? null)) {
            return ['product' => null, 'code' => null, 'message' => null];
        }

        $matches = Product::query()
            ->where('store_id', $store->getKey())
            ->where('is_variation', false)
            ->where('sku', (string) $row['sku'])
            ->orderBy('id')
            ->limit(2)
            ->get();

        if ($matches->count() > 1) {
            return [
                'product' => null,
                'code' => 'sku_ambiguous',
                'message' => 'More than one product in your store uses this sku. Fix the duplicates or import by id.',
            ];
        }

        return ['product' => $matches->first(), 'code' => null, 'message' => null];
    }

    /**
     * Skus that appear more than once in this request, so every one of them fails
     * instead of the last row silently winning.
     *
     * The product table has no unique index on sku (it is core schema), so the race
     * between two writers is closed by holding the store row for the length of each
     * row's transaction instead.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    protected function duplicateSkus(array $rows): array
    {
        $counts = [];

        foreach ($rows as $row) {
            $sku = (string) ($row['sku'] ?? '');

            if ($sku === '') {
                continue;
            }

            $counts[$sku] = ($counts[$sku] ?? 0) + 1;
        }

        return array_filter($counts, fn (int $count): bool => $count > 1);
    }

    /**
     * What a dry run can already say about the write it describes: today, that the
     * shared sale rules will clear a sale the row asks for.
     *
     * @param  array<string, mixed>  $payload
     * @return array<int, string>
     */
    protected function previewWarnings(?Product $existing, array $payload): array
    {
        $preview = $existing ? clone $existing : new Product;
        $preview->forceFill($payload);
        ProductSaleRules::apply($preview);

        $requestedSale = (array_key_exists('sale_price', $payload) && $payload['sale_price'] !== null)
            || (int) ($payload['sale_type'] ?? 0) === 1;

        if ($requestedSale && $preview->sale_price === null && (int) $preview->sale_type === 0) {
            return ['sale_would_be_cleared'];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function rowFailure(bool $dryRun, int $index, array $row, string $code, string $message, array $meta = []): array
    {
        return array_merge([
            'index' => $index,
            'sku' => $row['sku'] ?? null,
            'id' => isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null,
            'action' => 'failed',
            'dry_run' => $dryRun,
            'code' => $code,
            'message' => $message,
        ], $meta);
    }
}

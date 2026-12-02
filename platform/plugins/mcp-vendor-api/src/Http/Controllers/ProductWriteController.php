<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Enums\ProductTypeEnum;
use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\CreateQuickProductRequest;
use Botble\McpVendorApi\Http\Requests\SaveProductRequest;
use Botble\McpVendorApi\Http\Resources\ProductDetailResource;
use Botble\McpVendorApi\Support\ProductSaleRules;
use Botble\McpVendorApi\Support\SlugSync;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Vendor-owned product writes. store_id is always forced from the authenticated
 * store, never read from the payload, and every lookup is scoped to that store.
 */
class ProductWriteController extends Controller
{
    use HandlesVendorWrite;

    /**
     * Scalar ec_products columns a vendor may set.
     *
     * @var string[]
     */
    protected const COLUMNS = [
        'name',
        'sku',
        'description',
        'content',
        'status',
        'price',
        'sale_price',
        'sale_type',
        'start_date',
        'end_date',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'allow_checkout_when_out_of_stock',
        'weight',
        'length',
        'wide',
        'height',
        'image',
        'video_media',
        'barcode',
        'tax_id',
        'cost_per_item',
        'price_includes_tax',
        'minimum_order_quantity',
        'maximum_order_quantity',
    ];

    /**
     * Botble keeps these on the variation rows once a product has variations.
     *
     * @var string[]
     */
    protected const VARIATION_OWNED_COLUMNS = [
        'sku',
        'quantity',
        'allow_checkout_when_out_of_stock',
        'with_storehouse_management',
        'stock_status',
        'sale_type',
        'price',
        'sale_price',
        'start_date',
        'end_date',
        'length',
        'wide',
        'height',
        'weight',
    ];

    public function store(SaveProductRequest $request)
    {
        $store = VendorContext::store($request);
        $data = $request->validated();

        try {
            $product = DB::transaction(function () use ($store, $data, $request): Product {
                $product = new Product;

                /**
                 * forceFill: Product is guarded with ["*"] and excludes status from its
                 * fillable list, so fill() silently dropped a supplied status and the
                 * default below never applied (the status getter returns an enum object,
                 * which is truthy even when its value is null). Both left the row with an
                 * empty status, which throws whenever Botble casts it to BaseStatusEnum.
                 */
                $product->forceFill($this->fillable($data));
                $product->store_id = $store->getKey();
                $product->is_variation = false;
                $product->product_type = ProductTypeEnum::PHYSICAL;
                $product->status = $data['status'] ?? BaseStatusEnum::PUBLISHED;
                $product->images = $this->encodeImages($data['images'] ?? []);
                $this->applySaleRules($product);
                $product->save();

                SlugSync::ensure($product, 'name', $data['slug'] ?? null);

                event(new CreatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

                return $product;
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('product_write_failed', 'The product could not be created: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse((new ProductDetailResource($this->reload($product)))->resolve($request), 201);
    }

    /**
     * The order screen's "create a product" modal, copied from
     * Botble\Ecommerce\Traits\ProductActionsTrait@postCreateProductWhenCreatingOrder:
     * only the four fields that form validates are accepted, and the product
     * belongs to the authenticated store.
     *
     * Deliberate divergences from the panel: store_id cannot be supplied in the
     * payload (the panel trait would fill one), status defaults to published
     * instead of being written as null, and a slug row is created like every
     * other vendor-created product (the panel trait leaves none).
     */
    public function createForOrder(CreateQuickProductRequest $request)
    {
        $store = VendorContext::store($request);
        $data = $request->validated();

        try {
            $product = DB::transaction(function () use ($store, $data, $request): Product {
                $product = new Product;

                $product->forceFill([
                    'name' => $data['name'],
                    'price' => $data['price'] ?? 0,
                    'quantity' => $data['quantity'] ?? 0,
                    'status' => $data['status'] ?? BaseStatusEnum::PUBLISHED,
                ]);
                $product->store_id = $store->getKey();
                $product->is_variation = false;
                $product->product_type = ProductTypeEnum::PHYSICAL;
                $product->images = $this->encodeImages([]);
                $product->save();

                SlugSync::ensure($product, 'name', null);

                event(new CreatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

                return $product;
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('product_create_failed', 'The product could not be created: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse((new ProductDetailResource($this->reload($product)))->resolve($request), 201);
    }

    public function update(SaveProductRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        $data = $request->validated();

        try {
            $ignored = DB::transaction(function () use ($product, $data, $request): array {
                $fillable = $this->fillable($data);
                $ignored = [];

                if ($product->variations()->exists()) {
                    foreach (self::VARIATION_OWNED_COLUMNS as $column) {
                        if (array_key_exists($column, $fillable)) {
                            $ignored[] = $column;
                            unset($fillable[$column]);
                        }
                    }
                }

                // forceFill for the same reason as store(): status is not fillable.
                $product->forceFill($fillable);

                if (array_key_exists('images', $data)) {
                    $product->images = $this->encodeImages($data['images']);
                }

                $this->applySaleRules($product);
                $product->save();

                if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
                    SlugSync::ensure($product, 'name', $data['slug'] ?? null);
                }

                event(new UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));

                return $ignored;
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('product_write_failed', 'The product could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse(array_merge(
            (new ProductDetailResource($this->reload($product)))->resolve($request),
            ['ignored_fields' => $ignored]
        ));
    }

    public function destroy(Request $request, int $id)
    {
        $store = VendorContext::store($request);
        $product = $this->productFor($store, $id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a product is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id]
            );
        }

        try {
            DB::transaction(function () use ($product, $request): void {
                $product->delete();

                event(new DeletedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product));
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('product_write_failed', 'The product could not be deleted: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse(['id' => $id, 'deleted' => true]);
    }

    /**
     * Reload every column plus the relations the detail resource reports, so a write
     * response is identical to a read one.
     */
    protected function reload(Product $product): Product
    {
        return $product->refresh()->load([
            'tags',
            'productAttributeSets',
            'products',
            'upSales',
            'crossSales',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fillable(array $data): array
    {
        return Arr::only($data, self::COLUMNS);
    }

    protected function applySaleRules(Product $product): void
    {
        // Shared with the bulk import, so both write paths agree on what a valid sale is.
        ProductSaleRules::apply($product);
    }

    /**
     * @param  array<int, string>  $images
     */
    protected function encodeImages(array $images): string
    {
        return (string) json_encode(array_values(array_filter($images, 'is_string')));
    }
}

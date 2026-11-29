<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Enums\StockStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Resources\ProductDetailResource;
use Botble\McpVendorApi\Http\Resources\ProductResource;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\ProductColumns;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request)
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(BaseStatusEnum::class))],
            'stock_status' => ['nullable', 'string', Rule::in(EnumValues::of(StockStatusEnum::class))],
            'is_variation' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Product::query()
            ->select(ProductColumns::LIST)
            ->where('store_id', $store->getKey())
            ->where('is_variation', $this->booleanOr($validated['is_variation'] ?? null, false));

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%');
            });
        }

        if (! empty($validated['sku'])) {
            $query->where('sku', 'like', '%'.$validated['sku'].'%');
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['stock_status'])) {
            $query->where('stock_status', $validated['stock_status']);
        }

        if (isset($validated['low_stock_threshold'])) {
            $query
                ->where('with_storehouse_management', true)
                ->where('quantity', '<=', (int) $validated['low_stock_threshold']);
        }

        $products = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Request $request, int $id)
    {
        $store = VendorContext::store($request);

        $product = Product::query()
            ->select(ProductColumns::DETAIL)
            ->where('store_id', $store->getKey())
            ->find($id);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d in your store.', $id), 404);
        }

        $product->load([
            'variations.product',
            'variations.product.variationInfo',
            'tags',
            'productAttributeSets',
            'products',
            'upSales',
            'crossSales',
        ]);

        return new ProductDetailResource($product);
    }

    protected function booleanOr(mixed $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}

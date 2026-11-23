<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Enums\StockStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Resources\InventoryResource;
use Botble\McpAdminApi\Http\Resources\ProductDetailResource;
use Botble\McpAdminApi\Http\Resources\ProductResource;
use Botble\McpAdminApi\Support\EnumValues;
use Botble\McpAdminApi\Support\ProductColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'sku' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(BaseStatusEnum::class))],
            'store_id' => ['nullable', 'integer', 'min:1'],
            'stock_status' => ['nullable', 'string', Rule::in(EnumValues::of(StockStatusEnum::class))],
            'is_variation' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Product::query()->select(ProductColumns::LIST);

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

        if (! empty($validated['store_id'])) {
            $query->where('store_id', $validated['store_id']);
        }

        if (! empty($validated['stock_status'])) {
            $query->where('stock_status', $validated['stock_status']);
        }

        if (array_key_exists('is_variation', $validated) && $validated['is_variation'] !== null) {
            $query->where('is_variation', filter_var($validated['is_variation'], FILTER_VALIDATE_BOOLEAN));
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

    public function show(int $id): ProductDetailResource
    {
        $product = Product::query()
            ->select(ProductColumns::DETAIL)
            ->findOrFail($id);

        $product->load([
            'variations' => fn ($query) => $query->select([
                'id',
                'product_id',
                'configurable_product_id',
                'is_default',
            ]),
            'variations.product' => fn ($query) => $query->select(ProductColumns::VARIATION),
            'variations.productAttributes',
        ]);

        return new ProductDetailResource($product);
    }

    public function lowStock(Request $request)
    {
        $validated = $request->validate([
            'threshold' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'store_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $threshold = isset($validated['threshold'])
            ? (int) $validated['threshold']
            : (int) config('plugins.mcp-admin-api.general.inventory.low_stock_threshold', 5);

        $query = Product::query()
            ->select(ProductColumns::INVENTORY)
            ->where('with_storehouse_management', true)
            ->where('quantity', '<=', $threshold);

        if (! empty($validated['store_id'])) {
            $query->where('store_id', $validated['store_id']);
        }

        $products = $query
            ->orderBy('quantity')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return InventoryResource::collection($products);
    }
}

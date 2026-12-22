<?php

namespace App\Services;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Ecommerce\Facades\FlashSale as FlashSaleFacade;
use Botble\Ecommerce\Models\FlashSale;
use Botble\Ecommerce\Models\OrderProduct;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Ecommerce\Models\ProductCollection;
use Botble\Ecommerce\Models\ProductView;
use Botble\Marketplace\Enums\StoreStatusEnum;
use Botble\Payment\Enums\PaymentStatusEnum;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class StorefrontShelfService
{
    /**
     * Resolve a shelf key into its products and presentation defaults.
     *
     * @param  array<string, mixed>  $options
     * @return array{products: Collection<int, Product>, flash_sale: ?FlashSale, ends_at: ?Carbon, see_all_url: ?string, default_title: string, default_provenance: string, default_variant: string, min_items: int, max_items: int}
     */
    public function resolve(string $key, array $options = []): array
    {
        if ($key === 'sponsored') {
            return [
                'products' => collect(),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => null,
                'default_title' => '',
                'default_provenance' => '',
                'default_variant' => 'grid',
                'min_items' => 4,
                'max_items' => 12,
            ];
        }

        if ($key === 'featured') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);

            $products = $this->applyQualificationConstraints(
                Product::query()->where('ec_products.is_featured', 1)
            )
                ->orderBy('ec_products.order')
                ->orderByDesc('ec_products.created_at')
                ->limit($this->fetchLimit($maxItems))
                ->get();

            return [
                'products' => $this->filterQualifiedAndTake($products, $maxItems),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => null,
                'default_title' => __('Shugo Picks'),
                'default_provenance' => __('Chosen by ShugoMall'),
                'default_variant' => 'grid',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        if ($key === 'deal_of_day') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);
            $data = $this->resolveDealOfDayProducts($minItems, $maxItems);

            return [
                'products' => $data['products'],
                'flash_sale' => $data['flash_sale'],
                'ends_at' => $data['ends_at'],
                'see_all_url' => $data['see_all_url'],
                'default_title' => __('Deal of the Day'),
                'default_provenance' => __('Limited-time offer'),
                'default_variant' => 'rail',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        if ($key === 'new_arrivals') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);

            $products = $this->applyQualificationConstraints(
                Product::query()->where('ec_products.created_at', '>=', Carbon::now()->subDays(14))
            )
                ->orderByDesc('ec_products.created_at')
                ->limit($this->fetchLimit($maxItems))
                ->get();

            return [
                'products' => $this->filterQualifiedAndTake($products, $maxItems),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => Route::has('public.products') ? route('public.products', ['sort-by' => 'date_desc']) : null,
                'default_title' => __('New Arrivals'),
                'default_provenance' => __('Added in the last 14 days'),
                'default_variant' => 'rail',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        if ($key === 'trendy') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);
            $fetchLimit = $this->fetchLimit($maxItems);

            $ids = Cache::remember("sg:shelf:trendy:ids:{$fetchLimit}", 3600, function () use ($fetchLimit): array {
                return ProductView::query()
                    ->whereDate('date', '>=', Carbon::today('Asia/Dhaka')->subDays(7)->toDateString())
                    ->select('product_id')
                    ->selectRaw('SUM(views) as total_views')
                    ->groupBy('product_id')
                    ->orderByDesc('total_views')
                    ->limit($fetchLimit)
                    ->pluck('product_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            });

            return [
                'products' => $this->hydrateProductsByIds($ids, $maxItems),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => null,
                'default_title' => __('Trending Now'),
                'default_provenance' => __('Most viewed, last 7 days'),
                'default_variant' => 'rail',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        if ($key === 'best_sellers') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);
            $fetchLimit = $this->fetchLimit($maxItems);

            $ids = Cache::remember("sg:shelf:best_sellers:ids:{$fetchLimit}", 3600, function () use ($fetchLimit): array {
                $query = OrderProduct::query()
                    ->join('ec_orders', 'ec_orders.id', '=', 'ec_order_product.order_id')
                    ->leftJoin('ec_product_variations', 'ec_product_variations.product_id', '=', 'ec_order_product.product_id')
                    ->where('ec_orders.created_at', '>=', Carbon::now('Asia/Dhaka')->subDays(30))
                    ->where('ec_orders.is_finished', 1)
                    ->whereNotIn('ec_orders.status', [
                        OrderStatusEnum::CANCELED,
                        OrderStatusEnum::RETURNED,
                        OrderStatusEnum::PARTIAL_RETURNED,
                    ])
                    ->whereNotNull('ec_order_product.product_id');

                if (Schema::hasTable('payments') && class_exists(PaymentStatusEnum::class)) {
                    $query->leftJoin('payments', 'payments.order_id', '=', 'ec_orders.id')
                        ->where(function (Builder $nested): Builder {
                            return $nested->whereNull('payments.status')
                                ->orWhereNotIn('payments.status', [
                                    PaymentStatusEnum::REFUNDED,
                                    PaymentStatusEnum::REFUNDING,
                                    PaymentStatusEnum::FAILED,
                                    PaymentStatusEnum::FRAUD,
                                    PaymentStatusEnum::CANCELED,
                                ]);
                        });
                }

                return $query
                    ->selectRaw('COALESCE(ec_product_variations.configurable_product_id, ec_order_product.product_id) as root_product_id, SUM(ec_order_product.qty) as total_qty')
                    ->groupByRaw('COALESCE(ec_product_variations.configurable_product_id, ec_order_product.product_id)')
                    ->orderByDesc('total_qty')
                    ->limit($fetchLimit)
                    ->pluck('root_product_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
            });

            return [
                'products' => $this->hydrateProductsByIds($ids, $maxItems),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => null,
                'default_title' => __('Best Sellers'),
                'default_provenance' => __('Most ordered, last 30 days'),
                'default_variant' => 'rail',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        if ($key === 'season') {
            $minItems = $this->optionInt($options, 'min_items', 4);
            $maxItems = $this->optionInt($options, 'max_items', 12);
            $collectionId = (int) ($options['collection_id'] ?? 0);

            if ($collectionId <= 0) {
                return $this->emptySeasonShelf($minItems, $maxItems, null);
            }

            $collection = ProductCollection::query()
                ->where('status', BaseStatusEnum::PUBLISHED)
                ->with(['slugable'])
                ->find($collectionId);

            if ($collection === null) {
                return $this->emptySeasonShelf($minItems, $maxItems, null);
            }

            $products = get_products_by_collections([
                'collections' => [
                    'by' => 'id',
                    'value_in' => [$collectionId],
                ],
                'take' => $this->fetchLimit($maxItems),
                'with' => $this->eagerLoadRelations(),
                'withCount' => ['variations'],
            ]);

            return [
                'products' => $this->filterQualifiedAndTake($products, $maxItems),
                'flash_sale' => null,
                'ends_at' => null,
                'see_all_url' => $collection->url ?: null,
                'default_title' => '',
                'default_provenance' => '',
                'default_variant' => 'featured-split',
                'min_items' => $minItems,
                'max_items' => $maxItems,
            ];
        }

        return [
            'products' => collect(),
            'flash_sale' => null,
            'ends_at' => null,
            'see_all_url' => null,
            'default_title' => '',
            'default_provenance' => '',
            'default_variant' => 'grid',
            'min_items' => 4,
            'max_items' => 12,
        ];
    }

    /**
     * Resolve the Deal of the Day flash sale and its products.
     *
     * @return array{products: Collection<int, Product>, flash_sale: ?FlashSale, ends_at: ?Carbon, see_all_url: ?string}
     */
    public function resolveDealOfDay(int $minItems = 1, int $maxItems = 4): array
    {
        return $this->resolveDealOfDayProducts(max(1, $minItems), max(1, $maxItems));
    }

    /**
     * Resolve the top-level product categories with at least one product.
     *
     * @return Collection<int, ProductCategory>
     */
    public function resolveTopCategories(int $limit = 10): Collection
    {
        $limit = max(1, min($limit, 10));

        $categories = ProductCategory::query()
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->where(function (Builder $query): Builder {
                return $query->whereNull('parent_id')->orWhere('parent_id', 0);
            })
            ->with(['slugable'])
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        return $categories
            ->filter(fn (ProductCategory $category): bool => (int) $category->count_all_products > 0)
            ->take($limit)
            ->values();
    }

    /**
     * Determine whether the product has an active dated sale or flash sale.
     */
    public function hasDatedSale(Product $product, ?FlashSale $flashSale = null): bool
    {
        if ($flashSale !== null && $this->isActiveFlashSale($flashSale, $product->pivot)) {
            return true;
        }

        if ($product->relationLoaded('latestFlashSales')) {
            foreach ($product->latestFlashSales as $relatedFlashSale) {
                if ($this->isActiveFlashSale($relatedFlashSale, $relatedFlashSale->pivot)) {
                    return true;
                }
            }
        }

        if (is_plugin_active('ecommerce') && FlashSaleFacade::isEnabled()) {
            $flashSaleProduct = FlashSaleFacade::getFacadeRoot()->flashSaleForProduct($product);

            if (
                $flashSaleProduct !== null
                && $flashSaleProduct->pivot !== null
                && (int) $flashSaleProduct->pivot->quantity > (int) $flashSaleProduct->pivot->sold
            ) {
                return true;
            }
        }

        if ((int) $product->sale_type !== 1) {
            return false;
        }

        if (
            $product->sale_price === null
            || (float) $product->sale_price <= 0
            || (float) $product->sale_price >= (float) $product->price
        ) {
            return false;
        }

        if ($product->start_date === null && $product->end_date === null) {
            return false;
        }

        $now = Carbon::now();

        if ($product->start_date !== null && $product->start_date->gt($now)) {
            return false;
        }

        if ($product->end_date !== null && $product->end_date->lt($now)) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether the product can appear on a storefront shelf.
     */
    public function isProductQualified(Product $product): bool
    {
        if ($this->statusValue($product->status) !== BaseStatusEnum::PUBLISHED) {
            return false;
        }

        if ($product->is_variation) {
            return false;
        }

        if (trim((string) $product->name) === '') {
            return false;
        }

        if (trim((string) $product->image) === '') {
            return false;
        }

        if ((float) $product->price <= 0) {
            return false;
        }

        if ($product->isOutOfStock()) {
            return false;
        }

        if ((float) $product->front_sale_price <= 0) {
            return false;
        }

        if (is_plugin_active('marketplace') && $product->store_id !== null && (int) $product->store_id !== 0) {
            $store = $product->store;

            if ($store === null || $store->getKey() === null) {
                return false;
            }

            if ($this->statusValue($store->status) !== StoreStatusEnum::PUBLISHED) {
                return false;
            }
        }

        return true;
    }

    /**
     * Apply the shared product qualification query constraints.
     */
    private function applyQualificationConstraints(Builder $query): Builder
    {
        $query->where('ec_products.status', BaseStatusEnum::PUBLISHED)
            ->where('ec_products.is_variation', 0)
            ->whereNotNull('ec_products.name')
            ->where('ec_products.name', '!=', '')
            ->whereNotNull('ec_products.image')
            ->where('ec_products.image', '!=', '')
            ->where('ec_products.price', '>', 0);

        if (is_plugin_active('marketplace')) {
            $query->where(function (Builder $nested): Builder {
                return $nested->whereNull('ec_products.store_id')
                    ->orWhere('ec_products.store_id', 0)
                    ->orWhereHas('store', function (Builder $storeQuery): Builder {
                        return $storeQuery->where('status', StoreStatusEnum::PUBLISHED);
                    });
            });
        }

        return $query
            ->with($this->eagerLoadRelations())
            ->withCount('variations');
    }

    /**
     * Return the eager-load relations used by all shelf queries.
     *
     * @return array<int, string>
     */
    private function eagerLoadRelations(): array
    {
        return array_values(array_unique(array_merge(
            EcommerceHelper::withProductEagerLoadingRelations(),
            ['latestFlashSales'],
            is_plugin_active('marketplace') ? ['store', 'store.slugable'] : []
        )));
    }

    /**
     * Resolve the first flash sale that yields enough qualified products.
     *
     * @return array{products: Collection<int, Product>, flash_sale: ?FlashSale, ends_at: ?Carbon, see_all_url: ?string}
     */
    private function resolveDealOfDayProducts(int $minItems, int $maxItems): array
    {
        $fetchLimit = $this->fetchLimit($maxItems);
        $seeAllUrl = Route::has('public.products')
            ? route('public.products', ['discounted_only' => 1])
            : null;

        $flashSales = FlashSale::query()
            ->where('status', BaseStatusEnum::PUBLISHED)
            ->whereDate('end_date', '>=', Carbon::today('Asia/Dhaka')->toDateString())
            ->orderBy('end_date')
            ->get();

        foreach ($flashSales as $flashSale) {
            $relation = $flashSale->availableProducts();
            $this->applyQualificationConstraints($relation->getQuery());

            $products = $this->filterQualifiedAndTake($relation->limit($fetchLimit)->get(), $maxItems);

            if ($products->count() >= $minItems) {
                return [
                    'products' => $products,
                    'flash_sale' => $flashSale,
                    'ends_at' => $flashSale->end_date->copy()->timezone('Asia/Dhaka')->endOfDay(),
                    'see_all_url' => $seeAllUrl,
                ];
            }
        }

        return [
            'products' => collect(),
            'flash_sale' => null,
            'ends_at' => null,
            'see_all_url' => $seeAllUrl,
        ];
    }

    /**
     * Hydrate qualified products in the order of the supplied ids.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Product>
     */
    private function hydrateProductsByIds(array $ids, int $maxItems): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $products = $this->applyQualificationConstraints(
            Product::query()->whereIn('ec_products.id', $ids)
        )->get();

        $byId = $products->keyBy('id');

        $ordered = collect($ids)
            ->map(fn ($id): ?Product => $byId->get((int) $id))
            ->filter()
            ->values();

        return $this->filterQualifiedAndTake($ordered, $maxItems);
    }

    /**
     * Filter a product collection through the PHP qualification check.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private function filterQualifiedAndTake(Collection $products, int $maxItems): Collection
    {
        return $products
            ->filter(fn (Product $product): bool => $this->isProductQualified($product))
            ->take($maxItems)
            ->values();
    }

    /**
     * Return an empty season shelf result.
     *
     * @return array{products: Collection<int, Product>, flash_sale: ?FlashSale, ends_at: ?Carbon, see_all_url: ?string, default_title: string, default_provenance: string, default_variant: string, min_items: int, max_items: int}
     */
    private function emptySeasonShelf(int $minItems, int $maxItems, ?string $seeAllUrl): array
    {
        return [
            'products' => collect(),
            'flash_sale' => null,
            'ends_at' => null,
            'see_all_url' => $seeAllUrl,
            'default_title' => '',
            'default_provenance' => '',
            'default_variant' => 'featured-split',
            'min_items' => $minItems,
            'max_items' => $maxItems,
        ];
    }

    /**
     * Check whether a flash sale is published, unexpired, and not sold out.
     */
    private function isActiveFlashSale(?FlashSale $flashSale, mixed $pivot): bool
    {
        if (! $flashSale instanceof FlashSale) {
            return false;
        }

        if ($this->statusValue($flashSale->status) !== BaseStatusEnum::PUBLISHED) {
            return false;
        }

        if ($flashSale->end_date === null) {
            return false;
        }

        if ($flashSale->end_date->copy()->timezone('Asia/Dhaka')->endOfDay()->isPast()) {
            return false;
        }

        $salePivot = $pivot ?? $flashSale->pivot;

        if ($salePivot !== null && (int) $salePivot->quantity <= (int) $salePivot->sold) {
            return false;
        }

        return true;
    }

    /**
     * Read the string value from a Botble enum or raw status value.
     */
    private function statusValue(mixed $status): string
    {
        if (is_object($status) && method_exists($status, 'getValue')) {
            return (string) $status->getValue();
        }

        return (string) $status;
    }

    /**
     * Read a positive integer option with a fallback default.
     *
     * @param  array<string, mixed>  $options
     */
    private function optionInt(array $options, string $key, int $default): int
    {
        $value = (int) ($options[$key] ?? 0);

        return $value > 0 ? $value : $default;
    }

    /**
     * Compute the over-fetch limit for a shelf query.
     */
    private function fetchLimit(int $maxItems): int
    {
        return min(30, max(1, $maxItems) * 2);
    }
}

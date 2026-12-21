<?php

namespace Botble\McpAdminApi\Services;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Ecommerce\Enums\ProductTypeEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductTag;
use Botble\McpAdminApi\Support\PriceDropGuard;
use Botble\McpAdminApi\Support\SlugSync;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Full product create/update/delete for the admin MCP API.
 *
 * It mirrors Botble's own StoreProductService behaviour (relation sync, image
 * json, sale-price rules, content events, slug row) on top of validated data
 * instead of raw form input, so a partial API patch never clears a relation the
 * caller did not mention.
 */
class ProductWriteService
{
    /**
     * Scalar ec_products columns the API may write.
     *
     * @var string[]
     */
    public const COLUMNS = [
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
        'is_featured',
        'brand_id',
        'store_id',
        'product_type',
        'specification_table_id',
        'barcode',
        'tax_id',
        'order',
    ];

    /**
     * Columns written as plain scalars, outside Eloquent's attribute pipeline.
     *
     * `Product::$fillable` omits status, product_type and store_id, so `fill()`
     * drops them without an error, and Botble's class-based enum caster
     * (`Botble\Base\Supports\Enum` implements CastsAttributes with a `set()` that
     * returns an enum object) leaves that object in the attribute array, which
     * the driver binds as an empty string. A product therefore saved as an empty
     * status. These columns are persisted with one scalar update after the model
     * save, which is the only path that survives both traps.
     *
     * @var string[]
     */
    public const RAW_COLUMNS = [
        'status',
        'product_type',
        'stock_status',
        'store_id',
    ];

    /**
     * Botble ignores these on a product that already has variations: they live
     * on the variation rows, so a product-level patch must not desync them.
     *
     * @var string[]
     */
    public const VARIATION_OWNED_COLUMNS = [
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

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Request $request): Product
    {
        $product = new Product;

        $product->fill($this->fillable($data));

        $product->images = $this->encodeImages($data['images'] ?? []);
        $product->is_variation = false;

        $this->applySaleRules($product);

        $product->save();

        $this->persistRawColumns($product, $data, true);

        $this->syncRelations($product, $data);
        $this->syncTags($product, $data['tags'] ?? null);

        SlugSync::ensure($product, 'name', $this->stringOrNull($data['slug'] ?? null));

        $this->dispatch(CreatedContentEvent::class, $product, $request);

        // A fresh instance, not refresh(): the enum cast cache on the saved model
        // would keep returning the pre-update status.
        return $product->fresh() ?? $product;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Product, 1: string[]} The saved product and the fields Botble ignores because variations own them.
     */
    public function update(Product $product, array $data, Request $request): array
    {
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

        $product->fill($fillable);

        if (array_key_exists('images', $data)) {
            $product->images = $this->encodeImages($data['images']);
        }

        $this->applySaleRules($product);

        $product->save();

        $this->syncRelations($product, $data);
        $this->syncTags($product, $data['tags'] ?? null);

        if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
            SlugSync::ensure($product, 'name', $this->stringOrNull($data['slug'] ?? null));
        }

        $this->persistRawColumns($product, $data, false);

        $this->dispatch(UpdatedContentEvent::class, $product, $request);

        return [$product->fresh() ?? $product, $ignored];
    }

    public function delete(Product $product, Request $request): void
    {
        $product->delete();

        $this->dispatch(DeletedContentEvent::class, $product, $request);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Product $product): array
    {
        $relatedIds = [
            'categories' => $this->relationIds($product, 'categories'),
            'product_collections' => $this->relationIds($product, 'productCollections'),
            'product_labels' => $this->relationIds($product, 'productLabels'),
            'tags' => $this->relationIds($product, 'tags'),
        ];

        return [
            'id' => (int) $product->getKey(),
            'name' => $product->name,
            'sku' => $product->sku,
            'status' => $product->status?->getValue() ?? null,
            'product_type' => $product->product_type?->getValue() ?? null,
            'price' => (float) $product->price,
            'sale_price' => $product->sale_price !== null ? (float) $product->sale_price : null,
            'sale_type' => (int) $product->sale_type,
            'start_date' => $product->start_date?->toIso8601String(),
            'end_date' => $product->end_date?->toIso8601String(),
            'quantity' => (int) $product->quantity,
            'stock_status' => $product->stock_status?->getValue() ?? null,
            'with_storehouse_management' => (bool) $product->with_storehouse_management,
            'allow_checkout_when_out_of_stock' => (bool) $product->allow_checkout_when_out_of_stock,
            'is_featured' => (bool) $product->is_featured,
            'brand_id' => $product->brand_id !== null ? (int) $product->brand_id : null,
            'store_id' => $product->store_id !== null ? (int) $product->store_id : null,
            'image' => $product->image,
            'images' => $product->images,
            'specification_table_id' => $product->specification_table_id !== null
                ? (int) $product->specification_table_id
                : null,
            'categories' => $relatedIds['categories'],
            'product_collections' => $relatedIds['product_collections'],
            'product_labels' => $relatedIds['product_labels'],
            'tags' => $relatedIds['tags'],
        ];
    }

    /**
     * Optional relations must never break a write snapshot: an installation may
     * have none of the ecommerce taxonomy tables, so a failure is an empty list.
     *
     * @return int[]
     */
    protected function relationIds(Product $product, string $relation): array
    {
        try {
            $product->loadMissing($relation);

            return $product->{$relation}
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        } catch (Throwable) {
            // A failed eager load leaves an initialised empty relation behind,
            // which a later refresh() would try to load again.
            $product->unsetRelation($relation);

            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fillable(array $data): array
    {
        $fillable = [];

        foreach (self::COLUMNS as $column) {
            if (in_array($column, self::RAW_COLUMNS, true)) {
                continue;
            }

            if (array_key_exists($column, $data)) {
                $fillable[$column] = $data[$column];
            }
        }

        return $fillable;
    }

    /**
     * Write the columns Eloquent cannot carry: the non-fillable ones and the ones
     * behind a class-based enum cast.
     *
     * @param  array<string, mixed>  $data
     */
    protected function persistRawColumns(Product $product, array $data, bool $isCreate): void
    {
        $raw = [];

        foreach (self::RAW_COLUMNS as $column) {
            if (! array_key_exists($column, $data) || $data[$column] === null) {
                continue;
            }

            $raw[$column] = $column === 'store_id'
                ? (int) $data[$column]
                : (string) $data[$column];
        }

        if ($isCreate) {
            $raw['status'] = $raw['status'] ?? 'published';
            $raw['product_type'] = $raw['product_type'] ?? ProductTypeEnum::PHYSICAL;
        }

        if ($raw === []) {
            return;
        }

        Product::query()->whereKey($product->getKey())->update($raw);
    }

    /**
     * @param  string[]|null  $images
     */
    protected function encodeImages(array $images): string
    {
        return (string) json_encode(array_values(array_filter(
            array_map(static fn ($image): string => (string) $image, $images),
            static fn (string $image): bool => trim($image) !== ''
        )));
    }

    protected function applySaleRules(Product $product): void
    {
        if ($product->sale_price !== null && $product->price !== null && (float) $product->sale_price > (float) $product->price) {
            $product->sale_price = null;
        }

        if ((int) $product->sale_type === 0) {
            $product->start_date = null;
            $product->end_date = null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncRelations(Product $product, array $data): void
    {
        if (array_key_exists('categories', $data)) {
            $product->categories()->sync(array_map('intval', (array) $data['categories']));
        }

        if (array_key_exists('product_collections', $data)) {
            $product->productCollections()->sync(array_map('intval', (array) $data['product_collections']));
        }

        if (array_key_exists('product_labels', $data)) {
            $product->productLabels()->sync(array_map('intval', (array) $data['product_labels']));
        }

        if (array_key_exists('attribute_sets', $data)) {
            $product->productAttributeSets()->sync(array_map('intval', (array) $data['attribute_sets']));
        }
    }

    /**
     * Tags may be given as ids or as names; a new name creates a product tag the
     * same way Botble's StoreProductTagService does, including its content event.
     *
     * @param  array<int, int|string>|null  $tags
     */
    protected function syncTags(Product $product, ?array $tags): void
    {
        if ($tags === null) {
            return;
        }

        $ids = [];

        foreach ($tags as $tag) {
            if (is_numeric($tag)) {
                $ids[] = (int) $tag;

                continue;
            }

            $name = trim((string) $tag);

            if ($name === '') {
                continue;
            }

            $model = ProductTag::query()->firstOrCreate(['name' => $name]);

            if ($model->wasRecentlyCreated) {
                SlugSync::ensure($model, 'name', $name);
                $this->dispatch(CreatedContentEvent::class, $model, request());
            }

            $ids[] = (int) $model->getKey();
        }

        $product->tags()->sync(array_values(array_unique($ids)));
    }

    /**
     * @param  array{price?: float|int|null, sale_price?: float|int|null}  $data
     */
    public function assertPriceDrop(Product $product, array $data, bool $confirmed): void
    {
        if (! array_key_exists('price', $data) && ! array_key_exists('sale_price', $data)) {
            return;
        }

        $after = [];

        if (array_key_exists('price', $data)) {
            $after['price'] = (float) $data['price'];
        }

        if (array_key_exists('sale_price', $data)) {
            $after['sale_price'] = $data['sale_price'] === null ? null : (float) $data['sale_price'];
        }

        PriceDropGuard::assert($product, $after, $confirmed);
    }

    /**
     * @param  class-string  $eventClass
     */
    protected function dispatch(string $eventClass, object $model, Request $request): void
    {
        try {
            if (! class_exists($eventClass) || ! defined('PRODUCT_MODULE_SCREEN_NAME')) {
                return;
            }

            event(new $eventClass(PRODUCT_MODULE_SCREEN_NAME, $request, $model));
        } catch (Throwable) {
            // Third-party listeners must never break a committed write.
        }
    }

    protected function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function planAfter(Product $product, array $data): array
    {
        $before = $this->snapshot($product);

        return array_merge($before, array_filter(
            Arr::only($data, array_merge(self::COLUMNS, [
                'images',
                'categories',
                'product_collections',
                'product_labels',
                'tags',
            ])),
            static fn (mixed $value): bool => $value !== null
        ));
    }
}

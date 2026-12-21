<?php

namespace Botble\McpAdminApi\Seo;

use Botble\Base\Facades\BaseHelper;
use Botble\Blog\Models\Category as BlogCategory;
use Botble\Blog\Models\Post;
use Botble\Blog\Models\Tag as BlogTag;
use Botble\Ecommerce\Models\Brand;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Ecommerce\Models\ProductTag;
use Botble\Marketplace\Models\Store;
use Botble\Page\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * The SEO-capable targets of this installation.
 *
 * Every entry is a Botble model that the seo-helper package already registers in
 * `packages.seo-helper.general.supported` (or that stores its box the same way),
 * so the API writes the exact `seo_meta` box the admin panel writes. There is no
 * second metadata store and no parallel field set.
 *
 * Permission flags are the panel's own: opening a record's screen and saving it.
 */
final class SeoTargetRegistry
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'pages' => [
                'label' => 'Pages',
                'model' => Page::class,
                'plugin' => null,
                'permissions' => ['read' => 'pages.index', 'edit' => 'pages.edit'],
                'name_column' => 'name',
                'description_columns' => ['description', 'content'],
                'status_column' => 'status',
                'content' => true,
                'content_permissions' => ['create' => 'pages.create', 'publish' => 'pages.edit'],
                'screen' => 'page',
                'image_column' => 'image',
            ],
            'blog_posts' => [
                'label' => 'Blog posts',
                'model' => Post::class,
                'plugin' => 'blog',
                'permissions' => ['read' => 'posts.index', 'edit' => 'posts.edit'],
                'name_column' => 'name',
                'description_columns' => ['description', 'content'],
                'status_column' => 'status',
                'content' => true,
                'content_permissions' => ['create' => 'posts.create', 'publish' => 'posts.edit'],
                'screen' => 'post',
                'image_column' => 'image',
            ],
            'blog_categories' => [
                'label' => 'Blog categories',
                'model' => BlogCategory::class,
                'plugin' => 'blog',
                'permissions' => ['read' => 'categories.index', 'edit' => 'categories.edit'],
                'name_column' => 'name',
                'description_columns' => ['description'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'category',
                // Blog categories and tags have no image column in this Botble build.
                'image_column' => null,
            ],
            'blog_tags' => [
                'label' => 'Blog tags',
                'model' => BlogTag::class,
                'plugin' => 'blog',
                'permissions' => ['read' => 'tags.index', 'edit' => 'tags.edit'],
                'name_column' => 'name',
                'description_columns' => ['description'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'tag',
                'image_column' => null,
            ],
            'products' => [
                'label' => 'Products',
                'model' => Product::class,
                'plugin' => 'ecommerce',
                'permissions' => ['read' => 'products.index', 'edit' => 'products.edit'],
                'name_column' => 'name',
                'description_columns' => ['description', 'content'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'product',
                'image_column' => 'image',
                // Variation rows are options of a parent product: Botble gives them no
                // URL and no storefront page, so they are not SEO records of their own.
                'query_filter' => static fn (Builder $query): Builder => $query->where('is_variation', false),
            ],
            'product_categories' => [
                'label' => 'Product categories',
                'model' => ProductCategory::class,
                'plugin' => 'ecommerce',
                'permissions' => ['read' => 'product-categories.index', 'edit' => 'product-categories.edit'],
                'name_column' => 'name',
                'description_columns' => ['description'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'product_category',
                'image_column' => 'image',
            ],
            'product_brands' => [
                'label' => 'Product brands',
                'model' => Brand::class,
                'plugin' => 'ecommerce',
                'permissions' => ['read' => 'brands.index', 'edit' => 'brands.edit'],
                'name_column' => 'name',
                'description_columns' => ['description'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'brand',
                'image_column' => 'logo',
            ],
            'product_tags' => [
                'label' => 'Product tags',
                'model' => ProductTag::class,
                'plugin' => 'ecommerce',
                'permissions' => ['read' => 'product-tag.index', 'edit' => 'product-tag.edit'],
                'name_column' => 'name',
                'description_columns' => ['description'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'product_tag',
                // Product tags have no image column; the storefront emits none either.
                'image_column' => null,
            ],
            'stores' => [
                'label' => 'Marketplace stores',
                'model' => Store::class,
                'plugin' => 'marketplace',
                'permissions' => ['read' => 'marketplace.store.index', 'edit' => 'marketplace.store.edit'],
                'name_column' => 'name',
                'description_columns' => ['description', 'content'],
                'status_column' => 'status',
                'content' => false,
                'content_permissions' => [],
                'screen' => 'store',
                'image_column' => 'logo',
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>|null
     */
    public static function get(string $target): ?array
    {
        return self::definitions()[$target] ?? null;
    }

    public static function isAvailable(string $target): bool
    {
        $definition = self::get($target);

        if ($definition === null) {
            return false;
        }

        return self::definitionAvailable($definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function definitionAvailable(array $definition): bool
    {
        if (! class_exists((string) $definition['model'])) {
            return false;
        }

        if (($definition['plugin'] ?? null) === null) {
            return true;
        }

        try {
            if (! function_exists('is_plugin_active')) {
                return true;
            }

            return (bool) is_plugin_active((string) $definition['plugin']);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function available(): array
    {
        return array_filter(
            self::definitions(),
            static fn (array $definition): bool => self::definitionAvailable($definition)
        );
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function query(array $definition): Builder
    {
        /** @var Model $model */
        $model = new $definition['model'];

        $query = $model->newQuery();

        $filter = $definition['query_filter'] ?? null;

        if ($filter instanceof \Closure) {
            $query = $filter($query);
        }

        return $query;
    }

    /**
     * Botble casts `status` to an enum object on several models, so the raw
     * attribute is not a string. Normalise it before comparing or returning it.
     */
    public static function statusValue(Model $model, string $column): ?string
    {
        try {
            $value = $model->getAttribute($column);
        } catch (Throwable) {
            return null;
        }

        if (is_object($value) && method_exists($value, 'getValue')) {
            $value = $value->getValue();
        } elseif ($value instanceof \BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof \UnitEnum) {
            $value = $value->name;
        }

        return is_string($value) ? $value : (is_scalar($value) ? (string) $value : null);
    }

    /**
     * A storefront URL for the record, or null when the model exposes none.
     */
    public static function url(Model $model): ?string
    {
        return self::resolveUrl($model)['url'];
    }

    /**
     * Resolve the storefront URL and say why it failed.
     *
     * `getAttribute('url')` cannot see the `getUrlAttribute` macros the slug
     * package registers for Page, Post, Category, Tag, Brand, ProductTag and
     * Store: those are closures reached through BaseModel::__get(). Reading the
     * property goes through __get() first, which also covers real accessors and
     * plain attributes, so one path serves every target.
     *
     * @return array{url: string|null, reason: string|null}
     */
    public static function resolveUrl(Model $model): array
    {
        $raw = null;

        try {
            $raw = $model->url;
        } catch (Throwable) {
            $raw = null;
        }

        if (! is_string($raw) || trim($raw) === '') {
            try {
                $attribute = $model->getAttribute('url');

                if (is_string($attribute) && trim($attribute) !== '') {
                    $raw = $attribute;
                }
            } catch (Throwable) {
                // keep whatever the property access produced
            }
        }

        if (! is_string($raw) || trim($raw) === '') {
            return ['url' => null, 'reason' => 'url_missing'];
        }

        $url = self::absoluteUrl(trim($raw));

        if ($url === null) {
            return ['url' => null, 'reason' => 'url_invalid'];
        }

        if (self::isHomepageStandIn($model, $url)) {
            return ['url' => null, 'reason' => 'url_slug_missing'];
        }

        return ['url' => $url, 'reason' => null];
    }

    /**
     * Botble returns the homepage URL when a record has no slug, which would let
     * every slugless record claim the homepage as its own canonical URL.
     */
    protected static function isHomepageStandIn(Model $model, string $url): bool
    {
        try {
            $homepageUrl = BaseHelper::getHomepageUrl();
        } catch (Throwable) {
            return false;
        }

        if (! is_string($homepageUrl) || $homepageUrl === '') {
            return false;
        }

        if (rtrim($url, '/') !== rtrim($homepageUrl, '/')) {
            return false;
        }

        return ! ($model instanceof Page && BaseHelper::isHomepage($model->getKey()));
    }

    /**
     * Absolute http(s) URL or null. Relative values are resolved against the
     * application URL; every other scheme is refused.
     */
    public static function absoluteUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || str_starts_with($value, '//')) {
            return null;
        }

        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $value)) {
            try {
                $value = url($value);
            } catch (Throwable) {
                return null;
            }
        }

        $validated = filter_var($value, FILTER_VALIDATE_URL);

        if ($validated === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($validated, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if ((string) parse_url($validated, PHP_URL_HOST) === '') {
            return null;
        }

        return $validated;
    }

    /**
     * Shape returned by the discovery endpoint and reused by every read.
     *
     * @return array<string, mixed>
     */
    public static function describe(string $key, array $definition): array
    {
        return [
            'target' => $key,
            'label' => (string) $definition['label'],
            'available' => self::definitionAvailable($definition),
            'model' => (string) $definition['model'],
            'plugin' => $definition['plugin'],
            'permissions' => $definition['permissions'],
            'content_drafts' => (bool) $definition['content'] && self::definitionAvailable($definition),
            'content_permissions' => $definition['content_permissions'],
            'image_column' => $definition['image_column'] ?? null,
            'seo_fields' => ['seo_title', 'seo_description', 'seo_image', 'index'],
            'limits' => [
                'seo_title' => SeoMetadataService::TITLE_LIMIT,
                'seo_description' => SeoMetadataService::DESCRIPTION_LIMIT,
            ],
            'meta_box' => 'seo_meta',
        ];
    }
}

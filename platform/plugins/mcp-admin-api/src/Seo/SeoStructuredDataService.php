<?php

namespace Botble\McpAdminApi\Seo;

use Botble\Ecommerce\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Structured-data inspection.
 *
 * Botble renders its JSON-LD from real rows: BreadcrumbList and WebSite in
 * Theme.php, Organization from the page package, WebPage/Person from the blog
 * package, Product/Offer/AggregateRating/Review from the ecommerce package and
 * FAQPage from the FAQ package. This service never accepts an override: it says
 * which types a page emits and whether the data behind them is present, because
 * an override endpoint would be a forgery surface for prices and ratings.
 */
class SeoStructuredDataService
{
    /**
     * @return array<string, mixed>
     */
    public function inspect(string $target, Model $model): array
    {
        $types = ['BreadcrumbList', 'WebSite'];
        $sources = [
            'BreadcrumbList' => 'platform/packages/theme/src/Theme.php',
            'WebSite' => 'platform/packages/theme/src/Theme.php',
        ];

        if ($target === 'pages') {
            $types[] = 'Organization';
            $sources['Organization'] = 'platform/packages/page/src/Providers/HookServiceProvider.php';
        }

        if ($target === 'blog_posts') {
            $types[] = 'WebPage';
            $sources['WebPage'] = 'platform/plugins/blog/src/Providers/HookServiceProvider.php';
        }

        if ($target === 'products') {
            $types = array_merge($types, ['Product', 'Offer']);
            $sources['Product'] = 'platform/plugins/ecommerce/src/Providers/HookServiceProvider.php';
            $sources['Offer'] = 'platform/plugins/ecommerce/src/Providers/HookServiceProvider.php';
        }

        return [
            'target' => $target,
            'id' => (int) $model->getKey(),
            'url' => SeoTargetRegistry::url($model),
            'schema_types' => array_values(array_unique($types)),
            'sources' => $sources,
            'overrides_supported' => false,
            'note' => 'These types are rendered by other packages from real rows. This API reports and validates them; it cannot replace them.',
            'checks' => $this->checks($target, $model),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function checks(string $target, Model $model): array
    {
        $checks = [];

        if (SeoTargetRegistry::url($model) === null) {
            $checks[] = $this->check('url_unresolved', 'error', 'No storefront URL, so the breadcrumb and item URLs cannot be emitted.');
        }

        if ($target !== 'products' || ! $model instanceof Product) {
            return $checks;
        }

        if (trim((string) $model->getAttribute('name')) === '') {
            $checks[] = $this->check('product_name_missing', 'error', 'Product.name is empty, so Product.name would be emitted empty.');
        }

        if (trim((string) $model->getAttribute('sku')) === '') {
            $checks[] = $this->check('product_sku_missing', 'warning', 'Product.sku is empty; the Offer is emitted without an sku.');
        }

        if (trim((string) $model->getAttribute('image')) === '') {
            $checks[] = $this->check('product_image_missing', 'warning', 'Product.image is empty, so Product.image is omitted.');
        }

        $price = (float) $model->getAttribute('price');

        if ($price <= 0) {
            $checks[] = $this->check('product_price_missing', 'error', 'The price is 0 or empty, so the Offer price would be 0.');
        }

        $currency = $this->currencyCode();

        if ($currency === null) {
            $checks[] = $this->check('currency_unresolved', 'warning', 'No application currency code could be read, so Offer.priceCurrency depends on the request context.');
        }

        $stockStatus = (string) $model->getAttribute('stock_status');

        if ($stockStatus === '') {
            $checks[] = $this->check('stock_status_missing', 'warning', 'stock_status is empty; the Offer availability falls back to the default.');
        }

        try {
            $reviews = (int) $model->reviews()->count();
        } catch (Throwable) {
            $reviews = 0;
        }

        if ($reviews > 0) {
            $checks[] = $this->check(
                'aggregate_rating_present',
                'info',
                sprintf('%d published review(s) exist, so AggregateRating is emitted from those rows.', $reviews)
            );
        }

        return $checks;
    }

    protected function currencyCode(): ?string
    {
        try {
            if (function_exists('get_application_currency')) {
                $currency = get_application_currency();
                $code = $currency?->getAttribute('title');

                return is_string($code) && $code !== '' ? $code : null;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function check(string $code, string $severity, string $message): array
    {
        return ['code' => $code, 'severity' => $severity, 'message' => $message];
    }
}

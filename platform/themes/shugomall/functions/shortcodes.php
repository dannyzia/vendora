<?php

use App\Services\StorefrontShelfService;
use Botble\Shortcode\Compilers\Shortcode;
use Botble\Shortcode\Compilers\ShortcodeCompiler;
use Botble\Shortcode\Forms\ShortcodeForm;
use Botble\Theme\Facades\Theme;

app()->booted(function (): void {
    if (! function_exists('add_shortcode') || ! is_plugin_active('ecommerce')) {
        return;
    }

    ShortcodeCompiler::ignoreCaches(['sg-lead-stage', 'sg-shelf']);

    add_shortcode('sg-lead-stage', __('Lead stage'), __('Lead stage'), function (Shortcode $shortcode): string {
        $service = app(StorefrontShelfService::class);

        $dealMinItems = max(1, (int) ($shortcode->deal_min_items ?: 1));
        $dealMaxItems = max(1, (int) ($shortcode->deal_max_items ?: 4));
        $dealData = $service->resolveDealOfDay($dealMinItems, $dealMaxItems);

        $campaign = [
            'title' => trim((string) ($shortcode->title ?? '')),
            'subtitle' => trim((string) ($shortcode->subtitle ?? '')),
            'cta_label' => trim((string) ($shortcode->cta_label ?? '')),
            'cta_url' => trim((string) ($shortcode->cta_url ?? '')),
            'image' => trim((string) ($shortcode->image ?? '')),
        ];

        $deal = [
            'products' => $dealData['products'],
            'flash_sale' => $dealData['flash_sale'],
            'ends_at' => $dealData['ends_at'],
            'see_all_url' => $dealData['see_all_url'],
            'title' => trim((string) ($shortcode->deal_title ?: __('Deal of the Day'))),
            'provenance' => trim((string) ($shortcode->deal_provenance ?: __('Limited-time offer'))),
        ];

        return (string) Theme::partial('sg.lead-stage', [
            'campaign' => $campaign,
            'deal' => $deal,
        ]);
    });

    shortcode()->setAdminConfig('sg-lead-stage', function (array $attributes) {
        return ShortcodeForm::createFromArray($attributes);
    });

    add_shortcode('sg-top-categories', __('Top categories'), __('Top categories'), function (Shortcode $shortcode): string {
        $limit = max(1, min((int) ($shortcode->limit ?: 10), 10));
        $categories = app(StorefrontShelfService::class)->resolveTopCategories($limit);

        return (string) Theme::partial('sg.top-categories', [
            'categories' => $categories,
        ]);
    });

    shortcode()->setAdminConfig('sg-top-categories', function (array $attributes) {
        return ShortcodeForm::createFromArray($attributes);
    });

    add_shortcode('sg-shelf', __('ShugoMall shelf'), __('ShugoMall shelf'), function (Shortcode $shortcode): string {
        $key = trim((string) ($shortcode->key ?? ''));

        if ($key === 'sponsored') {
            return '';
        }

        $service = app(StorefrontShelfService::class);

        $data = $service->resolve($key, [
            'min_items' => (int) ($shortcode->min_items ?: 0),
            'max_items' => (int) ($shortcode->max_items ?: 0),
            'collection_id' => (int) ($shortcode->collection_id ?: 0),
        ]);

        $title = trim((string) ($shortcode->title ?: $data['default_title']));
        $provenance = trim((string) ($shortcode->provenance ?: $data['default_provenance']));
        $minItems = max(1, (int) ($shortcode->min_items ?: $data['min_items']));

        if ($provenance === '' || $data['products']->count() < $minItems) {
            return '';
        }

        $variantMap = [
            'grid' => 'sg.shelf-grid',
            'rail' => 'sg.shelf-rail',
            'featured-split' => 'sg.shelf-featured-split',
            'compact' => 'sg.shelf-compact',
        ];

        $requestedVariant = trim((string) ($shortcode->variant ?? ''));
        $defaultVariant = (string) $data['default_variant'];
        $variant = $requestedVariant !== '' ? $requestedVariant : $defaultVariant;

        if (! isset($variantMap[$variant])) {
            $variant = isset($variantMap[$defaultVariant]) ? $defaultVariant : 'grid';
        }

        $seeAllUrl = trim((string) ($shortcode->see_all_url ?: ($data['see_all_url'] ?? ''))) ?: null;

        return (string) Theme::partial($variantMap[$variant], [
            'products' => $data['products'],
            'title' => $title,
            'provenance' => $provenance,
            'seeAllUrl' => $seeAllUrl,
            'flashSale' => $data['flash_sale'],
            'endsAt' => $data['ends_at'],
        ]);
    });

    shortcode()->setAdminConfig('sg-shelf', function (array $attributes) {
        return ShortcodeForm::createFromArray($attributes);
    });
});

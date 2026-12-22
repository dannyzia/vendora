<?php

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Facades\BaseHelper;
use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Ecommerce\Models\FlashSale;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Faq\Models\FaqCategory;
use Botble\Marketplace\Models\Store;
use Botble\Shortcode\Compilers\Shortcode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

app()->booted(function (): void {
    if (! function_exists('add_shortcode')) {
        return;
    }

    $renderProductCards = static function (Collection $products): string {
        $items = '';

        foreach ($products as $product) {
            $name = e((string) $product->name);
            $url = e((string) $product->url);
            $price = e(format_price($product->front_sale_price_with_taxes));

            $items .= '<li class="sg-card sg-grid__item">'
                .'<a class="sg-product-link" href="'.$url.'">'
                .'<span class="sg-product-link__name">'.$name.'</span>'
                .'<span class="sg-product-link__price">'.$price.'</span>'
                .'</a>'
                .'</li>';
        }

        if ($items === '') {
            return '';
        }

        return '<ul class="sg-grid" role="list">'.$items.'</ul>';
    };

    $renderSectionHeader = static function (?string $title): string {
        $title = trim((string) $title);

        if ($title === '') {
            return '';
        }

        return '<h2 class="sg-card__title">'.e($title).'</h2>';
    };

    add_shortcode('coming-soon', __('Coming soon'), __('Coming soon'), function (Shortcode $shortcode): string {
        $title = trim((string) ($shortcode->title ?: __('Coming soon')));
        $subtitle = trim((string) ($shortcode->subtitle ?? ''));
        $time = trim((string) ($shortcode->time ?? ''));

        $html = '<section class="sg-card sg-coming-soon">';
        $html .= '<h2 class="sg-coming-soon__title">'.e($title).'</h2>';

        if ($subtitle !== '') {
            $html .= '<p class="sg-coming-soon__subtitle">'.e($subtitle).'</p>';
        }

        if ($time !== '') {
            $html .= '<p class="sg-coming-soon__meta">'
                .'<time class="sg-countdown" datetime="'.e($time).'">'.e($time).'</time>'
                .'</p>';
        }

        $html .= '</section>';

        return $html;
    });

    add_shortcode('contact-info-boxes', __('Contact info boxes'), __('Contact info boxes'), function (Shortcode $shortcode): string {
        $title = trim((string) ($shortcode->title ?? ''));
        $subtitle = trim((string) ($shortcode->subtitle ?? ''));
        $attributes = $shortcode->toArray();

        $html = '<section class="sg-contact-info">';

        if ($title !== '') {
            $html .= '<h2 class="sg-contact-info__title">'.e($title).'</h2>';
        }

        if ($subtitle !== '') {
            $html .= '<p class="sg-contact-info__subtitle">'.e($subtitle).'</p>';
        }

        $html .= '<div class="sg-grid">';

        for ($i = 1; $i <= 6; $i++) {
            $boxTitle = (string) ($attributes['box'.$i.'_title'] ?? $attributes['title'.$i] ?? theme_option('contact_info_box_'.$i.'_title', ''));
            $boxSubtitle = (string) ($attributes['box'.$i.'_subtitle'] ?? $attributes['subtitle'.$i] ?? theme_option('contact_info_box_'.$i.'_subtitle', ''));
            $boxDetails = (string) ($attributes['box'.$i.'_details'] ?? $attributes['details'.$i] ?? theme_option('contact_info_box_'.$i.'_details', ''));

            if ($boxTitle === '' && $boxSubtitle === '' && $boxDetails === '') {
                continue;
            }

            $html .= '<article class="sg-card sg-contact-info__card">';

            if ($boxTitle !== '') {
                $html .= '<h3 class="sg-card__title">'.e($boxTitle).'</h3>';
            }

            if ($boxSubtitle !== '') {
                $html .= '<p class="sg-contact-info__line">'.e($boxSubtitle).'</p>';
            }

            if ($boxDetails !== '') {
                $html .= '<p class="sg-contact-info__line">'.e($boxDetails).'</p>';
            }

            $html .= '</article>';
        }

        $html .= '</div></section>';

        return $html;
    });

    add_shortcode('faq', __('FAQs'), __('FAQs'), function (Shortcode $shortcode): string {
        $title = trim((string) ($shortcode->title ?? ''));
        $html = '<section class="sg-faq">';

        if ($title !== '') {
            $html .= '<h2 class="sg-faq__title">'.e($title).'</h2>';
        }

        if (! is_plugin_active('faq')) {
            return $html.'</section>';
        }

        $categories = FaqCategory::query()
            ->wherePublished()
            ->with([
                'faqs' => function ($query): void {
                    $query->wherePublished();
                },
            ])
            ->orderBy('order')
            ->latest()
            ->get();

        if ($categories->isEmpty()) {
            return $html.'</section>';
        }

        foreach ($categories as $category) {
            $html .= '<div class="sg-faq__group">';
            $html .= '<h3 class="sg-faq__category">'.e((string) $category->name).'</h3>';

            foreach ($category->faqs as $faq) {
                $html .= '<div class="sg-card sg-faq__item">';
                $html .= '<h4 class="sg-faq__question">'.e((string) $faq->question).'</h4>';
                $html .= '<div class="sg-faq__answer">'.BaseHelper::clean((string) $faq->answer).'</div>';
                $html .= '</div>';
            }

            $html .= '</div>';
        }

        return $html.'</section>';
    });

    add_shortcode('featured-products', __('Featured products'), __('Featured products'), function (Shortcode $shortcode) use ($renderProductCards, $renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $products = get_featured_products([
            'take' => (int) $shortcode->limit ?: 8,
        ] + EcommerceHelper::withReviewsParams());

        $html = $renderSectionHeader($shortcode->title);

        if ($products instanceof Collection && $products->isNotEmpty()) {
            $html .= $renderProductCards($products);
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('trending-products', __('Trending Products'), __('Trending Products'), function (Shortcode $shortcode) use ($renderProductCards, $renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $products = get_trending_products([
            'take' => (int) $shortcode->limit ?: 8,
        ] + EcommerceHelper::withReviewsParams());

        $html = $renderSectionHeader($shortcode->title);

        if ($products instanceof Collection && $products->isNotEmpty()) {
            $html .= $renderProductCards($products);
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('featured-brands', __('Featured Brands'), __('Featured Brands'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $brands = get_featured_brands((int) $shortcode->limit ?: 8);

        $html = $renderSectionHeader($shortcode->title);

        if ($brands instanceof Collection && $brands->isNotEmpty()) {
            $html .= '<ul class="sg-grid" role="list">';

            foreach ($brands as $brand) {
                $name = e((string) $brand->name);
                $url = isset($brand->url) ? e((string) $brand->url) : '';

                $html .= '<li class="sg-card sg-grid__item">'
                    .($url !== '' ? '<a class="sg-product-link" href="'.$url.'"><span class="sg-product-link__name">'.$name.'</span></a>' : '<span class="sg-product-link__name">'.$name.'</span>')
                    .'</li>';
            }

            $html .= '</ul>';
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('featured-product-categories', __('Featured Product Categories'), __('Featured Product Categories'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $categories = get_featured_product_categories();

        $html = $renderSectionHeader($shortcode->title);

        if ($categories instanceof Collection && $categories->isNotEmpty()) {
            $html .= '<ul class="sg-grid" role="list">';

            foreach ($categories as $category) {
                $name = e((string) $category->name);
                $url = isset($category->url) ? e((string) $category->url) : '';

                $html .= '<li class="sg-card sg-grid__item">'
                    .($url !== '' ? '<a class="sg-product-link" href="'.$url.'"><span class="sg-product-link__name">'.$name.'</span></a>' : '<span class="sg-product-link__name">'.$name.'</span>')
                    .'</li>';
            }

            $html .= '</ul>';
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('product-collections', __('Product Collections'), __('Product Collections'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $collections = get_product_collections(
            ['status' => BaseStatusEnum::PUBLISHED],
            [],
            ['id', 'name', 'slug']
        );

        $html = $renderSectionHeader($shortcode->title);

        if ($collections instanceof Collection && $collections->isNotEmpty()) {
            $html .= '<ul class="sg-grid" role="list">';

            foreach ($collections as $collection) {
                $name = e((string) $collection->name);
                $url = isset($collection->url) ? e((string) $collection->url) : '';

                $html .= '<li class="sg-card sg-grid__item">'
                    .($url !== '' ? '<a class="sg-product-link" href="'.$url.'"><span class="sg-product-link__name">'.$name.'</span></a>' : '<span class="sg-product-link__name">'.$name.'</span>')
                    .'</li>';
            }

            $html .= '</ul>';
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('product-category-products', __('Product category products'), __('Product category products'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('ecommerce')) {
            return '';
        }

        $category = ProductCategory::query()
            ->wherePublished()
            ->whereKey((int) $shortcode->category_id)
            ->first();

        if (! $category) {
            return '';
        }

        $name = e((string) $category->name);
        $url = isset($category->url) ? e((string) $category->url) : '';
        $title = $renderSectionHeader($shortcode->title);

        $html = '<section class="sg-section">'.$title.'<div class="sg-card">'
            .($url !== '' ? '<a class="sg-product-link" href="'.$url.'"><span class="sg-product-link__name">'.$name.'</span></a>' : '<span class="sg-product-link__name">'.$name.'</span>')
            .'</div></section>';

        return $html;
    });

    add_shortcode('flash-sale', __('Flash sale'), __('Flash sale'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('ecommerce') || ! $shortcode->flash_sale_id) {
            return '';
        }

        $flashSale = FlashSale::query()
            ->notExpired()
            ->whereKey((int) $shortcode->flash_sale_id)
            ->wherePublished()
            ->first();

        if (! $flashSale) {
            return '';
        }

        $title = $renderSectionHeader($shortcode->title ?: $flashSale->name);
        $endsAt = $flashSale->end_date ? e((string) $flashSale->end_date->toIso8601String()) : '';

        $html = '<section class="sg-section">'.$title.'<div class="sg-card">'
            .'<span class="sg-product-link__name">'.e((string) $flashSale->name).'</span>';

        if ($endsAt !== '') {
            $html .= '<time class="sg-countdown" datetime="'.$endsAt.'" data-sg-ends-at="'.$endsAt.'" aria-live="off">'.$endsAt.'</time>';
        }

        $html .= '</div></section>';

        return $html;
    });

    add_shortcode('marketplace-stores', __('Marketplace Stores'), __('Marketplace Stores'), function (Shortcode $shortcode) use ($renderSectionHeader): string {
        if (! is_plugin_active('marketplace') || ! class_exists(Store::class)) {
            return '';
        }

        $stores = Store::query()
            ->wherePublished()
            ->latest()
            ->limit((int) $shortcode->limit ?: 8)
            ->get();

        $html = $renderSectionHeader($shortcode->title);

        if ($stores->isNotEmpty()) {
            $html .= '<ul class="sg-grid" role="list">';

            foreach ($stores as $store) {
                $name = e((string) $store->name);
                $url = isset($store->url) ? e((string) $store->url) : '';

                $html .= '<li class="sg-card sg-grid__item">'
                    .($url !== '' ? '<a class="sg-product-link" href="'.$url.'"><span class="sg-product-link__name">'.$name.'</span></a>' : '<span class="sg-product-link__name">'.$name.'</span>')
                    .'</li>';
            }

            $html .= '</ul>';
        }

        return $html === '' ? '' : '<section class="sg-section">'.$html.'</section>';
    });

    add_shortcode('newsletter-form', __('Newsletter Form'), __('Newsletter Form'), function (Shortcode $shortcode): string {
        if (! is_plugin_active('newsletter') || ! Route::has('public.newsletter.subscribe')) {
            return '';
        }

        $title = trim((string) ($shortcode->title ?? ''));
        $subtitle = trim((string) ($shortcode->subtitle ?? ''));
        $description = trim((string) ($shortcode->description ?? ''));

        $html = '<section class="sg-card sg-newsletter">';

        if ($title !== '') {
            $html .= '<h2 class="sg-card__title">'.e($title).'</h2>';
        }

        if ($subtitle !== '') {
            $html .= '<p class="sg-newsletter__subtitle">'.e($subtitle).'</p>';
        }

        if ($description !== '') {
            $html .= '<p class="sg-newsletter__description">'.e($description).'</p>';
        }

        $html .= '<form class="sg-newsletter__form" method="post" action="'.e(route('public.newsletter.subscribe')).'">'
            .'<input type="hidden" name="_token" value="'.e(csrf_token()).'">'
            .'<label class="sg-field-label" for="sg-newsletter-email">'.e(__('Email address')).'</label>'
            .'<input class="sg-input" id="sg-newsletter-email" type="email" name="email" required>'
            .'<button class="sg-btn sg-btn--primary" type="submit">'.e(__('Subscribe')).'</button>'
            .'</form></section>';

        return $html;
    });

    add_shortcode('theme-ads', __('Theme ads'), __('Theme ads'), function (Shortcode $shortcode): string {
        return '';
    });

    add_shortcode('site-features', __('Site features'), __('Site features'), function (Shortcode $shortcode): string {
        return '';
    });

    add_shortcode('download-app', __('Download Apps'), __('Download Apps'), function (Shortcode $shortcode): string {
        return '';
    });
});

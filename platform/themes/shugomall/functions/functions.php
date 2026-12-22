<?php

use Botble\Media\Facades\RvMedia;
use Botble\Theme\Facades\Theme;
use Botble\Theme\Supports\ThemeSupport;
use Botble\Theme\Typography\TypographyItem;

register_page_template([
    'homepage' => __('Homepage'),
    'full-width' => __('Full width'),
    'blog-sidebar' => __('Blog Sidebar'),
    'coming-soon' => __('Coming soon'),
]);

app()->booted(function (): void {
    ThemeSupport::registerToastNotification();
    ThemeSupport::registerSiteLogoHeight(40);
    ThemeSupport::registerSiteCopyright();
    ThemeSupport::registerLazyLoadImages();

    RvMedia::addSize('medium', 790, 510)
        ->addSize('small', 300, 300);

    Theme::typography()->registerFontFamily(
        new TypographyItem('primary', __('Primary'), 'Inter', [], isGoogleFont: false)
    );
});

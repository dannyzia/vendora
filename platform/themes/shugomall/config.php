<?php

use Botble\Base\Facades\BaseHelper;
use Botble\Ecommerce\Facades\EcommerceHelper;
use Botble\Shortcode\View\View;
use Botble\Theme\Theme;

return [

    /*
    |--------------------------------------------------------------------------
    | Inherit from another theme
    |--------------------------------------------------------------------------
    */

    'inherit' => null,

    /*
    |--------------------------------------------------------------------------
    | Listener from events
    |--------------------------------------------------------------------------
    */

    'events' => [
        'beforeRenderTheme' => function (Theme $theme): void {
            if (BaseHelper::isRtlEnabled()) {
                $theme->asset()->add(
                    'bootstrap-css',
                    'vendor/core/plugins/ecommerce/libraries/bootstrap/bootstrap.rtl.min.css',
                    [],
                    [],
                    '5.3.7'
                );
            } else {
                $theme->asset()->usePath()->add(
                    'bootstrap-css',
                    'plugins/bootstrap/css/bootstrap.min.css',
                    [],
                    [],
                    '5.3.7'
                );
            }

            if (is_plugin_active('ecommerce')) {
                EcommerceHelper::registerThemeAssets();

                $theme->asset()->usePath()->add(
                    'shugo-css',
                    'css/shugo.css',
                    ['bootstrap-css', 'front-ecommerce-css'],
                    [],
                    get_cms_version()
                );
            } else {
                $theme->asset()->usePath()->add(
                    'shugo-css',
                    'css/shugo.css',
                    ['bootstrap-css'],
                    [],
                    get_cms_version()
                );
            }

            $theme->asset()->container('footer')->add(
                'jquery',
                'vendor/core/core/base/libraries/jquery.min.js'
            );

            $theme->asset()->container('footer')->usePath()->add(
                'bootstrap-js',
                'plugins/bootstrap/js/bootstrap.bundle.min.js',
                ['jquery'],
                [],
                '5.3.7'
            );

            $theme->asset()->container('footer')->usePath()->add(
                'sg-storefront-js',
                'js/sg-storefront.js',
                ['jquery'],
                ['defer'],
                get_cms_version()
            );

            $theme->asset()->container('footer')->usePath()->add(
                'sg-countdown-js',
                'js/sg-countdown.js',
                [],
                ['defer'],
                get_cms_version()
            );

            $theme->asset()->container('footer')->usePath()->add(
                'sg-gallery-js',
                'js/sg-gallery.js',
                [],
                ['defer'],
                get_cms_version()
            );

            if (function_exists('shortcode')) {
                $theme->composer(
                    ['index', 'page', 'ecommerce.products', 'ecommerce.product', 'ecommerce.product-category'],
                    function (View $view): void {
                        $view->withShortcodes();
                    }
                );
            }
        },
    ],
];

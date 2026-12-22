<?php

use Botble\Ecommerce\Http\Controllers\Fronts\PublicAjaxController;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\Route;

Theme::registerRoutes(function (): void {
    if (is_plugin_active('ecommerce')) {
        Route::get('ajax/search-products', [PublicAjaxController::class, 'ajaxSearchProducts'])
            ->name('public.ajax.search-products');
    }
});

Theme::routes();

<?php

namespace Ashikul\MultiCourier\Providers;

use Botble\Ecommerce\Models\Order;
use Illuminate\Support\ServiceProvider;

class HookServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        add_filter('ecommerce_order_detail_after_sidebar', function ($html, $order = null) {
            if (! $order instanceof Order) {
                return $html;
            }

            return $html . view('plugins/multi-courier::partials.order-sidebar', compact('order'))->render();
        }, 120, 2);
    }
}

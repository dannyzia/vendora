@php
    $sgSiteTitle = \Botble\Theme\Facades\Theme::getSiteTitle() ?: config('app.name');
    $sgLogo = theme_option('logo');
    $sgSellText = theme_option('sell_on_site_text', __('Sell on ShugoMall'));
    $sgSellUrl = '';
    if (is_plugin_active('marketplace')) {
        if (auth('customer')->check() && auth('customer')->user()->is_vendor && Route::has('marketplace.vendor.dashboard')) {
            $sgSellUrl = route('marketplace.vendor.dashboard');
        } elseif (! auth('customer')->check() && Route::has('customer.register')) {
            $sgSellUrl = route('customer.register');
        } elseif (Route::has('marketplace.vendor.become-vendor')) {
            $sgSellUrl = route('marketplace.vendor.become-vendor');
        }
    }
    $sgWishlistCount = 0;
    if (is_plugin_active('ecommerce') && \Botble\Ecommerce\Facades\EcommerceHelper::isWishlistEnabled()) {
        $sgWishlistCount = auth('customer')->check() && auth('customer')->user()->wishlist
            ? auth('customer')->user()->wishlist()->count()
            : \Botble\Ecommerce\Facades\Cart::instance('wishlist')->count();
    }
    $sgCartCount = is_plugin_active('ecommerce') ? \Botble\Ecommerce\Facades\Cart::instance('cart')->count() : 0;
@endphp

<header class="sg-masthead">
    <div class="sg-masthead__utility sg-container">
        {!! Theme::partial('sg.utility-strip') !!}
    </div>

    <div class="sg-container">
        <div class="sg-masthead__row">
            <a class="sg-masthead__logo" href="{{ BaseHelper::getHomepageUrl() }}">
                @if ($sgLogo)
                    <img class="sg-masthead__logo-img" src="{{ \Botble\Media\Facades\RvMedia::getImageUrl($sgLogo) }}" alt="{{ $sgSiteTitle }}" height="40" loading="lazy">
                @else
                    <span class="sg-masthead__wordmark">{{ $sgSiteTitle }}</span>
                @endif
            </a>

            @if (is_plugin_active('ecommerce') && Route::has('public.products') && Route::has('public.ajax.search-products'))
                <form class="bb-form-quick-search sg-search" role="search" method="get" action="{{ route('public.products') }}" data-ajax-url="{{ route('public.ajax.search-products') }}">
                    <label class="visually-hidden" for="sg-search-category">{{ __('Product categories') }}</label>
                    <select class="sg-search__category" id="sg-search-category" name="categories[]" aria-label="{{ __('Product categories') }}">
                        <option value="0">{{ __('All') }}</option>
                        {!! \Botble\Ecommerce\Facades\ProductCategoryHelper::renderProductCategoriesSelect() !!}
                    </select>

                    <label class="visually-hidden" for="sg-search-input">{{ __('Search products') }}</label>
                    <input class="sg-input sg-search__input" id="sg-search-input" type="search" name="q" placeholder="{{ __("I'm shopping for...") }}" autocomplete="off">

                    <button class="sg-btn sg-btn--primary sg-search__submit" type="submit">
                        <x-core::icon name="ti ti-search" class="sg-icon" />
                        <span class="sg-masthead__label">{{ __('Search') }}</span>
                    </button>

                    <div class="bb-quick-search-results sg-search__results"></div>
                </form>
            @endif

            @if (Route::has('public.products'))
                <a class="sg-btn sg-btn--ghost sg-browse-fallback" href="{{ route('public.products') }}">{{ __('Browse') }}</a>
            @endif

            <button type="button" class="sg-btn sg-btn--ghost sg-browse-toggle" data-sg-toggle="browse-sheet" aria-controls="sg-browse-sheet" aria-expanded="false">
                <x-core::icon name="ti ti-menu-2" class="sg-icon" />
                <span>{{ __('Browse') }}</span>
            </button>

            <div class="sg-masthead__actions">
                @if (Route::has('customer.login'))
                    @if (auth('customer')->check() && Route::has('customer.overview'))
                        <a class="sg-masthead__action" href="{{ route('customer.overview') }}">
                            <x-core::icon name="ti ti-user" class="sg-icon" />
                            <span class="sg-masthead__label">{{ __('Account') }}</span>
                        </a>
                    @else
                        <a class="sg-masthead__action" href="{{ route('customer.login') }}">
                            <x-core::icon name="ti ti-user" class="sg-icon" />
                            <span class="sg-masthead__label">{{ __('Account') }}</span>
                        </a>
                    @endif
                @endif

                @if (is_plugin_active('ecommerce') && \Botble\Ecommerce\Facades\EcommerceHelper::isWishlistEnabled() && Route::has('public.wishlist'))
                    <a class="sg-masthead__action" href="{{ route('public.wishlist') }}">
                        <x-core::icon name="ti ti-heart" class="sg-icon" />
                        <span class="sg-masthead__label">{{ __('Wishlist') }}</span>
                        <span class="sg-masthead__count" data-bb-value="wishlist-count">{{ $sgWishlistCount }}</span>
                    </a>
                @endif

                @if (is_plugin_active('ecommerce') && \Botble\Ecommerce\Facades\EcommerceHelper::isCartEnabled() && Route::has('public.cart'))
                    <a class="sg-masthead__action" href="{{ route('public.cart') }}" data-bb-toggle="cart-content">
                        <x-core::icon name="ti ti-shopping-cart" class="sg-icon" />
                        <span class="sg-masthead__label">{{ __('Cart') }}</span>
                        <span class="sg-masthead__count" data-bb-value="cart-count">{{ $sgCartCount }}</span>
                    </a>
                @endif

                @if ($sgSellUrl !== '')
                    <a class="sg-btn sg-btn--primary sg-masthead__sell" href="{{ $sgSellUrl }}">{{ $sgSellText }}</a>
                @endif
            </div>
        </div>
    </div>
</header>

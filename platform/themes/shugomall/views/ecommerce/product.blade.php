@php
    $relatedProducts = get_related_products($product);
    $store = is_plugin_active('marketplace') ? $product->store : null;
    $returnsUrl = trim((string) theme_option('shugomall_returns_policy_url', ''));
    $showDatedSale = (float) $product->front_sale_price_with_taxes < (float) $product->price_with_taxes
        && app(\App\Services\StorefrontShelfService::class)->hasDatedSale($product);
@endphp
<section class="bb-product-detail sg-pdp sg-container" id="bb-product-detail">
    <div class="sg-pdp__hero">
        <div class="sg-pdp__gallery">@include(EcommerceHelper::viewPath('includes.product-gallery'))</div>
        <div class="sg-buy-box">
            <h1>{{ $product->name }}</h1>
            @if (EcommerceHelper::isReviewEnabled() && $product->reviews_count > 0)
                @include(EcommerceHelper::viewPath('includes.rating'))
            @endif
            <div class="bb-product-price"><span data-bb-value="product-price">{{ format_price($product->front_sale_price_with_taxes) }}</span>@if ($showDatedSale) <del data-bb-value="product-original-price">{{ format_price($product->price_with_taxes) }}</del> @endif</div>
            <p class="number-items-available sg-stock" id="is-out-of-stock">{{ $product->isOutOfStock() ? __('Out of stock') : __('Available') }}</p>
            <form class="single-variation-wrap" data-bb-toggle="product-form" action="{{ route('public.cart.add-to-cart') }}" method="post">
                @csrf
                <div class="product-attributes">
                    @if ($product->has_variation)
                        {!! render_product_swatches($product, ['selected' => $selectedAttrs ?? []]) !!}
                    @endif
                </div>
                {!! render_product_options($product) !!}
                {!! apply_filters(ECOMMERCE_PRODUCT_DETAIL_EXTRA_HTML, null, $product) !!}
                <input id="hidden-product-is_out_of_stock" name="product_is_out_of_stock" type="hidden" value="{{ $product->isOutOfStock() }}">
                <input id="hidden-product-id" name="id" type="hidden" value="{{ $product->id }}">
                @if (EcommerceHelper::isCartEnabled())
                    <div class="sg-buy-box__actions">
                        @include(EcommerceHelper::viewPath('includes.product-quantity'))
                        <button class="sg-btn sg-btn--primary bb-product-details-add-to-cart-btn" type="submit" name="add-to-cart" @disabled($product->isOutOfStock()) data-bb-toggle="add-to-cart-in-form" {!! EcommerceHelper::jsAttributes('add-to-cart-in-form', $product) !!}>{{ __('Add to cart') }}</button>
                    </div>
                @endif
            </form>
            <div class="sg-seller-card">
                @if ($store)
                    <p><strong>{{ __('Sold by') }}</strong> <a href="{{ $store->url }}">{{ $store->name }}</a></p>
                    <a href="{{ $store->url }}">{{ __('Vendor terms') }}</a>
                @endif
                @if ($returnsUrl !== '') <a href="{{ $returnsUrl }}">{{ __('Returns policy') }}</a> @endif
            </div>
            <dl class="sg-decision-ledger"><div><dt>{{ __('Selected variant') }}</dt><dd data-sg-selected-variant>{{ __('Select options where available') }}</dd></div><div><dt>{{ __('Price') }}</dt><dd data-sg-ledger-price>{{ format_price($product->front_sale_price_with_taxes) }}</dd></div><div><dt>{{ __('Availability') }}</dt><dd class="number-items-available">{{ $product->isOutOfStock() ? __('Out of stock') : __('Available') }}</dd></div></dl>
        </div>
    </div>
    <div class="sg-pdp__details">
        <section><h2>{{ __('Description') }}</h2><div class="ck-content">{!! BaseHelper::clean($product->content) !!}</div></section>
        @if (EcommerceHelper::isProductSpecificationEnabled() && $product->specificationAttributes->where('pivot.hidden', false)->isNotEmpty())
            <section><h2>{{ __('Specifications') }}</h2>@include(EcommerceHelper::viewPath('includes.product-specification'))</section>
        @endif
        @if (EcommerceHelper::isReviewEnabled())
            <section id="product-reviews"><h2>{{ __('Reviews') }}</h2>@include(EcommerceHelper::viewPath('includes.reviews'))</section>
        @endif
    </div>
    @if ($relatedProducts->isNotEmpty())
        <section class="sg-shelf sg-shelf--rail"><h2>{{ __('Related products') }}</h2><div class="sg-rail">@foreach ($relatedProducts as $product) <div>@include(EcommerceHelper::viewPath('includes.product-item'))</div> @endforeach</div></section>
    @endif
</section>
@if (EcommerceHelper::isCartEnabled())
    <div class="sg-mobile-buy-bar" data-sg-mobile-buy-bar hidden><span data-sg-mobile-price>{{ format_price($product->front_sale_price_with_taxes) }}</span><button class="sg-btn sg-btn--primary" type="button" data-sg-buy-submit>{{ __('Add to cart') }}</button></div>
@endif

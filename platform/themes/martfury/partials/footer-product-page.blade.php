@if ($product->isExternalProduct())
    <nav class="navigation--mobile-product">
        <a class="ps-btn ps-btn--black" href="{{ $product->original_product->external_url ?? $product->external_url }}" target="_blank" rel="nofollow noopener noreferrer">{{ __('Buy on External Store') }}</a>
    </nav>
@elseif (EcommerceHelper::isCartEnabled())
    <nav class="navigation--mobile-product">
        <button class="ps-btn ps-btn--black add-to-cart-button @if ($product->isOutOfStock()) btn-disabled @endif" type="button" name="add_to_cart" value="1" {!! EcommerceHelper::jsAttributes('add-to-cart', $product, additional: ['data-bb-toggle' => 'none']) !!}>{{ __('Add to cart') }}</button>
        @if (EcommerceHelper::isQuickBuyButtonEnabled())
            <button class="ps-btn add-to-cart-button @if ($product->isOutOfStock()) btn-disabled @endif" type="button" name="checkout" value="1">{{ __('Buy Now') }}</button>
        @endif
    </nav>
@endif

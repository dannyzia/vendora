<div class="bb-product-detail bb-quick-view-content sg-quick-view">
    <div class="sg-quick-view__media">{{ RvMedia::image($product->image, $product->name) }}</div>
    <div class="sg-quick-view__content">
        <h2>{{ $product->name }}</h2>
        <div class="bb-product-price"><span data-bb-value="product-price">{{ format_price($product->front_sale_price_with_taxes) }}</span></div>
        <div class="product-description">{!! BaseHelper::clean($product->description) !!}</div>
        <form class="single-variation-wrap" data-bb-toggle="product-form" action="{{ route('public.cart.add-to-cart') }}" method="post">
            @csrf
            <div class="product-attributes">@if ($product->has_variation) {!! render_product_swatches($product, ['selected' => $selectedAttrs ?? []]) !!} @endif</div>
            {!! render_product_options($product) !!}
            <input id="hidden-product-is_out_of_stock" name="product_is_out_of_stock" type="hidden" value="{{ $product->isOutOfStock() }}">
            <input id="hidden-product-id" name="id" type="hidden" value="{{ $product->id }}">
            <p class="number-items-available">{{ $product->isOutOfStock() ? __('Out of stock') : __('Available') }}</p>
            @if (EcommerceHelper::isCartEnabled()) <button class="sg-btn sg-btn--primary" type="submit" data-bb-toggle="add-to-cart-in-form" @disabled($product->isOutOfStock()) {!! EcommerceHelper::jsAttributes('add-to-cart-in-form', $product) !!}>{{ __('Add to cart') }}</button> @endif
        </form>
    </div>
</div>

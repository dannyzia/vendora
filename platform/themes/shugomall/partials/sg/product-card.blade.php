@php
    $compact = $compact ?? false;
    $lead = $lead ?? false;
    $flashSale = $flashSale ?? null;

    $sgStoreName = '';
    if (is_plugin_active('marketplace') && $product->store && $product->store->getKey()) {
        $sgStoreName = (string) $product->store->name;
    }

    $sgHasVariations = ($product->variations_count ?? ($product->relationLoaded('variations') ? $product->variations->count() : 0)) > 0;

    $sgShowBeforePrice = (float) $product->front_sale_price_with_taxes < (float) $product->price_with_taxes
        && app(\App\Services\StorefrontShelfService::class)->hasDatedSale($product, $flashSale);
@endphp

<article class="sg-card sg-product-card{{ $compact ? ' sg-product-card--compact' : '' }}{{ $lead ? ' sg-product-card--lead' : '' }}">
    <div class="sg-product-card__media">
        <a class="sg-product-card__media-link" href="{{ $product->url }}">
            <img class="sg-product-card__img" src="{{ \Botble\Media\Facades\RvMedia::getImageUrl($product->image, $lead ? 'medium' : 'small', false, \Botble\Media\Facades\RvMedia::getDefaultImage()) }}" alt="{{ $product->name }}" loading="lazy" decoding="async">
        </a>
        @if (Route::has('public.wishlist.add'))
            <button type="button" class="sg-product-card__wishlist" data-bb-toggle="add-to-wishlist" data-url="{{ route('public.wishlist.add', $product) }}" aria-label="{{ __('Add :name to wishlist', ['name' => $product->name]) }}">
                <x-core::icon name="ti ti-heart" class="sg-icon" />
            </button>
        @endif
    </div>

    <div class="sg-product-card__body">
        <h3 class="sg-product-card__title"><a href="{{ $product->url }}">{{ $product->name }}</a></h3>
        <div class="sg-product-card__meta">
            @if ($sgStoreName !== '')
                <span class="sg-product-card__store">{{ $sgStoreName }}</span>
            @endif
            <span class="sg-product-card__price">{{ format_price($product->front_sale_price_with_taxes) }}</span>
            @if ($sgShowBeforePrice)
                <del class="sg-product-card__price-before">{{ format_price($product->price_with_taxes) }}</del>
            @endif
        </div>
    </div>

    <div class="sg-product-card__footer">
        @if (! $product->isOutOfStock() && ! $sgHasVariations && Route::has('public.cart.add-to-cart'))
            <form method="POST" action="{{ route('public.cart.add-to-cart') }}">
                @csrf
                <input type="hidden" name="id" value="{{ $product->original_product->id }}">
                <button type="submit" class="sg-btn sg-btn--primary sg-product-card__cta" data-bb-toggle="add-to-cart" data-url="{{ route('public.cart.add-to-cart') }}" data-id="{{ $product->original_product->id }}" {!! \Botble\Ecommerce\Facades\EcommerceHelper::jsAttributes('add-to-cart', $product) !!}>{{ __('Add to cart') }}</button>
            </form>
        @elseif ($sgHasVariations)
            <a class="sg-btn sg-btn--secondary sg-product-card__cta" href="{{ $product->url }}">{{ __('Select options') }}</a>
        @else
            <a class="sg-btn sg-btn--secondary sg-product-card__cta" href="{{ $product->url }}">{{ __('View') }}</a>
        @endif
    </div>
</article>

<div class="sg-search-results">
    @if ($products->isNotEmpty())
        <ul class="sg-search-results__list" role="list">
            @foreach ($products as $product)
                <li class="sg-search-results__item">
                    <a class="sg-search-results__link" href="{{ $product->url }}">
                        @if ($product->image)
                            <img class="sg-search-results__thumb" src="{{ \Botble\Media\Facades\RvMedia::getImageUrl($product->image, 'small') }}" alt="{{ $product->name }}" loading="lazy">
                        @endif
                        <span class="sg-search-results__name">{{ $product->name }}</span>
                        <span class="sg-search-results__price">{{ format_price($product->front_sale_price_with_taxes) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        @if (Route::has('public.products') && ! empty($queries))
            <p class="sg-search-results__empty">
                <a href="{{ route('public.products', $queries) }}">{{ __('See all results') }}</a>
            </p>
        @endif
    @else
        <p class="sg-search-results__empty">{{ __('No products found.') }}</p>
    @endif
</div>

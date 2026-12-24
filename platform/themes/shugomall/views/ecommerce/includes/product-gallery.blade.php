@php
    $images = collect($productImages ?? [])->filter()->values();
    if ($images->isEmpty()) {
        $images->push($product->image);
    }
@endphp
<div class="bb-product-gallery-wrapper sg-gallery" data-sg-gallery>
    <div class="bb-product-gallery" data-placeholder="{{ RvMedia::getDefaultImage() }}">
        <div class="bb-product-gallery-images sg-gallery__main">
            @foreach ($images as $image)
                <a href="{{ RvMedia::getImageUrl($image) }}">
                    {{ RvMedia::image($image, $product->name, $loop->first ? null : 'thumb', attributes: $loop->first ? ['loading' => 'eager', 'fetchpriority' => 'high'] : []) }}
                </a>
            @endforeach
        </div>
        <div class="bb-product-gallery-thumbnails sg-gallery__thumbs" role="tablist" aria-label="{{ __('Product images') }}">
            @foreach ($images as $image)
                <div>{{ RvMedia::image($image, $product->name, 'thumb') }}</div>
            @endforeach
        </div>
    </div>
    <button class="sg-btn sg-btn--ghost" type="button" data-sg-gallery-zoom>{{ __('View larger') }}</button>
    <dialog class="sg-gallery__dialog" data-sg-gallery-dialog aria-label="{{ __('Expanded product image') }}">
        <button class="sg-btn sg-btn--ghost" type="button" data-sg-gallery-dialog-close>{{ __('Close') }}</button>
        <img data-sg-gallery-dialog-image src="{{ RvMedia::getImageUrl($images->first()) }}" alt="{{ $product->name }}">
    </dialog>
</div>

@php
    $images = collect($productImages ?? [])->filter()->values();
    if ($images->isEmpty()) {
        $images->push($product->image);
    }
@endphp
<div class="bb-product-gallery-wrapper sg-gallery" data-sg-gallery>
    <div class="sg-gallery__thumbs" role="tablist" aria-label="{{ __('Product images') }}">
        @foreach ($images as $image)
            <button class="sg-gallery__thumb" type="button" role="tab" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-sg-gallery-thumb data-image="{{ RvMedia::getImageUrl($image) }}" data-alt="{{ $product->name }}">
                {{ RvMedia::image($image, $product->name, 'thumb') }}
            </button>
        @endforeach
    </div>
    <div class="sg-gallery__main">
        <img data-sg-gallery-image src="{{ RvMedia::getImageUrl($images->first()) }}" alt="{{ $product->name }}" loading="eager" fetchpriority="high">
        <button class="sg-btn sg-btn--ghost" type="button" data-sg-gallery-zoom>{{ __('View larger') }}</button>
    </div>
    <dialog class="sg-gallery__dialog" data-sg-gallery-dialog aria-label="{{ __('Expanded product image') }}">
        <button class="sg-btn sg-btn--ghost" type="button" data-sg-gallery-dialog-close>{{ __('Close') }}</button>
        <img data-sg-gallery-dialog-image src="{{ RvMedia::getImageUrl($images->first()) }}" alt="{{ $product->name }}">
    </dialog>
</div>

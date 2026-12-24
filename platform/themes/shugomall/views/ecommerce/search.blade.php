@php
    $resultCount = $products instanceof \Illuminate\Pagination\LengthAwarePaginator ? $products->total() : $products->count();
    $filters = collect(request()->except(['page', 'sort-by', 'layout']))->filter(fn ($value) => $value !== null && $value !== '');
@endphp
<section class="sg-catalog sg-container" id="sg-catalog-top">
    <header class="sg-catalog__header">
        <h1>{{ $title ?? __('Products') }}</h1>
        <p>{{ trans_choice(':count product|:count products', $resultCount, ['count' => number_format($resultCount)]) }}</p>
    </header>
    <div class="sg-catalog__mobile-tools">
        <button class="sg-btn sg-btn--ghost" type="button" data-sg-sheet-open aria-controls="sg-filter-sheet">{{ __('Filter') }} ({{ $filters->count() }})</button>
        @include(EcommerceHelper::viewPath('includes.sort'), ['sortId' => 'sg-sort-mobile'])
    </div>
    <div class="sg-filter-chips" aria-label="{{ __('Active filters') }}">
        @foreach ($filters as $key => $value)
            <a class="sg-pill sg-pill--neutral" href="{{ request()->fullUrlWithQuery([$key => null, 'page' => null]) }}">{{ is_array($value) ? implode(', ', \Illuminate\Support\Arr::flatten($value)) : $value }} <span aria-hidden="true">×</span></a>
        @endforeach
    </div>
    <div class="sg-catalog__layout">
        <aside class="sg-catalog__rail">@include(EcommerceHelper::viewPath('includes.filters'), ['category' => $category ?? null])</aside>
        <div class="sg-catalog__results">
            <div class="sg-catalog-bar">@include(EcommerceHelper::viewPath('includes.sort'), ['sortId' => 'sg-sort-desktop'])</div>
            @if ($products->isNotEmpty())
                <div class="bb-product-items-wrapper sg-product-grid">
                    @foreach ($products as $product)
                        @include(EcommerceHelper::viewPath('includes.product-item'))
                    @endforeach
                </div>
                @if ($products instanceof \Illuminate\Pagination\LengthAwarePaginator && $products->hasPages())
                    <nav class="sg-pagination" aria-label="{{ __('Product pagination') }}">{!! $products->withQueryString()->links() !!}</nav>
                @endif
                <a class="sg-back-to-top" href="#sg-catalog-top">{{ __('Back to top') }}</a>
            @else
                <div class="sg-empty-state"><h2>{{ __('No matching products found') }}</h2><p>{{ __('Try removing a filter or browse all products.') }}</p><a class="sg-btn sg-btn--secondary" href="{{ route('public.products') }}">{{ __('Browse all products') }}</a></div>
            @endif
        </div>
    </div>
</section>
{!! Theme::partial('sg.filter-sheet', ['category' => $category ?? null]) !!}

@php
    $sgCategories = collect();
    if (is_plugin_active('ecommerce') && class_exists(\Botble\Ecommerce\Models\ProductCategory::class)) {
        $sgCategories = \Botble\Ecommerce\Models\ProductCategory::query()
            ->wherePublished()
            ->where(function ($query): void {
                $query->whereNull('parent_id')->orWhere('parent_id', 0);
            })
            ->orderBy('order')
            ->latest()
            ->limit(12)
            ->get();
    }
    $sgStoresUrl = Route::has('public.stores')
        ? route('public.stores')
        : (Route::has('public.marketplace.stores') ? route('public.marketplace.stores') : '');
    $sgBlogUrl = Route::has('public.blog') ? route('public.blog') : '';
    $sgDealsUrl = Route::has('public.products') ? route('public.products', ['discounted_only' => 1]) : '';
    $sgAllProductsUrl = Route::has('public.products') ? route('public.products') : '';
@endphp

<div id="sg-browse-sheet" class="sg-sheet" role="dialog" aria-modal="true" aria-labelledby="sg-browse-title" hidden data-sg-sheet="browse-sheet" tabindex="-1">
    <div class="sg-sheet__header">
        <h2 class="sg-sheet__title" id="sg-browse-title">{{ __('Browse') }}</h2>
        <button type="button" class="sg-btn sg-btn--ghost" data-sg-close="browse-sheet" aria-label="{{ __('Close browse menu') }}">
            <x-core::icon name="ti ti-x" class="sg-icon" />
            <span>{{ __('Close') }}</span>
        </button>
    </div>

    @if ($sgCategories->isNotEmpty())
        <ul class="sg-sheet__grid" role="list">
            @foreach ($sgCategories as $sgCategory)
                <li>
                    <a class="sg-card sg-sheet__category" href="{{ $sgCategory->url }}">{{ $sgCategory->name }}</a>
                </li>
            @endforeach

            @if ($sgAllProductsUrl !== '')
                <li>
                    <a class="sg-card sg-sheet__category" href="{{ $sgAllProductsUrl }}">{{ __('View all categories') }}</a>
                </li>
            @endif
        </ul>
    @endif

    <ul class="sg-sheet__links" role="list">
        @if ($sgDealsUrl !== '')
            <li><a class="sg-btn sg-btn--secondary" href="{{ $sgDealsUrl }}">{{ __('Deals') }}</a></li>
        @endif

        @if ($sgStoresUrl !== '')
            <li><a class="sg-btn sg-btn--secondary" href="{{ $sgStoresUrl }}">{{ __('Stores') }}</a></li>
        @endif

        @if ($sgBlogUrl !== '')
            <li><a class="sg-btn sg-btn--secondary" href="{{ $sgBlogUrl }}">{{ __('Blog') }}</a></li>
        @endif
    </ul>

    <div class="sg-sheet__utility">
        {!! Theme::partial('sg.utility-strip') !!}
    </div>
</div>

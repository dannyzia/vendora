@php
    $filterData = EcommerceHelper::dataForFilter($category ?? null);
    $filterData = array_pad($filterData, 9, null);
    [$categories, $brands, $tags, $rand, $categoriesRequest, $urlCurrent, $categoryId, $maxFilterPrice] = $filterData;
@endphp

<form action="{{ URL::current() }}" method="GET" @class(['bb-product-form-filter', 'sg-filter-form', 'sg-filter-form--sheet' => $sgFilterSheet ?? false]) data-bb-toggle="product-form-filter">
    <input type="hidden" name="sort-by" value="{{ request('sort-by') }}">
    <input type="hidden" name="layout" value="{{ request('layout', 'grid') }}">
    @if ($categories->isNotEmpty())
        <section class="sg-filter-form__section">
            <h2 class="sg-filter-form__title">{{ __('Categories') }}</h2>
            @include(EcommerceHelper::viewPath('includes.filters.categories-list'))
        </section>
    @endif
    <section class="sg-filter-form__section">
        <h2 class="sg-filter-form__title">{{ __('Price') }}</h2>
        <div class="sg-price-inputs">
            <label><span>{{ __('Minimum price') }}</span><input class="sg-input" type="number" min="0" inputmode="decimal" name="min_price" value="{{ request('min_price') }}"></label>
            <label><span>{{ __('Maximum price') }}</span><input class="sg-input" type="number" min="0" inputmode="decimal" name="max_price" value="{{ request('max_price') }}"></label>
        </div>
    </section>
    <label class="sg-check"><input type="checkbox" name="discounted_only" value="1" @checked(request('discounted_only') == 1)> {{ __('Deals only') }}</label>
    <div class="sg-filter-form__actions">
        <button class="sg-btn sg-btn--primary" type="submit">{{ ($sgFilterSheet ?? false) ? __('Show results') : __('Apply filters') }}</button>
        <a href="{{ URL::current() }}">{{ __('Reset all') }}</a>
    </div>
</form>

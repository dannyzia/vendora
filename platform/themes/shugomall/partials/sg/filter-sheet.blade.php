@php
    $activeFilters = collect(request()->except(['page', 'sort-by', 'layout']))->filter(fn ($value) => $value !== null && $value !== '')->count();
@endphp
<dialog class="sg-sheet" id="sg-filter-sheet" aria-labelledby="sg-filter-sheet-title">
    <div class="sg-sheet__header">
        <h2 class="sg-sheet__title" id="sg-filter-sheet-title">{{ __('Filter products') }} ({{ $activeFilters }})</h2>
        <button class="sg-btn sg-btn--ghost" type="button" data-sg-sheet-close aria-label="{{ __('Close filters') }}"><x-core::icon name="ti ti-x" /></button>
    </div>
    @include(EcommerceHelper::viewPath('includes.filters'), ['category' => $category ?? null, 'sgFilterSheet' => true])
</dialog>

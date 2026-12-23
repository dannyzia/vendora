<label class="sg-sort" for="sg-sort-by">
    <span class="visually-hidden">{{ __('Sort products') }}</span>
    <select id="sg-sort-by" class="sg-input" data-bb-toggle="product-sort-by" name="sort-by">
        <option value="">{{ __('Sort') }}</option>
        <option value="default" @selected(request('sort-by') === 'default')>{{ __('Default') }}</option>
        <option value="price-asc" @selected(request('sort-by') === 'price-asc')>{{ __('Price: low to high') }}</option>
        <option value="price-desc" @selected(request('sort-by') === 'price-desc')>{{ __('Price: high to low') }}</option>
        <option value="date-desc" @selected(request('sort-by') === 'date-desc')>{{ __('Newest') }}</option>
    </select>
</label>

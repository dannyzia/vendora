@php
    $sortId = $sortId ?? 'sg-sort-control';
    $sortBy = request('sort-by');

    // http_build_query flattens nested filters such as attributes[colour][].
    $preserved = array_filter(explode('&', http_build_query(\Illuminate\Support\Arr::except(request()->query(), ['sort-by', 'page']))));
@endphp
<form class="sg-sort" action="{{ URL::current() }}" method="GET" data-sg-sort-form>
    @foreach ($preserved as $pair)
        @php [$name, $value] = array_map('urldecode', array_pad(explode('=', $pair, 2), 2, '')); @endphp
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <label for="{{ $sortId }}">
        <span class="visually-hidden">{{ __('Sort products') }}</span>
    </label>
    <select id="{{ $sortId }}" class="sg-input" data-sg-sort-select name="sort-by">
        <option value="default_sorting">{{ __('Default') }}</option>
        <option value="price_asc" @selected($sortBy === 'price_asc')>{{ __('Price: low to high') }}</option>
        <option value="price_desc" @selected($sortBy === 'price_desc')>{{ __('Price: high to low') }}</option>
        <option value="date_desc" @selected($sortBy === 'date_desc')>{{ __('Newest') }}</option>
    </select>
    <button class="sg-btn sg-btn--ghost" type="submit">{{ __('Apply sort') }}</button>
</form>

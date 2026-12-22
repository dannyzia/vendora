@php
    if (! isset($categories) || $categories->isEmpty()) {
        return '';
    }

    $sgAllProductsUrl = Route::has('public.products') ? route('public.products') : '';
@endphp

<section class="sg-top-categories" aria-label="{{ __('Top categories') }}">
    <div class="sg-top-categories__header">
        <h2>{{ __('Top categories') }}</h2>
        @if ($sgAllProductsUrl !== '')
            <a class="sg-top-categories__see-all" href="{{ $sgAllProductsUrl }}">{{ __('Browse all') }}</a>
        @endif
    </div>
    <ul class="sg-top-categories__list" role="list">
        @foreach ($categories as $category)
            <li class="sg-top-categories__item">
                <a class="sg-top-categories__tile" href="{{ $category->url }}">
                    @if (! empty($category->icon_image))
                        {!! \Botble\Media\Facades\RvMedia::image($category->icon_image, $category->name, attributes: ['class' => 'sg-top-categories__img', 'loading' => 'lazy']) !!}
                    @elseif (str_starts_with((string) $category->icon, 'ti ti-') && \Botble\Base\Facades\BaseHelper::hasIcon((string) $category->icon))
                        {!! \Botble\Base\Facades\BaseHelper::renderIcon((string) $category->icon, attributes: ['class' => 'sg-icon'], safe: true) !!}
                    @else
                        <x-core::icon name="ti ti-category" class="sg-icon" />
                    @endif
                    <span class="sg-top-categories__name">{{ $category->name }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>

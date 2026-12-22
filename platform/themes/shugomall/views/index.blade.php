@php
    Theme::layout('homepage');
    $sgSiteTitle = \Botble\Theme\Facades\Theme::getSiteTitle() ?: config('app.name');
@endphp

<div class="sg-container sg-home">
    <section class="sg-card sg-home__intro">
        <h1>{{ $sgSiteTitle }}</h1>
        <p>{{ __('Welcome to :name.', ['name' => $sgSiteTitle]) }}</p>
        @if (Route::has('public.products'))
            <p>
                <a class="sg-btn sg-btn--primary" href="{{ route('public.products') }}">{{ __('Browse products') }}</a>
            </p>
        @endif
    </section>
</div>

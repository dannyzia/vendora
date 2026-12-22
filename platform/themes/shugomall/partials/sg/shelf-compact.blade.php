@php
    if (! isset($products) || $products->isEmpty() || trim((string) ($provenance ?? '')) === '') {
        return '';
    }

    $title = $title ?? '';
    $provenance = $provenance ?? '';
    $seeAllUrl = $seeAllUrl ?? null;
    $flashSale = $flashSale ?? null;
    $endsAt = $endsAt ?? null;
@endphp

<section class="sg-shelf sg-shelf--compact">
    <div class="sg-shelf__header">
        <div>
            <h2>{{ $title }}</h2>
            <p class="sg-shelf__provenance">{{ $provenance }}</p>
        </div>
        @if ($endsAt !== null)
            <div class="sg-countdown" data-sg-server-now="{{ \Carbon\Carbon::now('Asia/Dhaka')->toIso8601String() }}" data-sg-ends-at="{{ $endsAt->toIso8601String() }}" aria-live="off">
                <span class="sg-countdown__display" aria-hidden="true"></span>
                <time datetime="{{ $endsAt->toIso8601String() }}">{{ $endsAt->format('d M Y, H:i') }}</time>
                <span class="sg-pill sg-pill--danger sg-countdown__badge" hidden>
                    <x-core::icon name="ti ti-clock" class="sg-icon" />{{ __('Ending soon') }}
                </span>
            </div>
        @endif
        @if (! empty($seeAllUrl))
            <a class="sg-shelf__see-all" href="{{ $seeAllUrl }}">{{ __('See all') }}</a>
        @endif
    </div>
    <div class="sg-grid sg-grid--compact">
        @foreach ($products as $product)
            {!! Theme::partial('sg.product-card', ['product' => $product, 'flashSale' => $flashSale, 'compact' => true]) !!}
        @endforeach
    </div>
</section>

@php
    $sgCampaign = $campaign ?? [];
    $sgDeal = $deal ?? [];

    $sgDealProducts = $sgDeal['products'] ?? collect();
    $sgCampaignTitle = trim((string) ($sgCampaign['title'] ?? ''));
    $sgCampaignImage = trim((string) ($sgCampaign['image'] ?? ''));
    $sgHasCampaign = $sgCampaignTitle !== '' || $sgCampaignImage !== '';
    $sgHasDeal = $sgDealProducts instanceof \Illuminate\Support\Collection && $sgDealProducts->isNotEmpty();

    if (! $sgHasCampaign && ! $sgHasDeal) {
        return '';
    }
@endphp

<section class="sg-lead-stage{{ ($sgHasCampaign && $sgHasDeal) ? ' sg-lead-stage--split' : ' sg-lead-stage--single' }}">
    @if ($sgHasCampaign)
        <div class="sg-lead-stage__campaign">
            @if ($sgCampaignImage !== '')
                <img class="sg-lead-stage__image" src="{{ \Botble\Media\Facades\RvMedia::getImageUrl($sgCampaign['image'], 'large') }}" alt="{{ $sgCampaignTitle }}" loading="lazy" decoding="async">
            @endif
            @if ($sgCampaignTitle !== '')
                <h1 class="sg-lead-stage__title">{{ $sgCampaign['title'] }}</h1>
            @endif
            @if (trim((string) ($sgCampaign['subtitle'] ?? '')) !== '')
                <p class="sg-lead-stage__subtitle">{{ $sgCampaign['subtitle'] }}</p>
            @endif
            @if (trim((string) ($sgCampaign['cta_label'] ?? '')) !== '' && trim((string) ($sgCampaign['cta_url'] ?? '')) !== '')
                <a class="sg-btn sg-btn--primary" href="{{ $sgCampaign['cta_url'] }}">{{ $sgCampaign['cta_label'] }}</a>
            @endif
        </div>
    @endif

    @if ($sgHasDeal)
        <div class="sg-shelf sg-shelf--lead">
            <div class="sg-shelf__header">
                <div>
                    <h2>{{ $sgDeal['title'] ?? '' }}</h2>
                    <p class="sg-shelf__provenance">{{ $sgDeal['provenance'] ?? '' }}</p>
                </div>
                @if (! empty($sgDeal['ends_at']))
                    <div class="sg-countdown" data-sg-server-now="{{ \Carbon\Carbon::now('Asia/Dhaka')->toIso8601String() }}" data-sg-ends-at="{{ $sgDeal['ends_at']->toIso8601String() }}" aria-live="off">
                        <span class="sg-countdown__display" aria-hidden="true"></span>
                        <time datetime="{{ $sgDeal['ends_at']->toIso8601String() }}">{{ $sgDeal['ends_at']->format('d M Y, H:i') }}</time>
                        <span class="sg-pill sg-pill--danger sg-countdown__badge" hidden>
                            <x-core::icon name="ti ti-clock" class="sg-icon" />{{ __('Ending soon') }}
                        </span>
                    </div>
                @endif
                @if (! empty($sgDeal['see_all_url']))
                    <a class="sg-shelf__see-all" href="{{ $sgDeal['see_all_url'] }}">{{ __('See all') }}</a>
                @endif
            </div>
            <div class="sg-grid">
                @foreach ($sgDealProducts as $product)
                    {!! Theme::partial('sg.product-card', ['product' => $product, 'flashSale' => $sgDeal['flash_sale'] ?? null]) !!}
                @endforeach
            </div>
        </div>
    @endif
</section>

@extends(Theme::getThemeNamespace() . '::views.ecommerce.customers.master')

@section('content')
<div class="ps-section--shopping ps-auctions-section">
    <div class="container">
        <div class="ps-section__header">
            <h1>{{ __('Auctions') }}</h1>
        </div>
        
        <div class="ps-section__content">
            <div class="row">
                <!-- Filters Sidebar -->
                <div class="col-lg-3 col-md-4">
                    <div class="ps-layout__left">
                        <aside class="widget widget_shop">
                            <h4 class="widget-title">{{ __('Categories') }}</h4>
                            <ul class="ps-list--categories">
                                @foreach($categories as $category)
                                <li>
                                    <a href="{{ route('public.auction.index', ['category' => $category->id]) }}">
                                        {{ $category->name }}
                                        <span class="badge">{{ $category->auctions_count }}</span>
                                    </a>
                                </li>
                                @endforeach
                            </ul>
                        </aside>
                        
                        <aside class="widget widget_shop">
                            <h4 class="widget-title">{{ __('Condition') }}</h4>
                            <ul class="ps-list--categories">
                                <li><a href="{{ route('public.auction.index', ['condition' => 'new']) }}">{{ __('New') }}</a></li>
                                <li><a href="{{ route('public.auction.index', ['condition' => 'used']) }}">{{ __('Used') }}</a></li>
                                <li><a href="{{ route('public.auction.index', ['condition' => 'refurbished']) }}">{{ __('Refurbished') }}</a></li>
                            </ul>
                        </aside>
                        
                        <aside class="widget widget_shop">
                            <h4 class="widget-title">{{ __('Sort By') }}</h4>
                            <ul class="ps-list--categories">
                                <li><a href="{{ route('public.auction.index', ['sort' => 'ending']) }}">{{ __('Ending Soon') }}</a></li>
                                <li><a href="{{ route('public.auction.index', ['sort' => 'price_asc']) }}">{{ __('Price: Low to High') }}</a></li>
                                <li><a href="{{ route('public.auction.index', ['sort' => 'price_desc']) }}">{{ __('Price: High to Low') }}</a></li>
                                <li><a href="{{ route('public.auction.index', ['sort' => 'bids']) }}">{{ __('Most Bids') }}</a></li>
                            </ul>
                        </aside>
                    </div>
                </div>
                
                <!-- Auction Listings -->
                <div class="col-lg-9 col-md-8">
                    <div class="ps-layout__right">
                        <div class="ps-block--shop-features mb-4">
                            <div class="d-flex justify-content-between align-items-center">
                                <p>{{ __('Showing :count auctions', ['count' => $auctions->total()]) }}</p>
                                @auth('customer')
                                <a href="{{ route('public.auction.create') }}" class="ps-btn ps-btn--sm">
                                    <i class="icon-plus"></i> {{ __('Create Auction') }}
                                </a>
                                @endauth
                            </div>
                        </div>
                        
                        <div class="row">
                            @forelse($auctions as $auction)
                            <div class="col-lg-4 col-md-6 col-sm-6">
                                <div class="ps-product ps-product--auction">
                                    <div class="ps-product__thumbnail">
                                        <a href="{{ route('public.auction.show', $auction->slug) }}">
                                            <img src="{{ $auction->image_url ?? asset('themes/martfury/img/placeholder.jpg') }}" alt="{{ $auction->name }}">
                                        </a>
                                        
                                        <div class="ps-product__badge">
                                            <span class="ps-badge ps-badge--{{ $auction->getRawOriginal('condition') ?: (string)$auction->condition }}">
                                                {{ ucfirst($auction->getRawOriginal('condition') ?: (string)$auction->condition) }}
                                            </span>
                                        </div>
                                        
                                        <div class="ps-product__countdown" data-end="{{ $auction->end_time->toIso8601String() }}">
                                            <span class="countdown-timer">{{ $auction->time_remaining_formatted }}</span>
                                        </div>
                                    </div>
                                    
                                    <div class="ps-product__container">
                                        <div class="ps-product__content">
                                            <a class="ps-product__title" href="{{ route('public.auction.show', $auction->slug) }}">
                                                {{ $auction->name }}
                                            </a>
                                            
                                            <div class="ps-product__meta">
                                                <span class="ps-product__seller">
                                                    {{ __('by') }} {{ $auction->seller_name }}
                                                </span>
                                            </div>
                                            
                                            <div class="ps-product__price-auction">
                                                <div class="current-bid">
                                                    <span class="label">{{ __('Current Bid') }}</span>
                                                    <span class="price">{{ number_format($auction->current_price, 2) }} ৳</span>
                                                </div>
                                                <div class="bid-count">
                                                    <i class="icon-gavel"></i> {{ $auction->bid_count }} {{ __('bids') }}
                                                </div>
                                            </div>
                                            
                                            @if($auction->buy_now_price)
                                            <div class="ps-product__buy-now">
                                                <span>{{ __('Buy Now') }}: {{ number_format($auction->buy_now_price, 2) }} ৳</span>
                                            </div>
                                            @endif
                                            
                                            @if(!$auction->reserve_met)
                                            <div class="ps-product__reserve">
                                                <span class="text-warning">{{ __('Reserve not met') }}</span>
                                            </div>
                                            @endif
                                        </div>
                                        
                                        <div class="ps-product__actions">
                                            <a href="{{ route('public.auction.show', $auction->slug) }}" class="ps-btn ps-btn--sm ps-btn--fullwidth">
                                                {{ __('Place Bid') }}
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @empty
                            <div class="col-12">
                                <div class="alert alert-info">
                                    {{ __('No auctions found.') }}
                                </div>
                            </div>
                            @endforelse
                        </div>
                        
                        <div class="ps-pagination">
                            {{ $auctions->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
// Countdown timer for auctions
document.querySelectorAll('.ps-product__countdown').forEach(function(el) {
    const endTime = new Date(el.dataset.end);
    
    function updateCountdown() {
        const now = new Date();
        const diff = endTime - now;
        
        if (diff <= 0) {
            el.querySelector('.countdown-timer').textContent = 'Ended';
            return;
        }
        
        const days = Math.floor(diff / (1000 * 60 * 60 * 24));
        const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((diff % (1000 * 60)) / 1000);
        
        let text = '';
        if (days > 0) text = days + 'd ' + hours + 'h';
        else if (hours > 0) text = hours + 'h ' + minutes + 'm';
        else text = minutes + 'm ' + seconds + 's';
        
        el.querySelector('.countdown-timer').textContent = text;
    }
    
    updateCountdown();
    setInterval(updateCountdown, 1000);
});
</script>
@endpush

@push('styles')
<style>
.ps-product--auction {
    border: 1px solid #e1e1e1;
    border-radius: 4px;
    margin-bottom: 30px;
    transition: all 0.3s;
}
.ps-product--auction:hover {
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}
.ps-product__countdown {
    position: absolute;
    bottom: 10px;
    left: 10px;
    background: rgba(0,0,0,0.8);
    color: #fff;
    padding: 5px 10px;
    border-radius: 3px;
    font-size: 12px;
}
.ps-product__price-auction {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 10px 0;
}
.ps-product__price-auction .current-bid .label {
    display: block;
    font-size: 11px;
    color: #666;
}
.ps-product__price-auction .current-bid .price {
    font-size: 18px;
    font-weight: bold;
    color: #f00;
}
.ps-product__price-auction .bid-count {
    font-size: 12px;
    color: #666;
}
.ps-product__buy-now {
    font-size: 12px;
    color: #28a745;
}
.ps-product__reserve {
    font-size: 11px;
}
.ps-badge--new { background: #28a745; }
.ps-badge--used { background: #ffc107; color: #000; }
.ps-badge--refurbished { background: #17a2b8; }
</style>
@endpush
@endsection

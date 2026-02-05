@extends(Theme::getThemeNamespace() . '::views.ecommerce.customers.master')

@section('content')
<div class="ps-section--shopping ps-auction-detail">
    <div class="container">
        <div class="row">
            <!-- Auction Images -->
            <div class="col-lg-6">
                <div class="ps-product__gallery">
                    <div class="ps-product__image">
                        <img src="{{ $auction->image_url ?? asset('themes/martfury/img/placeholder.jpg') }}" alt="{{ $auction->name }}" id="mainImage">
                    </div>
                    @if($auction->images && count($auction->images) > 0)
                    <div class="ps-product__thumbnails">
                        @foreach($auction->images as $image)
                        <div class="ps-product__thumbnail-item">
                            <img src="{{ RvMedia::getImageUrl($image) }}" alt="{{ $auction->name }}" onclick="document.getElementById('mainImage').src=this.src">
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
            
            <!-- Auction Details -->
            <div class="col-lg-6">
                <div class="ps-product__info">
                    <h1 class="ps-product__title">{{ $auction->name }}</h1>
                    
                    <div class="ps-product__meta">
                        <span class="ps-badge ps-badge--{{ $auction->getRawOriginal('condition') ?: (string)$auction->condition }}">
                            {{ ucfirst($auction->getRawOriginal('condition') ?: (string)$auction->condition) }}
                        </span>
                        <span class="ps-product__seller">
                            {{ __('Sold by') }}: <strong>{{ $auction->seller_name }}</strong>
                        </span>
                        @if($auction->category)
                        <span class="ps-product__category">
                            {{ __('Category') }}: {{ $auction->category->name }}
                        </span>
                        @endif
                    </div>
                    
                    <!-- Auction Timer -->
                    <div class="ps-auction__timer {{ $auction->is_ended ? 'ended' : '' }}" id="auctionTimer" data-end="{{ $auction->end_time->toIso8601String() }}">
                        @if($auction->is_ended)
                            <div class="timer-ended">{{ __('Auction Ended') }}</div>
                        @else
                            <div class="timer-label">{{ __('Time Remaining') }}</div>
                            <div class="timer-display">
                                <div class="timer-unit"><span id="days">0</span><label>Days</label></div>
                                <div class="timer-unit"><span id="hours">0</span><label>Hours</label></div>
                                <div class="timer-unit"><span id="minutes">0</span><label>Min</label></div>
                                <div class="timer-unit"><span id="seconds">0</span><label>Sec</label></div>
                            </div>
                        @endif
                    </div>
                    
                    <!-- Bidding Section -->
                    <div class="ps-auction__bidding">
                        <div class="bid-info">
                            <div class="current-bid">
                                <span class="label">{{ __('Current Bid') }}</span>
                                <span class="price" id="currentBid">{{ number_format($auction->current_price, 2) }} ৳</span>
                            </div>
                            <div class="bid-stats">
                                <span><i class="icon-gavel"></i> <span id="bidCount">{{ $auction->bid_count }}</span> {{ __('bids') }}</span>
                                <span><i class="icon-eye"></i> {{ $auction->view_count }} {{ __('views') }}</span>
                            </div>
                        </div>
                        
                        @if(!$auction->reserve_met)
                        <div class="reserve-warning alert alert-warning">
                            <i class="icon-warning"></i> {{ __('Reserve price not yet met') }}
                        </div>
                        @endif
                        
                        @if(!$auction->is_ended)
                        <div class="bid-form">
                            <form id="bidForm" method="POST" action="{{ route('public.auction.bid', $auction->slug) }}">
                                @csrf
                                <div class="form-group">
                                    <label>{{ __('Your Bid') }} ({{ __('Minimum') }}: <span id="minBid">{{ number_format($auction->next_min_bid, 2) }}</span> ৳)</label>
                                    <div class="input-group">
                                        <input type="number" name="amount" id="bidAmount" 
                                               class="form-control" 
                                               min="{{ $auction->next_min_bid }}" 
                                               step="1" 
                                               value="{{ $auction->next_min_bid }}"
                                               required>
                                        <span class="input-group-text">৳</span>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label>
                                        <input type="checkbox" id="enableAutoBid"> {{ __('Enable Auto-Bid') }}
                                    </label>
                                    <div id="autoBidSection" style="display: none;">
                                        <small class="text-muted">{{ __('Set maximum amount to automatically outbid others') }}</small>
                                        <input type="number" name="max_auto_bid" class="form-control mt-2" 
                                               placeholder="{{ __('Maximum auto-bid amount') }}">
                                    </div>
                                </div>
                                
                                @auth('customer')
                                <button type="submit" class="ps-btn ps-btn--fullwidth" id="placeBidBtn">
                                    <i class="icon-gavel"></i> {{ __('Place Bid') }}
                                </button>
                                @else
                                <a href="{{ route('customer.login') }}" class="ps-btn ps-btn--fullwidth ps-btn--outline">
                                    {{ __('Login to Bid') }}
                                </a>
                                @endauth
                            </form>
                        </div>
                        
                        @if($auction->buy_now_price)
                        <div class="buy-now-section mt-3">
                            <div class="divider"><span>{{ __('OR') }}</span></div>
                            <div class="buy-now-price">
                                <span class="label">{{ __('Buy Now Price') }}</span>
                                <span class="price">{{ number_format($auction->buy_now_price, 2) }} ৳</span>
                            </div>
                            <button class="ps-btn ps-btn--success ps-btn--fullwidth">
                                <i class="icon-cart"></i> {{ __('Buy Now') }}
                            </button>
                        </div>
                        @endif
                        @else
                        <!-- Auction Ended -->
                        @if($auction->winner)
                        <div class="auction-winner alert alert-success">
                            <i class="icon-trophy"></i>
                            <strong>{{ __('Won by') }}:</strong> {{ $auction->winner->name }}<br>
                            <strong>{{ __('Winning Bid') }}:</strong> {{ number_format($auction->winning_bid, 2) }} ৳
                        </div>
                        @else
                        <div class="auction-ended alert alert-info">
                            {{ __('This auction ended without a winner.') }}
                        </div>
                        @endif
                        @endif
                    </div>
                    
                    <!-- Shipping Info -->
                    @if($auction->shipping_available)
                    <div class="ps-auction__shipping">
                        <i class="icon-truck"></i>
                        {{ __('Shipping Available') }}
                        @if($auction->shipping_cost)
                            - {{ number_format($auction->shipping_cost, 2) }} ৳
                        @else
                            - {{ __('Free Shipping') }}
                        @endif
                    </div>
                    @endif
                    
                    @if($auction->location)
                    <div class="ps-auction__location">
                        <i class="icon-map-marker"></i> {{ $auction->location }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
        
        <!-- Description & Bid History Tabs -->
        <div class="row mt-5">
            <div class="col-12">
                <ul class="nav nav-tabs" id="auctionTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-bs-toggle="tab" href="#description">{{ __('Description') }}</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#bidHistory">{{ __('Bid History') }} ({{ $auction->bid_count }})</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#questions">{{ __('Q&A') }} ({{ $auction->questions->count() }})</a>
                    </li>
                </ul>
                
                <div class="tab-content" id="auctionTabContent">
                    <div class="tab-pane fade show active" id="description">
                        <div class="ps-auction__description">
                            {!! $auction->content ?? $auction->description !!}
                        </div>
                    </div>
                    
                    <div class="tab-pane fade" id="bidHistory">
                        <div class="ps-auction__bids">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>{{ __('Bidder') }}</th>
                                        <th>{{ __('Amount') }}</th>
                                        <th>{{ __('Time') }}</th>
                                    </tr>
                                </thead>
                                <tbody id="bidHistoryTable">
                                    @forelse($auction->bids as $bid)
                                    <tr class="{{ $bid->is_winning ? 'table-success' : '' }}">
                                        <td>
                                            {{ $bid->customer->name ?? 'Anonymous' }}
                                            @if($bid->is_auto_bid)
                                            <span class="badge bg-info">Auto</span>
                                            @endif
                                        </td>
                                        <td>{{ number_format($bid->amount, 2) }} ৳</td>
                                        <td>{{ $bid->created_at->diffForHumans() }}</td>
                                    </tr>
                                    @empty
                                    <tr>
                                        <td colspan="3" class="text-center">{{ __('No bids yet. Be the first to bid!') }}</td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <div class="tab-pane fade" id="questions">
                        <div class="ps-auction__questions">
                            @foreach($auction->questions as $question)
                            <div class="question-item">
                                <div class="question">
                                    <strong>Q:</strong> {{ $question->question }}
                                    <small class="text-muted">- {{ $question->customer->name }}, {{ $question->created_at->diffForHumans() }}</small>
                                </div>
                                @if($question->answer)
                                <div class="answer">
                                    <strong>A:</strong> {{ $question->answer }}
                                </div>
                                @endif
                            </div>
                            @endforeach
                            
                            @auth('customer')
                            <form id="questionForm" class="mt-4">
                                <div class="form-group">
                                    <label>{{ __('Ask a Question') }}</label>
                                    <textarea name="question" class="form-control" rows="3" required></textarea>
                                </div>
                                <button type="submit" class="ps-btn ps-btn--sm">{{ __('Submit Question') }}</button>
                            </form>
                            @endauth
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Related Auctions -->
        @if($relatedAuctions->count() > 0)
        <div class="row mt-5">
            <div class="col-12">
                <h3>{{ __('Related Auctions') }}</h3>
                <div class="row">
                    @foreach($relatedAuctions as $related)
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <div class="ps-product ps-product--auction">
                            <div class="ps-product__thumbnail">
                                <a href="{{ route('public.auction.show', $related->slug) }}">
                                    <img src="{{ $related->image_url ?? asset('themes/martfury/img/placeholder.jpg') }}" alt="{{ $related->name }}">
                                </a>
                            </div>
                            <div class="ps-product__content">
                                <a class="ps-product__title" href="{{ route('public.auction.show', $related->slug) }}">
                                    {{ $related->name }}
                                </a>
                                <div class="ps-product__price">{{ number_format($related->current_price, 2) }} ৳</div>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
// Countdown Timer
const timerEl = document.getElementById('auctionTimer');
if (timerEl && !timerEl.classList.contains('ended')) {
    const endTime = new Date(timerEl.dataset.end);
    
    function updateTimer() {
        const now = new Date();
        const diff = endTime - now;
        
        if (diff <= 0) {
            location.reload();
            return;
        }
        
        const days = Math.floor(diff / (1000 * 60 * 60 * 24));
        const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((diff % (1000 * 60)) / 1000);
        
        document.getElementById('days').textContent = days;
        document.getElementById('hours').textContent = hours;
        document.getElementById('minutes').textContent = minutes;
        document.getElementById('seconds').textContent = seconds;
    }
    
    updateTimer();
    setInterval(updateTimer, 1000);
}

// Auto-bid toggle
document.getElementById('enableAutoBid')?.addEventListener('change', function() {
    document.getElementById('autoBidSection').style.display = this.checked ? 'block' : 'none';
});

// Bid form submission
document.getElementById('bidForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const btn = document.getElementById('placeBidBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="icon-spinner icon-spin"></i> {{ __("Placing bid...") }}';
    
    fetch(this.action, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: JSON.stringify({
            amount: document.getElementById('bidAmount').value,
            max_auto_bid: document.querySelector('[name="max_auto_bid"]')?.value
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.error) {
            alert(data.message);
        } else {
            // Update UI
            document.getElementById('currentBid').textContent = data.data.current_bid.toLocaleString() + ' ৳';
            document.getElementById('bidCount').textContent = data.data.bid_count;
            document.getElementById('minBid').textContent = data.data.next_min_bid.toLocaleString();
            document.getElementById('bidAmount').min = data.data.next_min_bid;
            document.getElementById('bidAmount').value = data.data.next_min_bid;
            
            alert(data.message);
            location.reload(); // Refresh to show updated bid history
        }
    })
    .catch(error => {
        alert('Error placing bid. Please try again.');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="icon-gavel"></i> {{ __("Place Bid") }}';
    });
});
</script>
@endpush

@push('styles')
<style>
.ps-auction__timer {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    border-radius: 8px;
    margin: 20px 0;
    text-align: center;
}
.ps-auction__timer.ended {
    background: #6c757d;
}
.ps-auction__timer .timer-label {
    font-size: 14px;
    margin-bottom: 10px;
}
.ps-auction__timer .timer-display {
    display: flex;
    justify-content: center;
    gap: 15px;
}
.ps-auction__timer .timer-unit {
    text-align: center;
}
.ps-auction__timer .timer-unit span {
    display: block;
    font-size: 32px;
    font-weight: bold;
}
.ps-auction__timer .timer-unit label {
    font-size: 12px;
    opacity: 0.8;
}
.ps-auction__bidding {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin: 20px 0;
}
.ps-auction__bidding .current-bid {
    text-align: center;
    margin-bottom: 15px;
}
.ps-auction__bidding .current-bid .label {
    display: block;
    font-size: 14px;
    color: #666;
}
.ps-auction__bidding .current-bid .price {
    font-size: 36px;
    font-weight: bold;
    color: #e74c3c;
}
.ps-auction__bidding .bid-stats {
    display: flex;
    justify-content: center;
    gap: 20px;
    color: #666;
    margin-bottom: 20px;
}
.buy-now-section .divider {
    text-align: center;
    margin: 20px 0;
    position: relative;
}
.buy-now-section .divider::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 0;
    right: 0;
    border-top: 1px solid #ddd;
}
.buy-now-section .divider span {
    background: #f8f9fa;
    padding: 0 15px;
    position: relative;
    color: #666;
}
.question-item {
    padding: 15px 0;
    border-bottom: 1px solid #eee;
}
.question-item .answer {
    margin-top: 10px;
    padding-left: 20px;
    color: #28a745;
}
.ps-btn--success {
    background: #28a745;
}
</style>
@endpush
@endsection

@if($product->getMetaData('enable_auction', false))
    @php
        $auction = \Vendora\Auction\Models\Auction::query()
            ->where('product_id', $product->id)
            ->with(['bids' => fn($q) => $q->orderByDesc('amount')->limit(5)])
            ->first();
    @endphp

    @if($auction && $auction->is_active)
        <div class="auction-widget ps-product__shopping">
            <h3 class="text-danger mb-3">
                <i class="ti ti-gavel"></i> {{ __('Auction Item') }}
            </h3>
            
            <div class="auction-info mb-4">
                <div class="row">
                    <div class="col-6 mb-3">
                        <strong>{{ __('Current Bid:') }}</strong><br>
                        <span class="text-primary fs-4">
                            {{ format_price($auction->current_bid ?? $auction->starting_price) }}
                        </span>
                    </div>
                    <div class="col-6 mb-3">
                        <strong>{{ __('Time Left:') }}</strong><br>
                        <span class="text-danger countdown" data-end-time="{{ $auction->end_time }}">
                            {{ $auction->time_remaining }}
                        </span>
                    </div>
                    <div class="col-6 mb-3">
                        <strong>{{ __('Bids:') }}</strong><br>
                        {{ $auction->bid_count }} {{ __('bids') }}
                    </div>
                    <div class="col-6 mb-3">
                        <strong>{{ __('Condition:') }}</strong><br>
                        {{ ucfirst($auction->condition) }}
                    </div>
                </div>
            </div>

            @auth('customer')
                <form action="{{ route('public.auction.bid', $auction->slug) }}" method="POST" class="auction-bid-form">
                    @csrf
                    <div class="form-group mb-3">
                        <label>{{ __('Your Bid Amount') }}</label>
                        <input type="number" 
                               name="amount" 
                               class="form-control form-control-lg" 
                               step="0.01"
                               min="{{ $auction->next_min_bid }}"
                               value="{{ $auction->next_min_bid }}"
                               required>
                        <small class="text-muted">
                            {{ __('Minimum bid:') }} {{ format_price($auction->next_min_bid) }}
                        </small>
                    </div>

                    <div class="form-group mb-3">
                        <label>{{ __('Max Auto-Bid (Optional)') }}</label>
                        <input type="number" 
                               name="max_auto_bid" 
                               class="form-control" 
                               step="0.01"
                               placeholder="{{ __('Set maximum autobid amount') }}">
                        <small class="text-muted">
                            {{ __('System will automatically bid up to this amount') }}
                        </small>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100 mb-2">
                        <i class="ti ti-gavel"></i> {{ __('Place Bid') }}
                    </button>
                </form>

                @if($auction->buy_now_price)
                    <button class="btn btn-success w-100 mb-2" 
                            onclick="buyNow({{ $auction->id }})">
                        <i class="ti ti-shopping-cart"></i> 
                        {{ __('Buy Now') }} - {{ format_price($auction->buy_now_price) }}
                    </button>
                @endif

                <button class="btn btn-outline-primary w-100" 
                        onclick="watchAuction({{ $auction->id }})">
                    <i class="ti ti-eye"></i> {{ __('Watch This Auction') }}
                </button>
            @else
                <div class="alert alert-info">
                    <a href="{{ route('customer.login') }}">{{ __('Login') }}</a> 
                    {{ __('to place a bid') }}
                </div>
            @endauth

            <!-- Recent Bids -->
            @if($auction->bids->count() > 0)
                <div class="auction-bids mt-4">
                    <h5>{{ __('Recent Bids') }}</h5>
                    <div class="list-group">
                        @foreach($auction->bids as $bid)
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>{{ $bid->customer->name }}</strong>
                                    <br>
                                    <small class="text-muted">{{ $bid->created_at->diffForHumans() }}</small>
                                </div>
                                <span class="badge bg-primary rounded-pill">
                                    {{ format_price($bid->amount) }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="auction-details mt-4">
                <a href="{{ route('public.auction.show', $auction->slug) }}" class="btn btn-link">
                    {{ __('View Full Auction Details') }} →
                </a>
            </div>
        </div>

        <script>
            function updateCountdown() {
                $('.countdown').each(function() {
                    const endTime = new Date($(this).data('end-time')).getTime();
                    const now = new Date().getTime();
                    const distance = endTime - now;

                    if (distance < 0) {
                        $(this).text('{{ __("Auction Ended") }}');
                        return;
                    }

                    const days = Math.floor(distance / (1000 * 60 * 60 * 24));
                    const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                    const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                    const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                    $(this).text(`${days}d ${hours}h ${minutes}m ${seconds}s`);
                });
            }

            setInterval(updateCountdown, 1000);
            updateCountdown();

            function watchAuction(auctionId) {
                // Implement watch functionality
                $.post('/api/v1/auctions/' + auctionId + '/watch', function() {
                    alert('{{ __("Auction added to watchlist!") }}');
                });
            }

            function buyNow(auctionId) {
                if (confirm('{{ __("Purchase this item at Buy Now price?") }}')) {
                    // Implement buy now functionality
                    window.location.href = '/auctions/' + auctionId + '/buy-now';
                }
            }
        </script>
    @else
        <div class="alert alert-warning">
            {{ __('This auction is not currently active.') }}
        </div>
    @endif
@endif

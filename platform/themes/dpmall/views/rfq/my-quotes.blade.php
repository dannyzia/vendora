@php
    Theme::set('pageName', 'My Quotes');
    Theme::set('pageDescription', 'Track your submitted quotes');
@endphp

<div class="ps-page--single">
    <div class="ps-breadcrumb">
        <div class="container">
            {!! Theme::breadcrumb()->render() !!}
        </div>
    </div>
    
    <div class="container">
        <div class="ps-section--custom py-5">
            <div class="row">
                <!-- Sidebar -->
                <div class="col-lg-3 col-md-4">
                    <div class="ps-account__sidebar">
                        {!! Theme::partial('rfq-dashboard-sidebar', ['active' => 'my-quotes']) !!}
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-lg-9 col-md-8">
                    <div class="ps-section__header mb-4">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h2>My Quotes</h2>
                                <p class="text-muted mb-0">Track quotes you've submitted to buyers</p>
                            </div>
                            <div class="col-md-6 text-md-right">
                                <a href="{{ route('public.rfq.opportunities') }}" class="ps-btn ps-btn--outline">
                                    <i class="icon-search"></i> Find RFQ Opportunities
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Status Filter Tabs -->
                    <ul class="nav nav-tabs mb-4">
                        <li class="nav-item">
                            <a class="nav-link {{ !request('status') ? 'active' : '' }}" href="{{ route('public.rfq.my-quotes') }}">
                                All <span class="badge badge-secondary">{{ $stats['total'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'submitted' ? 'active' : '' }}" href="{{ route('public.rfq.my-quotes', ['status' => 'submitted']) }}">
                                Pending <span class="badge badge-warning">{{ $stats['submitted'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'shortlisted' ? 'active' : '' }}" href="{{ route('public.rfq.my-quotes', ['status' => 'shortlisted']) }}">
                                Shortlisted <span class="badge badge-primary">{{ $stats['shortlisted'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'accepted' ? 'active' : '' }}" href="{{ route('public.rfq.my-quotes', ['status' => 'accepted']) }}">
                                Won <span class="badge badge-success">{{ $stats['accepted'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'rejected' ? 'active' : '' }}" href="{{ route('public.rfq.my-quotes', ['status' => 'rejected']) }}">
                                Rejected <span class="badge badge-danger">{{ $stats['rejected'] ?? 0 }}</span>
                            </a>
                        </li>
                    </ul>

                    <!-- Stats Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100 bg-light">
                                <div class="card-body">
                                    <h3 class="mb-1">{{ $stats['total'] ?? 0 }}</h3>
                                    <small class="text-muted">Total Quotes</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100 bg-success text-white">
                                <div class="card-body">
                                    <h3 class="mb-1">{{ $stats['accepted'] ?? 0 }}</h3>
                                    <small>Won</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100 bg-info text-white">
                                <div class="card-body">
                                    <h3 class="mb-1">৳{{ number_format($stats['total_value'] ?? 0, 0) }}</h3>
                                    <small>Total Value</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100 bg-warning text-white">
                                <div class="card-body">
                                    <h3 class="mb-1">{{ $stats['win_rate'] ?? 0 }}%</h3>
                                    <small>Win Rate</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($quotes->count() > 0)
                        <!-- Quotes List -->
                        <div class="ps-quotes-list">
                            @foreach($quotes as $quote)
                                <div class="quote-item card mb-3">
                                    <div class="card-body">
                                        <div class="row align-items-center">
                                            <div class="col-lg-5">
                                                <div class="quote-rfq-info">
                                                    <!-- Status Badge -->
                                                    @switch($quote->status->getValue())
                                                        @case('shortlisted')
                                                            <span class="badge badge-primary mb-2">⭐ Shortlisted</span>
                                                            @break
                                                        @case('accepted')
                                                            <span class="badge badge-success mb-2">🏆 Won</span>
                                                            @break
                                                        @case('rejected')
                                                            <span class="badge badge-danger mb-2">Rejected</span>
                                                            @break
                                                        @default
                                                            <span class="badge badge-warning mb-2">Pending Review</span>
                                                    @endswitch
                                                    
                                                    <h5 class="mb-1">
                                                        <a href="{{ route('public.rfq.show', $quote->rfq->reference_number) }}">
                                                            {{ $quote->rfq->title }}
                                                        </a>
                                                    </h5>
                                                    <div class="rfq-meta text-muted small">
                                                        <span class="mr-3"><i class="icon-tag"></i> {{ $quote->rfq->category?->name ?? 'General' }}</span>
                                                        <span><i class="icon-map-marker"></i> {{ $quote->rfq->delivery_location ?? 'Bangladesh' }}</span>
                                                    </div>
                                                    <div class="buyer-info mt-2 small">
                                                        <i class="icon-user text-muted"></i>
                                                        <span class="text-muted">{{ $quote->rfq->company_name ?? $quote->rfq->customer?->name ?? 'Anonymous Buyer' }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-lg-4">
                                                <div class="quote-details">
                                                    <div class="row text-center">
                                                        <div class="col-6">
                                                            <div class="detail-item">
                                                                <small class="text-muted d-block">Your Quote</small>
                                                                <strong class="text-primary">৳{{ number_format($quote->total_price, 2) }}</strong>
                                                            </div>
                                                        </div>
                                                        <div class="col-6">
                                                            <div class="detail-item">
                                                                <small class="text-muted d-block">Lead Time</small>
                                                                <strong>{{ $quote->lead_time_days ? $quote->lead_time_days . ' days' : '-' }}</strong>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="row text-center mt-2">
                                                        <div class="col-6">
                                                            <div class="detail-item">
                                                                <small class="text-muted d-block">Submitted</small>
                                                                <strong>{{ $quote->created_at->format('M d') }}</strong>
                                                            </div>
                                                        </div>
                                                        <div class="col-6">
                                                            <div class="detail-item">
                                                                <small class="text-muted d-block">Valid Until</small>
                                                                <strong class="{{ $quote->valid_until && $quote->valid_until->isPast() ? 'text-danger' : '' }}">
                                                                    {{ $quote->valid_until?->format('M d') ?? 'N/A' }}
                                                                </strong>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-lg-3 text-lg-right">
                                                <div class="quote-actions mt-3 mt-lg-0">
                                                    <a href="{{ route('public.rfq.show', $quote->rfq->reference_number) }}" class="btn btn-sm btn-outline-primary mb-1 d-block">
                                                        <i class="icon-eye"></i> View RFQ
                                                    </a>
                                                    @if($quote->status->getValue() === 'submitted' && $quote->is_valid)
                                                        <a href="{{ route('public.rfq.quote.edit', [$quote->rfq->reference_number, $quote->id]) }}" class="btn btn-sm btn-outline-secondary mb-1 d-block">
                                                            <i class="icon-pencil"></i> Edit Quote
                                                        </a>
                                                    @endif
                                                    @if($quote->status->getValue() === 'accepted')
                                                        <a href="#" class="btn btn-sm btn-success mb-1 d-block">
                                                            <i class="icon-envelope"></i> Contact Buyer
                                                        </a>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Additional Info for Won Quotes -->
                                        @if($quote->status->getValue() === 'accepted')
                                            <div class="won-info mt-3 pt-3 border-top bg-success-light p-3 rounded">
                                                <div class="row align-items-center">
                                                    <div class="col-md-8">
                                                        <h6 class="text-success mb-1">🎉 Congratulations! You won this RFQ</h6>
                                                        <p class="small mb-0 text-muted">Contact the buyer to finalize the order and delivery details.</p>
                                                    </div>
                                                    <div class="col-md-4 text-md-right">
                                                        @if($quote->rfq->contact_email)
                                                            <a href="mailto:{{ $quote->rfq->contact_email }}" class="btn btn-sm btn-success">
                                                                <i class="icon-envelope"></i> Email Buyer
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        <!-- Feedback for Rejected Quotes -->
                                        @if($quote->status->getValue() === 'rejected' && $quote->feedback)
                                            <div class="rejection-feedback mt-3 pt-3 border-top">
                                                <h6 class="text-danger mb-1"><i class="icon-info"></i> Feedback</h6>
                                                <p class="small mb-0">{{ $quote->feedback }}</p>
                                            </div>
                                        @endif

                                        <!-- RFQ Expiry Warning -->
                                        @if($quote->status->getValue() === 'submitted' && $quote->rfq->expires_at)
                                            @if($quote->rfq->expires_at->isPast())
                                                <div class="alert alert-secondary mt-3 mb-0 py-2 small">
                                                    <i class="icon-clock"></i> RFQ has expired. Waiting for buyer decision.
                                                </div>
                                            @elseif($quote->rfq->expires_at->diffInDays() <= 3)
                                                <div class="alert alert-warning mt-3 mb-0 py-2 small">
                                                    <i class="icon-clock"></i> RFQ closes {{ $quote->rfq->expires_at->diffForHumans() }}
                                                </div>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Pagination -->
                        <div class="ps-pagination mt-4">
                            {{ $quotes->appends(request()->query())->links() }}
                        </div>
                    @else
                        <!-- Empty State -->
                        <div class="empty-state text-center py-5">
                            <div class="empty-icon mb-4">
                                <i class="icon-paper-plane" style="font-size: 64px; color: #ccc;"></i>
                            </div>
                            <h3>No Quotes Found</h3>
                            <p class="text-muted mb-4">
                                @if(request('status'))
                                    You don't have any {{ request('status') }} quotes yet.
                                @else
                                    You haven't submitted any quotes yet. Browse RFQ opportunities to start quoting.
                                @endif
                            </p>
                            <a href="{{ route('public.rfq.opportunities') }}" class="ps-btn">Browse RFQ Opportunities</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.quote-item .card {
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    transition: all 0.3s ease;
}
.quote-item .card:hover {
    border-color: #fcb800;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}
.quote-item h5 a {
    color: #333;
    text-decoration: none;
}
.quote-item h5 a:hover {
    color: #fcb800;
}
.detail-item {
    padding: 5px;
    background: #f8f9fa;
    border-radius: 4px;
}
.nav-tabs .nav-link {
    border: none;
    color: #666;
}
.nav-tabs .nav-link.active {
    color: #fcb800;
    border-bottom: 2px solid #fcb800;
}
.bg-success-light {
    background-color: rgba(40, 167, 69, 0.1);
}
</style>

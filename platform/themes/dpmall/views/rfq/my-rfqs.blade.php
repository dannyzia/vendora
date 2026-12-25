@php
    Theme::set('pageName', 'My RFQs');
    Theme::set('pageDescription', 'Manage your Request for Quotations');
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
                        {!! Theme::partial('rfq-dashboard-sidebar', ['active' => 'my-rfqs']) !!}
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-lg-9 col-md-8">
                    <div class="ps-section__header mb-4">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h2>My RFQs</h2>
                                <p class="text-muted mb-0">Track and manage your quotation requests</p>
                            </div>
                            <div class="col-md-6 text-md-right">
                                <a href="{{ route('public.rfq.upload') }}" class="ps-btn">
                                    <i class="icon-plus"></i> Create New RFQ
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Status Filter Tabs -->
                    <ul class="nav nav-tabs mb-4">
                        <li class="nav-item">
                            <a class="nav-link {{ !request('status') ? 'active' : '' }}" href="{{ route('public.rfq.my-rfqs') }}">
                                All <span class="badge badge-secondary">{{ $stats['total'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'draft' ? 'active' : '' }}" href="{{ route('public.rfq.my-rfqs', ['status' => 'draft']) }}">
                                Draft <span class="badge badge-warning">{{ $stats['draft'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'published' ? 'active' : '' }}" href="{{ route('public.rfq.my-rfqs', ['status' => 'published']) }}">
                                Published <span class="badge badge-success">{{ $stats['published'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'closed' ? 'active' : '' }}" href="{{ route('public.rfq.my-rfqs', ['status' => 'closed']) }}">
                                Closed <span class="badge badge-secondary">{{ $stats['closed'] ?? 0 }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request('status') == 'awarded' ? 'active' : '' }}" href="{{ route('public.rfq.my-rfqs', ['status' => 'awarded']) }}">
                                Awarded <span class="badge badge-info">{{ $stats['awarded'] ?? 0 }}</span>
                            </a>
                        </li>
                    </ul>

                    @if($rfqs->count() > 0)
                        <!-- RFQ List -->
                        <div class="ps-rfq-list">
                            @foreach($rfqs as $rfq)
                                <div class="rfq-item card mb-3">
                                    <div class="card-body">
                                        <div class="row align-items-center">
                                            <div class="col-lg-6">
                                                <div class="rfq-info">
                                                    <span class="badge badge-{{ $rfq->status->getValue() === 'published' ? 'success' : ($rfq->status->getValue() === 'draft' ? 'warning' : 'secondary') }} mb-2">
                                                        {{ ucfirst($rfq->status->getValue()) }}
                                                    </span>
                                                    <h5 class="mb-1">
                                                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}">{{ $rfq->title }}</a>
                                                    </h5>
                                                    <div class="rfq-meta text-muted small">
                                                        <span class="mr-3"><i class="icon-tag"></i> {{ $rfq->category?->name ?? 'General' }}</span>
                                                        <span><i class="icon-clock"></i> {{ $rfq->created_at->format('M d, Y') }}</span>
                                                    </div>
                                                    @if($rfq->items_count > 0)
                                                        <span class="badge badge-light mt-2">{{ $rfq->items_count }} items</span>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="col-lg-3 text-center">
                                                <div class="rfq-stats">
                                                    <div class="stat">
                                                        <h4 class="mb-0 text-primary">{{ $rfq->quote_count }}</h4>
                                                        <small class="text-muted">Quotes</small>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-lg-3 text-lg-right">
                                                <div class="rfq-actions">
                                                    @if($rfq->status->getValue() === 'draft')
                                                        <a href="{{ route('public.rfq.edit', $rfq->reference_number) }}" class="btn btn-sm btn-outline-primary mb-1">
                                                            <i class="icon-pencil"></i> Edit
                                                        </a>
                                                        <form action="{{ route('public.rfq.publish', $rfq->reference_number) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-success mb-1">
                                                                <i class="icon-rocket"></i> Publish
                                                            </button>
                                                        </form>
                                                    @elseif($rfq->status->getValue() === 'published')
                                                        @if($rfq->quote_count > 0)
                                                            <a href="{{ route('public.rfq.compare', $rfq->reference_number) }}" class="btn btn-sm btn-primary mb-1">
                                                                <i class="icon-chart"></i> Compare Quotes
                                                            </a>
                                                        @endif
                                                        <form action="{{ route('public.rfq.close', $rfq->reference_number) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            <button type="submit" class="btn btn-sm btn-outline-warning mb-1" onclick="return confirm('Close this RFQ?')">
                                                                <i class="icon-ban"></i> Close
                                                            </button>
                                                        </form>
                                                    @elseif($rfq->status->getValue() === 'awarded')
                                                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="btn btn-sm btn-outline-info mb-1">
                                                            <i class="icon-eye"></i> View Details
                                                        </a>
                                                    @else
                                                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="btn btn-sm btn-outline-secondary mb-1">
                                                            <i class="icon-eye"></i> View
                                                        </a>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Expiry Warning -->
                                        @if($rfq->expires_at && $rfq->status->getValue() === 'published')
                                            @if($rfq->expires_at->isPast())
                                                <div class="alert alert-danger mt-3 mb-0 py-2 small">
                                                    <i class="icon-warning"></i> This RFQ has expired. Consider closing it or extending the deadline.
                                                </div>
                                            @elseif($rfq->expires_at->diffInDays() <= 3)
                                                <div class="alert alert-warning mt-3 mb-0 py-2 small">
                                                    <i class="icon-clock"></i> Expires in {{ $rfq->expires_at->diffForHumans() }}
                                                </div>
                                            @endif
                                        @endif

                                        <!-- Quote Preview (for published RFQs with quotes) -->
                                        @if($rfq->status->getValue() === 'published' && $rfq->quote_count > 0)
                                            <div class="quote-preview mt-3 pt-3 border-top">
                                                <div class="row small">
                                                    <div class="col-md-4">
                                                        <span class="text-muted">Lowest Quote:</span>
                                                        <strong class="text-success ml-2">৳{{ number_format($rfq->quotes->min('total_price'), 2) }}</strong>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <span class="text-muted">Average:</span>
                                                        <strong class="ml-2">৳{{ number_format($rfq->quotes->avg('total_price'), 2) }}</strong>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <span class="text-muted">Latest Quote:</span>
                                                        <strong class="ml-2">{{ $rfq->quotes->last()?->created_at?->diffForHumans() ?? '-' }}</strong>
                                                    </div>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Pagination -->
                        <div class="ps-pagination mt-4">
                            {{ $rfqs->appends(request()->query())->links() }}
                        </div>
                    @else
                        <!-- Empty State -->
                        <div class="empty-state text-center py-5">
                            <div class="empty-icon mb-4">
                                <i class="icon-clipboard" style="font-size: 64px; color: #ccc;"></i>
                            </div>
                            <h3>No RFQs Found</h3>
                            <p class="text-muted mb-4">
                                @if(request('status'))
                                    You don't have any {{ request('status') }} RFQs yet.
                                @else
                                    You haven't created any RFQs yet. Start by creating your first quotation request.
                                @endif
                            </p>
                            <a href="{{ route('public.rfq.upload') }}" class="ps-btn">Create Your First RFQ</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.rfq-item .card {
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    transition: all 0.3s ease;
}
.rfq-item .card:hover {
    border-color: #fcb800;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}
.rfq-item h5 a {
    color: #333;
    text-decoration: none;
}
.rfq-item h5 a:hover {
    color: #fcb800;
}
.rfq-stats .stat {
    display: inline-block;
    padding: 10px 20px;
    background: #f8f9fa;
    border-radius: 8px;
}
.nav-tabs .nav-link {
    border: none;
    color: #666;
}
.nav-tabs .nav-link.active {
    color: #fcb800;
    border-bottom: 2px solid #fcb800;
}
</style>

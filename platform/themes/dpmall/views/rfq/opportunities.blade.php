@php
    Theme::set('pageName', 'RFQ Opportunities');
    Theme::set('pageDescription', 'Browse RFQ opportunities matching your business');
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
                        {!! Theme::partial('rfq-dashboard-sidebar', ['active' => 'opportunities']) !!}
                    </div>

                    <!-- Filters -->
                    <div class="filter-card card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0">Filters</h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('public.rfq.opportunities') }}" method="GET">
                                <div class="form-group">
                                    <label class="small">Category</label>
                                    <select name="category" class="form-control form-control-sm">
                                        <option value="">All Categories</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label class="small">Location</label>
                                    <input type="text" name="location" class="form-control form-control-sm" 
                                           value="{{ request('location') }}" placeholder="City or area">
                                </div>

                                <div class="form-group">
                                    <label class="small">Min Quantity</label>
                                    <input type="number" name="min_qty" class="form-control form-control-sm" 
                                           value="{{ request('min_qty') }}" placeholder="Minimum">
                                </div>

                                <div class="form-group">
                                    <label class="small">Closing Soon</label>
                                    <select name="expiring" class="form-control form-control-sm">
                                        <option value="">Any</option>
                                        <option value="today" {{ request('expiring') == 'today' ? 'selected' : '' }}>Today</option>
                                        <option value="week" {{ request('expiring') == 'week' ? 'selected' : '' }}>This Week</option>
                                        <option value="month" {{ request('expiring') == 'month' ? 'selected' : '' }}>This Month</option>
                                    </select>
                                </div>

                                <div class="form-group mb-0">
                                    <label class="small d-flex align-items-center">
                                        <input type="checkbox" name="not_quoted" value="1" {{ request('not_quoted') ? 'checked' : '' }} class="mr-2">
                                        Only unquoted RFQs
                                    </label>
                                </div>

                                <button type="submit" class="ps-btn ps-btn--sm ps-btn--fullwidth mt-3">Apply Filters</button>
                                @if(request()->hasAny(['category', 'location', 'min_qty', 'expiring', 'not_quoted']))
                                    <a href="{{ route('public.rfq.opportunities') }}" class="btn btn-link btn-sm btn-block">Clear</a>
                                @endif
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-lg-9 col-md-8">
                    <div class="ps-section__header mb-4">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h2>RFQ Opportunities</h2>
                                <p class="text-muted mb-0">{{ $rfqs->total() }} active RFQs matching your profile</p>
                            </div>
                            <div class="col-md-6 text-md-right">
                                <div class="btn-group">
                                    <a href="{{ route('public.rfq.opportunities', array_merge(request()->query(), ['sort' => 'newest'])) }}" 
                                       class="btn btn-sm {{ request('sort', 'newest') == 'newest' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Newest
                                    </a>
                                    <a href="{{ route('public.rfq.opportunities', array_merge(request()->query(), ['sort' => 'expiring'])) }}" 
                                       class="btn btn-sm {{ request('sort') == 'expiring' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Ending Soon
                                    </a>
                                    <a href="{{ route('public.rfq.opportunities', array_merge(request()->query(), ['sort' => 'quantity'])) }}" 
                                       class="btn btn-sm {{ request('sort') == 'quantity' ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        Largest
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recommended RFQs (based on store category) -->
                    @if($recommendedRfqs && $recommendedRfqs->count() > 0)
                        <div class="recommended-section mb-4">
                            <h5 class="mb-3"><i class="icon-star text-warning"></i> Recommended for You</h5>
                            <div class="row">
                                @foreach($recommendedRfqs as $rfq)
                                    <div class="col-md-6 mb-3">
                                        <div class="card h-100 border-warning">
                                            <div class="card-body">
                                                <span class="badge badge-warning mb-2">Matches Your Category</span>
                                                <h6 class="mb-2">
                                                    <a href="{{ route('public.rfq.show', $rfq->reference_number) }}">{{ Str::limit($rfq->title, 40) }}</a>
                                                </h6>
                                                <div class="small text-muted mb-2">
                                                    <span class="mr-2">{{ number_format($rfq->quantity) }} {{ $rfq->quantity_unit }}</span>
                                                    @if($rfq->target_price)
                                                        <span>৳{{ number_format($rfq->target_price) }}</span>
                                                    @endif
                                                </div>
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <small class="text-muted">{{ $rfq->quote_count }} quotes</small>
                                                    <a href="{{ route('public.rfq.show', $rfq->reference_number) }}#submit-quote-section" class="btn btn-sm btn-warning">Quote Now</a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($rfqs->count() > 0)
                        <!-- All RFQs -->
                        <div class="rfq-opportunities-list">
                            @foreach($rfqs as $rfq)
                                @php
                                    $hasQuoted = auth('customer')->user()?->store ? 
                                        $rfq->quotes->where('store_id', auth('customer')->user()->store->id)->count() > 0 : false;
                                @endphp
                                <div class="rfq-opportunity-item card mb-3 {{ $hasQuoted ? 'quoted' : '' }}">
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-lg-7">
                                                <!-- RFQ Info -->
                                                <div class="rfq-header mb-2">
                                                    <div class="d-flex align-items-start">
                                                        <div class="flex-grow-1">
                                                            @if($hasQuoted)
                                                                <span class="badge badge-success mb-2"><i class="icon-check"></i> Already Quoted</span>
                                                            @endif
                                                            <h5 class="mb-1">
                                                                <a href="{{ route('public.rfq.show', $rfq->reference_number) }}">{{ $rfq->title }}</a>
                                                            </h5>
                                                            <div class="rfq-meta text-muted small">
                                                                <span class="mr-3"><i class="icon-tag"></i> {{ $rfq->category?->name ?? 'General' }}</span>
                                                                <span class="mr-3"><i class="icon-map-marker"></i> {{ $rfq->delivery_location ?? 'Bangladesh' }}</span>
                                                                <span><i class="icon-clock"></i> {{ $rfq->published_at?->diffForHumans() }}</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Description Preview -->
                                                @if($rfq->description)
                                                    <p class="text-muted small mb-2">{{ Str::limit($rfq->description, 120) }}</p>
                                                @endif

                                                <!-- Requirements -->
                                                <div class="requirements-badges">
                                                    <span class="badge badge-light mr-1">{{ number_format($rfq->quantity) }} {{ $rfq->quantity_unit }}</span>
                                                    @if($rfq->target_price)
                                                        <span class="badge badge-light mr-1">Target: ৳{{ number_format($rfq->target_price) }}</span>
                                                    @endif
                                                    @if($rfq->required_by)
                                                        <span class="badge badge-light mr-1">Needed by {{ $rfq->required_by->format('M d') }}</span>
                                                    @endif
                                                    @if($rfq->items_count > 0)
                                                        <span class="badge badge-info">{{ $rfq->items_count }} items</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="col-lg-3 text-center">
                                                <!-- Stats -->
                                                <div class="rfq-stats py-2">
                                                    <div class="row">
                                                        <div class="col-6">
                                                            <div class="stat-box">
                                                                <h4 class="mb-0 text-primary">{{ $rfq->quote_count }}</h4>
                                                                <small class="text-muted">Quotes</small>
                                                            </div>
                                                        </div>
                                                        <div class="col-6">
                                                            <div class="stat-box">
                                                                <h4 class="mb-0 text-info">{{ $rfq->view_count }}</h4>
                                                                <small class="text-muted">Views</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Expiry -->
                                                @if($rfq->expires_at)
                                                    <div class="expiry-info mt-2">
                                                        @if($rfq->expires_at->diffInDays() <= 1)
                                                            <span class="badge badge-danger"><i class="icon-clock"></i> Closes Today!</span>
                                                        @elseif($rfq->expires_at->diffInDays() <= 3)
                                                            <span class="badge badge-warning"><i class="icon-clock"></i> {{ $rfq->expires_at->diffInDays() }} days left</span>
                                                        @else
                                                            <span class="badge badge-success"><i class="icon-clock"></i> {{ $rfq->expires_at->diffInDays() }} days left</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>

                                            <div class="col-lg-2 text-lg-right">
                                                <!-- Action Button -->
                                                <div class="rfq-action mt-3 mt-lg-0">
                                                    @if($hasQuoted)
                                                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="ps-btn ps-btn--sm ps-btn--outline ps-btn--fullwidth">
                                                            View Quote
                                                        </a>
                                                    @else
                                                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}#submit-quote-section" class="ps-btn ps-btn--sm ps-btn--fullwidth">
                                                            Submit Quote
                                                        </a>
                                                    @endif
                                                </div>

                                                <!-- Buyer Info -->
                                                <div class="buyer-preview mt-2 text-muted small">
                                                    <i class="icon-user"></i> {{ $rfq->company_name ?? 'Anonymous' }}
                                                </div>
                                            </div>
                                        </div>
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
                                <i class="icon-search" style="font-size: 64px; color: #ccc;"></i>
                            </div>
                            <h3>No RFQs Found</h3>
                            <p class="text-muted mb-4">
                                @if(request()->hasAny(['category', 'location', 'min_qty', 'expiring']))
                                    No RFQs match your current filters. Try adjusting your search criteria.
                                @else
                                    There are no active RFQs at the moment. Check back soon for new opportunities!
                                @endif
                            </p>
                            @if(request()->hasAny(['category', 'location', 'min_qty', 'expiring']))
                                <a href="{{ route('public.rfq.opportunities') }}" class="ps-btn ps-btn--outline">Clear Filters</a>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.rfq-opportunity-item .card {
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    transition: all 0.3s ease;
}
.rfq-opportunity-item .card:hover {
    border-color: #fcb800;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
}
.rfq-opportunity-item.quoted .card {
    background-color: #f8f9fa;
    border-color: #28a745;
}
.rfq-opportunity-item h5 a {
    color: #333;
    text-decoration: none;
}
.rfq-opportunity-item h5 a:hover {
    color: #fcb800;
}
.stat-box {
    padding: 10px;
    background: #f8f9fa;
    border-radius: 8px;
}
.filter-card .card-header {
    background: #f8f9fa;
}
.recommended-section .card {
    transition: all 0.3s ease;
}
.recommended-section .card:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}
</style>

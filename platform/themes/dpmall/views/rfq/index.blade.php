@php
    Theme::set('pageName', 'Request for Quotation');
    Theme::set('pageDescription', 'Browse all Request for Quotations');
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
                        {!! Theme::partial('rfq-dashboard-sidebar', ['active' => 'rfqs']) !!}
                    </div>

                    <!-- Filters -->
                    <div class="filter-card card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0">Filters</h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('public.rfq.index') }}" method="GET">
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
                                    <label class="small">Search</label>
                                    <input type="text" name="search" class="form-control form-control-sm" 
                                           value="{{ request('search') }}" placeholder="Search by title...">
                                </div>

                                <button type="submit" class="ps-btn ps-btn--sm ps-btn--fullwidth mt-3">Apply Filters</button>
                                @if(request()->hasAny(['category', 'search']))
                                    <a href="{{ route('public.rfq.index') }}" class="btn btn-link btn-sm btn-block">Clear</a>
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
                                <h2>Request for Quotations</h2>
                                <p class="text-muted mb-0">{{ $rfqs->total() }} RFQs found</p>
                            </div>
                        </div>
                    </div>

                    @if($rfqs->count() > 0)
                        <!-- All RFQs -->
                        <div class="rfq-opportunities-list">
                            @foreach($rfqs as $rfq)
                                <div class="rfq-opportunity-item card mb-3">
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-lg-9">
                                                <!-- RFQ Info -->
                                                <div class="rfq-header mb-2">
                                                    <div class="d-flex align-items-start">
                                                        <div class="flex-grow-1">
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
                                                </div>
                                            </div>

                                            <div class="col-lg-3 text-lg-right">
                                                <!-- Action Button -->
                                                <div class="rfq-action mt-3 mt-lg-0">
                                                    <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="ps-btn ps-btn--sm ps-btn--fullwidth">
                                                        View Details
                                                    </a>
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
                                There are no RFQs matching your criteria.
                            </p>
                            @if(request()->hasAny(['category', 'search']))
                                <a href="{{ route('public.rfq.index') }}" class="ps-btn ps-btn--outline">Clear Filters</a>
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
.rfq-opportunity-item h5 a {
    color: #333;
    text-decoration: none;
}
.rfq-opportunity-item h5 a:hover {
    color: #fcb800;
}
.filter-card .card-header {
    background: #f8f9fa;
}
</style>

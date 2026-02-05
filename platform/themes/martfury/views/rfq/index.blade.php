@php
    Theme::set('pageName', 'Request for Quotation');
    Theme::set('pageDescription', 'Browse all Request for Quotations');
    $customer = auth('customer')->user();
@endphp

<div class="ps-page--single">
    <div class="container">
        <div class="ps-section--custom py-5">
            <div class="row">
                <!-- Sidebar -->
                <div class="col-lg-3 col-md-4">
                    <div class="ps-account__sidebar">
                        {!! Theme::partial('rfq-dashboard-sidebar', ['active' => 'rfqs']) !!}
                    </div>

                    <!-- Filters -->
                    <div class="filter-card card mt-4 border-0">
                        <div class="card-header bg-light">
                            <h5 class="mb-0">Filters</h5>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('public.rfqs') }}" method="GET">
                                <div class="form-group mb-3">
                                    <label class="small fw-bold">Category</label>
                                    <select name="category" class="form-control form-control-sm">
                                        <option value="">All Categories</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}" {{ request('category') == $category->id ? 'selected' : '' }}>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group mb-3">
                                    <label class="small fw-bold">Search</label>
                                    <input type="text" name="search" class="form-control form-control-sm" 
                                           value="{{ request('search') }}" placeholder="Search by title...">
                                </div>

                                <button type="submit" class="ps-btn ps-btn--sm ps-btn--fullwidth">Apply Filters</button>
                                @if(request()->hasAny(['category', 'search']))
                                    <a href="{{ route('public.rfqs') }}" class="btn btn-link btn-sm btn-block mt-2">Clear</a>
                                @endif
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Main Content -->
                <div class="col-lg-9 col-md-8">
                    <!-- Welcome Section (if logged in) -->
                    @if($customer)
                        <div class="bb-customer-profile-wrapper mb-4">
                            <div class="bb-customer-profile">
                                <div class="row align-items-center">
                                    <div class="col-auto">
                                        <div class="bb-customer-profile-avatar">
                                            @if($customer->avatar_url)
                                                <img src="{{ RvMedia::getImageUrl($customer->avatar_url) }}" alt="{{ $customer->name }}" class="bb-customer-profile-avatar-img">
                                            @else
                                                <div class="bb-customer-profile-avatar-img bg-primary text-white d-flex align-items-center justify-content-center" style="width: 80px; height: 80px; border-radius: 50%; font-size: 2rem; font-weight: bold;">
                                                    {{ strtoupper(substr($customer->name, 0, 1)) }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="bb-customer-profile-info text-md-center text-start">
                                            <h2 class="h4 mb-2">
                                                Welcome back, <strong>{{ $customer->name }}</strong>!
                                            </h2>
                                            <p class="text-muted mb-0">
                                                Browse RFQs, create your own requests, or submit quotes to vendors.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Action Cards -->
                        <div class="row g-4 mb-4">
                            <div class="col-md-4">
                                <div class="card h-100 border-0 bg-primary bg-opacity-10">
                                    <div class="card-body text-center">
                                        <div class="bg-primary bg-opacity-20 rounded-circle p-3 d-inline-flex mb-3">
                                            <i class="icon-plus text-white" style="font-size: 1.5rem;"></i>
                                        </div>
                                        <h5 class="card-title h6 mb-2">Create RFQ</h5>
                                        <p class="card-text text-muted small mb-3">Post your request and get quotes from multiple vendors</p>
                                        <a href="{{ route('public.rfq.upload') }}" class="btn btn-primary btn-sm">
                                            Create RFQ
                                            <i class="icon-arrow-right ms-1"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card h-100 border-0 bg-success bg-opacity-10">
                                    <div class="card-body text-center">
                                        <div class="bg-success bg-opacity-20 rounded-circle p-3 d-inline-flex mb-3">
                                            <i class="icon-clipboard text-white" style="font-size: 1.5rem;"></i>
                                        </div>
                                        <h5 class="card-title h6 mb-2">My RFQs</h5>
                                        <p class="card-text text-muted small mb-3">Manage your RFQs and track quotes received</p>
                                        <a href="{{ route('public.rfq.my-rfqs') }}" class="btn btn-success btn-sm">
                                            View My RFQs
                                            <i class="icon-arrow-right ms-1"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            @if($customer->is_vendor ?? false)
                            <div class="col-md-4">
                                <div class="card h-100 border-0 bg-warning bg-opacity-10">
                                    <div class="card-body text-center">
                                        <div class="bg-warning bg-opacity-20 rounded-circle p-3 d-inline-flex mb-3">
                                            <i class="icon-search text-white" style="font-size: 1.5rem;"></i>
                                        </div>
                                        <h5 class="card-title h6 mb-2">Browse Opportunities</h5>
                                        <p class="card-text text-muted small mb-3">Find RFQs matching your products and submit quotes</p>
                                        <a href="{{ route('public.rfq.opportunities') }}" class="btn btn-warning btn-sm">
                                            Browse RFQs
                                            <i class="icon-arrow-right ms-1"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            @endif
                        </div>
                    @endif

                    <!-- RFQs Listing Section -->
                    <div class="ps-section__header mb-4">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <h2 class="h4 mb-2">Request for Quotations</h2>
                                <p class="text-muted mb-0">{{ $rfqs->total() }} RFQs found</p>
                            </div>
                        </div>
                    </div>

                    @if($rfqs->count() > 0)
                        <!-- All RFQs -->
                        <div class="rfq-opportunities-list">
                            @foreach($rfqs as $rfq)
                                <div class="rfq-opportunity-item card mb-3 border-0 shadow-sm">
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-lg-9">
                                                <!-- RFQ Info -->
                                                <div class="rfq-header mb-2">
                                                    <div class="d-flex align-items-start">
                                                        <div class="flex-grow-1">
                                                            <h5 class="mb-1">
                                                                <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="text-decoration-none">{{ $rfq->title }}</a>
                                                            </h5>
                                                            <div class="rfq-meta text-muted small">
                                                                <span class="me-3"><i class="icon-tag"></i> {{ $rfq->category?->name ?? 'General' }}</span>
                                                                <span class="me-3"><i class="icon-map-marker"></i> {{ $rfq->delivery_location ?? 'Bangladesh' }}</span>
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
                                                    <span class="badge bg-light text-dark me-1">{{ number_format($rfq->quantity) }} {{ $rfq->quantity_unit }}</span>
                                                    @if($rfq->target_price)
                                                        <span class="badge bg-light text-dark me-1">Target: ৳{{ number_format($rfq->target_price) }}</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="col-lg-3 text-lg-end">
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
                        <div class="card border-0 bg-info bg-opacity-10">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-12 col-md text-center text-md-start">
                                        <span class="bg-info bg-opacity-20 rounded-circle p-3 mb-3 mb-md-0 d-inline-block">
                                            <i class="icon-search text-white" style="font-size: 2rem;"></i>
                                        </span>
                                    </div>
                                    <div class="col-12 col-md text-center text-md-start">
                                        <h5 class="card-title h6 mb-1">No RFQs Found</h5>
                                        <p class="card-text text-muted small mb-3 mb-md-0">
                                            There are no RFQs matching your criteria.
                                        </p>
                                    </div>
                                    @if(request()->hasAny(['category', 'search']))
                                    <div class="col-12 col-md-auto">
                                        <a href="{{ route('public.rfqs') }}" class="btn btn-info w-100 w-md-auto">
                                            <i class="icon-close me-1"></i>
                                            Clear Filters
                                        </a>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.bb-customer-profile-wrapper {
    margin-bottom: 2rem;
}
.bb-customer-profile {
    background: #fff;
    border-radius: 8px;
    padding: 2rem;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}
.bb-customer-profile-avatar {
    position: relative;
    width: 80px;
    height: 80px;
}
.bb-customer-profile-avatar-img {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
}
.rfq-opportunity-item .card {
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    transition: all 0.3s ease;
}
.rfq-opportunity-item .card:hover {
    border-color: #fcb800;
    box-shadow: 0 4px 15px rgba(0,0,0,0.08);
    transform: translateY(-2px);
}
.rfq-opportunity-item h5 a {
    color: #333;
    text-decoration: none;
    font-weight: 600;
}
.rfq-opportunity-item h5 a:hover {
    color: #fcb800;
}
.filter-card .card-header {
    background: #f8f9fa;
    border-bottom: 1px solid #e5e5e5;
}
</style>

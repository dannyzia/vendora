@php
    Theme::set('pageName', 'Compare Quotes - ' . $rfq->title);
    Theme::set('pageDescription', 'Compare supplier quotes for your RFQ');
@endphp

<div class="ps-page--single">
    <div class="ps-breadcrumb">
        <div class="container">
            {!! Theme::breadcrumb()->render() !!}
        </div>
    </div>
    
    <div class="container">
        <div class="ps-section--custom py-5">
            <!-- Header -->
            <div class="ps-section__header mb-4">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="text-muted mb-2 d-inline-block">
                            <i class="icon-arrow-left"></i> Back to RFQ
                        </a>
                        <h1 class="mb-1">Compare Quotes</h1>
                        <p class="text-muted mb-0">{{ $rfq->title }} <span class="badge badge-secondary">{{ $rfq->reference_number }}</span></p>
                    </div>
                    <div class="col-md-4 text-md-right">
                        <a href="{{ route('public.rfq.export.comparison', $rfq->reference_number) }}" class="ps-btn ps-btn--outline">
                            <i class="icon-download"></i> Export to Excel
                        </a>
                    </div>
                </div>
            </div>

            @if($quotes->count() > 0)
                <!-- Summary Cards -->
                <div class="quote-summary-cards mb-4">
                    <div class="row">
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100">
                                <div class="card-body">
                                    <h3 class="mb-1 text-primary">{{ $quotes->count() }}</h3>
                                    <small class="text-muted">Total Quotes</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100">
                                <div class="card-body">
                                    <h3 class="mb-1 text-success">৳{{ number_format($quotes->min('total_price'), 2) }}</h3>
                                    <small class="text-muted">Lowest Quote</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100">
                                <div class="card-body">
                                    <h3 class="mb-1 text-warning">৳{{ number_format($quotes->avg('total_price'), 2) }}</h3>
                                    <small class="text-muted">Average Quote</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-sm-6 mb-3">
                            <div class="card text-center h-100">
                                <div class="card-body">
                                    <h3 class="mb-1 text-info">{{ $quotes->min('lead_time_days') ?? 'N/A' }}</h3>
                                    <small class="text-muted">Fastest Delivery (days)</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- AI Analysis (if available) -->
                @if($aiComparison)
                    <div class="ai-analysis-card mb-4">
                        <div class="card border-info">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="icon-magic-wand"></i> AI Analysis & Recommendation</h5>
                            </div>
                            <div class="card-body">
                                @if(isset($aiComparison['recommendation']))
                                    <p><strong>Recommendation:</strong> {{ $aiComparison['recommendation'] }}</p>
                                @endif
                                @if(isset($aiComparison['best_value']))
                                    <p><strong>Best Value:</strong> {{ $aiComparison['best_value'] }}</p>
                                @endif
                                @if(isset($aiComparison['notes']))
                                    <p class="mb-0 small text-muted">{{ $aiComparison['notes'] }}</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                <!-- Comparison Table -->
                <div class="comparison-table-wrapper">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Quote Comparison</h5>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary active" data-sort="price">Sort by Price</button>
                                <button type="button" class="btn btn-outline-secondary" data-sort="delivery">Sort by Delivery</button>
                                <button type="button" class="btn btn-outline-secondary" data-sort="total">Sort by Total</button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0" id="comparison-table">
                                    <thead class="thead-light">
                                        <tr>
                                            <th width="5%">#</th>
                                            <th width="15%">Supplier</th>
                                            <th width="12%">Unit Price</th>
                                            <th width="12%">Total Price</th>
                                            <th width="10%">Delivery</th>
                                            <th width="10%">Shipping</th>
                                            <th width="10%">Valid Until</th>
                                            <th width="10%">Status</th>
                                            <th width="16%">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $lowestPrice = $quotes->min('total_price');
                                            $fastestDelivery = $quotes->min('lead_time_days');
                                        @endphp
                                        @foreach($quotes as $index => $quote)
                                            <tr class="{{ $quote->total_price == $lowestPrice ? 'table-success' : '' }}"
                                                data-price="{{ $quote->total_price }}"
                                                data-delivery="{{ $quote->lead_time_days ?? 999 }}"
                                                data-total="{{ $quote->total_with_shipping }}">
                                                <td>{{ $index + 1 }}</td>
                                                <td>
                                                    <div class="supplier-info">
                                                        <strong>{{ $quote->store?->name ?? 'Unknown Supplier' }}</strong>
                                                        @if($quote->store?->is_verified)
                                                            <span class="badge badge-success badge-sm"><i class="icon-check"></i> Verified</span>
                                                        @endif
                                                        <br>
                                                        <small class="text-muted">
                                                            @if($quote->store?->average_rating)
                                                                <i class="icon-star text-warning"></i> {{ number_format($quote->store->average_rating, 1) }}
                                                            @endif
                                                        </small>
                                                    </div>
                                                </td>
                                                <td>
                                                    ৳{{ number_format($quote->unit_price, 2) }}
                                                    @if($quote->unit_price == $quotes->min('unit_price'))
                                                        <span class="badge badge-success badge-sm">Lowest</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <strong>৳{{ number_format($quote->total_price, 2) }}</strong>
                                                    @if($quote->total_price == $lowestPrice)
                                                        <span class="badge badge-success badge-sm">Best</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($quote->lead_time_days)
                                                        {{ $quote->lead_time_days }} days
                                                        @if($quote->lead_time_days == $fastestDelivery)
                                                            <span class="badge badge-info badge-sm">Fastest</span>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($quote->shipping_cost)
                                                        ৳{{ number_format($quote->shipping_cost, 2) }}
                                                        <br><small class="text-muted">{{ $quote->shipping_method ?? '' }}</small>
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($quote->valid_until)
                                                        {{ $quote->valid_until->format('M d') }}
                                                        @if($quote->valid_until->isPast())
                                                            <span class="badge badge-danger badge-sm">Expired</span>
                                                        @elseif($quote->valid_until->diffInDays() <= 3)
                                                            <span class="badge badge-warning badge-sm">{{ $quote->valid_until->diffInDays() }}d left</span>
                                                        @endif
                                                    @else
                                                        <span class="text-muted">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @switch($quote->status->getValue())
                                                        @case('shortlisted')
                                                            <span class="badge badge-primary">Shortlisted</span>
                                                            @break
                                                        @case('accepted')
                                                            <span class="badge badge-success">Awarded</span>
                                                            @break
                                                        @case('rejected')
                                                            <span class="badge badge-danger">Rejected</span>
                                                            @break
                                                        @default
                                                            <span class="badge badge-secondary">Pending</span>
                                                    @endswitch
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-info" 
                                                                data-toggle="modal" data-target="#quote-detail-{{ $quote->id }}"
                                                                title="View Details">
                                                            <i class="icon-eye"></i>
                                                        </button>
                                                        @if($quote->status->getValue() === 'submitted' || $quote->status->getValue() === 'pending')
                                                            <form action="{{ route('public.rfq.shortlist', [$rfq->reference_number, $quote->id]) }}" method="POST" class="d-inline">
                                                                @csrf
                                                                <button type="submit" class="btn btn-outline-primary" title="Shortlist">
                                                                    <i class="icon-star"></i>
                                                                </button>
                                                            </form>
                                                            <form action="{{ route('public.rfq.award', [$rfq->reference_number, $quote->id]) }}" method="POST" class="d-inline">
                                                                @csrf
                                                                <button type="submit" class="btn btn-outline-success" 
                                                                        onclick="return confirm('Award this RFQ to {{ $quote->store?->name }}?')"
                                                                        title="Award">
                                                                    <i class="icon-trophy"></i>
                                                                </button>
                                                            </form>
                                                            <form action="{{ route('public.rfq.reject-quote', [$rfq->reference_number, $quote->id]) }}" method="POST" class="d-inline">
                                                                @csrf
                                                                <button type="submit" class="btn btn-outline-danger" 
                                                                        onclick="return confirm('Reject this quote?')"
                                                                        title="Reject">
                                                                    <i class="icon-ban"></i>
                                                                </button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Line Item Comparison (if RFQ has items) -->
                @if($rfq->items->count() > 0)
                    <div class="line-item-comparison mt-5">
                        <h4 class="mb-4"><i class="icon-list"></i> Line Item Price Comparison</h4>
                        
                        @foreach($rfq->items as $item)
                            <div class="card mb-3">
                                <div class="card-header bg-light">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <strong>{{ $item->item_name }}</strong>
                                            @if($item->item_code)
                                                <span class="badge badge-secondary ml-2">{{ $item->item_code }}</span>
                                            @endif
                                        </div>
                                        <span>Required: {{ number_format($item->quantity, 2) }} {{ $item->unit }}</span>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Supplier</th>
                                                    <th>Unit Price</th>
                                                    <th>Qty Offered</th>
                                                    <th>Total</th>
                                                    <th>Brand</th>
                                                    <th>Lead Time</th>
                                                    <th>Warranty</th>
                                                    <th>MOQ</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @php
                                                    $itemQuotes = $item->quoteItems()->with('quote.store')->get();
                                                    $lowestItemPrice = $itemQuotes->min('unit_price');
                                                @endphp
                                                @forelse($itemQuotes as $quoteItem)
                                                    <tr class="{{ $quoteItem->unit_price == $lowestItemPrice ? 'table-success' : '' }}">
                                                        <td>{{ $quoteItem->quote?->store?->name ?? 'Unknown' }}</td>
                                                        <td>
                                                            ৳{{ number_format($quoteItem->unit_price, 2) }}
                                                            @if($quoteItem->unit_price == $lowestItemPrice)
                                                                <span class="badge badge-success badge-sm">Lowest</span>
                                                            @endif
                                                        </td>
                                                        <td>{{ number_format($quoteItem->quantity_offered, 2) }} {{ $quoteItem->unit }}</td>
                                                        <td><strong>৳{{ number_format($quoteItem->total_price, 2) }}</strong></td>
                                                        <td>{{ $quoteItem->brand_offered ?? '-' }}</td>
                                                        <td>{{ $quoteItem->lead_time_days ? $quoteItem->lead_time_days . ' days' : '-' }}</td>
                                                        <td>{{ $quoteItem->warranty ?? '-' }}</td>
                                                        <td>{{ $quoteItem->moq ?? '-' }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="8" class="text-center text-muted">No quotes for this item yet</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <!-- Quote Detail Modals -->
                @foreach($quotes as $quote)
                    <div class="modal fade" id="quote-detail-{{ $quote->id }}" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Quote Details - {{ $quote->store?->name }}</h5>
                                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                                </div>
                                <div class="modal-body">
                                    <div class="row mb-4">
                                        <div class="col-md-6">
                                            <h6>Supplier Information</h6>
                                            <p><strong>{{ $quote->store?->name }}</strong></p>
                                            <p class="small text-muted">{{ $quote->store?->description ?? 'No description' }}</p>
                                        </div>
                                        <div class="col-md-6">
                                            <h6>Quote Summary</h6>
                                            <ul class="list-unstyled">
                                                <li><strong>Unit Price:</strong> ৳{{ number_format($quote->unit_price, 2) }}</li>
                                                <li><strong>Total Price:</strong> ৳{{ number_format($quote->total_price, 2) }}</li>
                                                <li><strong>Shipping:</strong> ৳{{ number_format($quote->shipping_cost ?? 0, 2) }}</li>
                                                <li><strong>Grand Total:</strong> ৳{{ number_format($quote->total_with_shipping, 2) }}</li>
                                            </ul>
                                        </div>
                                    </div>
                                    
                                    @if($quote->notes)
                                        <div class="mb-4">
                                            <h6>Supplier Notes</h6>
                                            <p>{{ $quote->notes }}</p>
                                        </div>
                                    @endif

                                    @if($quote->quoteItems->count() > 0)
                                        <h6>Item Breakdown</h6>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered">
                                                <thead>
                                                    <tr>
                                                        <th>Item</th>
                                                        <th>Unit Price</th>
                                                        <th>Qty</th>
                                                        <th>Total</th>
                                                        <th>Brand</th>
                                                        <th>Notes</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($quote->quoteItems as $qi)
                                                        <tr>
                                                            <td>{{ $qi->rfqItem?->item_name }}</td>
                                                            <td>৳{{ number_format($qi->unit_price, 2) }}</td>
                                                            <td>{{ number_format($qi->quantity_offered, 2) }} {{ $qi->unit }}</td>
                                                            <td>৳{{ number_format($qi->total_price, 2) }}</td>
                                                            <td>{{ $qi->brand_offered ?? '-' }}</td>
                                                            <td>{{ $qi->notes ?? '-' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                                    @if($quote->status->getValue() === 'submitted' || $quote->status->getValue() === 'pending')
                                        <form action="{{ route('public.rfq.award', [$rfq->reference_number, $quote->id]) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-success">Award to This Supplier</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach

            @else
                <!-- No Quotes Yet -->
                <div class="empty-state text-center py-5">
                    <div class="empty-icon mb-4">
                        <i class="icon-clipboard" style="font-size: 64px; color: #ccc;"></i>
                    </div>
                    <h3>No Quotes Received Yet</h3>
                    <p class="text-muted mb-4">Suppliers haven't submitted quotes for this RFQ yet. Check back soon!</p>
                    <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="ps-btn">Back to RFQ</a>
                </div>
            @endif
        </div>
    </div>
</div>

<style>
.quote-summary-cards .card {
    border-radius: 8px;
}
.comparison-table-wrapper .card {
    border-radius: 8px;
}
.badge-sm {
    font-size: 0.7rem;
    padding: 2px 5px;
}
.table-success {
    background-color: rgba(40, 167, 69, 0.1) !important;
}
#comparison-table th,
#comparison-table td {
    vertical-align: middle;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Sort functionality
    document.querySelectorAll('[data-sort]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            document.querySelectorAll('[data-sort]').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            
            const sortBy = this.dataset.sort;
            const tbody = document.querySelector('#comparison-table tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            
            rows.sort(function(a, b) {
                const aVal = parseFloat(a.dataset[sortBy]) || 0;
                const bVal = parseFloat(b.dataset[sortBy]) || 0;
                return aVal - bVal;
            });
            
            rows.forEach(row => tbody.appendChild(row));
        });
    });
});
</script>

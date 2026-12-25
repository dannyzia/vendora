{{-- RFQ Dashboard Sidebar --}}
@php
    $customer = auth('customer')->user();
    $isVendor = $customer?->is_vendor ?? false;
@endphp

<div class="ps-widget--account-dashboard">
    <div class="ps-widget__header">
        <h4>RFQ Dashboard</h4>
    </div>
    <div class="ps-widget__content">
        <ul class="nav nav-pills nav-stacked">
            <!-- Buyer Section -->
            <li class="nav-header small text-muted mt-2 mb-2 px-3">BUYER</li>
            
            @if($customer)
                <li class="nav-item">
                    <a href="{{ route('public.rfq.upload') }}" class="nav-link {{ $active === 'create' ? 'active' : '' }}">
                        <i class="icon-plus"></i> Create RFQ
                    </a>
                </li>
            @else
                <li class="nav-item">
                    <a href="{{ route('customer.login') }}" class="nav-link">
                        <i class="icon-plus"></i> Create RFQ (Login Required)
                    </a>
                </li>
            @endif
            @if($customer)
                <li class="nav-item">
                    <a href="{{ route('public.rfq.my-rfqs') }}" class="nav-link {{ $active === 'my-rfqs' ? 'active' : '' }}">
                        <i class="icon-clipboard"></i> My RFQs
                        @if(isset($myRfqCount) && $myRfqCount > 0)
                            <span class="badge badge-primary float-right">{{ $myRfqCount }}</span>
                        @endif
                    </a>
                </li>
            @endif

            @if($isVendor)
                <!-- Supplier Section -->
                <li class="nav-header small text-muted mt-4 mb-2 px-3">SUPPLIER</li>
                
                <li class="nav-item">
                    <a href="{{ route('public.rfq.opportunities') }}" class="nav-link {{ $active === 'opportunities' ? 'active' : '' }}">
                        <i class="icon-search"></i> Browse RFQs
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('public.rfq.my-quotes') }}" class="nav-link {{ $active === 'my-quotes' ? 'active' : '' }}">
                        <i class="icon-paper-plane"></i> My Quotes
                        @if(isset($myQuoteCount) && $myQuoteCount > 0)
                            <span class="badge badge-success float-right">{{ $myQuoteCount }}</span>
                        @endif
                    </a>
                </li>
            @endif

            <!-- Resources -->
            <li class="nav-header small text-muted mt-4 mb-2 px-3">RESOURCES</li>
            
            <li class="nav-item">
                <a href="{{ route('public.rfq.template') }}" class="nav-link">
                    <i class="icon-download"></i> Download Template
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('public.rfqs') }}" class="nav-link {{ $active === 'browse' ? 'active' : '' }}">
                    <i class="icon-list"></i> All Public RFQs
                </a>
            </li>
        </ul>
    </div>
</div>

<style>
.ps-widget--account-dashboard {
    background: #fff;
    border: 1px solid #e5e5e5;
    border-radius: 8px;
    overflow: hidden;
}
.ps-widget--account-dashboard .ps-widget__header {
    background: #f8f9fa;
    padding: 15px 20px;
    border-bottom: 1px solid #e5e5e5;
}
.ps-widget--account-dashboard .ps-widget__header h4 {
    margin: 0;
    font-size: 1.1rem;
    padding-bottom: 0;
    line-height: 1.5;
    color: #000;
}
.ps-widget--account-dashboard .ps-widget__content {
    padding: 15px;
}
.ps-widget--account-dashboard .nav-link {
    color: #333;
    padding: 10px 15px;
    border-radius: 4px;
    display: flex;
    align-items: center;
    transition: all 0.2s ease;
}
.ps-widget--account-dashboard .nav-link:hover {
    background: #f8f9fa;
    color: #fcb800;
}
.ps-widget--account-dashboard .nav-link.active {
    background: #fcb800;
    color: #fff;
}
.ps-widget--account-dashboard .nav-link i {
    margin-right: 10px;
    width: 20px;
    text-align: center;
}
.ps-widget--account-dashboard .nav-header {
    font-weight: 600;
    text-transform: uppercase;
    font-size: 0.7rem;
    letter-spacing: 0.5px;
}
</style>

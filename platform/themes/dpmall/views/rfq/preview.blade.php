@php
    Theme::set('pageName', 'Preview RFQ Upload');
    Theme::set('pageDescription', 'Review your data before saving');
@endphp

<div class="ps-page--single">
    <div class="ps-breadcrumb">
        <div class="container">
            {!! Theme::breadcrumb()->render() !!}
        </div>
    </div>
    
    <div class="container">
        <div class="ps-section--custom">
            <div class="ps-section__header">
                <h1>Preview RFQ Data</h1>
                <p class="text-muted">Review the imported data before saving. Showing first {{ count($rows) }} rows.</p>
            </div>

            <!-- Summary Card -->
            <div class="ps-block--rfq-summary mb-4">
                <div class="row">
                    <div class="col-md-3">
                        <div class="ps-block--stat">
                            <span class="ps-block__title">Company</span>
                            <span class="ps-block__value">{{ $formData['company_name'] }}</span>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="ps-block--stat">
                            <span class="ps-block__title">Category</span>
                            <span class="ps-block__value">{{ $category->name ?? 'N/A' }}</span>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="ps-block--stat">
                            <span class="ps-block__title">Total Items</span>
                            <span class="ps-block__value">{{ $statistics['valid_rows'] }}</span>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="ps-block--stat">
                            <span class="ps-block__title">Total Quantity</span>
                            <span class="ps-block__value">{{ number_format($statistics['total_quantity']) }}</span>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="ps-block--stat">
                            <span class="ps-block__title">Est. Value</span>
                            <span class="ps-block__value">৳{{ number_format($statistics['estimated_value']) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            @if(!empty($validation['warnings']))
                <div class="alert alert-warning">
                    <strong>Warnings:</strong>
                    <ul class="mb-0 mt-2">
                        @foreach($validation['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Column Mapping Info -->
            <div class="alert alert-info mb-4">
                <strong>Column Mapping:</strong>
                <div class="row mt-2">
                    @foreach($columnMapping as $field => $column)
                        @if($column)
                            <div class="col-md-3 col-6">
                                <small><strong>{{ $field }}:</strong> {{ $column }}</small>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>

            <!-- Preview Table -->
            <div class="ps-table--rfq-preview table-responsive mb-4">
                <table class="table table-bordered table-hover">
                    <thead class="thead-light">
                        <tr>
                            <th>#</th>
                            <th>Item Code</th>
                            <th>Item Name</th>
                            <th>Description</th>
                            <th>Quantity</th>
                            <th>Unit</th>
                            <th>Est. Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $index => $row)
                            @php
                                $isEmpty = empty(trim($row['item_name'] ?? $row['name'] ?? '')) && 
                                           empty(trim($row['quantity'] ?? $row['qty'] ?? ''));
                            @endphp
                            <tr class="{{ $isEmpty ? 'table-secondary' : '' }}">
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $row['item_code'] ?? $row['code'] ?? '-' }}</td>
                                <td class="font-weight-bold">
                                    {{ $row['item_name'] ?? $row['name'] ?? $row['product_name'] ?? '-' }}
                                    @if($isEmpty)
                                        <span class="badge badge-warning">Empty Row</span>
                                    @endif
                                </td>
                                <td>{{ Str::limit($row['description'] ?? $row['desc'] ?? '-', 50) }}</td>
                                <td>{{ $row['quantity'] ?? $row['qty'] ?? '-' }}</td>
                                <td>{{ $row['unit'] ?? 'pcs' }}</td>
                                <td>{{ isset($row['estimated_price']) || isset($row['price']) 
                                       ? '৳' . number_format($row['estimated_price'] ?? $row['price'], 2) 
                                       : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">
                                    No data found in the file
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($statistics['total_rows'] > 100)
                <div class="alert alert-info">
                    <strong>Note:</strong> Only showing first 100 rows for preview. 
                    All {{ $statistics['total_rows'] }} rows will be imported.
                </div>
            @endif

            <!-- RFQ Details Summary -->
            <div class="ps-block--rfq-details mb-4">
                <h5 class="mb-3">RFQ Details</h5>
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr>
                                <td class="font-weight-bold">Title:</td>
                                <td>{{ $formData['title'] }}</td>
                            </tr>
                            <tr>
                                <td class="font-weight-bold">Contact Person:</td>
                                <td>{{ $formData['contact_person'] ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="font-weight-bold">Contact Email:</td>
                                <td>{{ $formData['contact_email'] ?? 'N/A' }}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr>
                                <td class="font-weight-bold">Contact Phone:</td>
                                <td>{{ $formData['contact_phone'] ?? 'N/A' }}</td>
                            </tr>
                            <tr>
                                <td class="font-weight-bold">Deadline:</td>
                                <td>{{ $formData['required_by'] ?? 'No deadline' }}</td>
                            </tr>
                            <tr>
                                <td class="font-weight-bold">Target Budget:</td>
                                <td>{{ $formData['target_price'] ? '৳' . number_format($formData['target_price']) : 'Not specified' }}</td>
                            </tr>
                        </table>
                    </div>
                </div>
                @if(!empty($formData['description']))
                    <div class="mt-2">
                        <strong>Description:</strong>
                        <p class="text-muted mb-0">{{ $formData['description'] }}</p>
                    </div>
                @endif
            </div>

            <!-- Action Buttons -->
            <div class="ps-form__actions d-flex justify-content-between">
                <a href="{{ route('public.rfq.upload') }}" class="ps-btn ps-btn--gray">
                    <i class="icon-arrow-left"></i> Back to Upload
                </a>
                
                <form action="{{ route('public.rfq.store.excel') }}" method="POST">
                    @csrf
                    <button type="submit" class="ps-btn ps-btn--success">
                        <i class="icon-check"></i> Confirm & Save RFQ
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
.ps-block--rfq-summary {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 20px;
}
.ps-block--stat {
    text-align: center;
}
.ps-block--stat .ps-block__title {
    display: block;
    font-size: 12px;
    color: #666;
    text-transform: uppercase;
}
.ps-block--stat .ps-block__value {
    display: block;
    font-size: 18px;
    font-weight: 600;
    color: #333;
}
.ps-table--rfq-preview {
    max-height: 500px;
    overflow-y: auto;
}
.ps-table--rfq-preview thead {
    position: sticky;
    top: 0;
    z-index: 1;
}
</style>

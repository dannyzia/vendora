@php
    Theme::set('pageName', 'Edit RFQ - ' . $rfq->title);
@endphp

<div class="ps-page--single">
    <div class="ps-breadcrumb">
        <div class="container">
            {!! Theme::breadcrumb()->render() !!}
        </div>
    </div>

    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2>Edit RFQ</h2>
                        <p class="text-muted mb-0">RFQ ID: {{ $rfq->reference_number }}</p>
                    </div>
                    <span class="badge bg-{{ $rfq->status->value === 'draft' ? 'warning' : 'success' }} fs-6">
                        {{ ucfirst($rfq->status->value) }}
                    </span>
                </div>

                <form action="{{ route('public.rfq.update', $rfq->reference_number) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <!-- Basic Information -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="icon-info"></i> Basic Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label">RFQ Title <span class="text-danger">*</span></label>
                                    <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" 
                                           value="{{ old('title', $rfq->title) }}" required>
                                    @error('title')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Category <span class="text-danger">*</span></label>
                                    <select name="category_id" class="form-control @error('category_id') is-invalid @enderror" required>
                                        <option value="">Select Category</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}" {{ old('category_id', $rfq->category_id) == $category->id ? 'selected' : '' }}>
                                                {{ $category->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('category_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Quantity <span class="text-danger">*</span></label>
                                    <input type="number" name="quantity" class="form-control" 
                                           value="{{ old('quantity', $rfq->quantity) }}" min="1" required>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Unit <span class="text-danger">*</span></label>
                                    <select name="quantity_unit" class="form-control" required>
                                        @foreach(['pieces', 'sets', 'cartons', 'kg', 'tons', 'meters', 'sqm', 'liters'] as $unit)
                                            <option value="{{ $unit }}" {{ old('quantity_unit', $rfq->quantity_unit) == $unit ? 'selected' : '' }}>
                                                {{ ucfirst($unit) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Description</label>
                                    <textarea name="description" class="form-control" rows="4">{{ old('description', $rfq->description) }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Line Items -->
                    @if($rfq->items->count())
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="icon-list"></i> Items ({{ $rfq->items->count() }})</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead class="bg-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Item</th>
                                                <th>Qty</th>
                                                <th>Status</th>
                                                <th>AI Corrected</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($rfq->items as $index => $item)
                                                <tr>
                                                    <td>{{ $index + 1 }}</td>
                                                    <td>
                                                        <strong>{{ $item->item_name }}</strong>
                                                        @if($item->item_code)
                                                            <br><small class="text-muted">{{ $item->item_code }}</small>
                                                        @endif
                                                    </td>
                                                    <td>{{ number_format($item->quantity) }} {{ $item->unit }}</td>
                                                    <td>
                                                        <span class="badge bg-{{ $item->status_badge_class }}">
                                                            {{ ucfirst($item->status) }}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        @if($item->ai_corrected)
                                                            <span class="badge bg-info">
                                                                <i class="icon-magic-wand"></i> AI Fixed
                                                            </span>
                                                        @else
                                                            <span class="text-muted">-</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Delivery & Budget -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-white">
                            <h5 class="mb-0"><i class="icon-rocket"></i> Delivery & Budget</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Delivery Location</label>
                                    <input type="text" name="delivery_location" class="form-control" 
                                           value="{{ old('delivery_location', $rfq->delivery_location) }}">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Required By</label>
                                    <input type="date" name="required_by" class="form-control" 
                                           value="{{ old('required_by', $rfq->required_by?->format('Y-m-d')) }}"
                                           min="{{ date('Y-m-d', strtotime('+1 day')) }}">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Target Budget (৳)</label>
                                    <input type="number" name="target_price" class="form-control" 
                                           value="{{ old('target_price', $rfq->target_price) }}"
                                           min="0" step="0.01">
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Shipping Terms</label>
                                    <select name="shipping_terms" class="form-control">
                                        <option value="">Select...</option>
                                        @foreach(['FOB', 'CIF', 'EXW', 'DDP'] as $term)
                                            <option value="{{ $term }}" {{ old('shipping_terms', $rfq->shipping_terms) == $term ? 'selected' : '' }}>
                                                {{ $term }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">Specifications / Notes</label>
                                    <textarea name="specifications" class="form-control" rows="3">{{ old('specifications', $rfq->specifications) }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submit -->
                    <div class="d-flex justify-content-between">
                        <a href="{{ route('public.rfq.show', $rfq->reference_number) }}" class="ps-btn ps-btn--outline">
                            <i class="icon-arrow-left"></i> Back
                        </a>
                        <div>
                            <button type="submit" name="action" value="save" class="ps-btn ps-btn--outline me-2">
                                <i class="icon-save"></i> Save Changes
                            </button>
                            @if($rfq->status->value === 'draft')
                                <button type="submit" name="action" value="publish" class="ps-btn ps-btn--success">
                                    <i class="icon-paper-plane"></i> Publish RFQ
                                </button>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@php
    Theme::set('pageName', 'Upload RFQ');
    Theme::set('pageDescription', 'Upload your requirements via Excel or CSV');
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
                <h1>Upload RFQ</h1>
                <p class="text-muted">Upload an Excel or CSV file containing your requirement items</p>
            </div>

            <!-- Download Template Banner -->
            <div class="alert alert-info mb-4">
                <div class="d-flex align-items-start">
                    <i class="icon-download mr-3" style="font-size: 24px;"></i>
                    <div>
                        <h5 class="mb-1">First time uploading?</h5>
                        <p class="mb-2 small">Download our template to ensure your file has the correct format.</p>
                        <a href="{{ route('public.rfq.template') }}" class="ps-btn ps-btn--sm">
                            <i class="icon-download"></i> Download Excel Template
                        </a>
                    </div>
                </div>
            </div>

            <!-- Upload Form -->
            <form action="{{ route('public.rfq.preview') }}" method="POST" enctype="multipart/form-data" class="ps-form--rfq-upload">
                @csrf

                <div class="row">
                    <div class="col-lg-8">
                        <!-- Company Information -->
                        <div class="ps-form__group mb-4">
                            <h4 class="mb-3"><i class="icon-building"></i> Company Information</h4>
                            
                            <div class="form-group">
                                <label>Company Name <span class="text-danger">*</span></label>
                                <input type="text" name="company_name" value="{{ old('company_name') }}" 
                                       class="form-control @error('company_name') is-invalid @enderror" required>
                                @error('company_name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Contact Person</label>
                                        <input type="text" name="contact_person" value="{{ old('contact_person') }}" 
                                               class="form-control">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Contact Email</label>
                                        <input type="email" name="contact_email" value="{{ old('contact_email') }}" 
                                               class="form-control">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label>Contact Phone</label>
                                        <input type="text" name="contact_phone" value="{{ old('contact_phone') }}" 
                                               class="form-control">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- RFQ Details -->
                        <div class="ps-form__group mb-4">
                            <h4 class="mb-3"><i class="icon-clipboard"></i> RFQ Details</h4>
                            
                            <div class="form-group">
                                <label>RFQ Title <span class="text-danger">*</span></label>
                                <input type="text" name="title" value="{{ old('title') }}" 
                                       class="form-control @error('title') is-invalid @enderror" 
                                       placeholder="e.g., Office Furniture - 50 Desks & Chairs" required>
                                @error('title')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Category <span class="text-danger">*</span></label>
                                        <select name="category_id" class="form-control @error('category_id') is-invalid @enderror" required>
                                            <option value="">Select Category</option>
                                            @foreach($categories as $category)
                                                <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>
                                                    {{ $category->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('category_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Deadline</label>
                                        <input type="date" name="required_by" value="{{ old('required_by') }}" 
                                               min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                                               class="form-control">
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Target Budget (৳)</label>
                                        <input type="number" name="target_price" value="{{ old('target_price') }}" 
                                               step="0.01" min="0" class="form-control"
                                               placeholder="Optional">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Delivery Location</label>
                                        <input type="text" name="delivery_location" value="{{ old('delivery_location') }}" 
                                               class="form-control" placeholder="City, Area">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Description / Notes</label>
                                <textarea name="description" rows="3" class="form-control"
                                          placeholder="Additional information about your requirements...">{{ old('description') }}</textarea>
                            </div>
                        </div>

                        <!-- File Upload -->
                        <div class="ps-form__group mb-4">
                            <h4 class="mb-3"><i class="icon-upload"></i> Upload File</h4>
                            
                            <div class="rfq-file-upload @error('file') is-invalid @enderror">
                                <input type="file" name="file" id="rfq-file" accept=".xlsx,.xls,.csv" required
                                       class="d-none" onchange="displayFileName(this)">
                                <label for="rfq-file" class="rfq-file-upload__box">
                                    <div class="rfq-file-upload__icon">
                                        <i class="icon-file-spreadsheet" style="font-size: 48px; color: #217346;"></i>
                                    </div>
                                    <div class="rfq-file-upload__text">
                                        <p class="mb-1"><strong>Click to upload</strong> or drag and drop</p>
                                        <p class="small text-muted mb-0">XLSX, XLS, CSV (Max 10MB)</p>
                                    </div>
                                </label>
                                <p id="file-name" class="text-center mt-2 text-success font-weight-bold"></p>
                            </div>
                            
                            @error('file')
                                <div class="text-danger mt-2">{{ $message }}</div>
                            @enderror
                        </div>

                        @if($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <!-- Actions -->
                        <div class="ps-form__actions d-flex justify-content-between">
                            <a href="{{ route('public.rfq.index') }}" class="ps-btn ps-btn--gray">
                                <i class="icon-arrow-left"></i> Back to RFQs
                            </a>
                            <button type="submit" class="ps-btn">
                                Preview & Continue <i class="icon-arrow-right"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- Help Sidebar -->
                        <div class="ps-widget ps-widget--sidebar">
                            <div class="ps-widget__header">
                                <h4>Required Columns</h4>
                            </div>
                            <div class="ps-widget__content">
                                <ul class="ps-list--check">
                                    <li><strong>item_name</strong> - Name of item (required)</li>
                                    <li><strong>quantity</strong> - Quantity needed (required)</li>
                                    <li><strong>item_code</strong> - Your product code</li>
                                    <li><strong>description</strong> - Item description</li>
                                    <li><strong>unit</strong> - Unit (pcs, kg, etc.)</li>
                                    <li><strong>estimated_price</strong> - Expected price</li>
                                    <li><strong>specifications</strong> - Technical specs</li>
                                </ul>
                            </div>
                        </div>

                        <div class="ps-widget ps-widget--sidebar mt-4">
                            <div class="ps-widget__header">
                                <h4>How It Works</h4>
                            </div>
                            <div class="ps-widget__content">
                                <div class="ps-timeline">
                                    <div class="ps-timeline__item">
                                        <span class="ps-timeline__number">1</span>
                                        <div>
                                            <strong>Upload File</strong>
                                            <p class="small text-muted mb-0">Upload your Excel or CSV file</p>
                                        </div>
                                    </div>
                                    <div class="ps-timeline__item">
                                        <span class="ps-timeline__number">2</span>
                                        <div>
                                            <strong>Preview & Edit</strong>
                                            <p class="small text-muted mb-0">Review imported data</p>
                                        </div>
                                    </div>
                                    <div class="ps-timeline__item">
                                        <span class="ps-timeline__number">3</span>
                                        <div>
                                            <strong>AI Enhancement</strong>
                                            <p class="small text-muted mb-0">AI generates custom form</p>
                                        </div>
                                    </div>
                                    <div class="ps-timeline__item">
                                        <span class="ps-timeline__number">4</span>
                                        <div>
                                            <strong>Publish & Get Quotes</strong>
                                            <p class="small text-muted mb-0">Vendors submit quotes</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.rfq-file-upload__box {
    border: 2px dashed #ddd;
    border-radius: 8px;
    padding: 40px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
    background: #fafafa;
}
.rfq-file-upload__box:hover {
    border-color: #fcb800;
    background: #fffbf0;
}
.rfq-file-upload.is-invalid .rfq-file-upload__box {
    border-color: #dc3545;
}
.ps-timeline__item {
    display: flex;
    gap: 12px;
    margin-bottom: 16px;
}
.ps-timeline__number {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #fcb800;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    flex-shrink: 0;
}
</style>

<script>
function displayFileName(input) {
    const fileName = input.files[0]?.name;
    const fileNameDisplay = document.getElementById('file-name');
    if (fileName) {
        fileNameDisplay.textContent = '✓ Selected: ' + fileName;
    }
}
</script>

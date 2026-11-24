@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" data-bs-toggle="tab" href="#url-import">
                                <i class="ti ti-link"></i> Import from URL
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-bs-toggle="tab" href="#manual-import">
                                <i class="ti ti-clipboard"></i> Manual Import (Paste Data)
                            </a>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content">
                        <!-- URL Import Tab -->
                        <div class="tab-pane fade show active" id="url-import">
                            <form id="import-form" action="{{ route('ali-express-importer.import-single') }}" method="POST">
                                @csrf
                        <div class="mb-3">
                            <label for="url" class="form-label required">
                                {{ trans('plugins/ali-express-importer::ali-express-importer.url') }}
                            </label>
                            <input
                                type="url"
                                class="form-control"
                                id="url"
                                name="url"
                                placeholder="{{ trans('plugins/ali-express-importer::ali-express-importer.url_placeholder') }}"
                                required
                            />
                            <small class="form-text text-muted">
                                {{ trans('plugins/ali-express-importer::ali-express-importer.url_placeholder') }}
                            </small>
                        </div>

                        <div class="mb-3">
                            <label for="category_id" class="form-label required">
                                {{ trans('plugins/ali-express-importer::ali-express-importer.category') }}
                            </label>
                            <select class="form-control" id="category_id" name="category_id" required>
                                <option value="">{{ trans('plugins/ali-express-importer::ali-express-importer.category_placeholder') }}</option>
                                @foreach($categories as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="import_variants"
                                    name="import_variants"
                                    value="1"
                                    checked
                                />
                                <label class="form-check-label" for="import_variants">
                                    {{ trans('plugins/ali-express-importer::ali-express-importer.import_variants') }}
                                </label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="import_description"
                                    name="import_description"
                                    value="1"
                                    checked
                                />
                                <label class="form-check-label" for="import_description">
                                    {{ trans('plugins/ali-express-importer::ali-express-importer.import_description') }}
                                </label>
                            </div>
                        </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-secondary" id="preview-btn">
                                        <i class="icon-eye"></i>
                                        {{ trans('plugins/ali-express-importer::ali-express-importer.preview_button') }}
                                    </button>
                                    <button type="submit" class="btn btn-primary" id="import-btn">
                                        <i class="icon-cloud-download"></i>
                                        {{ trans('plugins/ali-express-importer::ali-express-importer.import_button') }}
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Manual Import Tab -->
                        <div class="tab-pane fade" id="manual-import">
                            <div class="alert alert-info">
                                <h6><i class="ti ti-info-circle"></i> Manually enter product details:</h6>
                                <p class="mb-0">Simply copy and paste the product information from AliExpress into the fields below.</p>
                            </div>

                            <form id="manual-import-form">
                                @csrf
                                <div class="mb-3">
                                    <label for="manual_title" class="form-label required">Product Title</label>
                                    <input type="text" class="form-control" id="manual_title" name="title" required placeholder="Enter product title">
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="manual_price" class="form-label required">Price</label>
                                        <input type="number" step="0.01" class="form-control" id="manual_price" name="price" required placeholder="0.00">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="manual_sale_price" class="form-label">Sale Price (Optional)</label>
                                        <input type="number" step="0.01" class="form-control" id="manual_sale_price" name="sale_price" placeholder="0.00">
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="manual_sku" class="form-label">SKU (Optional)</label>
                                    <input type="text" class="form-control" id="manual_sku" name="sku" placeholder="Product SKU">
                                </div>

                                <div class="mb-3">
                                    <label for="manual_description" class="form-label">Description</label>
                                    <textarea class="form-control" id="manual_description" name="description" rows="4" placeholder="Product description"></textarea>
                                </div>

                                <div class="mb-3">
                                    <label for="manual_images" class="form-label">Image URLs (one per line)</label>
                                    <textarea class="form-control font-monospace" id="manual_images" name="images" rows="5" placeholder="https://example.com/image1.jpg
https://example.com/image2.jpg
https://example.com/image3.jpg"></textarea>
                                    <small class="text-muted">Paste image URLs, one per line. First image will be the main product image.</small>
                                </div>

                                <div class="mb-3">
                                    <label for="manual_category_id" class="form-label required">
                                        {{ trans('plugins/ali-express-importer::ali-express-importer.category') }}
                                    </label>
                                    <select class="form-control" id="manual_category_id" name="category_id" required>
                                        <option value="">{{ trans('plugins/ali-express-importer::ali-express-importer.category_placeholder') }}</option>
                                        @foreach($categories as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <button type="submit" class="btn btn-primary" id="manual-import-btn">
                                    <i class="ti ti-upload"></i> Import Product
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Preview Section -->
            <div class="card mt-3" id="preview-section" style="display: none;">
                <div class="card-header">
                    <h4 class="card-title">
                        {{ trans('plugins/ali-express-importer::ali-express-importer.preview_title') }}
                    </h4>
                </div>
                <div class="card-body" id="preview-content">
                    <!-- Preview content will be loaded here -->
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h4 class="card-title">
                        <i class="icon-clock"></i>
                        {{ trans('plugins/ali-express-importer::ali-express-importer.recent_imports') }}
                    </h4>
                </div>
                <div class="card-body">
                    @if($recentImports->count() > 0)
                        <div class="list-group">
                            @foreach($recentImports as $log)
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="flex-grow-1">
                                            @if($log->product)
                                                <a href="{{ route('products.edit', $log->product_id) }}">
                                                    {{ $log->product->name }}
                                                </a>
                                            @else
                                                <span class="text-muted">{{ Str::limit($log->url, 50) }}</span>
                                            @endif
                                            <br>
                                            <small class="text-muted">{{ $log->created_at->diffForHumans() }}</small>
                                        </div>
                                        <div>
                                            @if($log->status === 'success')
                                                <span class="badge bg-success">{{ trans('plugins/ali-express-importer::ali-express-importer.status_success') }}</span>
                                            @elseif($log->status === 'failed')
                                                <span class="badge bg-danger">{{ trans('plugins/ali-express-importer::ali-express-importer.status_failed') }}</span>
                                            @else
                                                <span class="badge bg-warning">{{ trans('plugins/ali-express-importer::ali-express-importer.status_skipped') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="text-center mt-3">
                            <a href="{{ route('ali-express-importer.logs') }}" class="btn btn-sm btn-outline-primary">
                                View All Logs
                            </a>
                        </div>
                    @else
                        <p class="text-muted text-center">
                            {{ trans('plugins/ali-express-importer::ali-express-importer.no_imports') }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection

@push('footer')
    <script>
        $(document).ready(function() {
            // Manual import functionality
            $('#manual-import-form').on('submit', function(e) {
                e.preventDefault();
                
                const formData = {
                    title: $('#manual_title').val(),
                    price: $('#manual_price').val(),
                    sale_price: $('#manual_sale_price').val() || null,
                    sku: $('#manual_sku').val() || null,
                    description: $('#manual_description').val() || '',
                    images: $('#manual_images').val().split('\n').filter(url => url.trim()),
                    category_id: $('#manual_category_id').val()
                };
                
                if (!formData.category_id) {
                    Botble.showError('Please select a category');
                    return;
                }
                
                const $button = $('#manual-import-btn');
                
                $httpClient
                    .make()
                    .withButtonLoading($button)
                    .post('{{ route('ali-express-importer.import-manual') }}', formData)
                    .then(({ message }) => {
                        Botble.showSuccess(message);
                        $('#manual-import-form')[0].reset();
                        
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    })
                    .catch(error => {
                        Botble.showError(error.message || 'Failed to import product');
                    });
            });

            // Preview functionality
            $('#preview-btn').on('click', function(e) {
                e.preventDefault();
                const url = $('#url').val();

                if (!url) {
                    Botble.showError('Please enter a product URL');
                    return;
                }

                const $button = $(this);

                $httpClient
                    .make()
                    .withButtonLoading($button)
                    .post('{{ route('ali-express-importer.preview') }}', { url: url })
                    .then(({ data }) => {
                        $('#preview-section').show();
                        $('#preview-content').html(`
                            <h5>${data.title || 'N/A'}</h5>
                            <p><strong>Price:</strong> $${data.price || '0'}</p>
                            <p><strong>Images:</strong> ${data.images?.length || 0}</p>
                            <p><strong>Product ID:</strong> ${data.productId || 'N/A'}</p>
                            ${data.images && data.images.length > 0 ? `
                                <div class="row">
                                    ${data.images.slice(0, 4).map(img => `
                                        <div class="col-3">
                                            <img src="${img}" class="img-fluid rounded">
                                        </div>
                                    `).join('')}
                                </div>
                            ` : ''}
                        `);
                    })
                    .catch(error => {
                        Botble.showError(error.message || 'Failed to preview product');
                    });
            });

            // Import functionality
            $('#import-form').on('submit', function(e) {
                e.preventDefault();
                const formData = $(this).serialize();
                const $button = $('#import-btn');

                $httpClient
                    .make()
                    .withButtonLoading($button)
                    .post($(this).attr('action'), formData)
                    .then(({ data, message }) => {
                        Botble.showSuccess(message);
                        $(this)[0].reset();
                        $('#preview-section').hide();
                        
                        // Reload page to show new import in recent imports
                        setTimeout(() => {
                            window.location.reload();
                        }, 1500);
                    })
                    .catch(error => {
                        Botble.showError(error.message || 'Failed to import product');
                    });
            });
        });
    </script>
@endpush

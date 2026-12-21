<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"/>
    <meta http-equiv="X-UA-Compatible" content="ie=edge"/>
    <title>{{ trans('plugins/invoice-payment::invoice-payment.payment_page') }} - {{ $invoice->invoice_number }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@latest/dist/css/tabler.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
</head>
<body>
    <div class="page">
        <div class="page-wrapper">
            <!-- Page body -->
            <div class="page-body">
                <div class="container-xl">
                    <div class="row">
                        <!-- Content -->
                        <div class="col-12 col-md-9 col-lg-10">
                            <div class="row row-deck row-cards"> 
                                <div class="container-xl">
                                    <div class="row justify-content-center">
                                        <div class="col-12 col-md-10 col-lg-8">
                                            <div class="card">
                                                <div class="card-header bg-primary text-white">
                                                    <h3 class="card-title text-white mb-0">
                                                        <i class="ti ti-credit-card me-2"></i>
                                                        {{ trans('plugins/invoice-payment::invoice-payment.secure_payment') }}
                                                    </h3>
                                                    <div class="card-subtitle text-white-50 mt-1">
                                                        {{ trans('plugins/invoice-payment::invoice-payment.complete_payment') }}
                                                    </div>
                                                </div>
                                                <div class="card-body">
                                                    <!-- Şirket Bilgileri -->
                                                    @if($companyInfo && ($companyInfo->company_name || $companyInfo->company_address || $companyInfo->company_phone || $companyInfo->company_email))
                                                    <div class="row mb-4">
                                                        <div class="col-md-12">
                                                            <div class="card bg-light border-primary">
                                                                <div class="card-header bg-primary text-white">
                                                                    <h4 class="card-title mb-0 text-white">
                                                                        <i class="ti ti-building me-2"></i>
                                                                        {{ trans('plugins/invoice-payment::invoice-payment.company_information') }}
                                                                    </h4>
                                                                </div>
                                                                <div class="card-body">
                                                                    <div class="row align-items-center">
                                                                        <div class="col-md-8">
                                                                            @if($companyInfo->company_name)
                                                                                <h5 class="mb-2 text-primary">{{ $companyInfo->company_name }}</h5>
                                                                            @endif
                                                                            
                                                                            @if($companyInfo->company_address)
                                                                                <div class="mb-2">
                                                                                    <i class="ti ti-map-pin me-1 text-muted"></i>
                                                                                    {!! nl2br(e($companyInfo->company_address)) !!}
                                                                                </div>
                                                                            @endif
                                                                            
                                                                            <div class="row">
                                                                                <div class="col-md-6">
                                                                                    @if($companyInfo->company_phone)
                                                                                        <div class="mb-1">
                                                                                            <i class="ti ti-phone me-1 text-muted"></i>
                                                                                            <strong>{{ trans('plugins/invoice-payment::invoice-payment.phone') }}:</strong> {{ $companyInfo->company_phone }}
                                                                                        </div>
                                                                                    @endif
                                                                                    @if($companyInfo->company_email)
                                                                                        <div class="mb-1">
                                                                                            <i class="ti ti-mail me-1 text-muted"></i>
                                                                                            <strong>{{ trans('plugins/invoice-payment::invoice-payment.email') }}:</strong> {{ $companyInfo->company_email }}
                                                                                        </div>
                                                                                    @endif
                                                                                    @if($companyInfo->company_website)
                                                                                        <div class="mb-1">
                                                                                            <i class="ti ti-world me-1 text-muted"></i>
                                                                                            <strong>{{ trans('plugins/invoice-payment::invoice-payment.website') }}:</strong> {{ $companyInfo->company_website }}
                                                                                        </div>
                                                                                    @endif
                                                                                </div>
                                                                                <div class="col-md-6">
                                                                                    @if($companyInfo->tax_office)
                                                                                        <div class="mb-1">
                                                                                            <i class="ti ti-building-bank me-1 text-muted"></i>
                                                                                            <strong>{{ trans('plugins/invoice-payment::invoice-payment.tax_office') }}:</strong> {{ $companyInfo->tax_office }}
                                                                                        </div>
                                                                                    @endif
                                                                                    @if($companyInfo->tax_number)
                                                                                        <div class="mb-1">
                                                                                            <i class="ti ti-hash me-1 text-muted"></i>
                                                                                            <strong>{{ trans('plugins/invoice-payment::invoice-payment.tax_number') }}:</strong> {{ $companyInfo->tax_number }}
                                                                                        </div>
                                                                                    @endif
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-md-4 text-end">
                                                                            @if($companyInfo->company_logo)
                                                                                @php
                                                                                    $logoUrl = $companyInfo->company_logo;
                                                                                    if (class_exists('\Botble\Media\Facades\RvMedia')) {
                                                                                        $logoUrl = \Botble\Media\Facades\RvMedia::getImageUrl($companyInfo->company_logo);
                                                                                    } elseif (strpos($companyInfo->company_logo, 'http') !== 0) {
                                                                                        $logoUrl = asset($companyInfo->company_logo);
                                                                                    }
                                                                                @endphp
                                                                                <img src="{{ $logoUrl }}" alt="Company Logo" class="img-fluid rounded" style="max-height: 100px; max-width: 200px;">
                                                                            @endif
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endif
                                                    
                                                    <!-- Invoice Details -->
                                                    <div class="row mb-4">
                                                        <div class="col-md-12">
                                                            <div class="card">
                                                                <div class="card-body">
                                                                    <h4 class="card-title mb-3">{{ trans('plugins/invoice-payment::invoice-payment.invoice_details') }}</h4>
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.invoice_number') }}:</strong> #{{ $invoice->invoice_number }}
                                                                    </div>
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.title') }}:</strong> {{ $invoice->title }}
                                                                    </div>
                                                                    @if($invoice->description)
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.description') }}:</strong> {{ $invoice->description }}
                                                                    </div>
                                                                    @endif
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.amount') }}:</strong> 
                                                                        <span class="text-primary fw-bold">{{ number_format($invoice->amount, 2) }} {{ $invoice->currency_symbol }}</span>
                                                                    </div>
                                                                    @if($invoice->customer)
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.customer') }}:</strong> {{ $invoice->customer->name ?? $invoice->customer->email ?? 'N/A' }}
                                                                    </div>
                                                                    @endif
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.invoice_date') }}:</strong> {{ $invoice->invoice_date->format('d.m.Y') }}
                                                                    </div>
                                                                    <div class="mb-2">
                                                                        <strong>{{ trans('plugins/invoice-payment::invoice-payment.due_date') }}:</strong> {{ $invoice->due_date->format('d.m.Y') }}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Payment Button -->
                                                    @if($gateway)
                                                        <form method="POST" action="{{ route('invoice-payment.pay', ['code' => $invoice->payment_code]) }}" id="payment-form">
                                                            @csrf
                                                            <input type="hidden" name="process_payment" value="1">
                                                            <div class="card">
                                                                <div class="card-footer">
                                                                    <div class="row align-items-center">
                                                                        <div class="col">
                                                                            <div class="text-muted">
                                                                                <i class="ti ti-shield-check me-1 text-success"></i>
                                                                                {{ trans('plugins/invoice-payment::invoice-payment.secure_processing') }}
                                                                                <br>
                                                                                <small class="text-success">
                                                                                    <i class="ti ti-lock me-1"></i>
                                                                                    {{ trans('plugins/invoice-payment::invoice-payment.ssl_encrypted') }} • {{ trans('plugins/invoice-payment::invoice-payment.pci_compliant') }}
                                                                                </small>
                                                                            </div>
                                                                        </div>
                                                                        <div class="col-auto">
                                                                            <button type="submit" class="btn btn-primary btn-lg">
                                                                                <i class="ti ti-credit-card me-1"></i>
                                                                                {{ trans('plugins/invoice-payment::invoice-payment.pay') }} {{ number_format($invoice->amount, 2) }} {{ $invoice->currency_symbol }}
                                                                            </button>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    @else
                                                        <div class="alert alert-warning">
                                                            <i class="ti ti-alert-triangle me-1"></i> {{ trans('plugins/invoice-payment::invoice-payment.no_payment_gateway') }}
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/@tabler/core@latest/dist/js/tabler.min.js"></script>
</body>
</html>

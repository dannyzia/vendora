@extends('plugins/member::themes.dashboard.layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.invoice') . ' #' . $invoice->invoice_number)

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-file-invoice me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.invoice') }} #{{ $invoice->invoice_number }}
                    </h3>
                    <div class="card-actions">
                        <a href="{{ route('public.member.invoices.index') }}" class="btn btn-sm btn-outline-secondary">
                            <i class="ti ti-arrow-left me-1"></i>
                            {{ trans('plugins/invoice-payment::invoice-payment.back_to_list') }}
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <!-- Fatura Detayları -->
                        <div class="col-md-8">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h4 class="card-title mb-0">
                                        {{ trans('plugins/invoice-payment::invoice-payment.invoice_details') }}
                                    </h4>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.invoice_number') }}:</strong>
                                                <span class="text-muted">#{{ $invoice->invoice_number }}</span>
                                            </div>
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.title') }}:</strong>
                                                <span>{{ $invoice->title }}</span>
                                            </div>
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.description') }}:</strong>
                                                <p class="text-muted">{{ $invoice->description ?? '-' }}</p>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.invoice_date') }}:</strong>
                                                <span>{{ $invoice->invoice_date->format('d.m.Y') }}</span>
                                            </div>
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.due_date') }}:</strong>
                                                <span>{{ $invoice->due_date->format('d.m.Y') }}</span>
                                            </div>
                                            <div class="mb-2">
                                                <strong>{{ trans('plugins/invoice-payment::invoice-payment.status') }}:</strong>
                                                @if($invoice->status === 'paid')
                                                    <span class="badge bg-success">{{ trans('plugins/invoice-payment::invoice-payment.paid') }}</span>
                                                @elseif($invoice->status === 'pending')
                                                    <span class="badge bg-warning">{{ trans('plugins/invoice-payment::invoice-payment.pending') }}</span>
                                                @else
                                                    <span class="badge bg-danger">{{ trans('plugins/invoice-payment::invoice-payment.cancelled') }}</span>
                                                @endif
                                            </div>
                                            @if($invoice->paid_at)
                                                <div class="mb-2">
                                                    <strong>{{ trans('plugins/invoice-payment::invoice-payment.paid_at') }}:</strong>
                                                    <span>{{ $invoice->paid_at->format('d.m.Y H:i') }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @if($invoice->notes)
                                <div class="card mb-3">
                                    <div class="card-header">
                                        <h4 class="card-title mb-0">
                                            {{ trans('plugins/invoice-payment::invoice-payment.notes') }}
                                        </h4>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted">{{ $invoice->notes }}</p>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <!-- Ödeme Bilgileri -->
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header bg-primary text-white">
                                    <h4 class="card-title mb-0 text-white">
                                        <i class="ti ti-currency-dollar me-2"></i>
                                        {{ trans('plugins/invoice-payment::invoice-payment.payment_info') }}
                                    </h4>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <div class="text-muted mb-1">{{ trans('plugins/invoice-payment::invoice-payment.total_amount') }}</div>
                                        <div class="h2 text-primary mb-0">
                                            {{ number_format($invoice->amount, 2) }} {{ $invoice->currency_symbol }}
                                        </div>
                                    </div>

                                    @if($invoice->status === 'pending')
                                        <form action="{{ route('public.member.invoices.pay', $invoice->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="ti ti-credit-card me-1"></i>
                                                {{ trans('plugins/invoice-payment::invoice-payment.pay_now') }}
                                            </button>
                                        </form>
                                    @elseif($invoice->status === 'paid')
                                        <div class="alert alert-success mb-0">
                                            <i class="ti ti-check me-1"></i>
                                            {{ trans('plugins/invoice-payment::invoice-payment.payment_completed') }}
                                        </div>
                                    @endif

                                    <div class="mt-3">
                                        <a href="{{ $invoice->payment_url }}" 
                                           target="_blank"
                                           class="btn btn-outline-secondary w-100">
                                            <i class="ti ti-external-link me-1"></i>
                                            {{ trans('plugins/invoice-payment::invoice-payment.view_payment_page') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop



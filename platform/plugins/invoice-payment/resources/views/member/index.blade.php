@extends('plugins/member::themes.dashboard.layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.my_invoices'))

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-file-invoice me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.my_invoices') }}
                    </h3>
                </div>
                <div class="card-body">
                    <!-- Arama ve Filtreleme Formu -->
                    <div class="mb-3">
                        <form method="GET" action="{{ route('public.member.invoices.index') }}" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.search') }}</label>
                                <input type="text" class="form-control" name="search" value="{{ request('search') }}" 
                                       placeholder="{{ trans('plugins/invoice-payment::invoice-payment.search_placeholder') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.status') }}</label>
                                <select class="form-select" name="status">
                                    <option value="">{{ trans('plugins/invoice-payment::invoice-payment.all_statuses') }}</option>
                                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>
                                        {{ trans('plugins/invoice-payment::invoice-payment.pending') }}
                                    </option>
                                    <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>
                                        {{ trans('plugins/invoice-payment::invoice-payment.paid') }}
                                    </option>
                                    <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>
                                        {{ trans('plugins/invoice-payment::invoice-payment.cancelled') }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-search"></i>
                                        {{ trans('plugins/invoice-payment::invoice-payment.search') }}
                                    </button>
                                    <a href="{{ route('public.member.invoices.index') }}" class="btn btn-outline-secondary">
                                        <i class="ti ti-refresh"></i>
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.invoice_number') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.title') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.amount') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.status') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.date') }}</th>
                                    <th class="w-1">{{ trans('plugins/invoice-payment::invoice-payment.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($invoices as $invoice)
                                    <tr>
                                        <td>
                                            <span class="text-muted">#{{ $invoice->invoice_number }}</span>
                                        </td>
                                        <td>{{ $invoice->title }}</td>
                                        <td>
                                            <span class="fw-bold">{{ number_format($invoice->amount, 2) }} {{ $invoice->currency_symbol }}</span>
                                        </td>
                                        <td>
                                            @if($invoice->status === 'paid')
                                                <span class="badge bg-success">{{ trans('plugins/invoice-payment::invoice-payment.paid') }}</span>
                                            @elseif($invoice->status === 'pending')
                                                <span class="badge bg-warning">{{ trans('plugins/invoice-payment::invoice-payment.pending') }}</span>
                                            @else
                                                <span class="badge bg-danger">{{ trans('plugins/invoice-payment::invoice-payment.cancelled') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div>{{ $invoice->created_at->format('d.m.Y') }}</div>
                                            <div class="text-muted">{{ $invoice->created_at->format('H:i') }}</div>
                                        </td>
                                        <td>
                                            <div class="btn-list flex-nowrap">
                                                <a href="{{ route('public.member.invoices.show', $invoice->id) }}" 
                                                   class="btn btn-sm btn-outline-primary"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-original-title="{{ trans('plugins/invoice-payment::invoice-payment.view') }}">
                                                    <i class="ti ti-eye"></i>
                                                </a>
                                                @if($invoice->status === 'pending')
                                                    <form action="{{ route('public.member.invoices.pay', $invoice->id) }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <button type="submit" 
                                                                class="btn btn-sm btn-outline-success"
                                                                data-bs-toggle="tooltip"
                                                                data-bs-original-title="{{ trans('plugins/invoice-payment::invoice-payment.pay_now') }}">
                                                            <i class="ti ti-credit-card"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            <i class="ti ti-inbox me-2"></i>
                                            {{ trans('plugins/invoice-payment::invoice-payment.no_invoices_found') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Sayfalama -->
                    <div class="card-footer">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="text-muted">
                                {{ trans('plugins/invoice-payment::invoice-payment.showing') }} {{ $invoices->firstItem() ?? 0 }} - {{ $invoices->lastItem() ?? 0 }} 
                                {{ trans('plugins/invoice-payment::invoice-payment.of') }} {{ $invoices->total() }} 
                                {{ trans('plugins/invoice-payment::invoice-payment.invoices') }}
                            </div>
                            <div>
                                {!! $invoices->links() !!}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop



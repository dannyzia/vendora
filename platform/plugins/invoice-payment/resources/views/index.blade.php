@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.name'))

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">{{ trans('plugins/invoice-payment::invoice-payment.invoices') }}</h3>
                    <div class="card-actions">
                        <a href="{{ route('invoice-payment.create') }}" class="btn btn-primary">
                            <i class="ti ti-plus me-1"></i>
                            {{ trans('plugins/invoice-payment::invoice-payment.create') }}
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <!-- Arama ve Filtreleme Formu -->
                    <div class="mb-3">
                        <form method="GET" action="{{ route('invoice-payment.index') }}" class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.search') }}</label>
                                <input type="text" class="form-control" name="search" value="{{ request('search') }}" 
                                       placeholder="{{ trans('plugins/invoice-payment::invoice-payment.search_placeholder') }}">
                            </div>
                            <div class="col-md-2">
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
                            <div class="col-md-2">
                                <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.date_from') }}</label>
                                <input type="date" class="form-control" name="date_from" value="{{ request('date_from') }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.date_to') }}</label>
                                <input type="date" class="form-control" name="date_to" value="{{ request('date_to') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">&nbsp;</label>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-search"></i>
                                        {{ trans('plugins/invoice-payment::invoice-payment.search') }}
                                    </button>
                                    <a href="{{ route('invoice-payment.index') }}" class="btn btn-outline-secondary">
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
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.customer') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.amount') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.status') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.date') }}</th>
                                    <th class="w-1">{{ trans('core/base::tables.operations') }}</th>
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
                                            @if($invoice->customer)
                                                {{ $invoice->customer->name ?? $invoice->customer->email ?? 'N/A' }}
                                            @else
                                                N/A
                                            @endif
                                        </td>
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
                                                <a href="{{ route('invoice-payment.show', $invoice->id) }}" 
                                                   class="btn btn-sm btn-outline-primary"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-original-title="{{ trans('core/base::tables.view') }}">
                                                    <i class="ti ti-eye"></i>
                                                </a>
                                                <a href="{{ route('invoice-payment.edit', $invoice->id) }}" 
                                                   class="btn btn-sm btn-outline-info"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-original-title="{{ trans('core/base::tables.edit') }}">
                                                    <i class="ti ti-edit"></i>
                                                </a>
                                                <a href="{{ $invoice->payment_url }}" 
                                                   target="_blank"
                                                   class="btn btn-sm btn-outline-success"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-original-title="{{ trans('plugins/invoice-payment::invoice-payment.payment_link') }}">
                                                    <i class="ti ti-link"></i>
                                                </a>
                                                <a href="#" 
                                                   class="btn btn-sm btn-outline-danger delete-dialog-button"
                                                   data-section="{{ route('invoice-payment.destroy', $invoice->id) }}"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-original-title="{{ trans('core/base::tables.delete_entry') }}">
                                                    <i class="ti ti-trash"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">
                                            <i class="ti ti-inbox me-2"></i>
                                            {{ trans('core/base::tables.no_data') }}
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

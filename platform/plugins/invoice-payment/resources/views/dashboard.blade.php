@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.dashboard'))

@section('content')
    <div class="row">
        <!-- Bu Ayın Özeti -->
        <div class="col-12">
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-calculator me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.this_month_summary') }}
                    </h3>
                </div>
                <div class="card-body">
                    <div class="row row-deck row-cards">
                        <div class="col-sm-6 col-lg-3">
                            <div class="card card-sm">
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="col-auto">
                                            <span class="bg-primary text-white avatar">
                                                <i class="ti ti-file-invoice"></i>
                                            </span>
                                        </div>
                                        <div class="col">
                                            <div class="font-weight-medium">
                                                {{ number_format($stats['thisMonth']['total_invoices']) }} 
                                                {{ trans('plugins/invoice-payment::invoice-payment.invoices') }}
                                            </div>
                                            <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.this_month') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card card-sm">
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="col-auto">
                                            <span class="bg-success text-white avatar">
                                                <i class="ti ti-currency-dollar"></i>
                                            </span>
                                        </div>
                                        <div class="col">
                                            <div class="font-weight-medium">
                                                {{ number_format($stats['thisMonth']['total_revenue'], 2) }} ₺
                                            </div>
                                            <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.revenue') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card card-sm">
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="col-auto">
                                            <span class="bg-warning text-white avatar">
                                                <i class="ti ti-clock"></i>
                                            </span>
                                        </div>
                                        <div class="col">
                                            <div class="font-weight-medium">
                                                {{ number_format($stats['thisMonth']['pending_amount'], 2) }} ₺
                                            </div>
                                            <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.pending') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <div class="card card-sm">
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="col-auto">
                                            <span class="bg-info text-white avatar">
                                                <i class="ti ti-chart-line"></i>
                                            </span>
                                        </div>
                                        <div class="col">
                                            <div class="font-weight-medium">
                                                {{ number_format($stats['thisMonth']['avg_invoice'], 2) }} ₺
                                            </div>
                                            <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.average') }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Genel İstatistikler -->
        <div class="col-12">
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-chart-bar me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.general_statistics') }}
                    </h3>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-3">
                                <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.total_invoices') }}</div>
                                <div class="h3">{{ number_format($stats['overall']['total_invoices']) }}</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.total_revenue') }}</div>
                                <div class="h3 text-success">{{ number_format($stats['overall']['total_revenue'], 2) }} ₺</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <div class="text-muted">{{ trans('plugins/invoice-payment::invoice-payment.pending_amount') }}</div>
                                <div class="h3 text-warning">{{ number_format($stats['overall']['pending_amount'], 2) }} ₺</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Son 12 Ayın Performansı -->
        @if(!empty($monthlyReport))
        <div class="col-12">
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-chart-line me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.last_12_months') }}
                    </h3>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-vcenter">
                            <thead>
                                <tr>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.month') }}</th>
                                    <th class="text-end">{{ trans('plugins/invoice-payment::invoice-payment.invoice_count') }}</th>
                                    <th class="text-end">{{ trans('plugins/invoice-payment::invoice-payment.revenue') }}</th>
                                    <th class="text-end">{{ trans('plugins/invoice-payment::invoice-payment.pending') }}</th>
                                    <th class="text-end">{{ trans('plugins/invoice-payment::invoice-payment.total') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($monthlyReport as $month)
                                    @php
                                        $monthNames = [
                                            '01' => trans('plugins/invoice-payment::invoice-payment.january'),
                                            '02' => trans('plugins/invoice-payment::invoice-payment.february'),
                                            '03' => trans('plugins/invoice-payment::invoice-payment.march'),
                                            '04' => trans('plugins/invoice-payment::invoice-payment.april'),
                                            '05' => trans('plugins/invoice-payment::invoice-payment.may'),
                                            '06' => trans('plugins/invoice-payment::invoice-payment.june'),
                                            '07' => trans('plugins/invoice-payment::invoice-payment.july'),
                                            '08' => trans('plugins/invoice-payment::invoice-payment.august'),
                                            '09' => trans('plugins/invoice-payment::invoice-payment.september'),
                                            '10' => trans('plugins/invoice-payment::invoice-payment.october'),
                                            '11' => trans('plugins/invoice-payment::invoice-payment.november'),
                                            '12' => trans('plugins/invoice-payment::invoice-payment.december'),
                                        ];
                                        $parts = explode('-', $month['month']);
                                        $monthName = $monthNames[$parts[1]] ?? $parts[1];
                                    @endphp
                                    <tr>
                                        <td>{{ $monthName }} {{ $parts[0] }}</td>
                                        <td class="text-end">{{ number_format($month['total_invoices']) }}</td>
                                        <td class="text-end text-success">{{ number_format($month['revenue'], 2) }} ₺</td>
                                        <td class="text-end text-warning">{{ number_format($month['pending'], 2) }} ₺</td>
                                        <td class="text-end font-weight-medium">{{ number_format($month['revenue'] + $month['pending'], 2) }} ₺</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- Son Faturalar -->
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-file-invoice me-2"></i>
                        {{ trans('plugins/invoice-payment::invoice-payment.recent_invoices') }}
                    </h3>
                    <div class="card-actions">
                        <a href="{{ route('invoice-payment.index') }}" class="btn btn-sm btn-primary">
                            {{ trans('plugins/invoice-payment::invoice-payment.view_all') }}
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-vcenter">
                            <thead>
                                <tr>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.invoice_number') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.customer') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.amount') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.status') }}</th>
                                    <th>{{ trans('plugins/invoice-payment::invoice-payment.date') }}</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($recentInvoices as $invoice)
                                    <tr>
                                        <td>#{{ $invoice->invoice_number }}</td>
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
                                        <td>{{ $invoice->created_at->format('d.m.Y H:i') }}</td>
                                        <td>
                                            <a href="{{ route('invoice-payment.show', $invoice->id) }}" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="ti ti-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            {{ trans('core/base::tables.no_data') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop



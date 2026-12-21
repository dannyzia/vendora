@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.show', ['number' => $invoice->invoice_number]))

@section('content')
    <div class="row">
        <div class="col-md-8">
            <div class="widget meta-boxes">
                <div class="widget-title">
                    <h4>
                        <span>{{ trans('plugins/invoice-payment::invoice-payment.invoice_details') }}</span>
                    </h4>
                </div>
                <div class="widget-body">
                    <table class="table table-bordered">
                        <tr>
                            <th width="200">{{ trans('plugins/invoice-payment::invoice-payment.invoice_number') }}</th>
                            <td>{{ $invoice->invoice_number }}</td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.title') }}</th>
                            <td>{{ $invoice->title }}</td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.description') }}</th>
                            <td>{{ $invoice->description ?? '-' }}</td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.amount') }}</th>
                            <td>
                                <strong>{{ number_format($invoice->amount, 2) }} {{ $invoice->currency_symbol }}</strong>
                            </td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.status') }}</th>
                            <td>
                                <span class="label label-{{ $invoice->status == 'paid' ? 'success' : ($invoice->status == 'pending' ? 'warning' : 'danger') }}">
                                    {{ trans('plugins/invoice-payment::invoice-payment.' . $invoice->status) }}
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.invoice_date') }}</th>
                            <td>{{ $invoice->invoice_date->format('d.m.Y') }}</td>
                        </tr>
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.due_date') }}</th>
                            <td>{{ $invoice->due_date->format('d.m.Y') }}</td>
                        </tr>
                        @if($invoice->paid_at)
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.paid_at') }}</th>
                            <td>{{ $invoice->paid_at->format('d.m.Y H:i') }}</td>
                        </tr>
                        @endif
                        @if($invoice->notes)
                        <tr>
                            <th>{{ trans('plugins/invoice-payment::invoice-payment.notes') }}</th>
                            <td>{{ $invoice->notes }}</td>
                        </tr>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="widget meta-boxes">
                <div class="widget-title">
                    <h4>
                        <span>{{ trans('plugins/invoice-payment::invoice-payment.customer_info') }}</span>
                    </h4>
                </div>
                <div class="widget-body">
                    @if($invoice->customer)
                        <p><strong>{{ trans('plugins/invoice-payment::invoice-payment.customer') }}:</strong><br>
                        {{ $invoice->customer->name ?? 'N/A' }}</p>
                    @endif

                    <div class="form-group">
                        <label>{{ trans('plugins/invoice-payment::invoice-payment.payment_link') }}</label>
                        <div>
                            <a href="{{ $invoice->payment_url }}" target="_blank" class="btn btn-primary btn-block">
                                <i class="fa fa-link"></i> {{ trans('plugins/invoice-payment::invoice-payment.view_payment_page') }}
                            </a>
                        </div>
                        <small class="form-text text-muted mt-2">
                            <code>{{ $invoice->payment_url }}</code>
                        </small>
                    </div>

                    <div class="form-actions mt-3">
                        <a href="{{ route('invoice-payment.edit', $invoice->id) }}" class="btn btn-info">
                            <i class="fa fa-edit"></i> {{ trans('core/base::tables.edit') }}
                        </a>
                        <a href="{{ route('invoice-payment.index') }}" class="btn btn-secondary">
                            {{ trans('core/base::forms.cancel') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop


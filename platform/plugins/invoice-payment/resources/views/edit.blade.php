@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.edit'))

@section('content')
    {!! Form::open(['route' => ['invoice-payment.update', $invoice->id], 'method' => 'PUT']) !!}
        <div class="row">
            <div class="col-md-8">
                <div class="widget meta-boxes">
                    <div class="widget-title">
                        <h4>
                            <span>{{ trans('plugins/invoice-payment::invoice-payment.invoice_details') }}</span>
                        </h4>
                    </div>
                    <div class="widget-body">
                        <div class="form-group">
                            <label for="title">{{ trans('plugins/invoice-payment::invoice-payment.title') }} <span class="text-danger">*</span></label>
                            {!! Form::text('title', old('title', $invoice->title), ['class' => 'form-control', 'required']) !!}
                        </div>

                        <div class="form-group">
                            <label for="description">{{ trans('plugins/invoice-payment::invoice-payment.description') }}</label>
                            {!! Form::textarea('description', old('description', $invoice->description), ['class' => 'form-control', 'rows' => 4]) !!}
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="amount">{{ trans('plugins/invoice-payment::invoice-payment.amount') }} <span class="text-danger">*</span></label>
                                    {!! Form::number('amount', old('amount', $invoice->amount), ['class' => 'form-control', 'step' => '0.01', 'min' => '0', 'required']) !!}
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="currency_id">{{ trans('plugins/invoice-payment::invoice-payment.currency') }}</label>
                                    @if(count($currencies) > 0)
                                        {!! Form::select('currency_id', $currencies->pluck('title', 'id'), old('currency_id', $invoice->currency_id), ['class' => 'form-control']) !!}
                                    @else
                                        {!! Form::text('currency_code', old('currency_code', $invoice->currency->title ?? 'TRY'), ['class' => 'form-control', 'placeholder' => 'TRY, USD, EUR']) !!}
                                        {!! Form::hidden('currency_id', $invoice->currency_id ?? 0) !!}
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="invoice_date">{{ trans('plugins/invoice-payment::invoice-payment.invoice_date') }} <span class="text-danger">*</span></label>
                                    {!! Form::date('invoice_date', old('invoice_date', $invoice->invoice_date->format('Y-m-d')), ['class' => 'form-control', 'required']) !!}
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="due_date">{{ trans('plugins/invoice-payment::invoice-payment.due_date') }} <span class="text-danger">*</span></label>
                                    {!! Form::date('due_date', old('due_date', $invoice->due_date->format('Y-m-d')), ['class' => 'form-control', 'required']) !!}
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="notes">{{ trans('plugins/invoice-payment::invoice-payment.notes') }}</label>
                            {!! Form::textarea('notes', old('notes', $invoice->notes), ['class' => 'form-control', 'rows' => 3]) !!}
                        </div>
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
                        <div class="form-group">
                            <label for="customer_id">{{ trans('plugins/invoice-payment::invoice-payment.customer') }} <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <select name="customer_id" id="customer_id" class="form-control select-search-full" required>
                                    <option value="">{{ trans('plugins/invoice-payment::invoice-payment.select_customer') }}</option>
                                    @foreach($customers as $customer)
                                        <option value="{{ $customer['id'] }}" 
                                                data-type="{{ $customer['type'] }}"
                                                {{ (old('customer_id', $invoice->customer_id) == $customer['id'] && old('customer_type', $invoice->customer_type) == $customer['type']) ? 'selected' : '' }}>
                                            {{ $customer['name'] }} ({{ $customer['email'] }}) - {{ $customer['type_label'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <div class="input-group-append">
                                    <a href="{{ route('member.create') }}" target="_blank" class="btn btn-primary" title="{{ trans('plugins/invoice-payment::invoice-payment.create_new_customer') }}">
                                        <i class="fa fa-plus"></i> {{ trans('plugins/invoice-payment::invoice-payment.new') }}
                                    </a>
                                </div>
                            </div>
                            {!! Form::hidden('customer_type', old('customer_type', $invoice->customer_type), ['id' => 'customer_type']) !!}
                            <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.customer_help') }}</small>
                        </div>

                        <div class="form-group">
                            <label for="payment_provider_id">{{ trans('plugins/invoice-payment::invoice-payment.payment_gateway') }}</label>
                            @if(count($gateways) > 0)
                                {!! Form::select('payment_provider_id', collect($gateways)->pluck('name', 'id'), old('payment_provider_id', $invoice->payment_provider_id), ['class' => 'form-control select-search-full', 'placeholder' => trans('plugins/invoice-payment::invoice-payment.select_gateway')]) !!}
                            @else
                                {!! Form::text('payment_provider_id', old('payment_provider_id', $invoice->payment_provider_id), ['class' => 'form-control']) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.no_active_gateway') }}</small>
                            @endif
                        </div>

                        <div class="form-group">
                            <label>{{ trans('plugins/invoice-payment::invoice-payment.status') }}</label>
                            <div>
                                <span class="label label-{{ $invoice->status == 'paid' ? 'success' : ($invoice->status == 'pending' ? 'warning' : 'danger') }}">
                                    {{ trans('plugins/invoice-payment::invoice-payment.' . $invoice->status) }}
                                </span>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>{{ trans('plugins/invoice-payment::invoice-payment.payment_link') }}</label>
                            <div>
                                <a href="{{ $invoice->payment_url }}" target="_blank" class="btn btn-sm btn-primary">
                                    <i class="fa fa-link"></i> {{ trans('plugins/invoice-payment::invoice-payment.view_link') }}
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="fa fa-save"></i> {{ trans('core/base::forms.save') }}
            </button>
            <a href="{{ route('invoice-payment.index') }}" class="btn btn-secondary">
                {{ trans('core/base::forms.cancel') }}
            </a>
        </div>
    {!! Form::close() !!}
@stop

@push('footer')
    <script>
        $(document).ready(function() {
            $('#customer_id').on('change', function() {
                var selectedOption = $(this).find('option:selected');
                var customerType = selectedOption.data('type');
                if (customerType) {
                    $('#customer_type').val(customerType);
                }
            });
        });
    </script>
@endpush


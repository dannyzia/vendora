@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.payment_settings'))

@section('content')
    <div class="max-width-1200">
        {!! Form::open(['route' => 'invoice-payment.settings.update', 'method' => 'POST']) !!}
        
        @if(count($gateways) > 0)
            @foreach($gateways as $gatewayId => $gateway)
                <div class="widget meta-boxes">
                    <div class="widget-title">
                        <h4>
                            <span>{{ $gateway['name'] }}</span>
                        </h4>
                    </div>
                    <div class="widget-body">
                        @if($gateway['type'] === 'bank')
                            {{-- Bank Gateway Settings (İş Bankası, Ziraat Bank) --}}
                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.merchant_id') }} <span class="text-danger">*</span></label>
                                {!! Form::text("payment_{$gatewayId}_merchant_id", $gateway['merchant_id'], [
                                    'class' => 'form-control',
                                    'placeholder' => trans('plugins/invoice-payment::invoice-payment.merchant_id'),
                                    'required' => true
                                ]) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.merchant_id_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.store_key') }} <span class="text-danger">*</span></label>
                                <input type="password" 
                                       name="payment_{{$gatewayId}}_store_key" 
                                       class="form-control" 
                                       placeholder="{{ $gateway['store_key'] ? trans('plugins/invoice-payment::invoice-payment.store_key_placeholder') : trans('plugins/invoice-payment::invoice-payment.store_key') }}"
                                       {{ !$gateway['store_key'] ? 'required' : '' }}>
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.store_key_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.test_mode') }}</label>
                                {!! Form::select("payment_{$gatewayId}_test_mode", [
                                    '0' => trans('plugins/invoice-payment::invoice-payment.production'),
                                    '1' => trans('plugins/invoice-payment::invoice-payment.test')
                                ], $gateway['test_mode'] ?? 0, [
                                    'class' => 'form-control'
                                ]) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.test_mode_hint') }}</small>
                            </div>
                        @elseif($gatewayId === 'paytr')
                            {{-- PayTR Settings --}}
                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.merchant_id') }} <span class="text-danger">*</span></label>
                                {!! Form::text("payment_{$gatewayId}_merchant_id", $gateway['merchant_id'], [
                                    'class' => 'form-control',
                                    'placeholder' => trans('plugins/invoice-payment::invoice-payment.merchant_id'),
                                    'required' => true
                                ]) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.merchant_id_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.merchant_key') }} <span class="text-danger">*</span></label>
                                <input type="password" 
                                       name="payment_{{$gatewayId}}_merchant_key" 
                                       class="form-control" 
                                       placeholder="{{ $gateway['merchant_key'] ? trans('plugins/invoice-payment::invoice-payment.store_key_placeholder') : trans('plugins/invoice-payment::invoice-payment.merchant_key') }}"
                                       {{ !$gateway['merchant_key'] ? 'required' : '' }}>
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.merchant_key_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.merchant_salt') }} <span class="text-danger">*</span></label>
                                <input type="password" 
                                       name="payment_{{$gatewayId}}_merchant_salt" 
                                       class="form-control" 
                                       placeholder="{{ $gateway['merchant_salt'] ? trans('plugins/invoice-payment::invoice-payment.store_key_placeholder') : trans('plugins/invoice-payment::invoice-payment.merchant_salt') }}"
                                       {{ !$gateway['merchant_salt'] ? 'required' : '' }}>
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.merchant_salt_hint') }}</small>
                            </div>
                        @elseif($gatewayId === 'iyzipay')
                            {{-- Iyzipay Settings --}}
                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.api_key') }} <span class="text-danger">*</span></label>
                                {!! Form::text("payment_{$gatewayId}_api_key", $gateway['api_key'], [
                                    'class' => 'form-control',
                                    'placeholder' => trans('plugins/invoice-payment::invoice-payment.api_key'),
                                    'required' => true
                                ]) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.api_key_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.secret_key') }} <span class="text-danger">*</span></label>
                                <input type="password" 
                                       name="payment_{{$gatewayId}}_secret_key" 
                                       class="form-control" 
                                       placeholder="{{ $gateway['secret_key'] ? trans('plugins/invoice-payment::invoice-payment.store_key_placeholder') : trans('plugins/invoice-payment::invoice-payment.secret_key') }}"
                                       {{ !$gateway['secret_key'] ? 'required' : '' }}>
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.secret_key_hint') }}</small>
                            </div>

                            <div class="form-group">
                                <label class="text-title-field">{{ trans('plugins/invoice-payment::invoice-payment.test_mode') }}</label>
                                {!! Form::select("payment_{$gatewayId}_test_mode", [
                                    '0' => trans('plugins/invoice-payment::invoice-payment.production'),
                                    '1' => trans('plugins/invoice-payment::invoice-payment.test')
                                ], $gateway['test_mode'] ?? 0, [
                                    'class' => 'form-control'
                                ]) !!}
                                <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.test_mode_hint') }}</small>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        @else
            <div class="alert alert-warning">
                {{ __('No payment gateways are active. Please activate at least one payment gateway plugin.') }}
            </div>
        @endif

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="fa fa-save"></i> {{ trans('core/base::forms.save') }}
            </button>
        </div>
        {!! Form::close() !!}
    </div>
@stop


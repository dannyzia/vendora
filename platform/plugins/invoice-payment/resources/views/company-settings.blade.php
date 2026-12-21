@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.company_settings'))

@section('content')
    <div class="max-width-1200">
        {!! Form::open(['route' => 'invoice-payment.company-settings.update', 'method' => 'POST', 'files' => true]) !!}
        
        <div class="row row-cards">
            <!-- Temel Şirket Bilgileri -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-info-circle me-2"></i>
                            {{ trans('plugins/invoice-payment::invoice-payment.basic_information') }}
                        </h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label class="form-label required">{{ trans('plugins/invoice-payment::invoice-payment.company_name') }}</label>
                            {!! Form::text('company_name', old('company_name', $companyInfo->company_name ?? ''), [
                                'class' => 'form-control',
                                'required' => true
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.company_address') }}</label>
                            {!! Form::textarea('company_address', old('company_address', $companyInfo->company_address ?? ''), [
                                'class' => 'form-control',
                                'rows' => 3
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.phone') }}</label>
                            {!! Form::text('company_phone', old('company_phone', $companyInfo->company_phone ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.email') }}</label>
                            {!! Form::email('company_email', old('company_email', $companyInfo->company_email ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.website') }}</label>
                            {!! Form::url('company_website', old('company_website', $companyInfo->company_website ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Vergi ve Mali Bilgiler -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-receipt-tax me-2"></i>
                            {{ trans('plugins/invoice-payment::invoice-payment.tax_financial_info') }}
                        </h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.tax_office') }}</label>
                            {!! Form::text('tax_office', old('tax_office', $companyInfo->tax_office ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.tax_number') }}</label>
                            {!! Form::text('tax_number', old('tax_number', $companyInfo->tax_number ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.bank_name') }}</label>
                            {!! Form::text('bank_name', old('bank_name', $companyInfo->bank_name ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.bank_account') }}</label>
                            {!! Form::text('bank_account', old('bank_account', $companyInfo->bank_account ?? ''), [
                                'class' => 'form-control'
                            ]) !!}
                        </div>
                        
                        <div class="form-group mb-3">
                            <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.iban') }}</label>
                            {!! Form::text('iban', old('iban', $companyInfo->iban ?? ''), [
                                'class' => 'form-control',
                                'placeholder' => 'TR00 0000 0000 0000 0000 0000 00'
                            ]) !!}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Logo Yükleme -->
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-photo me-2"></i>
                            {{ trans('plugins/invoice-payment::invoice-payment.company_logo') }}
                        </h3>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group mb-3">
                                    <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.logo_file') }}</label>
                                    {!! Form::file('company_logo_file', [
                                        'class' => 'form-control',
                                        'accept' => 'image/*'
                                    ]) !!}
                                    <small class="form-text text-muted">{{ trans('plugins/invoice-payment::invoice-payment.logo_hint') }}</small>
                                </div>
                                
                                @if($companyInfo && $companyInfo->company_logo)
                                    {!! Form::hidden('company_logo', $companyInfo->company_logo) !!}
                                @endif
                            </div>
                            <div class="col-md-6">
                                @if($companyInfo && $companyInfo->company_logo)
                                    <div class="text-center">
                                        <label class="form-label">{{ trans('plugins/invoice-payment::invoice-payment.current_logo') }}</label>
                                        <div>
                                            @php
                                                $logoUrl = $companyInfo->company_logo;
                                                if (class_exists('\Botble\Media\Facades\RvMedia')) {
                                                    $logoUrl = \Botble\Media\Facades\RvMedia::getImageUrl($companyInfo->company_logo);
                                                } elseif (strpos($companyInfo->company_logo, 'http') !== 0) {
                                                    $logoUrl = asset($companyInfo->company_logo);
                                                }
                                            @endphp
                                            <img src="{{ $logoUrl }}" alt="Company Logo" class="img-fluid" style="max-height: 100px;">
                                        </div>
                                    </div>
                                @else
                                    <div class="text-center text-muted">
                                        <i class="ti ti-photo" style="font-size: 48px;"></i>
                                        <div class="mt-2">{{ trans('plugins/invoice-payment::invoice-payment.no_logo') }}</div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Kaydet Butonu -->
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="text-muted">
                                <i class="ti ti-info-circle me-1"></i>
                                {{ trans('plugins/invoice-payment::invoice-payment.company_info_hint') }}
                            </div>
                            <div>
                                <a href="{{ route('invoice-payment.index') }}" class="btn btn-outline-secondary me-2">
                                    <i class="ti ti-arrow-left me-2"></i>
                                    {{ trans('core/base::forms.cancel') }}
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="ti ti-device-floppy me-2"></i>
                                    {{ trans('core/base::forms.save') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        {!! Form::close() !!}
    </div>
@stop



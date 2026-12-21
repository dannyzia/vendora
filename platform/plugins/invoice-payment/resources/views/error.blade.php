@extends('core/base::layouts.master')
@section('title', trans('plugins/invoice-payment::invoice-payment.payment_error'))

@section('content')
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card text-center">
                    <div class="card-body">
                        <div class="mb-4">
                            <i class="fa fa-times-circle fa-5x text-danger"></i>
                        </div>
                        <h3 class="card-title">{{ trans('plugins/invoice-payment::invoice-payment.payment_error') }}</h3>
                        <p class="card-text">{{ trans('plugins/invoice-payment::invoice-payment.payment_error_message') }}</p>
                        <a href="/" class="btn btn-primary">{{ trans('plugins/invoice-payment::invoice-payment.back_to_home') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop



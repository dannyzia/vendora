@extends('core/base::layouts.master')

@section('title', trans('plugins/rfq::rfq.name'))

@section('content')
    <div class="widget meta-boxes">
        <div class="widget-title">
            <h4>
                <i class="ti ti-file-invoice"></i>
                {{ trans('plugins/rfq::rfq.all_rfqs') }}
            </h4>
        </div>
        <div class="widget-body">
            <div class="table-responsive">
                <p>{{ trans('plugins/rfq::rfq.name') }} - Admin listing page</p>
                <p>This page should display all RFQs in a table format.</p>
            </div>
        </div>
    </div>
@stop


@extends(BaseHelper::getAdminMasterLayoutTemplate())
@section('content')
<div class="row row-cards">
    @foreach([
        ['All shipments', $shipmentCount, 'ti ti-truck-delivery'],
        ['Pathao shipments', $pathaoCount, 'ti ti-route'],
        ['Steadfast shipments', $steadfastCount, 'ti ti-package'],
        ['Fraud checks', $fraudCount, 'ti ti-shield-check'],
    ] as [$label,$value,$icon])
        <div class="col-md-3">
            <x-core::card>
                <x-core::card.body>
                    <div class="d-flex align-items-center gap-3">
                        <span class="avatar"><i class="{{ $icon }}"></i></span>
                        <div><div class="text-secondary">{{ $label }}</div><div class="h2 mb-0">{{ number_format($value) }}</div></div>
                    </div>
                </x-core::card.body>
            </x-core::card>
        </div>
    @endforeach
</div>

<div class="alert alert-{{ $licenseActive ? 'success' : 'info' }} mt-3">
    @if($licenseActive)
        <strong>License active:</strong> Courier sending and BD Courier fraud checks are unlimited.
    @else
        <strong>Free trial:</strong> {{ $sendRemaining }} courier send(s) and {{ $fraudRemaining }} BD Courier search(es) remaining.
        <a href="{{ route('multi-courier.license') }}" class="ms-2">View license options</a>
    @endif
</div>
<div class="row mt-3">
    <div class="col-lg-8">
        <x-core::card>
            <x-core::card.header><x-core::card.title>Multi Courier BD</x-core::card.title></x-core::card.header>
            <x-core::card.body>
                <p>Pathao এবং Steadfast order booking, courier status এবং BD Courier fraud check এক জায়গা থেকে পরিচালনা করুন।</p>
                <div class="d-flex gap-2 flex-wrap">
                    <a class="btn btn-primary" href="{{ route('multi-courier.page',['section'=>'pathao']) }}">Pathao Setup</a>
                    <a class="btn btn-success" href="{{ route('multi-courier.page',['section'=>'steadfast']) }}">Steadfast Setup</a>
                    <a class="btn btn-warning" href="{{ route('multi-courier.page',['section'=>'bd-courier']) }}">BD Courier Setup</a>
                </div>
            </x-core::card.body>
        </x-core::card>
    </div>
</div>
@endsection

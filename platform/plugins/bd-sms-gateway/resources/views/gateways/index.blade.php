@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
@include('plugins/bd-sms-gateway::partials.alerts')
@include('plugins/bd-sms-gateway::partials.nav')

<style>
    .bd-sms-provider-card {
        border-radius: 10px;
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .bd-sms-provider-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 24px rgba(15, 23, 42, .07);
    }

    .bd-sms-serial-badge {
        width: 44px;
        height: 44px;
        min-width: 44px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(145deg, #206bc4, #174b8a);
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: .04em;
        box-shadow: 0 5px 12px rgba(32, 107, 196, .20);
    }

    .bd-sms-provider-content {
        min-height: 170px;
        display: flex;
        flex-direction: column;
    }

    .bd-sms-provider-description {
        min-height: 48px;
    }

    .bd-sms-provider-action {
        margin-top: auto;
    }

    @media (max-width: 767.98px) {
        .bd-sms-provider-content,
        .bd-sms-provider-description {
            min-height: auto;
        }
    }
</style>

<div class="row row-cards">
    @foreach ($gateways as $key => $gateway)
        <div class="col-md-6 col-xl-4">
            <div class="card h-100 bd-sms-provider-card">
                <div class="card-body bd-sms-provider-content">
                    <div class="d-flex align-items-start gap-3">
                        <span class="bd-sms-serial-badge">
                            {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}
                        </span>

                        <div class="flex-fill">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <h3 class="card-title mb-1">{{ $gateway['name'] }}</h3>

                                @if ($defaultGateway === $key)
                                    <span class="badge bg-blue-lt">Default</span>
                                @endif
                            </div>

                            <p class="text-secondary bd-sms-provider-description mb-2">
                                {{ $gateway['description'] }}
                            </p>

                            <div class="mb-3">
                                <span class="badge {{ $gateway['enabled'] ? 'bg-success-lt' : 'bg-secondary-lt' }}">
                                    {{ $gateway['enabled'] ? 'Enabled' : 'Disabled' }}
                                </span>
                                <span class="badge {{ $gateway['configured'] ? 'bg-azure-lt' : 'bg-warning-lt' }}">
                                    {{ $gateway['configured'] ? 'Configured' : 'Not configured' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="bd-sms-provider-action ps-md-5">
                        <a href="{{ route('bd-sms.gateways.edit', $key) }}" class="btn btn-primary">
                            <i class="ti ti-adjustments me-1"></i>Configure
                        </a>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="card mt-3">
    <div class="card-header">
        <h3 class="card-title">Send a test SMS</h3>
    </div>

    <form method="post" action="{{ route('bd-sms.gateways.test') }}">
        @csrf

        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Phone number</label>
                    <input class="form-control" name="phone" placeholder="01712345678" required>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Gateway</label>
                    <select class="form-select" name="gateway">
                        @foreach($gateways as $key => $gateway)
                            <option value="{{ $key }}">{{ $gateway['name'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label">Message</label>
                    <textarea class="form-control" name="message" rows="3" required>Test SMS from BD SMS Gateway.</textarea>
                </div>
            </div>
        </div>

        <div class="card-footer text-end">
            <button class="btn btn-primary">
                <i class="ti ti-send me-1"></i>Send test SMS
            </button>
        </div>
    </form>
</div>
@endsection

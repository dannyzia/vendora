@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">
        <x-core::card>
            <x-core::card.header>
                <div class="d-flex justify-content-between align-items-center w-100">
                    <div>
                        <x-core::card.title>Multi Courier BD License</x-core::card.title>
                        <div class="text-secondary">Connected to Ashikul License Manager with domain-based activation. <span class="badge bg-primary-lt ms-1">v{{ $pluginVersion }}</span></div>
                    </div>
                    @php
                        $badge = $isActive ? 'success' : ($status === 'trial' ? 'info' : ($status === 'suspended' ? 'warning' : 'danger'));
                        $label = $isActive ? 'Licensed' : ($status === 'trial' ? 'Free Trial' : ucfirst($status));
                    @endphp
                    <span class="badge bg-{{ $badge }}-lt">{{ $label }}</span>
                </div>
            </x-core::card.header>
            <x-core::card.body>
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                @if ($securityLocked)
                    <div class="text-center py-4 py-md-5">
                        <div class="mb-3">
                            <span class="avatar avatar-xl rounded-circle bg-danger-lt text-danger">
                                <i class="ti ti-lock" style="font-size: 2rem"></i>
                            </span>
                        </div>
                        <h2 class="mb-2">Multi Courier Plugin Locked</h2>
                        <p class="text-secondary mx-auto mb-3" style="max-width: 650px">
                            This installation has been locked by the license security system. All Multi Courier features are disabled until the License Manager administrator unlocks this domain.
                        </p>
                        @if ($statusMessage)
                            <div class="alert alert-danger text-start mx-auto" style="max-width: 650px">
                                <strong>Lock reason:</strong> {{ $statusMessage }}
                                <div class="small mt-2">
                                    <strong>Lock source:</strong> {{ $securitySource === 'trial_tamper' ? 'Automatic trial-limit tamper detection' : 'License Manager administrator' }}
                                    @if ($securityCode) · <strong>Reference:</strong> {{ $securityCode }} @endif
                                    @if ($securityLockedAt) · <strong>Locked at:</strong> {{ $securityLockedAt }} @endif
                                </div>
                            </div>
                        @endif
                        <div class="card bg-light-subtle border mx-auto text-start" style="max-width: 650px">
                            <div class="card-body">
                                <div class="fw-semibold mb-2">Contact the developer to request an unlock</div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <a class="btn btn-success" href="{{ $whatsapp }}" target="_blank" rel="noopener">
                                        <i class="ti ti-brand-whatsapp me-1"></i>WhatsApp {{ $whatsappNumber }}
                                    </a>
                                    <a class="btn btn-outline-primary" href="{{ $website }}" target="_blank" rel="noopener">
                                        <i class="ti ti-world me-1"></i>ashikul.info
                                    </a>
                                </div>
                                <div class="text-secondary mt-3">Domain: <strong>{{ $domain }}</strong></div>
                            </div>
                        </div>
                        <div class="text-secondary mt-3 small">Only the License Manager administrator can remove this lock.</div>
                    </div>
                @else

                @if ($statusMessage && ! $isActive && $status !== 'trial')
                    <div class="alert alert-warning">{{ $statusMessage }}</div>
                @endif

                @if (! $isActive)
                    <div class="alert alert-info">
                        No activation key is required during the trial. You can send up to <strong>{{ $sendLimit }} courier orders</strong> and run up to <strong>{{ $fraudLimit }} BD Courier searches</strong> free.
                    </div>
                    <div class="row row-cards mb-4">
                        <div class="col-md-6">
                            <div class="card card-sm"><div class="card-body">
                                <div class="d-flex justify-content-between"><strong>Courier sends</strong><span>{{ $sendUsed }}/{{ $sendLimit }}</span></div>
                                <div class="progress mt-2"><div class="progress-bar" style="width: {{ min(100, ($sendUsed / max(1,$sendLimit))*100) }}%"></div></div>
                                <div class="text-secondary mt-2">{{ max(0, $sendLimit-$sendUsed) }} free send(s) remaining</div>
                            </div></div>
                        </div>
                        <div class="col-md-6">
                            <div class="card card-sm"><div class="card-body">
                                <div class="d-flex justify-content-between"><strong>BD Courier searches</strong><span>{{ $fraudUsed }}/{{ $fraudLimit }}</span></div>
                                <div class="progress mt-2"><div class="progress-bar" style="width: {{ min(100, ($fraudUsed / max(1,$fraudLimit))*100) }}%"></div></div>
                                <div class="text-secondary mt-2">{{ max(0, $fraudLimit-$fraudUsed) }} free search(es) remaining</div>
                            </div></div>
                        </div>
                    </div>
                @endif

                @if ($isActive)
                    <div class="alert alert-success">
                        <strong>Online license active — unlimited usage</strong><br>
                        Key: {{ $mask ?: 'Registered' }}<br>
                        Domain: {{ $domain }}<br>
                        Activated: {{ $activatedAt ?: '—' }}<br>
                        Expires: {{ $expiresAt ?: 'Lifetime' }}<br>
                        Last verified: {{ $lastCheckedAt ?: '—' }}
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('multi-courier.license.refresh') }}">
                            @csrf
                            <button class="btn btn-outline-primary" type="submit"><i class="ti ti-refresh me-1"></i>Check License Status</button>
                        </form>
                        <form method="POST" action="{{ route('multi-courier.license.deactivate') }}" onsubmit="return confirm('Deregister this license and release {{ $domain }} from the license server?')">
                            @csrf
                            <button class="btn btn-danger" type="submit"><i class="ti ti-unlink me-1"></i>Deregister License</button>
                        </form>
                    </div>
                @else
                    <div class="alert alert-warning">
                        After either free limit is exhausted, that action stays locked until a license is activated. A license costs <strong>${{ number_format((float) $price, 2) }} {{ $currency }}</strong> and is registered online to this domain.
                    </div>
                    <form method="POST" action="{{ route('multi-courier.license.activate') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">Activation Key</label>
                            <input class="form-control @error('license_key') is-invalid @enderror" name="license_key" value="{{ old('license_key') }}" placeholder="MCBD-XXXX-XXXX-XXXX-XXXX" autocomplete="off" required>
                            @error('license_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3 text-secondary">This key will be registered through <strong>{{ parse_url($serverUrl, PHP_URL_HOST) }}</strong> for: <strong>{{ $domain }}</strong></div>
                        <button class="btn btn-primary" type="submit"><i class="ti ti-key me-1"></i>Register & Unlock Unlimited Usage</button>
                    </form>
                @endif
                @endif
            </x-core::card.body>
            <x-core::card.footer>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span>Purchase or get support:</span>
                    <a class="btn btn-success btn-sm" href="{{ $whatsapp }}" target="_blank" rel="noopener"><i class="ti ti-brand-whatsapp me-1"></i>WhatsApp</a>
                    <a class="btn btn-outline-primary btn-sm" href="{{ $website }}" target="_blank" rel="noopener"><i class="ti ti-world me-1"></i>ashikul.info</a>
                    <span class="ms-auto fw-semibold">Version: {{ $pluginVersion }} &nbsp; · &nbsp; Price: ${{ number_format((float) $price, 2) }}</span>
                </div>
            </x-core::card.footer>
        </x-core::card>
    </div>
</div>
@endsection

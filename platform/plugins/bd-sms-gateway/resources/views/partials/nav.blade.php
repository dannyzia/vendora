<div class="mb-3">
    <div class="btn-list">
        <a class="btn {{ request()->routeIs('bd-sms.index') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.index') }}"><i class="ti ti-layout-dashboard me-1"></i>Overview</a>
        <a class="btn {{ request()->routeIs('bd-sms.logs.*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.logs.index') }}"><i class="ti ti-list-details me-1"></i>Logs</a>
        <a class="btn {{ request()->routeIs('bd-sms.templates.*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.templates.index') }}"><i class="ti ti-template me-1"></i>Templates</a>
        <a class="btn {{ request()->routeIs('bd-sms.otps.*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.otps.index') }}"><i class="ti ti-shield-lock me-1"></i>OTP</a>
        <a class="btn {{ request()->routeIs('bd-sms.gateways.*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.gateways.index') }}"><i class="ti ti-plug-connected me-1"></i>Gateways</a>
        <a class="btn {{ request()->routeIs('bd-sms.admin-notifications*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.admin-notifications') }}"><i class="ti ti-bell-ringing me-1"></i>Admin SMS</a>
        <a class="btn {{ request()->routeIs('bd-sms.settings*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.settings') }}"><i class="ti ti-settings me-1"></i>Settings</a>
        <a class="btn {{ request()->routeIs('bd-sms.activation.*') ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('bd-sms.activation.index') }}"><i class="ti ti-key me-1"></i>License</a>
    </div>
</div>

@if(!request()->routeIs('bd-sms.activation.*'))
    @include('plugins/bd-sms-gateway::partials.trial-status')
@endif

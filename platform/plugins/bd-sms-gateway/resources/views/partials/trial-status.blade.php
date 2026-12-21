@php
    /** @var \Ashikul\BdSmsGateway\Services\LicenseManager $licenseManager */
    $licenseManager = app(\Ashikul\BdSmsGateway\Services\LicenseManager::class);
    $licenseStatus = $licenseManager->status();
    $isLicensed = (bool) ($licenseStatus['activated'] ?? false);
    $trialLimit = max(1, (int) ($licenseStatus['trial_limit'] ?? 100));
    $trialUsed = max(0, (int) ($licenseStatus['trial_used'] ?? 0));
    $trialRemaining = max(0, (int) ($licenseStatus['trial_remaining'] ?? ($trialLimit - $trialUsed)));
    $trialPercent = min(100, (int) round(($trialUsed / $trialLimit) * 100));
@endphp

<style>
    .bd-sms-trial-panel {
        border-radius: 10px;
        overflow: hidden;
    }

    .bd-sms-trial-progress {
        height: 8px;
        border-radius: 999px;
        overflow: hidden;
        background: rgba(32, 107, 196, .12);
    }

    .bd-sms-trial-progress > span {
        display: block;
        height: 100%;
        border-radius: inherit;
        transition: width .25s ease;
    }
</style>

@if($isLicensed)
    <div class="alert alert-success bd-sms-trial-panel d-flex align-items-center justify-content-between gap-3 mb-3">
        <div>
            <strong>BD SMS Gateway is licensed.</strong>
            <div class="small">All SMS, OTP and ecommerce notification features are available.</div>
        </div>
        <span class="badge bg-success-lt">Active license</span>
    </div>
@elseif($trialRemaining > 0)
    <div class="alert alert-warning bd-sms-trial-panel mb-3">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-2">
            <div>
                <strong>100-SMS free trial is active.</strong>
                <div class="small">
                    Only successfully accepted SMS count. Failed requests do not use the trial.
                </div>
            </div>

            <div class="text-end">
                <strong>{{ number_format($trialUsed) }} / {{ number_format($trialLimit) }}</strong>
                <div class="small">{{ number_format($trialRemaining) }} SMS remaining</div>
            </div>
        </div>

        <div class="bd-sms-trial-progress" role="progressbar"
            aria-valuenow="{{ $trialPercent }}" aria-valuemin="0" aria-valuemax="100">
            <span class="bg-warning" style="width: {{ $trialPercent }}%"></span>
        </div>
    </div>
@else
    <div class="alert alert-danger bd-sms-trial-panel d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <strong>Your 100-SMS trial has ended.</strong>
            <div class="small">Activate a license to continue SMS, OTP, test messages and order notifications.</div>
        </div>

        <a href="{{ route('bd-sms.activation.index') }}" class="btn btn-danger">
            <i class="ti ti-key me-1"></i>Activate license
        </a>
    </div>
@endif

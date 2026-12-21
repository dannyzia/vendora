<?php

namespace Ashikul\MultiCourier\Http\Controllers;

use Ashikul\MultiCourier\Services\LicenseService;
use Botble\Base\Http\Controllers\BaseController;
use Ashikul\MultiCourier\Support\PluginVersion;
use Illuminate\Http\Request;

class LicenseController extends BaseController
{
    public function index(LicenseService $license)
    {
        page_title()->setTitle('Multi Courier BD License');

        return view('plugins/multi-courier::license.index', [
            'isActive' => $license->isActive(true),
            'status' => $license->isSecurityLocked() ? 'locked' : $license->status(),
            'statusMessage' => $license->isSecurityLocked() ? $license->securityMessage() : $license->statusMessage(),
            'securityLocked' => $license->isSecurityLocked(),
            'securitySource' => $license->securitySource(),
            'securityCode' => $license->securityCode(),
            'securityLockedAt' => $license->securityLockedAt(),
            'domain' => $license->domain(),
            'mask' => setting('multi_courier_license_mask'),
            'activatedAt' => setting('multi_courier_license_activated_at'),
            'lastCheckedAt' => $license->lastCheckedAt(),
            'expiresAt' => $license->expiresAt(),
            'price' => config('plugins.multi-courier.licenses.price', 10),
            'currency' => config('plugins.multi-courier.licenses.currency', 'USD'),
            'website' => config('plugins.multi-courier.licenses.website', 'https://ashikul.info'),
            'whatsapp' => config('plugins.multi-courier.licenses.whatsapp', 'https://wa.me/8801671410831'),
            'whatsappNumber' => config('plugins.multi-courier.licenses.whatsapp_number', '+880 1671-410831'),
            'serverUrl' => config('plugins.multi-courier.licenses.server_url'),
            'sendUsed' => $license->courierSendCount(),
            'sendLimit' => LicenseService::FREE_COURIER_SENDS,
            'fraudUsed' => $license->fraudCheckCount(),
            'fraudLimit' => LicenseService::FREE_FRAUD_CHECKS,
            'pluginVersion' => PluginVersion::current(),
        ]);
    }

    public function activate(Request $request, LicenseService $license)
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:120'],
        ]);

        $result = $license->activate($data['license_key']);
        if (! $result['success']) {
            return back()->withInput()->withErrors(['license_key' => $result['message']]);
        }

        return redirect()->route('multi-courier.license')->with('success_msg', 'License activated and registered for ' . $license->domain() . '.');
    }

    public function refresh(LicenseService $license)
    {
        $result = $license->validateRemote();

        if (! $result['success']) {
            return redirect()->route('multi-courier.license')->with('error_msg', $result['message']);
        }

        return redirect()->route('multi-courier.license')->with('success_msg', 'License status refreshed successfully.');
    }

    public function deactivate(LicenseService $license)
    {
        $result = $license->deactivate();
        if (! $result['success']) {
            return redirect()->route('multi-courier.license')->with('error_msg', $result['message']);
        }

        return redirect()->route('multi-courier.license')->with('success_msg', 'License deregistered and the domain was released.');
    }
}

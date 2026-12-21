<?php

namespace Botble\InvoicePayment\Services;

class PaymentGatewayService
{
    public function getActiveGateways(): array
    {
        $gateways = [];

        // Ziraat Bank
        if (is_plugin_active('ziraat-bank')) {
            $gateways['ziraat-bank'] = [
                'id' => 'ziraat-bank',
                'name' => 'Ziraat Bank',
                'icon' => 'ti ti-building-bank',
            ];
        }

        // İş Bankası
        if (is_plugin_active('isbank')) {
            $gateways['isbank'] = [
                'id' => 'isbank',
                'name' => 'İş Bankası',
                'icon' => 'ti ti-building-bank',
            ];
        }

        // PayTR
        if (is_plugin_active('paytr')) {
            $gateways['paytr'] = [
                'id' => 'paytr',
                'name' => 'PayTR',
                'icon' => 'ti ti-credit-card',
            ];
        }

        // Iyzipay
        if (is_plugin_active('iyzipay')) {
            $gateways['iyzipay'] = [
                'id' => 'iyzipay',
                'name' => 'Iyzipay',
                'icon' => 'ti ti-credit-card',
            ];
        }

        return $gateways;
    }

    protected function getSetting(string $key, $default = null)
    {
        if (function_exists('setting')) {
            return setting($key, $default);
        }

        // Fallback: direkt database'den oku
        try {
            $setting = \Botble\Setting\Models\Setting::where('key', $key)->first();
            return $setting ? $setting->value : $default;
        } catch (\Exception $e) {
            return $default;
        }
    }

    public function getGatewayName(string $gatewayId): string
    {
        $gateways = $this->getActiveGateways();

        return $gateways[$gatewayId]['name'] ?? $gatewayId;
    }
}


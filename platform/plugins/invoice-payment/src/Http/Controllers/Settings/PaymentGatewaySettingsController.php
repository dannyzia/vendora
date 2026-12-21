<?php

namespace Botble\InvoicePayment\Http\Controllers\Settings;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Setting\Facades\Setting;
use Illuminate\Http\Request;

class PaymentGatewaySettingsController extends BaseController
{
    public function index()
    {
        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.payment_settings'));

        $gateways = [];
        
        // İş Bankası
        if (is_plugin_active('isbank')) {
            $gateways['isbank'] = [
                'name' => 'İş Bankası',
                'type' => 'bank',
                'merchant_id' => $this->getSetting('payment_isbank_merchant_id', 'isbank'),
                'store_key' => $this->getSetting('payment_isbank_store_key', 'isbank'),
                'test_mode' => $this->getSetting('payment_isbank_test_mode', 'isbank', 0),
            ];
        }
        
        // Ziraat Bank
        if (is_plugin_active('ziraat-bank')) {
            $gateways['ziraat-bank'] = [
                'name' => 'Ziraat Bank',
                'type' => 'bank',
                'merchant_id' => $this->getSetting('payment_ziraat_bank_merchant_id', 'ziraat-bank'),
                'store_key' => $this->getSetting('payment_ziraat_bank_store_key', 'ziraat-bank'),
                'test_mode' => $this->getSetting('payment_ziraat_bank_test_mode', 'ziraat-bank', 0),
            ];
        }

        // PayTR
        if (is_plugin_active('paytr')) {
            $gateways['paytr'] = [
                'name' => 'PayTR',
                'type' => 'payment',
                'merchant_id' => $this->getSetting('payment_paytr_merchant_id', 'paytr'),
                'merchant_key' => $this->getSetting('payment_paytr_merchant_key', 'paytr'),
                'merchant_salt' => $this->getSetting('payment_paytr_merchant_salt', 'paytr'),
            ];
        }

        // Iyzipay
        if (is_plugin_active('iyzipay')) {
            $gateways['iyzipay'] = [
                'name' => 'Iyzipay',
                'type' => 'payment',
                'api_key' => $this->getSetting('payment_iyzipay_api_key', 'iyzipay'),
                'secret_key' => $this->getSetting('payment_iyzipay_secret', 'iyzipay'),
                'test_mode' => $this->getSetting('payment_iyzipay_mode', 'iyzipay', 0),
            ];
        }

        return view('plugins/invoice-payment::settings', compact('gateways'));
    }

    public function update(Request $request, BaseHttpResponse $response)
    {
        // İş Bankası ayarları
        if (is_plugin_active('isbank')) {
            Setting::set('payment_isbank_merchant_id', $request->input('payment_isbank_merchant_id', ''));
            
            // Store key sadece doldurulmuşsa güncelle
            $storeKey = $request->input('payment_isbank_store_key');
            if (!empty($storeKey)) {
                Setting::set('payment_isbank_store_key', $storeKey);
            }
            
            Setting::set('payment_isbank_test_mode', $request->input('payment_isbank_test_mode', 0));
        }
        
        // Ziraat Bank ayarları
        if (is_plugin_active('ziraat-bank')) {
            Setting::set('payment_ziraat_bank_merchant_id', $request->input('payment_ziraat_bank_merchant_id', ''));
            
            // Store key sadece doldurulmuşsa güncelle
            $storeKey = $request->input('payment_ziraat_bank_store_key');
            if (!empty($storeKey)) {
                Setting::set('payment_ziraat_bank_store_key', $storeKey);
            }
            
            Setting::set('payment_ziraat_bank_test_mode', $request->input('payment_ziraat_bank_test_mode', 0));
        }

        // PayTR ayarları
        if (is_plugin_active('paytr')) {
            Setting::set('payment_paytr_merchant_id', $request->input('payment_paytr_merchant_id', ''));
            
            // Merchant key sadece doldurulmuşsa güncelle
            $merchantKey = $request->input('payment_paytr_merchant_key');
            if (!empty($merchantKey)) {
                Setting::set('payment_paytr_merchant_key', $merchantKey);
            }
            
            // Merchant salt sadece doldurulmuşsa güncelle
            $merchantSalt = $request->input('payment_paytr_merchant_salt');
            if (!empty($merchantSalt)) {
                Setting::set('payment_paytr_merchant_salt', $merchantSalt);
            }
        }

        // Iyzipay ayarları
        if (is_plugin_active('iyzipay')) {
            Setting::set('payment_iyzipay_api_key', $request->input('payment_iyzipay_api_key', ''));
            
            // Secret key sadece doldurulmuşsa güncelle
            $secretKey = $request->input('payment_iyzipay_secret_key');
            if (!empty($secretKey)) {
                Setting::set('payment_iyzipay_secret', $secretKey);
            }
            
            Setting::set('payment_iyzipay_mode', $request->input('payment_iyzipay_test_mode', 0));
        }

        Setting::save();

        return $response
            ->setMessage(trans('core/base::notices.update_success_message'))
            ->setNextUrl(route('invoice-payment.settings'));
    }

    protected function getSetting(string $key, string $pluginId = null, $default = null)
    {
        if (function_exists('get_payment_setting') && $pluginId) {
            // Extract the actual setting key (e.g., 'merchant_id', 'api_key')
            $settingKey = str_replace([
                'payment_isbank_', 
                'payment_ziraat_bank_', 
                'payment_paytr_', 
                'payment_iyzipay_',
                'payment_'
            ], '', $key);
            
            // Map setting keys for different gateways
            if ($pluginId === 'iyzipay' && $settingKey === 'secret') {
                $settingKey = 'secret';
            } elseif ($pluginId === 'iyzipay' && $settingKey === 'api_key') {
                $settingKey = 'api_key';
            } elseif ($pluginId === 'iyzipay' && $settingKey === 'mode') {
                $settingKey = 'mode';
            } elseif ($pluginId === 'paytr' && $settingKey === 'merchant_salt') {
                $settingKey = 'merchant_salt';
            } elseif ($pluginId === 'paytr' && $settingKey === 'merchant_key') {
                $settingKey = 'merchant_key';
            } elseif ($pluginId === 'paytr' && $settingKey === 'merchant_id') {
                $settingKey = 'merchant_id';
            }
            
            return get_payment_setting($settingKey, $pluginId, $default);
        }

        if (function_exists('setting')) {
            return setting($key, $default);
        }

        return $default;
    }
}


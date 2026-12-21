<?php

namespace Ashikul\BdSmsGateway;

use Botble\PluginManagement\Abstracts\PluginOperationAbstract;
use Throwable;

class Plugin extends PluginOperationAbstract
{
    public static function activate(): void
    {
        try {
            $defaults = [
                'enabled' => '0',
                'license_key_hash' => '',
                'license_key_last4' => '',
                'license_domain' => '',
                'license_activated_at' => '',
            'license_status' => 'inactive',
            'license_last_checked_at' => '',
            'license_last_valid_at' => '',
            'license_expires_at' => '',
            'license_type' => '',
            'license_last_error' => '',
            'trial_limit' => '100',
            'trial_used' => '0',
            'trial_baseline_count' => '',
            'trial_started_at' => '',
            'trial_enabled' => '1',
            'license_instance_id' => '',
                'default_gateway' => 'bulksmsbd',
                'request_timeout' => '20',
                'connect_timeout' => '5',
                'retry_attempts' => '1',
                'queue_enabled' => '0',
                'queue_worker_confirmed' => '0',
                'queue_name' => 'sms',
                'max_per_recipient_hour' => '20',
                'global_per_minute' => '100',
                'otp_enabled' => '1',
                'phone_auth_enabled' => '1',
                'auth_mode' => 'otp_only',
                'otp_length' => '6',
                'otp_ttl' => '300',
                'otp_max_attempts' => '5',
                'otp_resend_cooldown' => '60',
                'otp_requests_phone_hour' => '5',
                'otp_requests_ip_hour' => '20',
                'verification_remember_minutes' => '1440',
                'registration_otp' => '0',
                'login_otp' => '0',
                'password_reset_otp' => '0',
                'checkout_otp' => '0',
                'checkout_min_total' => '0',
                'skip_verified_checkout' => '1',
                'ecommerce_notifications_enabled' => '1',
                'customer_new_order_sms' => '1',
                'admin_new_order_sms' => '1',
                'customer_status_sms' => '1',
                'customer_payment_sms' => '1',
                'customer_shipping_sms' => '1',
            ];

            $store = setting();

            foreach ($defaults as $key => $value) {
                $fullKey = 'bd_sms_' . $key;

                if (setting($fullKey) === null) {
                    $store->set($fullKey, $value);
                }
            }

            $store->save();

            if ((int) setting('bd_sms_trial_limit', 0) <= 0) {
                $store->set('bd_sms_trial_limit', '100');
            }

            if (setting('bd_sms_trial_baseline_count') === null
                || setting('bd_sms_trial_baseline_count') === '') {
                $acceptedCount = 0;

                if (\Illuminate\Support\Facades\Schema::hasTable('bd_sms_logs')) {
                    $acceptedCount = (int) \Illuminate\Support\Facades\DB::table('bd_sms_logs')
                        ->whereIn('status', ['accepted', 'sent', 'delivered'])
                        ->count();
                }

                $store->set('bd_sms_trial_baseline_count', (string) $acceptedCount);
                $store->set('bd_sms_trial_started_at', now()->toDateTimeString());
                $store->set('bd_sms_trial_enabled', '1');
            }

            $store->save();
        } catch (Throwable) {
            // Activation migrations/settings may be handled by the plugin
            // manager in a separate step. Never leave the plugin half-enabled.
        }
    }

    public static function deactivate(): void
    {
    }

    public static function remove(): void
    {
        // Keep logs, templates and credentials on removal to prevent accidental
        // data loss. They can be removed manually after taking a backup.
    }
}

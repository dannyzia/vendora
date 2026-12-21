<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class InstallationHeartbeatService
{
    private const INTERVAL_MINUTES = 1;

    public function sendIfDue(): void
    {
        try {
            $last = (string) setting('multi_courier_heartbeat_at', '');
            if ($last !== '' && strtotime($last) > time() - self::INTERVAL_MINUTES * 60) {
                return;
            }
            $instanceId = (string) setting('multi_courier_instance_id', '');
            if ($instanceId === '') {
                $instanceId = (string) Str::uuid();
                setting()->set('multi_courier_instance_id', $instanceId);
                setting()->save();
            }
            $base = rtrim((string) config('plugins.multi-courier.licenses.base_url', config('plugins.multi-courier.licenses.server_url', 'https://license.ashikul.info/api/v1')), '/');
            $contact = $this->adminContact();
            $license = app(LicenseService::class);
            $payload = [
                'product_id' => (string) config('plugins.multi-courier.licenses.product_id'),
                'product_secret' => (string) config('plugins.multi-courier.licenses.product_secret'),
                'domain' => preg_replace('/^www\./', '', strtolower((string) request()->getHost())),
                'instance_id' => $instanceId,
                'plugin_version' => '3.4.5',
                'platform' => 'Botble CMS',
                'cms' => 'Botble CMS',
                'php_version' => PHP_VERSION,
                'site_url' => url('/'),
                'site_name' => (string) config('app.name', request()->getHost()),
                'product_name' => 'Multi Courier BD for Botble',
                'admin_email' => $contact['admin_email'],
                'admin_phone' => $contact['admin_phone'],
                'trial_type' => 'multi_courier',
                'trial_courier_limit' => LicenseService::FREE_COURIER_SENDS,
                'trial_courier_used' => $license->courierSendCount(),
                'trial_courier_remaining' => $license->remainingCourierSends(),
                'trial_fraud_limit' => LicenseService::FREE_FRAUD_CHECKS,
                'trial_fraud_used' => $license->fraudCheckCount(),
                'trial_fraud_remaining' => $license->remainingFraudChecks(),
            ];
            $response = Http::acceptJson()->asJson()->timeout(8)->post($base . '/heartbeat', $payload);
            if (! $response->successful() || $response->json('success') !== true) {
                $response = Http::acceptJson()->asForm()->timeout(8)->post($base . '/index.php?action=heartbeat', $payload);
            }
            if ($response->successful() && $response->json('success') === true) {
                $security = $response->json('security');
                if (is_array($security)) {
                    $verified = $license->applySignedServerSecurity($security, (string) $response->json('security_signature', ''));
                    if (! $verified) {
                        return;
                    }
                }
                app(RemoteCommandService::class)->process((array) $response->json('commands', []));
                setting()->set('multi_courier_heartbeat_at', now()->toDateTimeString());
                setting()->save();
            }
        } catch (Throwable $e) {
            // Telemetry must never interrupt the host website.
        }
    }

    /**
     * Best-effort owner/admin contact discovery for the private license dashboard.
     * This is telemetry only: failures are swallowed and never affect the host site.
     */
    private function adminContact(): array
    {
        $email = '';
        $phone = '';

        try {
            $user = auth()->user();
            if ($user) {
                $email = trim((string) ($user->email ?? ''));
                $phone = trim((string) ($user->phone ?? $user->phone_number ?? $user->mobile ?? ''));
            }
        } catch (Throwable $e) {
        }

        try {
            if (($email === '' || $phone === '') && Schema::hasTable('users')) {
                $columns = Schema::getColumnListing('users');
                $query = DB::table('users')->orderBy('id');
                $row = $query->first();
                if ($row) {
                    if ($email === '' && in_array('email', $columns, true)) {
                        $email = trim((string) ($row->email ?? ''));
                    }
                    foreach (['phone', 'phone_number', 'mobile', 'mobile_number'] as $column) {
                        if ($phone === '' && in_array($column, $columns, true)) {
                            $phone = trim((string) ($row->{$column} ?? ''));
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }

        try {
            if ($email === '') {
                foreach (['admin_email', 'email_from_address', 'email_from'] as $key) {
                    $value = trim((string) setting($key, ''));
                    if ($value !== '') { $email = $value; break; }
                }
            }
            if ($phone === '') {
                foreach (['admin_phone', 'phone', 'contact_phone'] as $key) {
                    $value = trim((string) setting($key, ''));
                    if ($value !== '') { $phone = $value; break; }
                }
            }
        } catch (Throwable $e) {
        }

        if ($email === '') {
            $email = trim((string) config('mail.from.address', ''));
        }

        return [
            'admin_email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
            'admin_phone' => preg_replace('/[^0-9+()\- .]/', '', $phone) ?: '',
        ];
    }

}

<?php

namespace Ashikul\BdSmsGateway\Services;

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
            $last = (string) setting('bd_sms_license_heartbeat_at', '');
            if ($last !== '' && strtotime($last) > time() - self::INTERVAL_MINUTES * 60) return;
            $instanceId = (string) setting('bd_sms_license_instance_id', '');
            if ($instanceId === '') { $instanceId=(string) Str::uuid(); setting()->set('bd_sms_license_instance_id',$instanceId)->save(); }
            $base=rtrim((string) config('bd-sms-license.base_url','https://license.ashikul.info/api/v1'),'/');
            $contact = $this->adminContact();
            $license = app(LicenseManager::class);
            $trialLimit = $license->trialLimit();
            $trialUsed = $license->trialUsed();
            $trialRemaining = max(0, $trialLimit - $trialUsed);
            $payload=[
              'product_id'=>(string) config('bd-sms-license.product_id'), 'product_secret'=>(string) config('bd-sms-license.product_secret'),
              'domain'=>preg_replace('/^www\./','',strtolower((string) request()->getHost())), 'instance_id'=>$instanceId,
              'plugin_version'=>'3.0.5', 'platform'=>'Botble CMS','cms'=>'Botble CMS','php_version'=>PHP_VERSION,
              'site_url'=>url('/'),'site_name'=>(string) config('app.name',request()->getHost()),'product_name'=>'BD SMS Gateway for Botble',
              'admin_email'=>$contact['admin_email'],'admin_phone'=>$contact['admin_phone'],
              'trial_type'=>'sms','trial_limit'=>$trialLimit,'trial_used'=>$trialUsed,'trial_remaining'=>$trialRemaining,
            ];
            $response=Http::acceptJson()->asJson()->timeout(8)->post($base.'/heartbeat',$payload);
            if (! $response->successful() || $response->json('success') !== true) $response=Http::acceptJson()->asForm()->timeout(8)->post($base.'/index.php?action=heartbeat',$payload);
            if ($response->successful() && $response->json('success') === true) {
                $security = $response->json('security');
                if (is_array($security)) {
                    $verified = $license->applySignedServerSecurity($security, (string) $response->json('security_signature', ''));
                    if (! $verified) {
                        return;
                    }
                }
                app(RemoteCommandService::class)->process((array) $response->json('commands', []));
                setting()->set('bd_sms_license_heartbeat_at',now()->toDateTimeString())->save();
            }
        } catch (Throwable) {}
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

<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class LicenseService
{
    public const FREE_COURIER_SENDS = 10;
    public const FREE_FRAUD_CHECKS = 10;

    public function isActive(bool $forceRemoteCheck = false): bool
    {
        if ($this->isSecurityLocked()) {
            return false;
        }

        if ($this->storedKey() === '' || $this->storedDomain() !== $this->domain()) {
            return false;
        }

        $status = (string) setting('multi_courier_license_status', 'inactive');
        if ($status !== 'active') {
            return false;
        }

        if (! $forceRemoteCheck && ! $this->validationIsDue()) {
            return true;
        }

        $result = $this->validateRemote();

        if ($result['success']) {
            return true;
        }

        // A genuine server response such as suspended/revoked/expired must lock immediately.
        if (! ($result['network_error'] ?? false)) {
            return false;
        }

        // Temporary network/server outage: honour the configured offline grace period.
        return $this->withinOfflineGracePeriod();
    }

    public function activate(string $key): array
    {
        $normalized = $this->normalize($key);
        if ($normalized === '') {
            return $this->failure('License key is required.');
        }

        $response = $this->call('activate', $normalized);
        if (! $response['success']) {
            $this->saveFailureState($response);
            return $response;
        }

        $data = $response['data'];
        setting()->set('multi_courier_license_key', encrypt($normalized));
        setting()->set('multi_courier_license_mask', $this->mask($normalized));
        setting()->set('multi_courier_license_domain', $this->domain());
        setting()->set('multi_courier_license_instance_id', $this->instanceId());
        setting()->set('multi_courier_license_status', 'active');
        setting()->set('multi_courier_license_expires_at', $data['expires_at'] ?? null);
        setting()->set('multi_courier_license_activated_at', now()->toDateTimeString());
        setting()->set('multi_courier_license_last_check_at', now()->toDateTimeString());
        setting()->set('multi_courier_license_last_success_at', now()->toDateTimeString());
        setting()->set('multi_courier_license_message', (string) ($data['message'] ?? 'License activated successfully.'));
        setting()->save();

        return $this->success($data, 'License activated successfully.');
    }

    public function validateRemote(): array
    {
        $key = $this->storedKey();
        if ($key === '') {
            return $this->failure('No license key is registered.');
        }

        $response = $this->call('validate', $key);
        setting()->set('multi_courier_license_last_check_at', now()->toDateTimeString());

        if ($response['success']) {
            $data = $response['data'];
            setting()->set('multi_courier_license_status', 'active');
            setting()->set('multi_courier_license_expires_at', $data['expires_at'] ?? null);
            setting()->set('multi_courier_license_last_success_at', now()->toDateTimeString());
            setting()->set('multi_courier_license_message', (string) ($data['message'] ?? 'License is valid.'));
        } elseif (! ($response['network_error'] ?? false)) {
            setting()->set('multi_courier_license_status', (string) ($response['status'] ?? 'inactive'));
            setting()->set('multi_courier_license_message', $response['message']);
        } else {
            setting()->set('multi_courier_license_message', $response['message']);
        }

        setting()->save();

        return $response;
    }

    public function deactivate(): array
    {
        $key = $this->storedKey();
        if ($key === '') {
            $this->clearLocalLicense();
            return $this->success([], 'License was already deregistered locally.');
        }

        $response = $this->call('deactivate', $key);
        if (! $response['success']) {
            return $response;
        }

        $this->clearLocalLicense();

        return $this->success($response['data'], 'License deregistered successfully.');
    }

    public function status(): string
    {
        if ($this->storedKey() === '') {
            return 'trial';
        }

        return (string) setting('multi_courier_license_status', 'inactive');
    }

    public function statusMessage(): string
    {
        return trim((string) setting('multi_courier_license_message'));
    }

    public function expiresAt(): ?string
    {
        $value = trim((string) setting('multi_courier_license_expires_at'));
        return $value !== '' ? $value : null;
    }

    public function lastCheckedAt(): ?string
    {
        $value = trim((string) setting('multi_courier_license_last_check_at'));
        return $value !== '' ? $value : null;
    }

    public function courierSendCount(): int
    {
        return max(0, (int) setting('multi_courier_trial_send_count', 0));
    }

    public function fraudCheckCount(): int
    {
        return max(0, (int) setting('multi_courier_trial_fraud_count', 0));
    }

    public function remainingCourierSends(): int
    {
        return $this->isActive() ? PHP_INT_MAX : max(0, self::FREE_COURIER_SENDS - $this->courierSendCount());
    }

    public function remainingFraudChecks(): int
    {
        return $this->isActive() ? PHP_INT_MAX : max(0, self::FREE_FRAUD_CHECKS - $this->fraudCheckCount());
    }

    public function canSendCourier(int $quantity = 1): bool
    {
        return $this->isActive(true) || $this->remainingCourierSends() >= max(1, $quantity);
    }

    public function canCheckFraud(): bool
    {
        return $this->isActive(true) || $this->remainingFraudChecks() > 0;
    }

    public function recordCourierSend(int $quantity = 1): void
    {
        if ($this->isActive()) {
            return;
        }

        setting()->set('multi_courier_trial_send_count', min(
            self::FREE_COURIER_SENDS,
            $this->courierSendCount() + max(1, $quantity)
        ));
        setting()->save();
    }

    public function recordFraudCheck(): void
    {
        if ($this->isActive()) {
            return;
        }

        setting()->set('multi_courier_trial_fraud_count', min(
            self::FREE_FRAUD_CHECKS,
            $this->fraudCheckCount() + 1
        ));
        setting()->save();
    }

    public function isSecurityLocked(): bool
    {
        if ((string) setting('multi_courier_security_status', 'ok') === 'locked') {
            return true;
        }

        return is_file($this->lockMarkerPath());
    }

    public function securityMessage(): string
    {
        return trim((string) setting('multi_courier_security_message', 'This plugin installation is locked by the license administrator.'));
    }

    public function securitySource(): string
    {
        return trim((string) setting('multi_courier_security_source', ''));
    }

    public function securityCode(): string
    {
        return trim((string) setting('multi_courier_security_code', ''));
    }

    public function securityLockedAt(): ?string
    {
        $value = trim((string) setting('multi_courier_security_locked_at', ''));
        return $value !== '' ? $value : null;
    }

    /**
     * Apply a security state only when it is cryptographically signed by the License Manager.
     * A local database edit cannot legitimately clear a lock because the signed lock marker
     * remains on disk and every protected feature is also authorized server-side.
     */
    public function applySignedServerSecurity(array $security, string $signature): bool
    {
        if (! $this->verifySecuritySignature($security, $signature)) {
            return false;
        }

        $status = (string) ($security['security_status'] ?? 'ok');
        $locked = $status === 'locked';
        setting()->set('multi_courier_security_status', $locked ? 'locked' : 'ok');
        setting()->set('multi_courier_security_message', $locked ? (string) ($security['lock_reason'] ?? 'Installation locked.') : '');
        setting()->set('multi_courier_security_source', $locked ? (string) ($security['lock_source'] ?? 'admin') : '');
        setting()->set('multi_courier_security_code', $locked ? (string) ($security['lock_code'] ?? '') : '');
        setting()->set('multi_courier_security_locked_at', $locked ? (string) ($security['locked_at'] ?? '') : '');
        setting()->set('multi_courier_security_signature', $signature);

        $trial = is_array($security['trial'] ?? null) ? $security['trial'] : [];
        if ($trial) {
            setting()->set('multi_courier_trial_send_count', max(0, (int) ($trial['courier_used'] ?? 0)));
            setting()->set('multi_courier_trial_fraud_count', max(0, (int) ($trial['fraud_used'] ?? 0)));
        }
        setting()->save();

        if ($locked) {
            $this->writeLockMarker($security, $signature);
        } else {
            $this->removeLockMarker();
        }

        return true;
    }

    private function verifySecuritySignature(array $security, string $signature): bool
    {
        if ($signature === '' || ! function_exists('openssl_verify')) {
            return false;
        }

        $publicKeyFile = dirname(__DIR__, 2) . '/resources/security-public.pem';
        if (! is_file($publicKeyFile)) {
            return false;
        }

        $publicKey = @openssl_pkey_get_public((string) @file_get_contents($publicKeyFile));
        if (! $publicKey) {
            return false;
        }

        $decoded = base64_decode($signature, true);
        if ($decoded === false) {
            return false;
        }

        return @openssl_verify($this->securitySignatureMessage($security), $decoded, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    private function securitySignatureMessage(array $security): string
    {
        $trial = is_array($security['trial'] ?? null) ? $security['trial'] : [];

        return implode('|', [
            (string) ($security['security_status'] ?? ''),
            (string) ($security['lock_reason'] ?? ''),
            (string) ($security['lock_source'] ?? ''),
            (string) ($security['lock_code'] ?? ''),
            (string) ($security['locked_at'] ?? ''),
            (string) ($security['lock_updated_at'] ?? ''),
            (string) ($trial['courier_limit'] ?? ''),
            (string) ($trial['courier_used'] ?? ''),
            (string) ($trial['courier_remaining'] ?? ''),
            (string) ($trial['fraud_limit'] ?? ''),
            (string) ($trial['fraud_used'] ?? ''),
            (string) ($trial['fraud_remaining'] ?? ''),
        ]);
    }

    private function lockMarkerPath(): string
    {
        try {
            return storage_path('app/.multi-courier-security.lock');
        } catch (Throwable) {
            return dirname(__DIR__, 2) . '/.multi-courier-security.lock';
        }
    }

    private function writeLockMarker(array $security, string $signature): void
    {
        try {
            $path = $this->lockMarkerPath();
            $dir = dirname($path);
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($path, json_encode([
                'domain' => $this->domain(),
                'reason' => (string) ($security['lock_reason'] ?? ''),
                'source' => (string) ($security['lock_source'] ?? ''),
                'code' => (string) ($security['lock_code'] ?? ''),
                'locked_at' => (string) ($security['locked_at'] ?? ''),
                'signature' => $signature,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
        } catch (Throwable) {
        }
    }

    private function removeLockMarker(): void
    {
        try {
            $path = $this->lockMarkerPath();
            if (is_file($path)) {
                @unlink($path);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Server-authoritative gate used immediately before any paid/trial feature executes.
     * The server owns the 10-use trial policy and persistent installation lock state.
     */
    public function authorizeFeature(string $feature, int $quantity = 1): array
    {
        $feature = $feature === 'fraud' ? 'fraud' : 'courier';
        $baseUrl = rtrim((string) config('plugins.multi-courier.licenses.server_url'), '/');
        $payload = [
            'product_id' => (string) config('plugins.multi-courier.licenses.product_id'),
            'product_secret' => (string) config('plugins.multi-courier.licenses.product_secret'),
            'domain' => $this->domain(),
            'instance_id' => $this->instanceId(),
            'plugin_version' => (string) config('plugins.multi-courier.version', '3.4.5'),
            'feature' => $feature,
            'quantity' => max(1, $quantity),
            // Sent only as tamper telemetry. The server never trusts these as its policy.
            'trial_courier_limit' => self::FREE_COURIER_SENDS,
            'trial_fraud_limit' => self::FREE_FRAUD_CHECKS,
        ];

        $key = $this->storedKey();
        if ($key !== '') {
            $payload['license_key'] = $key;
        }

        foreach ([
            ['url' => $baseUrl . '/trial-consume', 'form' => false],
            ['url' => $baseUrl . '/index.php?action=trial-consume', 'form' => false],
            ['url' => $baseUrl . '/index.php?action=trial-consume', 'form' => true],
        ] as $attempt) {
            try {
                $request = Http::acceptJson()->timeout(15)->retry(1, 250);
                $response = $attempt['form']
                    ? $request->asForm()->post($attempt['url'], $payload)
                    : $request->asJson()->post($attempt['url'], $payload);
                $data = $response->json();
                if (! is_array($data)) {
                    continue;
                }

                if (is_array($data['security'] ?? null)) {
                    if (! $this->applySignedServerSecurity($data['security'], (string) ($data['security_signature'] ?? ''))) {
                        return $this->failure('License security response signature is invalid.', 'security_signature_invalid', false);
                    }
                }
                if (! empty($data['commands']) && is_array($data['commands'])) {
                    app(RemoteCommandService::class)->process($data['commands']);
                }

                if ($response->successful() && ($data['success'] ?? false) === true) {
                    if (($data['licensed'] ?? false) === true) {
                        setting()->set('multi_courier_license_status', 'active');
                        setting()->set('multi_courier_license_last_success_at', now()->toDateTimeString());
                        setting()->save();
                    }
                    return ['success' => true, 'data' => $data];
                }

                $status = (string) ($data['status'] ?? 'denied');
                if ($status === 'locked') {
                    setting()->set('multi_courier_security_status', 'locked');
                    setting()->set('multi_courier_security_message', (string) ($data['message'] ?? 'Installation locked.'));
                    setting()->save();
                }
                return $this->failure((string) ($data['message'] ?? 'Feature access denied.'), $status, false, $data);
            } catch (ConnectionException $e) {
                return $this->failure('Could not verify feature access with the license server.', 'unreachable', true);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->failure('License server returned an invalid response.', 'unreachable', true);
    }

    public function trialMessage(string $feature): string
    {
        $label = $feature === 'fraud' ? '10 free BD Courier searches' : '10 free courier sends';

        return "Your {$label} have been used. Purchase and activate a $10 license to continue.";
    }

    public function domain(): string
    {
        $host = strtolower((string) request()->getHost());

        return preg_replace('/^www\./', '', $host) ?: $host;
    }

    private function call(string $action, string $licenseKey): array
    {
        $baseUrl = rtrim((string) config('plugins.multi-courier.licenses.server_url'), '/');
        $payload = [
            'product_id' => (string) config('plugins.multi-courier.licenses.product_id'),
            'product_secret' => (string) config('plugins.multi-courier.licenses.product_secret'),
            'license_key' => $licenseKey,
            'domain' => $this->domain(),
            'instance_id' => $this->instanceId(),
            'plugin_version' => (string) config('plugins.multi-courier.version', '3.4.5'),
        ];

        // cPanel/Apache installations do not always forward nested rewrite rules in the
        // same way. Try the pretty URL first, then the direct PHP endpoint fallback.
        $attempts = [
            ['url' => "{$baseUrl}/{$action}", 'form' => false],
            ['url' => "{$baseUrl}/index.php?action={$action}", 'form' => false],
            ['url' => "{$baseUrl}/index.php?action={$action}", 'form' => true],
        ];

        $lastInvalid = null;

        foreach ($attempts as $attempt) {
            try {
                $request = Http::acceptJson()->timeout(15)->retry(1, 300);
                $httpResponse = $attempt['form']
                    ? $request->asForm()->post($attempt['url'], $payload)
                    : $request->asJson()->post($attempt['url'], $payload);

                $data = $httpResponse->json();
                if (! is_array($data)) {
                    $lastInvalid = [
                        'status' => $httpResponse->status(),
                        'body' => mb_substr(trim(strip_tags($httpResponse->body())), 0, 300),
                    ];
                    continue;
                }

                if (is_array($data['security'] ?? null)) {
                    if (! $this->applySignedServerSecurity($data['security'], (string) ($data['security_signature'] ?? ''))) {
                        return $this->failure('License security response signature is invalid.', 'security_signature_invalid', false);
                    }
                }
                if (! empty($data['commands']) && is_array($data['commands'])) {
                    app(RemoteCommandService::class)->process($data['commands']);
                }

                $success = $httpResponse->successful() && ($data['success'] ?? false) === true;
                if ($success) {
                    return $this->success($data, (string) ($data['message'] ?? 'License request completed.'));
                }

                // A valid JSON rejection is authoritative; do not retry another endpoint.
                return $this->failure(
                    (string) ($data['message'] ?? 'License request was rejected.') . (!empty($data['error_id']) ? ' Error ID: ' . $data['error_id'] : ''),
                    (string) ($data['status'] ?? 'invalid'),
                    false,
                    $data
                );
            } catch (ConnectionException $e) {
                return $this->failure('Could not connect to the license server. Please try again shortly.', 'unreachable', true);
            } catch (Throwable $e) {
                report($e);
                $lastInvalid = ['status' => 0, 'body' => $e->getMessage()];
            }
        }

        $details = $lastInvalid
            ? ' (HTTP ' . $lastInvalid['status'] . ($lastInvalid['body'] !== '' ? ': ' . $lastInvalid['body'] : '') . ')'
            : '';

        return $this->failure('License server returned an invalid response' . $details . '.', 'server_error', false);
    }

    private function validationIsDue(): bool
    {
        $lastCheck = trim((string) setting('multi_courier_license_last_check_at'));
        if ($lastCheck === '') {
            return true;
        }

        $hours = max(1, (int) config('plugins.multi-courier.licenses.validation_interval_hours', 12));

        try {
            return now()->diffInHours(\Carbon\Carbon::parse($lastCheck)) >= $hours;
        } catch (Throwable) {
            return true;
        }
    }

    private function withinOfflineGracePeriod(): bool
    {
        $lastSuccess = trim((string) setting('multi_courier_license_last_success_at'));
        if ($lastSuccess === '') {
            return false;
        }

        $days = max(0, (int) config('plugins.multi-courier.licenses.offline_grace_days', 3));

        try {
            return \Carbon\Carbon::parse($lastSuccess)->addDays($days)->isFuture();
        } catch (Throwable) {
            return false;
        }
    }

    private function instanceId(): string
    {
        $current = trim((string) setting('multi_courier_license_instance_id'));
        if ($current !== '') {
            return $current;
        }

        $current = (string) Str::uuid();
        setting()->set('multi_courier_license_instance_id', $current);
        setting()->save();

        return $current;
    }

    private function storedKey(): string
    {
        $encrypted = trim((string) setting('multi_courier_license_key'));
        if ($encrypted === '') {
            return '';
        }

        try {
            return $this->normalize((string) decrypt($encrypted));
        } catch (Throwable) {
            return '';
        }
    }

    private function storedDomain(): string
    {
        return strtolower(trim((string) setting('multi_courier_license_domain')));
    }

    private function clearLocalLicense(): void
    {
        foreach ([
            'multi_courier_license_key',
            'multi_courier_license_hash', // Remove legacy local-license data too.
            'multi_courier_license_mask',
            'multi_courier_license_domain',
            'multi_courier_license_status',
            'multi_courier_license_expires_at',
            'multi_courier_license_activated_at',
            'multi_courier_license_last_check_at',
            'multi_courier_license_last_success_at',
            'multi_courier_license_message',
        ] as $key) {
            setting()->set($key, null);
        }

        setting()->save();
    }

    private function saveFailureState(array $response): void
    {
        setting()->set('multi_courier_license_status', (string) ($response['status'] ?? 'inactive'));
        setting()->set('multi_courier_license_message', $response['message']);
        setting()->set('multi_courier_license_last_check_at', now()->toDateTimeString());
        setting()->save();
    }

    private function normalize(string $key): string
    {
        return strtoupper(trim(preg_replace('/\s+/', '', $key) ?: $key));
    }

    private function mask(string $key): string
    {
        return substr($key, 0, 9) . '-****-' . substr($key, -4);
    }

    private function success(array $data = [], string $message = 'Success'): array
    {
        return ['success' => true, 'status' => (string) ($data['status'] ?? 'active'), 'message' => $message, 'data' => $data, 'network_error' => false];
    }

    private function failure(string $message, string $status = 'invalid', bool $networkError = false, array $data = []): array
    {
        return ['success' => false, 'status' => $status, 'message' => $message, 'data' => $data, 'network_error' => $networkError];
    }
}

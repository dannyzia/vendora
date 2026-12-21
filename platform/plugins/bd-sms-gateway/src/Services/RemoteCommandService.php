<?php

namespace Ashikul\BdSmsGateway\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class RemoteCommandService
{
    public function __construct(private SettingsRepository $settings) {}

    public function process(array $commands): void
    {
        foreach ($commands as $command) {
            if (! is_array($command) || empty($command['id']) || empty($command['command'])) continue;
            $state = 'completed';
            try { $result = $this->execute((string) $command['command'], is_array($command['payload'] ?? null) ? $command['payload'] : []); }
            catch (Throwable $e) { $state = 'failed'; $result = ['message' => $e->getMessage()]; }
            $this->acknowledge((int) $command['id'], $state, $result);
        }
    }

    private function execute(string $command, array $payload): array
    {
        return match ($command) {
            'install_license' => $this->installLicense($payload),
            'suspend' => $this->setStatus('suspended', (string) ($payload['reason'] ?? 'Suspended by license administrator.')),
            'unsuspend' => $this->refresh('License restored and validated.'),
            'revoke' => $this->setStatus('revoked', (string) ($payload['reason'] ?? 'License revoked by administrator.')),
            'refresh_license' => $this->refresh('License refreshed successfully.'),
            'sync_installation' => ['message' => 'Installation synchronized by heartbeat.'],
            'security_lock' => ['message' => 'Security lock synchronized from signed License Manager state.'],
            'security_unlock' => ['message' => 'Security unlock synchronized from signed License Manager state.'],
            'clear_cache' => $this->artisan('optimize:clear', 'Application caches cleared.'),
            'run_migrations' => $this->artisan('migrate', 'Database migrations completed.', ['--force' => true]),
            default => throw new RuntimeException('Unsupported remote command: ' . $command),
        };
    }

    private function installLicense(array $payload): array
    {
        $key = trim((string) ($payload['license_key'] ?? ''));
        if ($key === '') throw new RuntimeException('Remote license key is missing.');
        [$ok, $message] = app(LicenseManager::class)->activate($key);
        if (! $ok) throw new RuntimeException($message ?: 'Remote license activation failed.');
        return ['message' => $message ?: 'License installed and activated.'];
    }

    private function setStatus(string $status, string $message): array
    {
        $this->settings->set(['license_status' => $status, 'license_last_error' => $message, 'license_last_checked_at' => now()->toDateTimeString()]);
        return ['message' => $message, 'status' => $status];
    }

    private function refresh(string $successMessage): array
    {
        [$ok, $message] = app(LicenseManager::class)->refresh();
        if (! $ok) throw new RuntimeException($message ?: 'License refresh failed.');
        return ['message' => $successMessage, 'status' => 'active'];
    }

    private function artisan(string $command, string $message, array $arguments = []): array
    {
        Artisan::call($command, $arguments);
        return ['message' => $message, 'output' => trim(Artisan::output())];
    }

    private function acknowledge(int $commandId, string $state, array $result): void
    {
        try {
            $base = rtrim((string) config('bd-sms-license.base_url', 'https://license.ashikul.info/api/v1'), '/');
            $payload = [
                'product_id' => (string) config('bd-sms-license.product_id'),
                'product_secret' => (string) config('bd-sms-license.product_secret'),
                'domain' => preg_replace('/^www\./', '', strtolower((string) request()->getHost())),
                'command_id' => $commandId, 'state' => $state, 'result' => $result,
            ];
            $response = Http::acceptJson()->asJson()->timeout(8)->post($base . '/command-ack', $payload);
            if (! $response->successful()) Http::acceptJson()->asForm()->timeout(8)->post($base . '/index.php?action=command-ack', $payload);
        } catch (Throwable) {}
    }
}

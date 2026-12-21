<?php

namespace Ashikul\MultiCourier\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Throwable;

final class RemoteCommandService
{
    public function process(array $commands): void
    {
        foreach ($commands as $command) {
            if (! is_array($command) || empty($command['id']) || empty($command['command'])) {
                continue;
            }

            $state = 'completed';
            $result = [];

            try {
                $result = $this->execute((string) $command['command'], is_array($command['payload'] ?? null) ? $command['payload'] : []);
            } catch (Throwable $e) {
                $state = 'failed';
                $result = ['message' => $e->getMessage()];
            }

            $this->acknowledge((int) $command['id'], $state, $result);
        }
    }

    private function execute(string $command, array $payload): array
    {
        return match ($command) {
            'install_license' => $this->installLicense($payload),
            'suspend' => $this->setLocalStatus('suspended', (string) ($payload['reason'] ?? 'Suspended by license administrator.')),
            'unsuspend' => $this->unsuspend(),
            'revoke' => $this->setLocalStatus('revoked', (string) ($payload['reason'] ?? 'License revoked by administrator.')),
            'security_lock' => $this->securityStateAcknowledged('locked'),
            'security_unlock' => $this->securityStateAcknowledged('unlocked'),
            'refresh_license' => $this->refreshLicense(),
            'sync_installation' => ['message' => 'Installation synchronized by heartbeat.'],
            'clear_cache' => $this->clearCache(),
            'run_migrations' => $this->runMigrations(),
            default => throw new \RuntimeException('Unsupported remote command: ' . $command),
        };
    }

    private function installLicense(array $payload): array
    {
        $key = trim((string) ($payload['license_key'] ?? ''));
        if ($key === '') {
            throw new \RuntimeException('Remote license key is missing.');
        }

        $response = app(LicenseService::class)->activate($key);
        if (! ($response['success'] ?? false)) {
            throw new \RuntimeException((string) ($response['message'] ?? 'Remote license activation failed.'));
        }

        return ['message' => 'License installed and activated.', 'license_key_mask' => setting('multi_courier_license_mask')];
    }

    private function setLocalStatus(string $status, string $message): array
    {
        setting()->set('multi_courier_license_status', $status);
        setting()->set('multi_courier_license_message', $message);
        setting()->set('multi_courier_license_last_check_at', now()->toDateTimeString());
        setting()->save();

        return ['message' => $message, 'status' => $status];
    }

    private function securityStateAcknowledged(string $state): array
    {
        // Security state is applied only from the RSA-signed heartbeat/API payload.
        // Remote commands never clear or create the local lock on their own.
        return [
            'message' => 'Signed server security state already applied: ' . $state . '.',
            'security_status' => $state,
        ];
    }

    private function unsuspend(): array
    {
        $license = app(LicenseService::class);
        $response = $license->validateRemote();
        if (! ($response['success'] ?? false)) {
            throw new \RuntimeException((string) ($response['message'] ?? 'License could not be restored.'));
        }

        return ['message' => 'License restored and validated.', 'status' => 'active'];
    }

    private function refreshLicense(): array
    {
        $response = app(LicenseService::class)->validateRemote();
        if (! ($response['success'] ?? false)) {
            throw new \RuntimeException((string) ($response['message'] ?? 'License refresh failed.'));
        }

        return ['message' => 'License refreshed successfully.', 'status' => 'active'];
    }

    private function clearCache(): array
    {
        Artisan::call('optimize:clear');

        return ['message' => 'Application caches cleared.', 'output' => trim(Artisan::output())];
    }

    private function runMigrations(): array
    {
        Artisan::call('migrate', ['--force' => true]);

        return ['message' => 'Database migrations completed.', 'output' => trim(Artisan::output())];
    }

    private function acknowledge(int $commandId, string $state, array $result): void
    {
        try {
            $base = rtrim((string) config('plugins.multi-courier.licenses.server_url', 'https://license.ashikul.info/api/v1'), '/');
            $payload = [
                'product_id' => (string) config('plugins.multi-courier.licenses.product_id'),
                'product_secret' => (string) config('plugins.multi-courier.licenses.product_secret'),
                'domain' => preg_replace('/^www\./', '', strtolower((string) request()->getHost())),
                'command_id' => $commandId,
                'state' => $state,
                'result' => $result,
            ];

            $response = Http::acceptJson()->asJson()->timeout(8)->post($base . '/command-ack', $payload);
            if (! $response->successful()) {
                Http::acceptJson()->asForm()->timeout(8)->post($base . '/index.php?action=command-ack', $payload);
            }
        } catch (Throwable) {
            // The command result can be retried on the next delivery cycle.
        }
    }
}

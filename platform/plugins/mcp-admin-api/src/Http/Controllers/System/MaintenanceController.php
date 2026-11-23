<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Throwable;

/**
 * Maintenance mode.
 *
 * Botble stores the mode in storage/framework/down (the same file Laravel's file
 * maintenance driver reads) plus a maintenance.php copy. Two anti-lockout rules
 * are enforced here:
 *
 * 1. maintenance.php and the down file always carry a `secret` path, so a human
 *    browser can bypass the 503 even if the API token is lost.
 * 2. The API itself is registered in PreventRequestsDuringMaintenance's except
 *    list, so /api/v1/admin-mcp/* stays reachable and the mode can always be
 *    switched off remotely.
 */
class MaintenanceController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function status(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, $this->permission(), 'maintenance')) {
            return $denied;
        }

        return response()->json(['data' => $this->state()]);
    }

    public function enable(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, $this->permission(), 'maintenance')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'maintenance');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $before = $this->state();
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'maintenance', null, $key)) {
                return $gate;
            }
        }

        if ($dryRun) {
            $after = array_merge($before, ['is_down' => true, 'secret' => $before['secret'] ?? (string) Str::uuid()]);
            $after['bypass_path'] = $after['secret'];

            $this->auditSuccess($request, 'maintenance', null, $key, true, $before, $this->auditable($after));

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if ($before['is_down'] && $before['secret'] !== null) {
            $payload = [
                'dry_run' => false,
                'before' => $before,
                'after' => $before,
                'data' => array_merge($before, ['changed' => false, 'already_enabled' => true]),
            ];

            $this->auditSuccess($request, 'maintenance', null, $key, false, $before, $before);
            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        }

        try {
            $secret = $this->writeDownFile($request);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'maintenance',
                null,
                'maintenance_write_failed',
                'Maintenance mode could not be enabled: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $after = $this->state();
        $after['secret'] = $secret ?? $after['secret'];
        $after['bypass_path'] = $after['secret'];

        $this->auditSuccess($request, 'maintenance', null, $key, false, $before, $this->auditable($after));

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => array_merge($after, [
                'changed' => true,
                'bypass_url' => $after['secret'] ? url($after['secret']) : null,
                'notice' => 'Keep this secret path: visit it once in a browser to set the maintenance bypass cookie.',
            ]),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function disable(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, $this->permission(), 'maintenance')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'maintenance');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $before = $this->state();
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $after = array_merge($before, ['is_down' => false, 'secret' => null, 'bypass_path' => null]);

            $this->auditSuccess($request, 'maintenance', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $this->clearDownFiles();

        $after = $this->state();

        $this->auditSuccess($request, 'maintenance', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => array_merge($after, ['changed' => $before['is_down']]),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Write the down file through Botble's own support class so the payload has
     * exactly the shape its admin screen and Laravel's file driver expect.
     */
    protected function writeDownFile(Request $request): ?string
    {
        $secret = '';

        if (class_exists(\Botble\MaintenanceMode\Supports\MaintenanceMode::class)) {
            $request->merge(['use_secret' => true]);
            $secret = (string) app(\Botble\MaintenanceMode\Supports\MaintenanceMode::class)->down($request);
        }

        $path = $this->downFile();

        if (! is_file($path)) {
            $this->ensureDirectory();

            file_put_contents($path, json_encode([
                'status' => 503,
                'template' => null,
                'secret' => $secret !== '' ? $secret : (string) Str::uuid(),
            ], JSON_PRETTY_PRINT));
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data)) {
            $data = [];
        }

        if (empty($data['secret'])) {
            $data['secret'] = $secret !== '' ? $secret : (string) Str::uuid();
            file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
        }

        if (! is_file($this->maintenanceFile())) {
            $stub = base_path('vendor/laravel/framework/src/Illuminate/Foundation/Console/stubs/maintenance-mode.stub');

            if (is_file($stub)) {
                file_put_contents($this->maintenanceFile(), (string) file_get_contents($stub));
            }
        }

        return (string) $data['secret'];
    }

    protected function clearDownFiles(): void
    {
        if (class_exists(\Botble\MaintenanceMode\Supports\MaintenanceMode::class)) {
            try {
                app(\Botble\MaintenanceMode\Supports\MaintenanceMode::class)->up();
            } catch (Throwable) {
                // Fall through to the explicit unlink below.
            }
        }

        foreach ([$this->downFile(), $this->maintenanceFile()] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function state(): array
    {
        $data = $this->downData();

        return [
            'is_down' => $this->isDown(),
            'down_file_exists' => is_file($this->downFile()),
            'secret' => isset($data['secret']) && $data['secret'] !== '' ? (string) $data['secret'] : null,
            'bypass_path' => isset($data['secret']) && $data['secret'] !== '' ? (string) $data['secret'] : null,
            'status' => $data['status'] ?? 503,
            'retry' => $data['retry'] ?? null,
            'mcp_reachable' => true,
            'excluded_paths' => array_values((array) config('plugins.mcp-admin-api.general.system.maintenance_except', [])),
            'bypass_mechanism' => 'Laravel file maintenance driver: requesting the secret path once sets the laravel_maintenance bypass cookie. The API paths above are excluded from PreventRequestsDuringMaintenance, so mcp:system can always disable the mode.',
        ];
    }

    /**
     * The secret is never written into an audit row.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    protected function auditable(array $state): array
    {
        unset($state['secret'], $state['bypass_path']);

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    protected function downData(): array
    {
        $path = $this->downFile();

        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    protected function isDown(): bool
    {
        return is_file($this->downFile());
    }

    protected function downFile(): string
    {
        return storage_path('framework/down');
    }

    protected function maintenanceFile(): string
    {
        return storage_path('framework/maintenance.php');
    }

    protected function ensureDirectory(): void
    {
        $directory = storage_path('framework');

        if (! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }
    }

    protected function permission(): string
    {
        return (string) config('plugins.mcp-admin-api.general.settings.maintenance_permission', 'core.system');
    }
}

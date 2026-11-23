<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\Backup\Supports\Backup;
use Botble\Base\Facades\BaseHelper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Media\Facades\RvMedia;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Database and uploads backups through Botble's Backup support class.
 *
 * Backups are only available when the backup plugin is active, and Botble's own
 * controller only supports MySQL, so the driver check is mirrored here instead of
 * producing a half-written backup folder.
 */
class BackupController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $backups = app(Backup::class)->getBackupList();

        $rows = [];

        foreach ($backups as $key => $meta) {
            $rows[] = [
                'key' => (string) $key,
                'name' => $meta['name'] ?? null,
                'description' => $meta['description'] ?? null,
                'date' => $meta['date'] ?? null,
                'has_database' => app(Backup::class)->isDatabaseBackupAvailable((string) $key),
                'has_storage' => app(Backup::class)->isStorageBackupAvailable((string) $key),
            ];
        }

        return response()->json([
            'count' => count($rows),
            'database_driver' => DB::getDriverName(),
            'can_create' => DB::getDriverName() === 'mysql',
            'backups' => $rows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'backup');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $driver = DB::getDriverName();

        if ($driver !== 'mysql') {
            return $this->reject(
                $request,
                'backup',
                null,
                'backup_driver_unsupported',
                sprintf('Botble can only dump a MySQL database; this installation uses [%s].', $driver),
                422,
                ['database_driver' => $driver],
                $key
            );
        }

        $name = $request->input('name', 'Backup '.now()->toDateTimeString());
        $description = $request->input('description');
        $databaseOnly = $request->boolean('backup_only_database', false);
        $dryRun = $request->boolean('dry_run', true);

        $plan = [
            'name' => is_string($name) ? $name : 'Backup',
            'description' => is_string($description) ? $description : null,
            'database_only' => $databaseOnly,
            'dump_database' => true,
            'dump_uploads' => ! $databaseOnly,
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'backup', null, $key, true, [], $plan);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $plan,
                'data' => $plan,
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'backup', null, $key)) {
            return $gate;
        }

        try {
            ini_set('max_execution_time', '0');
            BaseHelper::maximumExecutionTimeAndMemoryLimit();

            /** @var Backup $backup */
            $backup = app(Backup::class);

            $stamp = Carbon::now()->format('Y-m-d-H-i-s');

            $created = $backup->createBackupFolder($plan['name'], $plan['description']);
            $backup->backupDb($stamp);

            if (! $databaseOnly) {
                $backup->backupFolder(RvMedia::getUploadPath(), $stamp);
            }
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'backup',
                null,
                'backup_failed',
                'The backup could not be created: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $result = [
            'key' => $created['key'],
            'name' => $plan['name'],
            'database_only' => $databaseOnly,
        ];

        $this->auditSuccess($request, 'backup', null, $key, false, [], $result);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $result,
            'data' => $result,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, string $backupKey): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'backup');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if (! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}-[0-9]{2}-[0-9]{2}-[0-9]{2}$/', $backupKey)) {
            return $this->reject($request, 'backup', null, 'invalid_backup_key', 'The backup key format is Y-m-d-H-i-s.', 422, [], $key);
        }

        $backups = app(Backup::class)->getBackupList();

        if (! array_key_exists($backupKey, $backups)) {
            return $this->reject($request, 'backup', null, 'backup_not_found', sprintf('No backup with key [%s].', $backupKey), 404, [], $key);
        }

        $before = ['key' => $backupKey, 'name' => $backups[$backupKey]['name'] ?? null];
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'backup', null, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'backup', null, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'key' => $backupKey],
            ]);
        }

        app(Backup::class)->deleteFolderBackup(app(Backup::class)->getBackupPath($backupKey));

        $this->auditSuccess($request, 'backup', null, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'key' => $backupKey],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function permissionOrUnavailable(Request $request): ?JsonResponse
    {
        if (! is_plugin_active('backup') || ! class_exists(Backup::class)) {
            return $this->errorResponse(
                'backup_unavailable',
                'The backup plugin is not active on this installation.',
                404
            );
        }

        return $this->denyMissingPermission($request, 'backups.index', 'backup');
    }
}

<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Backup\Supports\Backup;
use Botble\Base\Facades\BaseHelper;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * System → Backups (D6): list an existing archive's parts and hand one back.
 *
 * A tool call cannot receive a file stream, so the archive comes back as
 * base64. Anything above the cap is refused rather than silently truncated.
 * Restoring an archive replaces the database and the uploads folder, which the
 * approved plan excludes (H8), so no route here writes.
 */
class BackupAdminController extends PanelController
{
    protected const PERMISSION = 'system.backup.index';

    protected const MAX_BYTES = 5242880;

    public function __construct(
        AuditLogger $auditLogger,
        IdempotencyService $idempotency,
        protected Backup $backup,
    ) {
        parent::__construct($auditLogger, $idempotency);
    }

    public function downloadDatabase(Request $request, string $folder): JsonResponse
    {
        return $this->downloadPart($request, $folder, 'database');
    }

    public function downloadUploads(Request $request, string $folder): JsonResponse
    {
        return $this->downloadPart($request, $folder, 'storage');
    }

    protected function downloadPart(Request $request, string $folder, string $needle): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'backup')) {
            return $denied;
        }

        if (! preg_match('/^[0-9-]+$/', $folder)) {
            return $this->errorResponse('invalid_backup_folder', 'A backup folder name is a date stamp such as 2026-12-03-10-15-00.', 422, ['folder' => $folder]);
        }

        $path = $this->backup->getBackupPath($folder);

        if (! is_dir($path)) {
            return $this->errorResponse('backup_not_found', sprintf('No backup folder named %s.', $folder), 404, ['folder' => $folder]);
        }

        $file = null;
        foreach (BaseHelper::scanFolder($path) as $candidate) {
            if (Str::contains(basename($candidate), $needle)) {
                $file = $path.DIRECTORY_SEPARATOR.$candidate;
                break;
            }
        }

        if ($file === null || ! is_file($file)) {
            return $this->errorResponse('backup_part_not_found', sprintf('That backup has no %s archive.', $needle), 404, ['folder' => $folder]);
        }

        $size = (int) filesize($file);

        if ($size > self::MAX_BYTES) {
            return $this->errorResponse(
                'backup_too_large',
                sprintf('The %s archive is %d bytes; the MCP returns at most %d bytes. Download it from the panel or the server instead.', $needle, $size, self::MAX_BYTES),
                413,
                ['folder' => $folder, 'bytes' => $size]
            );
        }

        return $this->ok([
            'folder' => $folder,
            'part' => $needle,
            'file_name' => basename($file),
            'bytes' => $size,
            'encoding' => 'base64',
            'content' => base64_encode((string) file_get_contents($file)),
        ]);
    }
}

<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\ACL\Models\User;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Botble\Media\Models\MediaFolder;
use Botble\Media\Repositories\Interfaces\MediaFileInterface;
use Botble\Media\Repositories\Interfaces\MediaFolderInterface;
use Botble\Media\Services\FolderPermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * Media library actions the base media controller did not cover (D8):
 * base64 uploads, downloads, folder creation, bulk actions and folder
 * permissions.
 *
 * Storing is always RvMedia's job, so naming, thumbnails and the cloud driver
 * behave as they do in the panel.
 */
class MediaAdminController extends PanelController
{
    protected const MAX_BYTES = 5242880;

    protected const MAX_UPLOAD_BYTES = 10485760;

    /**
     * POST /media/files/upload — the file arrives base64 encoded.
     */
    public function upload(Request $request): JsonResponse
    {
        return $this->storeBase64Upload($request, 'file_name');
    }

    /**
     * POST /media/files/upload-from-editor
     */
    public function uploadFromEditor(Request $request): JsonResponse
    {
        return $this->storeBase64Upload($request, 'name');
    }

    protected function storeBase64Upload(Request $request, string $nameField): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_file')) {
            return $denied;
        }

        $validated = $request->validate([
            $nameField => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9 ._()\\-]+$/'],
            'content' => ['required', 'string'],
            'encoding' => ['nullable', 'string', 'in:base64'],
            'folder_id' => ['nullable', 'integer', 'min:0'],
            'alt' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'media_file');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $bytes = base64_decode((string) $validated['content'], true);

        if ($bytes === false) {
            return $this->reject($request, 'media_file', null, 'invalid_base64', 'The content field is not valid base64.', 422, [], $key);
        }

        if (strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            return $this->reject(
                $request,
                'media_file',
                null,
                'file_too_large',
                sprintf('The file is %d bytes; the MCP uploads at most %d bytes.', strlen($bytes), self::MAX_UPLOAD_BYTES),
                413,
                ['bytes' => strlen($bytes)],
                $key
            );
        }

        $name = $validated[$nameField];
        $folderId = (int) ($validated['folder_id'] ?? 0);
        $plan = ['name' => $name, 'bytes' => strlen($bytes), 'folder_id' => $folderId, 'alt' => $validated['alt'] ?? null];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_file', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'mcp-media-');

        if ($tempPath === false) {
            return $this->reject($request, 'media_file', null, 'temp_file_unavailable', 'The server could not create a temporary file for the upload.', 500, [], $key);
        }

        File::put($tempPath, $bytes);

        $file = new UploadedFile($tempPath, $name, null, null, true);

        try {
            $result = RvMedia::handleUpload($file, $folderId);
        } catch (\Throwable $exception) {
            @unlink($tempPath);

            return $this->reject($request, 'media_file', null, 'media_upload_failed', 'The file could not be uploaded: '.$exception->getMessage(), 500, [], $key);
        }

        @unlink($tempPath);

        if (($result['error'] ?? true) === true) {
            return $this->reject($request, 'media_file', null, 'media_upload_rejected', (string) ($result['message'] ?? 'The media library rejected the upload.'), 422, [], $key);
        }

        $uploaded = $result['data'];
        $after = [
            'id' => (int) $uploaded->id,
            'name' => $uploaded->name,
            'url' => $uploaded->url,
            'mime_type' => $uploaded->mime_type,
            'size' => (int) $uploaded->size,
            'folder_id' => $uploaded->folder_id !== null ? (int) $uploaded->folder_id : null,
        ];

        $this->auditSuccess($request, 'media_file', $after['id'], $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /media/files/download-url — fetch a remote file into the library.
     */
    public function downloadUrl(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_file')) {
            return $denied;
        }

        $validated = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'folder_id' => ['nullable', 'integer', 'min:0'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'media_file');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $plan = ['url' => $validated['url'], 'folder_id' => (int) ($validated['folder_id'] ?? 0)];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_file', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan);
        }

        try {
            $result = RvMedia::uploadFromUrl($validated['url'], (int) ($validated['folder_id'] ?? 0));
        } catch (\Throwable $exception) {
            return $this->reject($request, 'media_file', null, 'media_download_failed', $exception->getMessage(), 502, $plan, $key);
        }

        if (($result['error'] ?? true) === true) {
            return $this->reject($request, 'media_file', null, 'media_download_rejected', (string) ($result['message'] ?? 'The media library rejected the file.'), 422, $plan, $key);
        }

        $after = [
            'id' => (int) $result['data']->id,
            'name' => $result['data']->name,
            'url' => $result['data']->url,
            'mime_type' => $result['data']->mime_type,
            'size' => (int) $result['data']->size,
        ];

        $this->auditSuccess($request, 'media_file', $after['id'], $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /media/download — one file, or a zip of several, as base64.
     */
    public function download(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_file')) {
            return $denied;
        }

        $validated = $request->validate([
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*.id' => ['required', 'integer'],
            'selected.*.is_folder' => ['required', 'boolean'],
        ]);

        foreach ($validated['selected'] as $item) {
            if ($item['is_folder']) {
                return $this->errorResponse(
                    'folder_download_not_supported',
                    'Downloading a folder as an archive is not exposed; list the folder and download its files instead.',
                    422,
                    ['folder_id' => (int) $item['id']]
                );
            }
        }

        $files = MediaFile::query()
            ->whereIn('id', array_map(static fn (array $item) => (int) $item['id'], $validated['selected']))
            ->get();

        if ($files->isEmpty()) {
            return $this->errorResponse('media_not_found', 'None of the selected files exist.', 404);
        }

        if ($files->count() === 1) {
            $file = $files->first();
            $path = RvMedia::getRealPath($file->url);

            if (! is_file($path)) {
                return $this->errorResponse('media_file_missing', 'The stored file is no longer on disk.', 404, ['id' => (int) $file->getKey()]);
            }

            return $this->encodedDownload($file->name, (string) file_get_contents($path));
        }

        $zip = new \ZipArchive;
        $zipPath = tempnam(sys_get_temp_dir(), 'mcp-media-zip-');

        if ($zipPath === false || $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return $this->errorResponse('media_archive_unavailable', 'The server could not create a temporary archive.', 500);
        }

        foreach ($files as $file) {
            $path = RvMedia::getRealPath($file->url);

            if (is_file($path)) {
                $zip->addFile($path, $file->name ?: basename($path));
            }
        }

        $zip->close();

        $bytes = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $this->encodedDownload('media-download.zip', $bytes);
    }

    protected function encodedDownload(string $fileName, string $bytes): JsonResponse
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return $this->errorResponse(
                'media_download_too_large',
                sprintf('The download is %d bytes; the MCP returns at most %d bytes.', strlen($bytes), self::MAX_BYTES),
                413,
                ['bytes' => strlen($bytes)]
            );
        }

        return $this->ok([
            'file_name' => $fileName,
            'bytes' => strlen($bytes),
            'encoding' => 'base64',
            'content' => base64_encode($bytes),
        ]);
    }

    /**
     * POST /media/folders/create
     */
    public function createFolder(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_folder')) {
            return $denied;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'min:0'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'media_folder');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $name = trim($validated['name']);
        $parentId = (int) ($validated['parent_id'] ?? 0);
        $plan = ['name' => $name, 'parent_id' => $parentId];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_folder', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan);
        }

        $folderId = RvMedia::createFolder($name, $parentId);
        $folder = MediaFolder::query()->find($folderId);

        $after = [
            'id' => $folder ? (int) $folder->getKey() : (int) $folderId,
            'name' => $folder?->name ?? $name,
            'parent_id' => $folder?->parent_id !== null ? (int) $folder->parent_id : $parentId,
        ];

        $this->auditSuccess($request, 'media_folder', $after['id'], $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /media/global-actions — trash, restore or permanently delete a selection.
     */
    public function globalActions(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_file')) {
            return $denied;
        }

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:trash,restore,destroy'],
            'selected' => ['required', 'array', 'min:1', 'max:100'],
            'selected.*.id' => ['required', 'integer'],
            'selected.*.is_folder' => ['required', 'boolean'],
            'skip_trash' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'media_selection');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $action = $validated['action'];
        $skipTrash = $request->boolean('skip_trash', false);
        $isDestructive = $action === 'destroy' || ($action === 'trash' && $skipTrash);

        $plan = [
            'action' => $action,
            'skip_trash' => $skipTrash,
            'items' => array_map(
                static fn (array $item): array => ['id' => (int) $item['id'], 'is_folder' => (bool) $item['is_folder']],
                $validated['selected']
            ),
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_selection', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan);
        }

        if ($isDestructive && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'media_selection',
                null,
                'delete_confirmation_required',
                'Permanently deleting media requires confirm_delete=true. Resend after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        $fileRepository = app(MediaFileInterface::class);
        $folderRepository = app(MediaFolderInterface::class);

        foreach ($validated['selected'] as $item) {
            $id = (int) $item['id'];
            $isFolder = (bool) $item['is_folder'];

            try {
                if ($action === 'trash') {
                    $isFolder ? $folderRepository->deleteFolder($id) : $fileRepository->deleteBy(['id' => $id]);
                } elseif ($action === 'restore') {
                    $isFolder ? $folderRepository->restoreFolder($id) : $fileRepository->restoreBy(['id' => $id]);
                } else {
                    $isFolder ? $folderRepository->forceDelete(['id' => $id]) : $fileRepository->forceDelete(['id' => $id]);
                }
            } catch (\Throwable $exception) {
                return $this->reject($request, 'media_selection', $id, 'media_action_failed', $exception->getMessage(), 422, $plan, $key);
            }
        }

        $this->auditSuccess($request, 'media_selection', null, $key, false, [], $plan);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $plan, 'data' => $plan];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /media/folder-permissions/{folder}
     */
    public function folderPermissions(Request $request, int $folder): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_folder', $folder)) {
            return $denied;
        }

        $service = app(FolderPermissionService::class);

        return $this->ok([
            'folder_id' => $folder,
            'permissions' => $service->getFolderPermissions($folder)
                ->map(static fn ($permission): array => [
                    'user_id' => (int) $permission->user_id,
                    'user_name' => $permission->user ? trim($permission->user->first_name.' '.$permission->user->last_name) : null,
                    'user_email' => $permission->user?->email,
                    'permission' => $permission->permission,
                    'granted_at' => $permission->created_at?->toDateTimeString(),
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * POST /media/folder-permissions/{folder}
     */
    public function grantFolderPermission(Request $request, int $folder): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_folder', $folder)) {
            return $denied;
        }

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'permission' => ['required', 'string', 'in:view,upload,manage'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'media_folder', $folder);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $after = ['folder_id' => $folder, 'user_id' => (int) $validated['user_id'], 'permission' => $validated['permission']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_folder', $folder, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        app(FolderPermissionService::class)->grantPermission(
            (string) $folder,
            (string) $validated['user_id'],
            $validated['permission'],
            (int) $request->user()->getKey()
        );

        $this->auditSuccess($request, 'media_folder', $folder, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * DELETE /media/folder-permissions/{folder}/{user}
     */
    public function revokeFolderPermission(Request $request, int $folder, int $user): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_folder', $folder)) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'media_folder', $folder);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $before = ['folder_id' => $folder, 'user_id' => $user];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'media_folder', $folder, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        app(FolderPermissionService::class)->revokePermission((string) $folder, (string) $user);

        $this->auditSuccess($request, 'media_folder', $folder, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['revoked' => true] + $before];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /media/folder-permissions/users
     */
    public function permissionUsers(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'media.index', 'media_folder')) {
            return $denied;
        }

        $validated = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $search = (string) ($validated['search'] ?? '');

        $users = User::query()
            ->where(function ($query) use ($search): void {
                $query->where('first_name', 'LIKE', '%'.$search.'%')
                    ->orWhere('last_name', 'LIKE', '%'.$search.'%')
                    ->orWhere('email', 'LIKE', '%'.$search.'%');
            })
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'first_name', 'last_name', 'email']);

        return $this->ok([
            'users' => $users->map(static fn ($user): array => [
                'id' => (int) $user->id,
                'name' => trim($user->first_name.' '.$user->last_name),
                'email' => $user->email,
            ])->all(),
        ]);
    }
}

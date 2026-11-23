<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveMediaFolderRequest;
use Botble\McpAdminApi\Http\Requests\UploadMediaRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\RemoteMediaFetcher;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Botble\Media\Models\MediaFolder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Throwable;

/**
 * Media library: browsing, folder creation, upload (multipart or a guarded
 * remote url) and soft deletion.
 *
 * Botble's own RvMedia pipeline does the storing, so paths, naming, thumbnails
 * and the cloud driver behave exactly as in the admin panel. Only the entry
 * points and validation are new here.
 */
class MediaController extends Controller
{
    use HandlesAdminWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * GET /media
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'folder_id' => ['nullable', 'integer', 'min:0'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = MediaFile::query()->select([
            'id',
            'name',
            'url',
            'mime_type',
            'size',
            'folder_id',
            'visibility',
            'created_at',
        ]);

        if (isset($validated['folder_id'])) {
            $folderId = (int) $validated['folder_id'];

            $folderId === 0
                ? $query->where(fn (Builder $builder) => $builder->whereNull('folder_id')->orWhere('folder_id', 0))
                : $query->where('folder_id', $folderId);
        }

        if (! empty($validated['search'])) {
            $query->where('name', 'like', '%'.$validated['search'].'%');
        }

        $files = $query
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))
            ->withQueryString();

        $folders = MediaFolder::query()
            ->select(['id', 'name', 'slug', 'parent_id', 'created_at'])
            ->orderBy('name')
            ->limit(500)
            ->get()
            ->map(static fn (MediaFolder $folder): array => [
                'id' => (int) $folder->getKey(),
                'name' => $folder->name,
                'slug' => $folder->slug,
                'parent_id' => $folder->parent_id !== null ? (int) $folder->parent_id : null,
            ])
            ->all();

        return response()->json([
            'data' => $files->getCollection()->map(static fn (MediaFile $file): array => [
                'id' => (int) $file->getKey(),
                'name' => $file->name,
                'url' => $file->url,
                'mime_type' => $file->mime_type,
                'size' => (int) $file->size,
                'folder_id' => $file->folder_id !== null ? (int) $file->folder_id : null,
                'created_at' => $file->created_at?->toIso8601String(),
            ])->all(),
            'folders' => $folders,
            'meta' => [
                'current_page' => $files->currentPage(),
                'last_page' => $files->lastPage(),
                'per_page' => $files->perPage(),
                'total' => $files->total(),
            ],
        ]);
    }

    /**
     * POST /media/folders
     */
    public function storeFolder(SaveMediaFolderRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'folders.create', 'media_folder')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'media_folder');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $name = trim((string) $request->validated('name'));
        $parentId = (int) ($request->validated('parent_id') ?? 0);
        $plan = ['name' => $name, 'parent_id' => $parentId];

        if ($dryRun) {
            $this->auditSuccess($request, 'media_folder', null, $key, true, [], $plan);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $plan,
                'data' => $plan,
            ]);
        }

        try {
            $folderId = RvMedia::createFolder($name, $parentId);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'media_folder',
                null,
                'media_folder_write_failed',
                'The folder could not be created: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $folder = MediaFolder::query()->find($folderId);
        $after = [
            'id' => $folder ? (int) $folder->getKey() : (int) $folderId,
            'name' => $folder?->name ?? $name,
            'slug' => $folder?->slug,
            'parent_id' => $folder?->parent_id !== null ? (int) $folder->parent_id : $parentId,
        ];

        $this->auditSuccess($request, 'media_folder', $after['id'], $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /media/upload
     */
    public function upload(UploadMediaRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'files.create', 'media_file')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'media_file');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $folderId = (int) ($request->input('folder_id') ?? 0);
        $maxBytes = (int) config('plugins.mcp-admin-api.general.media.max_upload_mb', 10) * 1024 * 1024;
        $file = $request->file('file');
        $url = is_string($request->input('url')) ? trim((string) $request->input('url')) : null;

        if ($file instanceof UploadedFile && $file->getSize() > $maxBytes) {
            return $this->reject(
                $request,
                'media_file',
                null,
                'file_too_large',
                'The uploaded file is larger than the configured limit.',
                422,
                ['max_megabytes' => (int) ($maxBytes / 1024 / 1024)],
                $key
            );
        }

        try {
            if (! $file instanceof UploadedFile) {
                $file = RemoteMediaFetcher::download(
                    (string) $url,
                    (array) config('plugins.mcp-admin-api.general.media.allowed_remote_mime_types', []),
                    (int) config('plugins.mcp-admin-api.general.media.max_remote_mb', 10) * 1024 * 1024
                );
            }
        } catch (ApiRuleViolationException $exception) {
            return $this->reject(
                $request,
                'media_file',
                null,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->status,
                $exception->meta,
                $key
            );
        }

        $plan = [
            'name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'folder_id' => $folderId,
            'alt' => $request->input('alt'),
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'media_file', null, $key, true, [], $plan);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $plan,
                'data' => $plan,
            ]);
        }

        try {
            $result = RvMedia::handleUpload($file, $folderId, is_string($request->input('folder')) ? $request->input('folder') : null);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'media_file',
                null,
                'media_upload_failed',
                'The file could not be uploaded: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        if (($result['error'] ?? true) === true) {
            return $this->reject(
                $request,
                'media_file',
                null,
                'media_upload_rejected',
                (string) ($result['message'] ?? 'The media library rejected the upload.'),
                422,
                [],
                $key
            );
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

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * DELETE /media/{type}/{id}
     */
    public function destroy(Request $request, string $type, int $id): JsonResponse
    {
        $type = Str::lower($type);

        if (! in_array($type, ['files', 'folders'], true)) {
            return $this->errorResponse(
                'invalid_media_type',
                'The media type must be files or folders.',
                404
            );
        }

        $isFolder = $type === 'folders';
        $targetType = $isFolder ? 'media_folder' : 'media_file';
        $permission = $isFolder ? 'folders.destroy' : 'files.destroy';

        if ($denied = $this->denyMissingPermission($request, $permission, $targetType, $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, $targetType, $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $model = $isFolder ? MediaFolder::query()->find($id) : MediaFile::query()->find($id);

        if (! $model) {
            return $this->reject(
                $request,
                $targetType,
                $id,
                'media_not_found',
                sprintf('No %s with id %d.', $isFolder ? 'media folder' : 'media file', $id),
                404,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                $targetType,
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $before = $isFolder
            ? [
                'id' => (int) $model->getKey(),
                'name' => $model->name,
                'slug' => $model->slug,
                'parent_id' => $model->parent_id !== null ? (int) $model->parent_id : null,
            ]
            : [
                'id' => (int) $model->getKey(),
                'name' => $model->name,
                'url' => $model->url,
                'mime_type' => $model->mime_type,
            ];

        if ($dryRun) {
            $this->auditSuccess($request, $targetType, $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        $model->delete();

        $this->auditSuccess($request, $targetType, $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'type' => $type, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

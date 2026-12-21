<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UploadMediaRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Botble\Media\Facades\RvMedia;
use Botble\Media\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * The media upload the vendor dashboard's editor and product form use.
 *
 * The bytes arrive base64 encoded because a JSON tool call cannot carry
 * multipart, and the declared type is never trusted: the decoded file is written
 * to a temporary path and validated as an image (type, extension and size) before
 * RvMedia stores it in the store's own upload folder.
 */
class MediaController extends Controller
{
    use HandlesVendorWrite;

    protected const MAX_KILOBYTES = 5120;

    /**
     * How many of the store's files are inspected to build the folder list.
     */
    protected const FOLDER_SCAN_LIMIT = 500;

    /**
     * The media library browser of the vendor dashboard, limited to the store's
     * own upload folder (`stores/<slug>`, the folder every vendor upload is
     * written to). Files of other stores are never listed, and one asked for by
     * id answers 404 media_not_found.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'folder' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9_\-\/]+$/'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $root = $this->rootFolder($request);
        $folder = $root;

        if (! empty($validated['folder'])) {
            $folder = $root.'/'.trim((string) $validated['folder'], '/');
        }

        // One folder at a time, like the panel's library: files directly in
        // $folder. The second pattern excludes anything a level deeper, which the
        // first one alone would include because LIKE matches the slash too.
        $query = MediaFile::query()
            ->select(['id', 'name', 'url', 'mime_type', 'size', 'created_at'])
            ->where('url', 'like', '%/'.$folder.'/%')
            ->where('url', 'not like', '%/'.$folder.'/%/%');

        if (! empty($validated['search'])) {
            $query->where('name', 'like', '%'.$validated['search'].'%');
        }

        $files = $query
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $files->getCollection()
                ->map(fn (MediaFile $file): array => $this->fileSummary($file, $root))
                ->all(),
            'folder' => $folder,
            'folders' => $this->folders($root),
            'meta' => [
                'current_page' => $files->currentPage(),
                'last_page' => $files->lastPage(),
                'per_page' => $files->perPage(),
                'total' => $files->total(),
            ],
        ]);
    }

    /**
     * One file of this store's media library.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $root = $this->rootFolder($request);
        $file = MediaFile::query()->find($id);

        if (! $file || ! $this->isInStoreFolder((string) $file->url, $root)) {
            return $this->errorResponse(
                'media_not_found',
                sprintf('No media file with id %d in your store library.', $id),
                404
            );
        }

        return $this->dataResponse($this->fileSummary($file, $root));
    }

    public function store(UploadMediaRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);
        $vendor = VendorContext::vendor($request);

        $encoded = preg_replace('#^data:[^;]+;base64,#', '', (string) $request->input('content')) ?? '';
        $bytes = base64_decode($encoded, true);

        if ($bytes === false || $bytes === '') {
            return $this->errorResponse(
                'invalid_content',
                'content must be the base64 encoded bytes of an image.',
                422
            );
        }

        if (strlen($bytes) > self::MAX_KILOBYTES * 1024) {
            return $this->errorResponse(
                'file_too_large',
                sprintf('The image is above the %d KB limit.', self::MAX_KILOBYTES),
                422
            );
        }

        $name = Str::slug(pathinfo((string) $request->input('filename'), PATHINFO_FILENAME)) ?: 'upload';
        $temporary = tempnam(sys_get_temp_dir(), 'vendor-mcp-');

        if ($temporary === false) {
            return $this->errorResponse('upload_failed', 'The temporary file could not be created.', 500);
        }

        $path = $temporary.'.upload';
        rename($temporary, $path);
        file_put_contents($path, $bytes);

        $file = new UploadedFile($path, $name, null, null, true);

        $validator = Validator::make(
            ['file' => $file],
            [
                'file' => [
                    'required',
                    'file',
                    'image',
                    'mimes:jpg,jpeg,png,webp,gif',
                    'max:'.self::MAX_KILOBYTES,
                ],
            ]
        );

        if ($validator->fails()) {
            @unlink($path);

            return $this->errorResponse(
                'invalid_file',
                'Only jpg, jpeg, png, webp and gif images up to 5 MB are accepted.',
                422,
                ['errors' => $validator->errors()->toArray()]
            );
        }

        $folder = trim((string) ($request->input('folder') ?: $store->upload_folder ?: 'vendors'), '/');

        try {
            $result = RvMedia::handleUpload($file, 0, $folder);
        } catch (Throwable $exception) {
            Log::error('Vendor MCP media upload failed', [
                'store_id' => $store->getKey(),
                'message' => $exception->getMessage(),
            ]);

            @unlink($path);

            return $this->errorResponse('upload_failed', 'The image could not be stored.', 500);
        }

        @unlink($path);

        if ($result['error'] ?? true) {
            return $this->errorResponse(
                'upload_failed',
                (string) ($result['message'] ?? 'The image could not be stored.'),
                422
            );
        }

        $media = $result['data'];

        return $this->dataResponse([
            'id' => (int) $media->getKey(),
            'name' => (string) $media->name,
            'url' => (string) $media->url,
            'mime_type' => (string) $media->mime_type,
            'size' => (int) $media->size,
            'folder' => $folder ?: (string) $vendor->upload_folder,
        ], 201);
    }

    /**
     * The store upload folder, the same `stores/<slug>` path RvMedia writes the
     * vendor's files into.
     */
    protected function rootFolder(Request $request): string
    {
        $store = VendorContext::store($request);

        return trim((string) ($store->upload_folder ?: 'vendors'), '/');
    }

    protected function isInStoreFolder(string $url, string $root): bool
    {
        return str_contains($url, '/'.$root.'/');
    }

    /**
     * @return array<string, mixed>
     */
    protected function fileSummary(MediaFile $file, string $root): array
    {
        $url = (string) $file->url;
        $relative = Str::after($url, '/'.$root.'/');
        $directory = trim(str_replace('\\', '/', dirname($relative)), './');

        return [
            'id' => (int) $file->getKey(),
            'name' => (string) $file->name,
            'url' => $url,
            'mime_type' => (string) $file->mime_type,
            'size' => (int) $file->size,
            'folder' => $directory === '' ? $root : $root.'/'.$directory,
            'created_at' => $file->created_at?->toIso8601String(),
        ];
    }

    /**
     * The subfolders of the store folder that hold at least one file, derived
     * from the stored urls: the media folders table is shared by every store and
     * carries no owner, while the url of a file does carry its folder.
     *
     * @return array<int, string>
     */
    protected function folders(string $root): array
    {
        $urls = MediaFile::query()
            ->where('url', 'like', '%/'.$root.'/%')
            ->orderByDesc('id')
            ->limit(self::FOLDER_SCAN_LIMIT)
            ->pluck('url');

        $folders = [];

        foreach ($urls as $url) {
            $relative = Str::after((string) $url, '/'.$root.'/');
            $directory = trim(str_replace('\\', '/', dirname($relative)), './');

            if ($directory !== '') {
                $folders[$root.'/'.$directory] = true;
            }
        }

        $folders = array_keys($folders);
        sort($folders);

        return $folders;
    }
}

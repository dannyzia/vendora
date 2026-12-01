<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UploadMediaRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Botble\Media\Facades\RvMedia;
use Illuminate\Http\JsonResponse;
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
}

<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

/**
 * A file cannot travel as multipart through a JSON tool call, so the bytes arrive
 * base64 encoded. The decoded file is re-validated as an image server-side before
 * anything is stored; the declared mime type is never trusted.
 */
class UploadMediaRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string', 'max:120'],
            'content' => ['required', 'string'],
            'folder' => ['nullable', 'string', 'max:120'],
        ];
    }
}

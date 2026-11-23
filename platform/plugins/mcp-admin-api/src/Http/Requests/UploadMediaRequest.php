<?php

namespace Botble\McpAdminApi\Http\Requests;

class UploadMediaRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'media_file';
    }

    public function rules(): array
    {
        return [
            'file' => ['required_without:url', 'file'],
            'url' => ['required_without:file', 'nullable', 'string', 'max:2048'],
            'folder_id' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'folder' => ['sometimes', 'nullable', 'string', 'max:255'],
            'alt' => ['sometimes', 'nullable', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

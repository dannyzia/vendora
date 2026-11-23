<?php

namespace Botble\McpAdminApi\Http\Requests;

class SaveMediaFolderRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'media_folder';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

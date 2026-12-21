<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\McpVendorApi\Http\Controllers\TableBulkActionController;
use Illuminate\Validation\Rule;

class BulkActionRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            // The same keys the controller can map to a model: one list, so a
            // table can never be accepted here and be unknown to the controller.
            'table' => ['required', 'string', Rule::in(array_keys(TableBulkActionController::MODELS))],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
            'confirm_delete' => ['sometimes', 'boolean'],
        ];
    }
}

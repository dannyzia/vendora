<?php

namespace Botble\McpVendorApi\Http\Requests;

/**
 * The panel's order edit form (`orders/edit/{order}`, UpdateOrderRequest) only
 * writes these two note fields; items and totals are never edited after the
 * order exists. The API accepts the same two fields and nothing else.
 */
class UpdateOrderNotesRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
            'private_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}

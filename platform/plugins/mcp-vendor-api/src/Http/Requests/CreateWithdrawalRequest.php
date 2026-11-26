<?php

namespace Botble\McpVendorApi\Http\Requests;

class CreateWithdrawalRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
        ];
    }
}

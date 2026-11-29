<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateWithdrawalRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'cancel' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->all() === []) {
                $validator->errors()->add('fields', 'Provide cancel and/or description.');
            }
        });
    }
}

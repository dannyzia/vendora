<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateStoreRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'content' => ['sometimes', 'nullable', 'string'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:120'],
            'state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'logo' => ['sometimes', 'nullable', 'string', 'max:255'],
            'logo_square' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cover_image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vacation_mode' => ['sometimes', 'boolean'],
            'vacation_message' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = (array) config('plugins.mcp-vendor-api.general.store.editable_fields', []);
            $blocked = array_diff(array_keys($this->all()), $allowed);

            // Anything else (status, customer_id, is_verified, …) is not a vendor
            // decision and is rejected instead of silently ignored.
            if ($blocked !== []) {
                $validator->errors()->add(
                    'fields',
                    sprintf('These fields cannot be changed by a vendor: %s.', implode(', ', $blocked))
                );
            }
        });
    }
}

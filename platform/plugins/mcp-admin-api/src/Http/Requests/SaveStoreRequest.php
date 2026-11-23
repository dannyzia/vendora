<?php

namespace Botble\McpAdminApi\Http\Requests;

class SaveStoreRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'store';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes'];

        return [
            'name' => array_merge($required, ['string', 'max:255']),
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:120'],
            'state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'customer_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:ec_customers,id'],
            'logo' => ['sometimes', 'nullable', 'string', 'max:255'],
            'logo_square' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cover_image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'content' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:published,pending,blocked'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

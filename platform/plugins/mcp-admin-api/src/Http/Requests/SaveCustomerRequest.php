<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Enums\CustomerStatusEnum;
use Illuminate\Validation\Rule;

/**
 * Customer create and update.
 *
 * Mirrors the panel's CustomerCreateRequest / CustomerEditRequest. The two panel
 * classes are not reused because CustomerEditRequest reads `customer.id` from the
 * resource route parameter, which this API does not register, and would let a
 * duplicate email through on the update path.
 */
class SaveCustomerRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'customer';
    }

    public function rules(): array
    {
        $isCreate = $this->isMethod('POST');
        $id = (int) $this->route('id');
        $nameRule = $isCreate ? 'required' : 'sometimes';

        return [
            'name' => [$nameRule, 'string', 'min:2', 'max:120'],
            'email' => [
                'sometimes',
                'nullable',
                'email',
                'max:120',
                Rule::unique('ec_customers', 'email')->ignore($id > 0 ? $id : null),
            ],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'avatar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', Rule::in(array_keys(CustomerStatusEnum::labels()))],
            'private_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'dob' => ['sometimes', 'nullable', 'date'],
            'is_change_password' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:6', 'confirmed'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

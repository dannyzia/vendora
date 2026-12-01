<?php

namespace Botble\McpAdminApi\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Mirrors the panel's CustomerUpdateEmailRequest, which backs the small "change
 * email" form on the customer screen and on the order screen.
 */
class UpdateCustomerEmailRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'customer';
    }

    public function rules(): array
    {
        $id = (int) $this->route('id');

        return [
            'email' => [
                'required',
                'email',
                'max:120',
                Rule::unique('ec_customers', 'email')->ignore($id > 0 ? $id : null),
            ],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

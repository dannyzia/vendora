<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

class UpdateSubscriptionAutoRenewRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'auto_renew' => ['required', 'boolean'],
        ];
    }
}

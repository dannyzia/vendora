<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Base\Enums\BaseStatusEnum;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\TaxRequest.
 */
class SaveTaxRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'tax';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:255'],
            'percentage' => [$required, 'numeric', 'between:0,99.99'],
            'priority' => [$required, 'integer', 'min:0'],
            'status' => [$required, 'string', Rule::in(BaseStatusEnum::values())],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

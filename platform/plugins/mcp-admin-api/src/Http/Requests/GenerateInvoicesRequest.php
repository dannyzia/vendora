<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * The bulk invoice generation action takes no business input: the panel generates
 * an invoice for every finished order that has none. Only the write controls are
 * accepted here.
 */
class GenerateInvoicesRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'invoice';
    }

    public function rules(): array
    {
        return [
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

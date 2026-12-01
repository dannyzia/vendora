<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * The template key comes from the route and is checked against the real template
 * list in the controller, so only `content` and the custom CSS are validated here.
 *
 * `content` is a Twig template that the platform renders on the server: treat it
 * as code, which is why the controller also requires confirm_system_change.
 */
class SaveInvoiceTemplateRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'invoice_template';
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:200000'],
            'invoice_template_custom_css' => ['sometimes', 'nullable', 'string', 'max:65535'],
            'confirm_system_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

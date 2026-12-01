<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Rules\EmailRule;
use Botble\Ecommerce\Facades\InvoiceHelper;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\Settings\InvoiceSettingRequest.
 *
 * The panel's on/off fields arrive as "0"/"1" strings; a JSON client sends
 * booleans, which the controller normalises back to "0"/"1" before saving.
 * Omitted keys keep their stored value.
 */
class SaveInvoiceSettingsRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'invoice_settings';
    }

    public function rules(): array
    {
        return [
            'company_name_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_address_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:255'],
            'company_country_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_state_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_city_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_email_for_invoicing' => ['sometimes', 'nullable', new EmailRule],
            'company_phone_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:30'],
            'company_tax_id_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_logo_for_invoicing' => ['sometimes', 'nullable', 'string', 'max:255'],
            'using_custom_font_for_invoice' => ['sometimes', 'boolean'],
            'invoice_language_support' => ['sometimes', 'nullable', 'string', 'max:120'],
            'enable_invoice_stamp' => ['sometimes', 'boolean'],
            'invoice_code_prefix' => ['sometimes', 'nullable', 'string', 'max:120'],
            'disable_order_invoice_until_order_confirmed' => ['sometimes', 'boolean'],
            'invoice_font_family' => ['sometimes', 'nullable', Rule::in(BaseHelper::getFonts())],
            'invoice_date_format' => ['sometimes', 'string', Rule::in(InvoiceHelper::supportedDateFormats())],
            'invoice_processing_library' => ['sometimes', 'nullable', Rule::in(['dompdf', 'mpdf'])],
            'confirm_system_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

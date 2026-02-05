<?php

namespace Botble\Rfq\Http\Requests\Settings;

use Botble\Base\Rules\OnOffRule;
use Botble\Support\Http\Requests\Request;

class RfqSettingRequest extends Request
{
    public function rules(): array
    {
        return [
            'rfq_ai_enabled' => new OnOffRule,
            'rfq_openrouter_api_key' => ['nullable', 'string', 'max:255'],
            'rfq_gemini_api_key' => ['nullable', 'string', 'max:255'],
            'rfq_ai_primary_model' => ['nullable', 'string', 'max:255'],
            'rfq_ai_large_files_model' => ['nullable', 'string', 'max:255'],
            'rfq_ai_fallback_model' => ['nullable', 'string', 'max:255'],
            'rfq_ai_max_rows' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'rfq_ai_timeout' => ['nullable', 'integer', 'min:1', 'max:300'],
            'rfq_ai_min_confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'rfq_ai_large_file_threshold' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'rfq_show_in_menu' => new OnOffRule,
            'rfq_default_validity_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'rfq_max_file_size_mb' => ['nullable', 'integer', 'min:1', 'max:100'],
            'rfq_auto_close_after_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'rfq_notify_matching_vendors' => new OnOffRule,
            'rfq_max_vendors_per_rfq' => ['nullable', 'integer', 'min:1', 'max:100'],
            'rfq_platform_commission' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }
}

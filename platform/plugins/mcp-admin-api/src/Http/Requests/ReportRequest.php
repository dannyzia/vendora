<?php

namespace Botble\McpAdminApi\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The date window for a marketplace report. `date_from` / `date_to` are the same
 * parameters the panel's report page sends, because the widgets read them through
 * ChartHelper::getDateRange().
 */
class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ];
    }
}

<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateShipmentRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:pending,picking,delivered,canceled'],
            'tracking_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_link' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'date_shipped' => ['sometimes', 'nullable', 'date'],
            'estimate_date_shipped' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->all() === []) {
                $validator->errors()->add(
                    'fields',
                    'Provide at least one shipment field (status, tracking_id, shipping_company_name, tracking_link, note, date_shipped or estimate_date_shipped).'
                );
            }
        });
    }
}

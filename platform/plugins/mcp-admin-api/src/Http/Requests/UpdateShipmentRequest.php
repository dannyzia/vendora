<?php

namespace Botble\McpAdminApi\Http\Requests;

class UpdateShipmentRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'shipment';
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:pending,approved,ready_to_be_shipped_out,picking,picked,delivering,delivered,canceled'],
            'tracking_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'shipping_company_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tracking_link' => ['sometimes', 'nullable', 'url', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'estimate_date_shipped' => ['sometimes', 'nullable', 'date'],
            'date_shipped' => ['sometimes', 'nullable', 'date'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}

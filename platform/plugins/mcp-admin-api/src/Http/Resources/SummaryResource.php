<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\McpAdminApi\Support\CurrencyContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin array
 */
class SummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'from' => $this->resource['from'],
            'to' => $this->resource['to'],
            'revenue' => $this->resource['revenue'],
            'orders_count' => $this->resource['orders_count'],
            'order_statuses' => $this->resource['order_statuses'],
            'currency' => CurrencyContext::current(),
        ];
    }
}

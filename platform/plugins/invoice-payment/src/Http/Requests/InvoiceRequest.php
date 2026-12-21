<?php

namespace Botble\InvoicePayment\Http\Requests;

use Botble\Support\Http\Requests\Request;

class InvoiceRequest extends Request
{
    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'amount' => 'required|numeric|min:0',
            'currency_id' => 'nullable|integer',
            'customer_id' => 'required|integer',
            'customer_type' => 'required|string',
            'payment_provider_id' => 'nullable|string',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'notes' => 'nullable|string',
        ];
    }
}


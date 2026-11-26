<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class McpVendorWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
}

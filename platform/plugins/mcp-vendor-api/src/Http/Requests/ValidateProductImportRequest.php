<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class ValidateProductImportRequest extends McpVendorWriteRequest
{
    /**
     * The same two payloads the import accepts: JSON rows, or the CSV text the
     * template endpoint returns. The envelope stays loose so importRow reports
     * which row failed instead of rejecting the batch here.
     */
    public function rules(): array
    {
        return [
            'products' => ['sometimes', 'array', 'max:200'],
            'products.*' => ['array'],
            'csv' => ['sometimes', 'string', 'max:2000000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $csv = $this->input('csv');

                if (! $this->filled('products') && ! (is_string($csv) && trim($csv) !== '')) {
                    $validator->errors()->add('products', 'Provide product rows or csv text.');
                }
            },
        ];
    }
}

<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Base\Facades\BaseHelper;
use Illuminate\Validation\Validator;

/**
 * The vendor dashboard stores tax information as one `tax_info` array on
 * mp_vendor_info. The API takes the three fields flat and merges them, so a
 * caller never has to read the stored array first to change one value.
 */
class UpdateTaxInformationRequest extends McpVendorWriteRequest
{
    /**
     * @var string[]
     */
    protected const FIELDS = ['business_name', 'tax_id', 'address'];

    public function rules(): array
    {
        return [
            'business_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->taxInfo() === []) {
                $validator->errors()->add(
                    'fields',
                    'Provide at least one of business_name, tax_id or address.'
                );
            }
        });
    }

    /**
     * Only the supplied fields, sanitised the same way the dashboard does.
     *
     * @return array<string, string|null>
     */
    public function taxInfo(): array
    {
        $info = [];

        foreach (self::FIELDS as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);

            $info[$field] = $value === null ? null : BaseHelper::sanitizeUtf8((string) $value);
        }

        return $info;
    }
}

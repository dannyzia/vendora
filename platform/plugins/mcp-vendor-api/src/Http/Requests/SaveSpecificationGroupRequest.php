<?php

namespace Botble\McpVendorApi\Http\Requests;

/**
 * A specification group is a heading such as "Display" that groups the
 * specifications of a product. Fields and limits follow the dashboard form
 * (Botble\Ecommerce\Http\Requests\SpecificationGroupRequest).
 */
class SaveSpecificationGroupRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            // Creating needs a name; updating may change only the description.
            'name' => $this->isUpdate()
                ? ['sometimes', 'string', 'max:250']
                : ['required', 'string', 'max:250'],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
        ];
    }

    protected function isUpdate(): bool
    {
        return $this->route() !== null && $this->route()->hasParameter('id');
    }
}

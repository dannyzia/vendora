<?php

namespace Botble\McpVendorApi\Http\Requests;

/**
 * A specification table is the ordered set of groups shown on a product page.
 * `groups` holds group ids and `order` maps a group id to its position; both are
 * resolved against the authenticated vendor in the controller so another
 * vendor's group can never be attached.
 */
class SaveSpecificationTableRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        $required = $this->isUpdate() ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:250'],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
            'groups' => ['sometimes', 'nullable', 'array', 'max:100'],
            'groups.*' => ['integer', 'min:1'],
            'order' => ['sometimes', 'nullable', 'array'],
            'order.*' => ['integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function groupIds(): array
    {
        return array_values(array_map('intval', (array) ($this->validated()['groups'] ?? [])));
    }

    /**
     * @return array<int, int>
     */
    public function groupOrder(): array
    {
        $order = [];

        foreach ((array) ($this->validated()['order'] ?? []) as $groupId => $position) {
            $order[(int) $groupId] = (int) $position;
        }

        return $order;
    }

    protected function isUpdate(): bool
    {
        return $this->route() !== null && $this->route()->hasParameter('id');
    }
}

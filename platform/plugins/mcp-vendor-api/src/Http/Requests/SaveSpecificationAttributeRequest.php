<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Ecommerce\Enums\SpecificationAttributeFieldType;
use Botble\Ecommerce\Models\SpecificationAttribute;
use Illuminate\Validation\Rule;

/**
 * One attribute inside a specification group. `group_id` is validated as an
 * integer here and resolved against the authenticated vendor in the controller,
 * because a plain exists rule would accept another vendor's group.
 *
 * Options may be sent either as plain labels or as {id, value} pairs; both are
 * normalised to the pair shape the dashboard stores, and a missing id is left
 * for the model to generate so an existing option keeps its identity.
 */
class SaveSpecificationAttributeRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        $required = $this->isUpdate() ? 'sometimes' : 'required';

        return [
            'group_id' => [$required, 'integer', 'min:1'],
            'name' => [$required, 'string', 'max:250'],
            'type' => [$required, Rule::in(SpecificationAttributeFieldType::values())],
            'default_value' => ['sometimes', 'nullable', 'string', 'max:250'],
            'options' => ['sometimes', 'nullable', 'array', 'max:100'],
            'options.*.value' => ['required_with:options', 'string', 'max:250'],
            'options.*.id' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<int, array{id: string|null, value: string}>
     */
    public function optionList(): array
    {
        $options = $this->validated()['options'] ?? [];

        return array_values(array_map(
            static fn (array $option): array => [
                'id' => isset($option['id']) && $option['id'] !== '' ? (string) $option['id'] : null,
                'value' => (string) $option['value'],
            ],
            (array) $options
        ));
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('options')) {
            return;
        }

        $options = $this->input('options');

        if (! is_array($options)) {
            return;
        }

        $normalised = [];

        foreach ($options as $option) {
            $normalised[] = [
                'id' => is_array($option) && isset($option['id']) ? (string) $option['id'] : null,
                'value' => SpecificationAttribute::castOptionValue(
                    is_array($option) ? ($option['value'] ?? null) : $option
                ),
            ];
        }

        $this->merge(['options' => $normalised]);
    }

    protected function isUpdate(): bool
    {
        return $this->route() !== null && $this->route()->hasParameter('id');
    }
}

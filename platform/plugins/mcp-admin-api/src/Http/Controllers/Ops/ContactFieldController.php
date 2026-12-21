<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Contact\Enums\CustomFieldType;
use Botble\Contact\Models\CustomField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Contact → Custom fields.
 *
 * The panel edits these through CustomFieldForm; the fields, the option rows and
 * the deletion cascade are the model's, so a tool call and the form screen write
 * the same rows. A live write follows the admin pipeline: Idempotency-Key, a
 * dry_run that writes nothing, and confirm_delete before a row disappears.
 */
class ContactFieldController extends OpsController
{
    protected const PERMISSION = 'contact.custom-fields';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'contact_field')) {
            return $denied;
        }

        return response()->json([
            'data' => [
                'fields' => CustomField::query()->with('options')->oldest('order')->get(),
                'types' => CustomFieldType::values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'contact_field')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'contact_field');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate($this->rules());
        $dryRun = $this->isDryRun($request);
        $after = $this->meta($validated);

        if ($dryRun) {
            $this->auditSuccess($request, 'contact_field', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $field = CustomField::query()->create([
            'type' => $validated['type'],
            'name' => $validated['name'],
            'placeholder' => $validated['placeholder'] ?? null,
            'required' => (bool) ($validated['required'] ?? false),
            'order' => (int) ($validated['order'] ?? 0),
            'status' => $validated['status'] ?? 'published',
        ]);

        $this->saveOptions($field, $validated['options'] ?? []);

        $this->auditSuccess($request, 'contact_field', $field->getKey(), $key, false, [], $after);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after,
            'data' => $field->load('options'),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'contact_field', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'contact_field', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $field = CustomField::query()->find($id);

        if (! $field) {
            return $this->reject($request, 'contact_field', $id, 'contact_field_not_found', sprintf('No contact custom field with id %d.', $id), 404, [], $key);
        }

        $validated = $request->validate($this->rules(false));
        $dryRun = $this->isDryRun($request);
        $before = $this->meta($field->toArray());
        $after = array_merge($before, $this->meta($validated));

        if ($dryRun) {
            $this->auditSuccess($request, 'contact_field', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $field->fill(array_filter([
            'type' => $validated['type'] ?? null,
            'name' => $validated['name'] ?? null,
            'placeholder' => array_key_exists('placeholder', $validated) ? $validated['placeholder'] : null,
            'required' => $validated['required'] ?? null,
            'order' => $validated['order'] ?? null,
            'status' => $validated['status'] ?? null,
        ], fn ($value) => $value !== null))->save();

        if (! empty($validated['options'])) {
            $this->saveOptions($field, $validated['options']);
        }

        $this->auditSuccess($request, 'contact_field', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $field->fresh()->load('options'),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'contact_field', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'contact_field', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'contact_field',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $field = CustomField::query()->find($id);

        if (! $field) {
            return $this->reject($request, 'contact_field', $id, 'contact_field_not_found', sprintf('No contact custom field with id %d.', $id), 404, [], $key);
        }

        $before = $this->meta($field->toArray());

        if ($dryRun) {
            $this->auditSuccess($request, 'contact_field', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $field->delete();

        $this->auditSuccess($request, 'contact_field', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(bool $creating = true): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'type' => [$presence, 'string', Rule::in(CustomFieldType::values())],
            'name' => [$presence, 'string', 'max:255'],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'required' => ['nullable', 'boolean'],
            'order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['nullable', Rule::in(['published', 'draft'])],
            'options' => ['nullable', 'array'],
            'options.*.id' => ['nullable', 'string'],
            'options.*.label' => ['required_with:options', 'string', 'max:255'],
            'options.*.value' => ['required_with:options', 'string', 'max:255'],
            'options.*.order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     */
    protected function saveOptions(CustomField $field, array $options): void
    {
        if ($options === []) {
            return;
        }

        $field->saveOptions(array_map(fn (array $option): array => [
            'id' => $option['id'] ?? null,
            'label' => $option['label'],
            'value' => $option['value'],
            'order' => (int) ($option['order'] ?? 0),
        ], $options));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function meta(array $values): array
    {
        return array_intersect_key($values, array_flip([
            'type',
            'name',
            'placeholder',
            'required',
            'order',
            'status',
            'options',
        ]));
    }
}

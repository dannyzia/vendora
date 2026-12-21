<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\LanguageAdvanced\Supports\LanguageAdvancedManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Language → per-language content (D8).
 *
 * The panel route takes an arbitrary model class name; this one only accepts a
 * Botble Eloquent model that actually exists, so a caller cannot name a class of
 * its own choosing.
 */
class LanguageAdvancedAdminController extends PanelController
{
    public function save(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'language-advanced.index', 'language_advanced')) {
            return $denied;
        }

        $validated = $request->validate([
            'model' => ['required', 'string', 'max:255'],
            'language' => ['required', 'string', 'max:20'],
            'fields' => ['required', 'array'],
            'fields.*' => ['nullable'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'language_advanced', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $modelClass = $validated['model'];

        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class) || ! str_starts_with($modelClass, 'Botble\\')) {
            return $this->reject(
                $request,
                'language_advanced',
                $id,
                'invalid_content_model',
                'The model must be an existing Botble Eloquent model class.',
                422,
                ['model' => $modelClass],
                $key
            );
        }

        /** @var Model|null $record */
        $record = $modelClass::query()->find($id);

        if (! $record) {
            return $this->reject($request, 'language_advanced', $id, 'content_not_found', sprintf('No %s with id %d.', $modelClass, $id), 404, [], $key);
        }

        $fields = $validated['fields'];
        $after = ['model' => $modelClass, 'id' => $id, 'language' => $validated['language'], 'fields' => $fields];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'language_advanced', $id, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $translationRequest = Request::create('', 'POST', array_merge($fields, [
            'language' => $validated['language'],
            'is_slug_editable' => 0,
        ]));

        LanguageAdvancedManager::save($record, $translationRequest);

        $this->auditSuccess($request, 'language_advanced', $id, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

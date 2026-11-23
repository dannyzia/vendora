<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\Language\Models\Language;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;

/**
 * Language management for installations with the language plugin active.
 *
 * The default language cannot be deleted: Botble's routing and every localized
 * theme option resolve against it.
 */
class LanguageController extends Controller
{
    use HandlesSystemWrite;

    protected const FIELDS = [
        'lang_name',
        'lang_locale',
        'lang_code',
        'lang_is_default',
        'lang_is_rtl',
        'lang_flag',
        'lang_order',
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $languages = Language::query()->orderBy('lang_order')->get()
            ->map(fn (Language $language): array => $this->snapshot($language))
            ->all();

        return response()->json([
            'count' => count($languages),
            'languages' => $languages,
            'locales' => $this->availableLocales(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'language');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $name = $request->input('lang_name');
        $locale = $request->input('lang_locale');
        $code = $request->input('lang_code');

        if (! is_string($name) || trim($name) === '' || ! is_string($locale) || trim($locale) === '' || ! is_string($code) || trim($code) === '') {
            return $this->reject(
                $request,
                'language',
                null,
                'language_fields_required',
                'lang_name, lang_locale and lang_code are required.',
                422,
                [],
                $key
            );
        }

        $exists = Language::query()
            ->where('lang_locale', $locale)
            ->orWhere('lang_code', $code)
            ->exists();

        if ($exists) {
            return $this->reject(
                $request,
                'language',
                null,
                'language_exists',
                sprintf('A language with locale [%s] or code [%s] already exists.', $locale, $code),
                409,
                [],
                $key
            );
        }

        $payload = [
            'lang_name' => $name,
            'lang_locale' => $locale,
            'lang_code' => $code,
            'lang_is_default' => $request->boolean('lang_is_default', false),
            'lang_is_rtl' => $request->boolean('lang_is_rtl', false),
            'lang_flag' => $request->input('lang_flag'),
            'lang_order' => (int) $request->input('lang_order', 0),
        ];

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'language', null, $key, true, [], $payload);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $payload,
                'data' => $payload,
            ]);
        }

        $language = new Language;
        $language->fill(Arr::only($payload, self::FIELDS));
        $language->save();

        if ($payload['lang_is_default']) {
            $this->makeDefault($language);
        }

        $this->auditSuccess($request, 'language', (int) $language->getKey(), $key, false, [], $this->snapshot($language));

        $result = [
            'dry_run' => false,
            'before' => null,
            'after' => $this->snapshot($language),
            'data' => $this->snapshot($language),
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'language', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $language = Language::query()->find($id);

        if (! $language) {
            return $this->reject($request, 'language', $id, 'language_not_found', sprintf('No language with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($language);
        $changes = [];

        foreach (['lang_name', 'lang_locale', 'lang_code', 'lang_flag'] as $field) {
            if ($request->has($field)) {
                $changes[$field] = (string) $request->input($field);
            }
        }

        foreach (['lang_is_rtl', 'lang_is_default'] as $field) {
            if ($request->has($field)) {
                $changes[$field] = $request->boolean($field);
            }
        }

        if ($request->has('lang_order')) {
            $changes['lang_order'] = (int) $request->input('lang_order');
        }

        if ($changes === []) {
            return $this->reject($request, 'language', $id, 'nothing_to_update', 'Provide at least one language field.', 422, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($before, $changes);

        if ($dryRun) {
            $this->auditSuccess($request, 'language', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $language->fill(Arr::only($changes, self::FIELDS));
        $language->save();

        if (! empty($changes['lang_is_default'])) {
            $this->makeDefault($language);
        }

        $language->refresh();

        $this->auditSuccess($request, 'language', $id, $key, false, $before, $this->snapshot($language));

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($language),
            'data' => $this->snapshot($language),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->permissionOrUnavailable($request)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'language', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $language = Language::query()->find($id);

        if (! $language) {
            return $this->reject($request, 'language', $id, 'language_not_found', sprintf('No language with id %d.', $id), 404, [], $key);
        }

        if ($language->lang_is_default) {
            return $this->reject(
                $request,
                'language',
                $id,
                'default_language_protected',
                'The default language cannot be deleted. Make another language the default first.',
                409,
                ['language' => $this->snapshot($language)],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'language', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        $before = $this->snapshot($language);

        if ($dryRun) {
            $this->auditSuccess($request, 'language', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'id' => $id],
            ]);
        }

        $language->delete();

        $this->auditSuccess($request, 'language', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function makeDefault(Language $language): void
    {
        Language::query()
            ->whereKeyNot($language->getKey())
            ->where('lang_is_default', true)
            ->update(['lang_is_default' => false]);

        $language->lang_is_default = true;
        $language->save();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Language $language): array
    {
        return [
            'id' => (int) $language->getKey(),
            'lang_name' => (string) $language->lang_name,
            'lang_locale' => (string) $language->lang_locale,
            'lang_code' => (string) $language->lang_code,
            'lang_is_default' => (bool) $language->lang_is_default,
            'lang_is_rtl' => (bool) $language->lang_is_rtl,
            'lang_flag' => $language->lang_flag,
            'lang_order' => (int) $language->lang_order,
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    protected function availableLocales(): array
    {
        try {
            return collect(\Botble\Language\Facades\Language::getAvailableLocales())
                ->map(fn (array $item): array => [
                    'locale' => (string) ($item['locale'] ?? ''),
                    'name' => (string) ($item['name'] ?? ''),
                    'code' => (string) ($item['locale'] ?? ''),
                ])
                ->values()
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function permissionOrUnavailable(Request $request): ?JsonResponse
    {
        if (! is_plugin_active('language') || ! class_exists(Language::class)) {
            return $this->errorResponse(
                'language_unavailable',
                'The language plugin is not active on this installation.',
                404
            );
        }

        return $this->denyMissingPermission($request, 'languages.index', 'language');
    }
}

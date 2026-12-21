<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Services\DeleteLocaleService;
use Botble\Base\Supports\Language;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Theme\Facades\Theme;
use Botble\Translation\Manager;
use Botble\Translation\Services\CreateLocaleService;
use Botble\Translation\Services\DownloadLocaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Settings → Localization (D8): per-string translations, the locale list and
 * theme translations.
 *
 * Each method calls the same Manager or service the panel screen calls, so the
 * files on disk are written in exactly the same shape.
 */
class TranslationAdminController extends PanelController
{
    protected const MAX_BYTES = 5242880;

    public function __construct(
        AuditLogger $auditLogger,
        IdempotencyService $idempotency,
        protected Manager $manager,
    ) {
        parent::__construct($auditLogger, $idempotency);
    }

    /**
     * POST /translations/edit — one string of one group in one locale.
     */
    public function updateString(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.index', 'translation_string')) {
            return $denied;
        }

        $validated = $request->validate([
            'locale' => ['required', 'string', 'max:20'],
            'group' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.\/-]*$/'],
            'key' => ['required', 'string', 'max:5000'],
            'value' => ['present', 'string', 'max:5000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'translation_string');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $after = [
            'locale' => $validated['locale'],
            'group' => $validated['group'] ?? '*',
            'key' => $validated['key'],
            'value' => $validated['value'],
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'translation_string', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $this->manager->updateTranslation(
            $validated['locale'],
            $validated['group'] ?? '*',
            $validated['key'],
            $validated['value']
        );

        $this->auditSuccess($request, 'translation_string', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /translations/locales
     */
    public function locales(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.locales', 'translation_locale')) {
            return $denied;
        }

        $default = $this->defaultLocale();

        return $this->ok([
            'locales' => array_values(array_map(
                static fn (array $locale): array => [
                    'locale' => $locale['locale'],
                    'name' => $locale['name'] ?? $locale['locale'],
                    'is_default' => $locale['locale'] === $default,
                ],
                Language::getAvailableLocales(true)
            )),
            'default_locale' => $default,
        ]);
    }

    /**
     * POST /translations/locales
     */
    public function storeLocale(Request $request, CreateLocaleService $createLocaleService): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.locales', 'translation_locale')) {
            return $denied;
        }

        $validated = $request->validate([
            'locale' => ['required', 'string', 'max:20', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'translation_locale');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $locale = $validated['locale'];
        $exists = File::isDirectory(lang_path($locale));
        $after = ['locale' => $locale, 'already_existed' => $exists];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'translation_locale', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $exists) {
            $createLocaleService->handle($locale);
        }

        $this->auditSuccess($request, 'translation_locale', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * DELETE /translations/locales/{locale}
     */
    public function destroyLocale(Request $request, string $locale, DeleteLocaleService $deleteLocaleService): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.locales', 'translation_locale')) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'translation_locale');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($locale === $this->defaultLocale()) {
            return $this->reject(
                $request,
                'translation_locale',
                null,
                'default_locale_protected',
                'The default locale cannot be deleted from the MCP; switch the default locale in the panel first.',
                422,
                ['locale' => $locale],
                $key
            );
        }

        $before = ['locale' => $locale, 'folder_exists' => File::isDirectory(lang_path($locale))];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'translation_locale', null, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'translation_locale',
                null,
                'delete_confirmation_required',
                'Deleting a locale removes its translation files. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete', 'locale' => $locale],
                $key
            );
        }

        try {
            $deleteLocaleService->handle($locale);
        } catch (\Throwable $exception) {
            return $this->reject($request, 'translation_locale', null, 'locale_delete_failed', $exception->getMessage(), 422, ['locale' => $locale], $key);
        }

        $this->auditSuccess($request, 'translation_locale', null, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['locale' => $locale, 'deleted' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /translations/locales/download/{locale}
     */
    public function downloadLocale(Request $request, string $locale, DownloadLocaleService $downloadLocaleService): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.locales', 'translation_locale')) {
            return $denied;
        }

        try {
            $file = $downloadLocaleService->handle($locale);
        } catch (\Throwable $exception) {
            return $this->errorResponse('locale_download_failed', $exception->getMessage(), 422, ['locale' => $locale]);
        }

        $size = (int) filesize($file);

        if ($size > self::MAX_BYTES) {
            @unlink($file);

            return $this->errorResponse(
                'locale_archive_too_large',
                sprintf('The archive is %d bytes; the MCP returns at most %d bytes.', $size, self::MAX_BYTES),
                413,
                ['locale' => $locale, 'bytes' => $size]
            );
        }

        $encoded = base64_encode((string) file_get_contents($file));
        @unlink($file);

        return $this->ok([
            'locale' => $locale,
            'file_name' => basename($file),
            'bytes' => $size,
            'encoding' => 'base64',
            'content' => $encoded,
        ]);
    }

    /**
     * GET /translations/theme
     */
    public function themeTranslations(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.theme-translations', 'theme_translation')) {
            return $denied;
        }

        $validated = $request->validate([
            'locale' => ['nullable', 'string', 'max:20'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $locale = $validated['locale'] ?? $this->defaultLocale();
        $translations = $this->manager->getThemeTranslations($locale);

        $rows = [];
        foreach ($translations as $name => $value) {
            if (! empty($validated['search'])) {
                $needle = mb_strtolower($validated['search']);
                if (! str_contains(mb_strtolower((string) $name), $needle) && ! str_contains(mb_strtolower((string) $value), $needle)) {
                    continue;
                }
            }

            $rows[] = ['key' => (string) $name, 'value' => (string) $value];
        }

        $perPage = (int) ($validated['per_page'] ?? 50);
        $page = (int) ($validated['page'] ?? 1);
        $total = count($rows);
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return $this->ok([
            'locale' => $locale,
            'translations' => $slice,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    /**
     * The storefront default locale; a locale delete never removes it.
     */
    protected function defaultLocale(): string
    {
        $language = Language::getDefaultLanguage();

        return (string) ($language['locale'] ?? 'en');
    }

    /**
     * POST /translations/theme/post
     */
    public function updateThemeTranslations(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.theme-translations', 'theme_translation')) {
            return $denied;
        }

        $validated = $request->validate([
            'locale' => ['required', 'string', 'max:20'],
            'key' => ['required', 'string', 'max:2000'],
            'value' => ['present', 'string', 'max:5000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'theme_translation');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $locale = $validated['locale'];
        $name = $validated['key'];
        $allTranslations = $this->manager->getThemeTranslations($locale);

        if (! Arr::has($allTranslations, $name)) {
            return $this->reject(
                $request,
                'theme_translation',
                null,
                'translation_key_not_found',
                sprintf('The theme has no translation key [%s] for locale [%s].', $name, $locale),
                404,
                ['locale' => $locale, 'key' => $name],
                $key
            );
        }

        $before = ['value' => Arr::get($allTranslations, $name)];
        $after = ['locale' => $locale, 'key' => $name, 'value' => $validated['value']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'theme_translation', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (! File::isDirectory(lang_path())) {
            File::makeDirectory(lang_path());
        }

        if (! File::isWritable(lang_path())) {
            return $this->reject($request, 'theme_translation', null, 'language_folder_not_writable', 'The lang folder is not writable.', 422, ['path' => lang_path()], $key);
        }

        if (Theme::hasInheritTheme()) {
            $inheritTranslations = $this->manager->getInheritThemeTranslations($locale);

            if (Arr::has($inheritTranslations, $name)) {
                $inheritTranslations[$name] = $validated['value'];
                $this->manager->saveInheritThemeTranslation($locale, $inheritTranslations);
            }
        }

        $translations = $this->manager->getThemeTranslations($locale, false);

        if (Arr::has($translations, $name)) {
            $translations[$name] = $validated['value'];
        }

        $this->manager->saveThemeTranslations($locale, $translations);

        $this->auditSuccess($request, 'theme_translation', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /translations/theme/re-import
     */
    public function reimportThemeTranslations(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'translations.theme-translations', 'theme_translation')) {
            return $denied;
        }

        $request->validate([
            'dry_run' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'theme_translation');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $after = ['reimported' => true];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'theme_translation', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if ($confirm = $this->systemConfirmationOrFail($request, 'theme_translation', null, $key)) {
            return $confirm;
        }

        $this->manager->updateThemeTranslations();

        $this->auditSuccess($request, 'theme_translation', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

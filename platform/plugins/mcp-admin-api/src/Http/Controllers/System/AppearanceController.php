<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\SecretMasker;
use Botble\Setting\Supports\SettingStore;
use Botble\Theme\Facades\Theme;
use Botble\Theme\Facades\ThemeOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Active theme options and the theme custom code editors.
 *
 * Theme options live in the `settings` table under `theme-{theme}[-{locale}]-{key}`.
 * Secret-looking option keys are masked exactly like module settings.
 */
class AppearanceController extends Controller
{
    use HandlesSystemWrite;

    protected const CONTROL_KEYS = ['options', 'code', 'dry_run', 'confirm_system_change', 'locale', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SecretMasker $masker,
    ) {}

    public function themeOptions(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.options', 'theme_options')) {
            return $denied;
        }

        $theme = $this->themeName();
        $locale = $this->locale($request);
        $prefix = ThemeOption::getOptionKey('', $locale, $theme);

        $rows = DB::table('settings')
            ->where('key', 'like', $prefix.'%')
            ->orderBy('key')
            ->pluck('value', 'key')
            ->all();

        $options = [];

        foreach ($rows as $key => $value) {
            $short = substr((string) $key, strlen($prefix));

            $options[$short] = [
                'key' => (string) $key,
                'value' => $this->masker->maskValue($short, $value),
                'is_secret' => $this->masker->isSecretKey($short),
                'is_set' => $value !== null && $value !== '',
            ];
        }

        return response()->json([
            'theme' => $theme,
            'locale' => $locale,
            'prefix' => $prefix,
            'count' => count($options),
            'options' => $options,
        ]);
    }

    public function updateThemeOptions(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.options', 'theme_options')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'theme_options');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $options = $request->input('options');

        if (! is_array($options) || $options === []) {
            return $this->reject(
                $request,
                'theme_options',
                null,
                'options_required',
                'Provide a non-empty "options" object of option key => value.',
                422,
                [],
                $key
            );
        }

        $theme = $this->themeName();
        $locale = $this->locale($request);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'theme_options', null, $key)) {
                return $gate;
            }
        }

        /** @var SettingStore $store */
        $store = app(SettingStore::class);

        $before = [];
        $after = [];
        $unchangedSecrets = [];
        $toWrite = [];

        foreach ($options as $optionKey => $value) {
            $optionKey = (string) $optionKey;

            if ($this->masker->isSecretKey($optionKey) && $this->masker->isMaskPlaceholder($value)) {
                $unchangedSecrets[] = $optionKey;

                continue;
            }

            $fullKey = ThemeOption::getOptionKey($optionKey, $locale, $theme);
            $current = $store->get($fullKey);

            $before[$optionKey] = $this->masker->redact($optionKey, $current);
            $after[$optionKey] = $this->masker->redact($optionKey, $this->encode($value));

            $toWrite[$fullKey] = $this->encode($value);
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'theme_options', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'theme' => $theme,
                'before' => $before,
                'after' => $after,
                'data' => $after,
                'skipped_masked_secrets' => $unchangedSecrets,
            ]);
        }

        foreach ($toWrite as $fullKey => $value) {
            $store->set($fullKey, $value);
        }

        $store->save();
        $store->load(true);

        $this->auditSuccess($request, 'theme_options', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'theme' => $theme,
            'before' => $before,
            'after' => $after,
            'data' => $after,
            'written' => array_keys($toWrite),
            'skipped_masked_secrets' => $unchangedSecrets,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function customCode(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.options', 'custom_code')) {
            return $denied;
        }

        $code = [];

        foreach (array_keys($this->customCodePermissions()) as $settingKey) {
            $value = setting($settingKey);

            $code[$settingKey] = [
                'value' => (string) ($value ?? ''),
                'is_set' => filled($value),
                'required_permission' => $this->customCodePermissions()[$settingKey],
            ];
        }

        return response()->json([
            'theme' => $this->themeName(),
            'code' => $code,
            'note' => 'Live writes of JS/HTML need confirm_system_change=true: this code runs on every storefront page.',
        ]);
    }

    public function updateCustomCode(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'custom_code');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $code = $request->input('code');

        if (! is_array($code) || $code === []) {
            return $this->reject(
                $request,
                'custom_code',
                null,
                'code_required',
                'Provide a non-empty "code" object using custom_css, custom_header_js, custom_body_js, custom_footer_js or custom_html.',
                422,
                ['allowed_keys' => array_keys($this->customCodePermissions())],
                $key
            );
        }

        $normalized = [];

        foreach ($code as $settingKey => $value) {
            $settingKey = $this->normalizeCodeKey((string) $settingKey);

            if (! array_key_exists($settingKey, $this->customCodePermissions())) {
                return $this->reject(
                    $request,
                    'custom_code',
                    null,
                    'unknown_code_key',
                    sprintf('Unknown custom code key [%s].', $settingKey),
                    422,
                    ['allowed_keys' => array_keys($this->customCodePermissions())],
                    $key
                );
            }

            if (! is_string($value) && $value !== null) {
                return $this->reject(
                    $request,
                    'custom_code',
                    null,
                    'invalid_code_value',
                    sprintf('The [%s] value must be a string or null.', $settingKey),
                    422,
                    [],
                    $key
                );
            }

            $permission = $this->customCodePermissions()[$settingKey];

            if (! $this->adminAllows($request, $permission)) {
                return $this->reject(
                    $request,
                    'custom_code',
                    null,
                    'missing_admin_permission',
                    sprintf('The admin account is missing the [%s] permission for [%s].', $permission, $settingKey),
                    403,
                    ['required_permission' => $permission, 'key' => $settingKey],
                    $key
                );
            }

            $normalized[$settingKey] = $value ?? '';
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'custom_code', null, $key)) {
                return $gate;
            }
        }

        $before = [];
        $after = [];

        /** @var SettingStore $store */
        $store = app(SettingStore::class);

        foreach ($normalized as $settingKey => $value) {
            $before[$settingKey] = (string) ($store->get($settingKey) ?? '');
            $after[$settingKey] = (string) $value;
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'custom_code', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        foreach ($normalized as $settingKey => $value) {
            $store->set($settingKey, $value);
        }

        $store->save();
        $store->load(true);

        $this->auditSuccess($request, 'custom_code', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, string>
     */
    protected function customCodePermissions(): array
    {
        return (array) config('plugins.mcp-admin-api.general.settings.custom_code', []);
    }

    protected function normalizeCodeKey(string $key): string
    {
        return match ($key) {
            'css' => 'custom_css',
            'header_js' => 'custom_header_js',
            'body_js' => 'custom_body_js',
            'footer_js' => 'custom_footer_js',
            'html' => 'custom_html',
            default => $key,
        };
    }

    protected function themeName(): string
    {
        try {
            return (string) Theme::getThemeName();
        } catch (Throwable) {
            return (string) (setting('theme') ?: '');
        }
    }

    protected function locale(Request $request): ?string
    {
        $locale = $request->query('locale', $request->input('locale'));

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    protected function encode(mixed $value): ?string
    {
        if (is_array($value)) {
            return (string) json_encode($value);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $value === null ? '' : (string) $value;
    }
}

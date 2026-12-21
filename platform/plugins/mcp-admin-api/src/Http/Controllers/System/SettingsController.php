<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\Base\Facades\EmailHandler;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Services\SystemSettingService;
use Botble\McpAdminApi\Support\SecretMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Settings and gateway configuration.
 *
 * Reads never return a secret in plaintext: a key that looks secret comes back as
 * "********" (or null when empty) with is_secret/is_set flags. A write that sends
 * the mask back is a no-op, so a partial update cannot blank a real credential.
 */
class SettingsController extends Controller
{
    use HandlesSystemWrite;

    protected const CONTROL_KEYS = ['settings', 'dry_run', 'confirm_system_change', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SystemSettingService $settings,
        protected SecretMasker $masker,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.index', 'settings')) {
            return $denied;
        }

        $group = $request->query('group');
        $group = $group === null || $group === '' ? 'general' : (string) $group;

        if (! in_array($group, $this->settings->groupNames(), true)) {
            return $this->errorResponse(
                'unknown_group',
                sprintf('Unknown settings group [%s].', $group),
                422,
                ['available_groups' => $this->settings->groupNames()]
            );
        }

        $prefix = $request->query('prefix');
        $prefix = is_string($prefix) && $prefix !== '' ? $prefix : null;

        $search = $request->query('search');
        $search = is_string($search) && $search !== '' ? $search : null;

        $perPage = min(
            max((int) $request->query('per_page', 100), 1),
            (int) config('plugins.mcp-admin-api.general.system.max_page_size', 200)
        );
        $page = max((int) $request->query('page', 1), 1);

        $result = $this->settings->rows($group, $prefix, $search, $perPage, ($page - 1) * $perPage);

        return response()->json([
            'group' => $group,
            'prefix' => $prefix,
            'search' => $search,
            'count' => count($result['rows']),
            'total' => $result['total'],
            'per_page' => $perPage,
            'page' => $page,
            'settings' => $result['rows'],
            'secret_policy' => [
                'mask' => SecretMasker::MASK,
                'note' => 'Secret values are always masked on read. Send the same mask back to leave a secret unchanged.',
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.index', 'settings')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $payload = $request->input('settings');

        if (! is_array($payload) || $payload === []) {
            return $this->reject(
                $request,
                'settings',
                null,
                'settings_required',
                'Provide a non-empty "settings" object of key => value pairs.',
                422,
                [],
                $key
            );
        }

        $blocked = [];

        foreach (array_keys($payload) as $settingKey) {
            $group = $this->settings->groupForKey((string) $settingKey);
            $permission = $this->settings->permissionForGroup($group);

            if ($permission !== null && ! $this->adminAllows($request, $permission)) {
                $blocked[] = ['key' => (string) $settingKey, 'group' => $group, 'permission' => $permission];
            }
        }

        if ($blocked !== []) {
            return $this->reject(
                $request,
                'settings',
                null,
                'missing_admin_permission',
                'The admin account is missing the Botble permission for one or more settings groups.',
                403,
                ['blocked' => $blocked],
                $key
            );
        }

        if ($protected = array_values(array_intersect(array_map('strval', array_keys($payload)), SystemSettingService::PROTECTED_KEYS))) {
            return $this->reject(
                $request,
                'settings',
                null,
                'protected_setting',
                'These keys decide which plugins load and which theme renders; use the plugins endpoint instead.',
                409,
                ['protected_keys' => $protected],
                $key
            );
        }

        $incoming = Arr::except($payload, self::CONTROL_KEYS);

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'settings', null, $key)) {
                return $gate;
            }
        }

        $before = [];
        $after = [];
        $unchangedSecrets = [];

        foreach ($incoming as $settingKey => $value) {
            $settingKey = (string) $settingKey;
            $current = $this->settings->storedValues([$settingKey])[$settingKey] ?? null;

            if ($this->masker->isSecretKey($settingKey) && $this->masker->isMaskPlaceholder($value)) {
                $unchangedSecrets[] = $settingKey;

                continue;
            }

            $before[$settingKey] = $this->masker->redact($settingKey, $current);
            $after[$settingKey] = $this->masker->redact($settingKey, $this->encode($value));
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'settings', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
                'skipped_masked_secrets' => $unchangedSecrets,
            ]);
        }

        $result = $this->settings->write($incoming);

        $this->auditSuccess($request, 'settings', null, $key, false, $before, $after);

        $payloadOut = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
            'written' => array_keys($result['written']),
            'skipped_masked_secrets' => array_values(array_unique(array_merge($unchangedSecrets, $result['skipped_masked']))),
        ];

        $this->idempotency->put($request, $key, 200, $payloadOut);

        return response()->json($payloadOut);
    }

    /**
     * The email settings screen's "send test email" button.
     *
     * It sends one message through the configured mailer to an address the caller
     * names, using the same template the panel uses. That is an external side
     * effect, so dry_run defaults to true and a live send needs
     * confirm_system_change=true, which the tool never sets on its own.
     */
    public function sendTestEmail(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.email', 'settings_email_test')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'settings_email_test');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'template' => ['nullable', 'string', 'regex:/^[a-z0-9_-]+\.[a-z0-9_-]+\.[a-z0-9_-]+$/'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $dryRun = $request->boolean('dry_run', true);
        $meta = array_filter([
            'email' => $validated['email'],
            'template' => $validated['template'] ?? null,
        ]);

        if ($dryRun) {
            $this->auditSuccess($request, 'settings_email_test', null, $key, true, [], $meta);

            return response()->json([
                'dry_run' => true,
                'before' => [],
                'after' => $meta,
                'data' => ['sent' => false] + $meta,
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'settings_email_test', null, $key)) {
            return $gate;
        }

        try {
            $content = get_setting_email_template_content('core', 'base', 'test');
            $subject = get_setting_email_subject('core', 'base', 'test');

            if (! empty($validated['template'])) {
                [$type, $module, $templateName] = explode('.', $validated['template']);
                $content = get_setting_email_template_content($type, $module, $templateName);
                $subject = get_setting_email_subject($type, $module, $templateName) ?: $subject;
            }

            EmailHandler::send($content, $subject, $validated['email'], [], true);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'settings_email_test',
                null,
                'test_email_failed',
                $exception->getMessage(),
                502,
                $meta,
                $key
            );
        }

        $this->auditSuccess($request, 'settings_email_test', null, $key, false, [], $meta);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $meta,
            'data' => ['sent' => true] + $meta,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function encode(mixed $value): mixed
    {
        if (is_array($value)) {
            return json_encode($value);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $value === null ? '' : (string) $value;
    }
}

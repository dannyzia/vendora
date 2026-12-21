<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Facades\EmailHandler;
use Botble\Base\Supports\Helper;
use Botble\Setting\Facades\Setting;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Settings → Email → Templates (D6).
 *
 * Each template is a stored email body plus its subject setting. The panel
 * edits the body in an iframe and saves the subject separately; the MCP reads
 * and writes the same stored values, with the module/template pair validated
 * against the template registry so a caller cannot read an arbitrary file.
 */
class EmailTemplateAdminController extends PanelController
{
    protected const PERMISSION = 'setting.email.index';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'email_template')) {
            return $denied;
        }

        $validated = $request->validate([
            'type' => ['nullable', 'string', 'max:50'],
            'module' => ['nullable', 'string', 'max:100'],
            'template' => ['nullable', 'string', 'max:100'],
        ]);

        if (! empty($validated['module']) && ! empty($validated['template'])) {
            $key = $this->templateKey($validated['type'] ?? 'plugins', $validated['module'], $validated['template']);

            if ($key === null) {
                return $this->errorResponse('email_template_not_found', 'No email template matches that module and template name.', 404);
            }

            return $this->ok($key);
        }

        $templates = [];

        foreach ($this->templateMap() as $registryKey => $data) {
            [$type, $module, $template] = explode('|', $registryKey);

            $templates[] = [
                'type' => $type,
                'module' => $module,
                'template' => $template,
                'title' => $data['title'],
            ];
        }

        return $this->ok(['templates' => $templates, 'count' => count($templates)]);
    }

    /**
     * PUT /settings/email-templates — the template-wide settings (logo, social
     * links, colours) the panel form posts back.
     */
    public function updateSettings(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.email.template', 'email_template_settings')) {
            return $denied;
        }

        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*' => ['nullable', 'string', 'max:5000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'email_template_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $writable = $this->filterSettings($validated['settings'], 'email_template_');
        $ignored = array_values(array_diff(array_keys($validated['settings']), array_keys($writable)));

        if ($writable === []) {
            return $this->reject(
                $request,
                'email_template_settings',
                null,
                'no_writable_settings',
                'Email template settings are the keys that start with email_template_.',
                422,
                ['ignored_keys' => $ignored],
                $key
            );
        }

        $before = [];
        foreach (array_keys($writable) as $settingKey) {
            $before[$settingKey] = setting($settingKey);
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'email_template_settings', null, $key, true, $before, $writable);

            return $this->writeResponse(true, $before, $writable, ['ignored_keys' => $ignored]);
        }

        foreach ($writable as $settingKey => $settingValue) {
            $settingStore->set($settingKey, $settingValue);
        }

        $settingStore->save();
        Helper::clearCache();

        $after = [];
        foreach (array_keys($writable) as $settingKey) {
            $after[$settingKey] = setting($settingKey);
        }

        $this->auditSuccess($request, 'email_template_settings', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => ['written_keys' => array_keys($writable), 'ignored_keys' => $ignored],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'email_template')) {
            return $denied;
        }

        $validated = $this->templateTarget($request) + $request->validate([
            'email_subject' => ['nullable', 'string', 'max:255'],
            'email_content' => ['required', 'string', 'max:200000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        if ($validated['type'] === null || $validated['module'] === null || $validated['template'] === null) {
            return $this->errorResponse('email_template_target_required', 'A type, module and template must be given in the path or the body.', 422);
        }

        $key = $this->idempotencyKeyOrFail($request, 'email_template');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $template = $this->templateKey($validated['type'], $validated['module'], $validated['template']);

        if ($template === null) {
            return $this->reject($request, 'email_template', null, 'email_template_not_found', 'No email template matches that module and template name.', 404, [], $key);
        }

        $before = [
            'subject' => $template['subject'],
            'content_bytes' => strlen($template['content']),
        ];
        $after = [
            'subject' => $validated['email_subject'] ?? $template['subject'],
            'content_bytes' => strlen($validated['email_content']),
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'email_template', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (isset($validated['email_subject'])) {
            $this->saveSetting($validated['type'], $validated['module'], $validated['template'], $validated['email_subject']);
        }

        $path = get_setting_email_template_path($validated['module'], $validated['template']);

        BaseHelper::saveFileData($path, $validated['email_content'], false);

        $this->auditSuccess($request, 'email_template', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['updated' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Reset one template to the version shipped by its plugin.
     */
    public function restore(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'email_template')) {
            return $denied;
        }

        $validated = $this->templateTarget($request) + $request->validate([
            'subject_key' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        if ($validated['type'] === null || $validated['module'] === null || $validated['template'] === null) {
            return $this->errorResponse('email_template_target_required', 'A type, module and template must be given in the path or the body.', 422);
        }

        $key = $this->idempotencyKeyOrFail($request, 'email_template');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $template = $this->templateKey($validated['type'], $validated['module'], $validated['template']);

        if ($template === null) {
            return $this->reject($request, 'email_template', null, 'email_template_not_found', 'No email template matches that module and template name.', 404, [], $key);
        }

        $before = ['subject' => $template['subject'], 'content_bytes' => strlen($template['content'])];
        $after = ['restored' => true, 'subject_key' => $validated['subject_key'] ?? null];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'email_template', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (! empty($validated['subject_key'])) {
            Setting::delete([$validated['subject_key']]);
        }

        $path = get_setting_email_template_path($validated['module'], $validated['template']);

        if (File::exists($path)) {
            File::delete($path);
        }

        $this->auditSuccess($request, 'email_template', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['restored' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Turn one email template on or off.
     */
    public function status(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'email_template')) {
            return $denied;
        }

        $validated = $request->validate([
            'setting_key' => ['required', 'string', 'max:255'],
            'enabled' => ['required', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'email_template');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if (! str_starts_with($validated['setting_key'], 'email_')) {
            return $this->reject($request, 'email_template', null, 'invalid_setting_key', 'Only email settings can be toggled here.', 422, [], $key);
        }

        $before = ['enabled' => (bool) setting($validated['setting_key'])];
        $after = ['enabled' => (bool) $validated['enabled']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'email_template', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $settingStore->set($validated['setting_key'], $validated['enabled'] ? 1 : 0);
        $settingStore->save();

        $this->auditSuccess($request, 'email_template', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['enabled' => (bool) $validated['enabled']]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The template the route points at: the path segments win, the body is the
     * fallback so a POST without path segments still names its template.
     *
     * @return array{type: string|null, module: string|null, template: string|null}
     */
    protected function templateTarget(Request $request): array
    {
        $type = $request->input('type', $request->route('type'));
        $module = $request->input('module', $request->route('module'));
        $template = $request->input('template', $request->route('template'));

        $valid = static fn ($value): bool => is_string($value) && $value !== '' && strlen($value) <= 100;

        return [
            'type' => $valid($type) ? (string) $type : null,
            'module' => $valid($module) ? (string) $module : null,
            'template' => $valid($template) ? (string) $template : null,
        ];
    }

    /**
     * One template: subject, stored body and the shipped default size.
     *
     * @return array<string, mixed>|null
     */
    protected function templateKey(string $type, string $module, string $template): ?array
    {
        $registry = $this->templateMap();

        if (! array_key_exists($type.'|'.$module.'|'.$template, $registry)) {
            return null;
        }

        $content = get_setting_email_template_content($type, $module, $template);

        return [
            'type' => $type,
            'module' => $module,
            'template' => $template,
            'title' => $registry[$type.'|'.$module.'|'.$template]['title'],
            'subject' => get_setting_email_subject($type, $module, $template),
            'content' => (string) $content,
        ];
    }

    /**
     * The EmailHandler registry nests templates by type, module and name;
     * flatten it to "type|module|template" => ['title' => …] for the routes.
     *
     * @return array<string, array{title: string}>
     */
    protected function templateMap(): array
    {
        $map = [];

        foreach ($this->templateRegistry() as $type => $modules) {
            foreach ((array) $modules as $module => $data) {
                foreach ((array) Arr::get((array) $data, 'templates', []) as $template => $templateData) {
                    $map[$type.'|'.$module.'|'.$template] = [
                        'title' => (string) Arr::get((array) $templateData, 'title', ''),
                    ];
                }
            }
        }

        return $map;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function templateRegistry(): array
    {
        try {
            return EmailHandler::getTemplates();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function saveSetting(string $type, string $module, string $template, string $value): void
    {
        Setting::set($this->subjectKey($type, $module, $template), $value);
        Setting::save();
    }

    protected function subjectKey(string $type, string $module, string $template): string
    {
        return sprintf('email_template_%s_%s_%s_subject', $type, $module, $template);
    }
}

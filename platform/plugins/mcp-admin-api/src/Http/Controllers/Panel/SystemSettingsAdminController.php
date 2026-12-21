<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Supports\Helper;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * System settings screens (D6): cache, optimize, permalink and sitemap.
 *
 * The panel renders a form for each group and posts the whole group back. The
 * MCP takes the same key/value map, but only for keys the screen owns, so an
 * agent cannot reach around the screen into an unrelated setting.
 */
class SystemSettingsAdminController extends PanelController
{
    protected const PERMISSION = 'core.setting.index';

    public function clearCache(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'system_settings')) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'system_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_settings', null, $key, true, [], ['cache' => 'cleared']);

            return $this->writeResponse(true, [], ['cache' => 'cleared']);
        }

        Helper::clearCache();

        $this->auditSuccess($request, 'system_settings', null, $key, false, [], ['cache' => 'cleared']);

        $payload = ['dry_run' => false, 'before' => [], 'after' => ['cache' => 'cleared'], 'data' => ['cleared' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateOptimize(Request $request, SettingStore $settingStore): JsonResponse
    {
        return $this->updateGroup($request, $settingStore, 'optimize_');
    }

    public function updatePermalink(Request $request, SettingStore $settingStore): JsonResponse
    {
        return $this->updateGroup($request, $settingStore, 'permalink_');
    }

    public function updateSitemap(Request $request, SettingStore $settingStore): JsonResponse
    {
        return $this->updateGroup($request, $settingStore, 'sitemap_');
    }

    /**
     * Generate a sitemap key file and store the key.
     */
    public function generateSitemapKey(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'sitemap.settings', 'system_settings')) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'system_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $generated = Str::random(48);

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_settings', null, $key, true, [], ['sitemap_key' => '(regenerated)']);

            return $this->writeResponse(true, [], ['sitemap_key' => '(regenerated)']);
        }

        $settingStore->set('sitemap_key', $generated);
        $settingStore->save();

        $this->auditSuccess($request, 'system_settings', null, $key, false, [], ['sitemap_key' => '(regenerated)']);

        $payload = ['dry_run' => false, 'before' => [], 'after' => ['sitemap_key' => '(regenerated)'], 'data' => ['generated' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Create (or replace) the verification key file in the public folder.
     */
    public function createSitemapKeyFile(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'sitemap.settings', 'system_settings')) {
            return $denied;
        }

        $validated = $request->validate([
            'file_name' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/'],
            'content' => ['required', 'string', 'max:2000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'system_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $fileName = $validated['file_name'] ?? 'sitemap-key.txt';
        $path = public_path($fileName);
        $after = ['file' => $fileName, 'bytes' => strlen($validated['content'])];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_settings', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        File::put($path, $validated['content']);

        $settingStore->set('sitemap_key_file', $fileName);
        $settingStore->save();

        $this->auditSuccess($request, 'system_settings', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Submit the sitemap to the search engines the panel submits to.
     */
    public function submitSitemap(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'sitemap.settings', 'system_settings')) {
            return $denied;
        }

        $validated = $request->validate([
            'url' => ['nullable', 'url', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_send' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'system_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $url = $validated['url'] ?? url('sitemap.xml');
        $after = ['submitted_url' => $url];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_settings', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $request->boolean('confirm_send', false)) {
            return $this->reject(
                $request,
                'system_settings',
                null,
                'send_confirmation_required',
                'Submitting a sitemap notifies an external service. Resend with confirm_send=true after a human approved it.',
                422,
                ['required_field' => 'confirm_send'],
                $key
            );
        }

        $response = Http::timeout(10)->get('https://www.google.com/ping', ['sitemap' => $url]);

        $after['google_status'] = $response->status();

        if (! $response->successful()) {
            return $this->reject($request, 'system_settings', null, 'sitemap_submit_failed', 'The search engine rejected the sitemap submission.', 502, $after, $key);
        }

        $this->auditSuccess($request, 'system_settings', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    protected function updateGroup(Request $request, SettingStore $settingStore, string $prefix): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'system_settings')) {
            return $denied;
        }

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:2000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'system_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $writable = $this->filterSettings($validated['settings'], $prefix);
        $ignored = array_values(array_diff(array_keys($validated['settings']), array_keys($writable)));

        $before = [];
        foreach (array_keys($writable) as $settingKey) {
            $before[$settingKey] = setting($settingKey);
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_settings', null, $key, true, $before, $writable);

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

        $this->auditSuccess($request, 'system_settings', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => ['written_keys' => array_keys($writable), 'ignored_keys' => $ignored],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

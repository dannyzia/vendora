<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Theme\Facades\Manager;
use Botble\Theme\Facades\Theme;
use Botble\Theme\Services\ThemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * Appearance → themes and robots.txt (D8).
 *
 * Activating or removing a theme changes what the whole storefront renders, so
 * both are system changes; robots.txt only rewrites one public file.
 */
class ThemeAdminController extends PanelController
{
    /**
     * GET /theme/all
     */
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.index', 'theme')) {
            return $denied;
        }

        $themes = Manager::getThemes();
        $active = Theme::getThemeName();

        $rows = [];
        foreach ($themes as $key => $theme) {
            $rows[] = [
                'name' => is_array($theme) ? ($theme['name'] ?? $key) : (string) $key,
                'slug' => is_array($theme) ? ($theme['slug'] ?? $key) : (string) $key,
                'description' => is_array($theme) ? ($theme['description'] ?? null) : null,
                'version' => is_array($theme) ? ($theme['version'] ?? null) : null,
                'is_active' => (is_array($theme) ? ($theme['slug'] ?? $key) : $key) === $active,
            ];
        }

        return $this->ok([
            'active_theme' => $active,
            'themes' => $rows,
        ]);
    }

    /**
     * POST /theme/active
     */
    public function activate(Request $request, ThemeService $themeService): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.index', 'theme')) {
            return $denied;
        }

        $validated = $request->validate([
            'theme' => ['required', 'string', 'max:120'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'theme');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $before = ['active_theme' => Theme::getThemeName()];
        $after = ['active_theme' => $validated['theme']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'theme', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if ($confirm = $this->systemConfirmationOrFail($request, 'theme', null, $key)) {
            return $confirm;
        }

        $result = $themeService->activate($validated['theme']);

        if (($result['error'] ?? false) === true) {
            return $this->reject($request, 'theme', null, 'theme_activation_failed', (string) ($result['message'] ?? 'The theme could not be activated.'), 422, $after, $key);
        }

        $this->auditSuccess($request, 'theme', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['message' => $result['message'] ?? null] + $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /theme/remove
     */
    public function remove(Request $request, ThemeService $themeService): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.index', 'theme')) {
            return $denied;
        }

        $validated = $request->validate([
            'theme' => ['required', 'string', 'max:120'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'theme');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($validated['theme'] === Theme::getThemeName()) {
            return $this->reject(
                $request,
                'theme',
                null,
                'active_theme_not_removable',
                'The active theme cannot be removed. Activate another theme first.',
                422,
                ['theme' => $validated['theme']],
                $key
            );
        }

        $before = ['theme' => $validated['theme'], 'folder_exists' => File::isDirectory(theme_path($validated['theme']))];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'theme', null, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'theme',
                null,
                'delete_confirmation_required',
                'Removing a theme deletes its folder. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        if ($confirm = $this->systemConfirmationOrFail($request, 'theme', null, $key)) {
            return $confirm;
        }

        $result = $themeService->remove($validated['theme']);

        if (($result['error'] ?? false) === true) {
            return $this->reject($request, 'theme', null, 'theme_remove_failed', (string) ($result['message'] ?? 'The theme could not be removed.'), 422, $before, $key);
        }

        $this->auditSuccess($request, 'theme', null, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['message' => $result['message'] ?? null, 'theme' => $validated['theme'], 'removed' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /theme/robots-txt
     */
    public function robotsTxt(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.robots-txt', 'robots_txt')) {
            return $denied;
        }

        $path = apply_filters(FILTER_ROBOTS_TXT_PATH, public_path('robots.txt'));
        $content = File::exists($path) ? (string) File::get($path) : '';

        return $this->ok([
            'path' => $path,
            'exists' => File::exists($path),
            'content' => $content,
        ]);
    }

    /**
     * POST /theme/robots-txt
     */
    public function updateRobotsTxt(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.robots-txt', 'robots_txt')) {
            return $denied;
        }

        $validated = $request->validate([
            'content' => ['required', 'string', 'max:20000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'robots_txt');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $path = apply_filters(FILTER_ROBOTS_TXT_PATH, public_path('robots.txt'));
        $before = ['exists' => File::exists($path), 'bytes' => File::exists($path) ? File::size($path) : 0];
        $after = ['path' => $path, 'bytes' => strlen($validated['content'])];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'robots_txt', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (File::exists($path) && ! File::isWritable($path)) {
            return $this->reject($request, 'robots_txt', null, 'robots_txt_not_writable', 'The robots.txt file is not writable.', 422, ['path' => $path], $key);
        }

        File::put($path, $validated['content']);

        $this->auditSuccess($request, 'robots_txt', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

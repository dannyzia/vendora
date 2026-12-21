<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Supports\Core;
use Botble\Base\Supports\Helper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * System & operations actions (D6) that are not settings screens: the cleanup
 * run and the ecommerce webhook test.
 */
class SystemOpsAdminController extends PanelController
{
    protected const PERMISSION = 'core.system.index';

    /**
     * Remove log files older than the retention window and clear the cache.
     */
    public function cleanup(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'system_ops')) {
            return $denied;
        }

        $validated = $request->validate([
            'older_than_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'system_ops');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $days = (int) ($validated['older_than_days'] ?? 30);
        $cutoff = time() - ($days * 86400);

        $candidates = [];
        foreach (File::glob(storage_path('logs/*.log')) ?: [] as $logFile) {
            if (File::lastModified($logFile) < $cutoff) {
                $candidates[] = basename($logFile);
            }
        }

        $after = ['log_files_removed' => $candidates, 'older_than_days' => $days, 'cache' => 'cleared'];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_ops', null, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        foreach ($candidates as $logFile) {
            File::delete(storage_path('logs/'.$logFile));
        }

        Helper::clearCache();

        $this->auditSuccess($request, 'system_ops', null, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Read-only: does the marketplace have a newer core version waiting?
     */
    public function checkUpdate(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'core.system.index', 'system_ops')) {
            return $denied;
        }

        if (! config('core.base.general.enable_system_updater') || BaseHelper::hasDemoModeEnabled()) {
            return $this->ok(['enabled' => false, 'has_new_version' => false]);
        }

        try {
            $product = app(Core::class)->checkUpdate();
        } catch (\Throwable $exception) {
            return $this->errorResponse('update_check_failed', $exception->getMessage(), 502);
        }

        if (! $product) {
            return $this->ok(['enabled' => true, 'has_new_version' => false]);
        }

        return $this->ok([
            'enabled' => true,
            'has_new_version' => true,
            'version' => $product->version ?? null,
            'released_at' => $product->released_date ?? null,
            'changelog' => $product->changelog ?? null,
            'update_id' => $product->update_id ?? null,
        ]);
    }

    /**
     * Post a test payload to the configured ecommerce webhook.
     */
    public function testWebhook(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings', 'system_ops')) {
            return $denied;
        }

        $validated = $request->validate([
            'url' => ['required', 'url', 'max:255'],
            'event' => ['nullable', 'string', 'max:100'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_send' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'system_ops');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $event = $validated['event'] ?? 'order.created';
        $payload = ['event' => $event, 'test' => true, 'sent_at' => now()->toIso8601String()];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'system_ops', null, $key, true, [], ['url' => $validated['url'], 'payload' => $payload]);

            return $this->writeResponse(true, [], ['url' => $validated['url'], 'payload' => $payload]);
        }

        if (! $request->boolean('confirm_send', false)) {
            return $this->reject(
                $request,
                'system_ops',
                null,
                'send_confirmation_required',
                'This posts to an external URL. Resend with confirm_send=true after a human approved it.',
                422,
                ['required_field' => 'confirm_send'],
                $key
            );
        }

        try {
            $response = Http::timeout(10)->post($validated['url'], $payload);
        } catch (\Throwable $exception) {
            return $this->reject($request, 'system_ops', null, 'webhook_unreachable', $exception->getMessage(), 502, ['url' => $validated['url']], $key);
        }

        $after = ['url' => $validated['url'], 'status' => $response->status(), 'body' => Str::limit((string) $response->body(), 500)];

        if (! $response->successful()) {
            return $this->reject($request, 'system_ops', null, 'webhook_rejected', 'The webhook endpoint answered with an error status.', 502, $after, $key);
        }

        $this->auditSuccess($request, 'system_ops', null, $key, false, [], $after);

        $result = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }
}

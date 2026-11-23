<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\Base\Services\ClearCacheService;
use Botble\Base\Supports\Helper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\PluginManagement\Services\PluginService;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only system facts and cache maintenance.
 *
 * The info payload is deliberately limited to versions, drivers, sizes and
 * counts: it must never expose .env values, DB credentials or file paths.
 */
class SystemInfoController extends Controller
{
    use HandlesSystemWrite;

    /**
     * @var string[]
     */
    protected const CACHE_TYPES = ['all', 'application', 'config', 'route', 'view', 'cms'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function info(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'core.system', 'system')) {
            return $denied;
        }

        $activePlugins = [];

        try {
            $activePlugins = array_values((array) PluginService::getActivatedPlugins());
        } catch (Throwable) {
            //
        }

        return response()->json([
            'data' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'cms_version' => function_exists('get_core_version') ? get_core_version() : null,
                'environment' => app()->environment(),
                'debug_mode' => app()->hasDebugModeEnabled(),
                'timezone' => config('app.timezone'),
                'theme' => $this->themeName(),
                'database_driver' => DB::getDriverName(),
                'database_connection' => DB::getDefaultConnection(),
                'cache_driver' => config('cache.default'),
                'session_driver' => config('session.driver'),
                'queue_connection' => config('queue.default'),
                'disk' => $this->disk(),
                'plugins' => [
                    'active_count' => count($activePlugins),
                    'active' => $activePlugins,
                ],
                'server' => [
                    'memory_limit' => @ini_get('memory_limit') ?: null,
                    'max_execution_time' => (int) (@ini_get('max_execution_time') ?: 0),
                    'os' => function_exists('php_uname') ? php_uname('s').' '.php_uname('r') : null,
                ],
            ],
        ]);
    }

    public function clearCache(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.cache', 'cache')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'cache');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $types = $request->input('types', ['application']);

        if (is_string($types)) {
            $types = [$types];
        }

        if (! is_array($types) || $types === []) {
            return $this->reject(
                $request,
                'cache',
                null,
                'types_required',
                'Provide "types" as a non-empty array of: '.implode(', ', self::CACHE_TYPES).'.',
                422,
                ['allowed_types' => self::CACHE_TYPES],
                $key
            );
        }

        $types = array_values(array_unique(array_map('strval', $types)));
        $invalid = array_values(array_diff($types, self::CACHE_TYPES));

        if ($invalid !== []) {
            return $this->reject(
                $request,
                'cache',
                null,
                'invalid_cache_type',
                'Unknown cache type: '.implode(', ', $invalid).'.',
                422,
                ['allowed_types' => self::CACHE_TYPES],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);
        $plan = array_map(fn (string $type): array => ['type' => $type, 'clears' => $this->describe($type)], $types);

        if ($dryRun) {
            $this->auditSuccess($request, 'cache', null, $key, true, [], ['types' => $types]);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => ['types' => $types, 'plan' => $plan],
                'data' => ['types' => $types, 'plan' => $plan],
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'cache', null, $key)) {
            return $gate;
        }

        try {
            $this->clear($types);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'cache',
                null,
                'cache_clear_failed',
                'The cache could not be cleared: '.$exception->getMessage(),
                500,
                ['types' => $types],
                $key
            );
        }

        $this->auditSuccess($request, 'cache', null, $key, false, [], ['types' => $types]);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => ['types' => $types, 'cleared' => true, 'plan' => $plan],
            'data' => ['types' => $types, 'cleared' => true, 'plan' => $plan],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  string[]  $types
     */
    protected function clear(array $types): void
    {
        $service = ClearCacheService::make();

        if (in_array('all', $types, true)) {
            $service->purgeAll();

            return;
        }

        foreach ($types as $type) {
            match ($type) {
                'application' => $service->clearFrameworkCache(),
                'config' => $service->clearConfig(),
                'route' => $service->clearRoutesCache(),
                'view' => $service->clearCompiledViews(),
                'cms' => $this->clearCmsCaches(),
                default => null,
            };
        }
    }

    protected function clearCmsCaches(): void
    {
        Helper::clearCache();
    }

    /**
     * @return string[]
     */
    protected function describe(string $type): array
    {
        return match ($type) {
            'all' => ['framework cache store', 'compiled views', 'bootstrap cache files', 'route/config cache', 'logs', 'media cache'],
            'application' => ['framework cache store (Cache::flush)'],
            'config' => ['bootstrap/cache/config.php'],
            'route' => ['bootstrap/cache/routes-v7.php'],
            'view' => ['storage/framework/views/*.php'],
            'cms' => ['Botble bootstrap caches, route cache and purifier/debugbar caches'],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function disk(): array
    {
        $path = storage_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        return [
            'free_bytes' => $free === false ? null : (int) $free,
            'total_bytes' => $total === false ? null : (int) $total,
            'storage_writable' => is_writable($path),
        ];
    }

    protected function themeName(): ?string
    {
        try {
            return Theme::getThemeName();
        } catch (Throwable) {
            return setting('theme') ?: null;
        }
    }
}

<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\PluginManagement\Services\PluginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Plugin state changes.
 *
 * Every write delegates to Botble's PluginService (migrations, assets, events,
 * caches) and is blocked from deactivating this plugin: without it the whole
 * admin API disappears and cannot be switched back on remotely.
 */
class PluginController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected PluginService $plugins,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'plugins.index', 'plugin')) {
            return $denied;
        }

        $active = $this->activePlugins();
        $installed = PluginService::getInstalledPlugins();

        $rows = [];
        $providers = [];

        foreach ($installed as $alias) {
            $info = $this->plugins->getPluginInfo($alias);

            if ($info === []) {
                continue;
            }

            $provider = (string) ($info['provider'] ?? '');
            $providers[$provider] = ($providers[$provider] ?? 0) + 1;

            $rows[] = [
                'alias' => $alias,
                'name' => (string) ($info['name'] ?? $alias),
                'version' => $info['version'] ?? null,
                'provider' => $provider !== '' ? $provider : null,
                'author' => $info['author'] ?? null,
                'active' => in_array($alias, $active, true),
                'requires' => (array) ($info['require'] ?? []),
            ];
        }

        $duplicates = [];

        foreach ($rows as $row) {
            if ($row['provider'] !== null && ($providers[$row['provider']] ?? 0) > 1) {
                $duplicates[$row['provider']][] = $row['alias'];
            }
        }

        return response()->json([
            'count' => count($rows),
            'active_count' => count($active),
            'plugins' => $rows,
            'duplicate_providers' => $duplicates === [] ? (object) [] : $duplicates,
            'protected_aliases' => [$this->selfAlias()],
        ]);
    }

    public function activate(Request $request, string $alias): JsonResponse
    {
        return $this->changeState($request, $alias, true);
    }

    public function deactivate(Request $request, string $alias): JsonResponse
    {
        return $this->changeState($request, $alias, false);
    }

    protected function changeState(Request $request, string $alias, bool $activate): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'plugins.edit', 'plugin')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'plugin');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if (! $activate && $alias === $this->selfAlias()) {
            return $this->reject(
                $request,
                'plugin',
                null,
                'self_lockout_blocked',
                'The admin API cannot deactivate the plugin that serves it: the API and its token management would disappear with no remote way back.',
                403,
                ['alias' => $alias],
                $key
            );
        }

        $info = $this->plugins->getPluginInfo($alias);

        if ($info === []) {
            return $this->reject($request, 'plugin', null, 'plugin_not_found', sprintf('No plugin with alias [%s].', $alias), 404, [], $key);
        }

        $isActive = in_array($alias, $this->activePlugins(), true);
        $before = [
            'alias' => $alias,
            'name' => (string) ($info['name'] ?? $alias),
            'active' => $isActive,
        ];
        $after = array_merge($before, ['active' => $activate]);

        if ($activate === $isActive) {
            return $this->reject(
                $request,
                'plugin',
                null,
                $activate ? 'plugin_already_active' : 'plugin_already_inactive',
                sprintf('The plugin [%s] is already %s.', $alias, $activate ? 'active' : 'inactive'),
                409,
                ['alias' => $alias],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'plugin', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'plugin', null, $key)) {
            return $gate;
        }

        try {
            $result = $activate ? $this->plugins->activate($alias) : $this->plugins->deactivate($alias);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'plugin',
                null,
                'plugin_write_failed',
                sprintf('The plugin [%s] could not be changed: %s', $alias, $exception->getMessage()),
                500,
                ['alias' => $alias],
                $key
            );
        }

        $after['active'] = in_array($alias, $this->activePlugins(), true);

        if (! empty($result['error'])) {
            $this->auditSuccess($request, 'plugin', null, $key, false, $before, $after);

            return $this->errorResponse(
                $activate ? 'plugin_activation_failed' : 'plugin_deactivation_failed',
                (string) ($result['message'] ?? 'The plugin state could not be changed.'),
                422,
                ['alias' => $alias, 'before' => $before, 'after' => $after]
            );
        }

        $this->auditSuccess($request, 'plugin', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after,
            'message' => $result['message'] ?? null,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return string[]
     */
    protected function activePlugins(): array
    {
        try {
            return array_values((array) PluginService::getActivatedPlugins());
        } catch (Throwable) {
            return [];
        }
    }

    protected function selfAlias(): string
    {
        return (string) config('plugins.mcp-admin-api.general.system.self_plugin_alias', 'mcp-admin-api');
    }
}

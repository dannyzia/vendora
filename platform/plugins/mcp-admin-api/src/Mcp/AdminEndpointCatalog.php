<?php

namespace Botble\McpAdminApi\Mcp;

use Illuminate\Support\Facades\Route;

/**
 * The list of Admin MCP endpoints, read from the router itself.
 *
 * Nothing is hand-maintained here: every route the plugin registers is a tool
 * argument to `admin_request`, so the surface a remote connector sees can never
 * drift from the routes that actually exist. The required abilities are derived
 * from the HTTP method and the `/system` prefix, exactly as the REST middleware
 * enforces them.
 */
class AdminEndpointCatalog
{
    public const PREFIX = 'api/v1/admin-mcp';

    /**
     * @return array<int, array{name: string, method: string, uri: string, abilities: array<int, string>}>
     */
    public function endpoints(): array
    {
        $endpoints = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (! is_string($name) || ! str_starts_with($name, 'mcp-admin-api.')) {
                continue;
            }

            // The MCP endpoint itself is not a tool: it is the transport.
            if ($name === 'mcp-admin-api.mcp') {
                continue;
            }

            $uri = $route->uri();

            if (! str_starts_with($uri, self::PREFIX.'/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                $endpoints[] = [
                    'name' => $name,
                    'method' => $method,
                    'uri' => $uri,
                    'abilities' => $this->abilitiesFor($method, $uri),
                ];
            }
        }

        usort($endpoints, static fn (array $a, array $b): int => [$a['uri'], $a['method']] <=> [$b['uri'], $b['method']]);

        return $endpoints;
    }

    /**
     * @return array{total: int, returned: int, endpoints: array<int, array<string, mixed>>}
     */
    public function describe(?string $group = null, ?string $search = null): array
    {
        $all = $this->endpoints();
        $endpoints = $all;

        $group = $group !== null ? trim($group) : '';

        if ($group !== '') {
            $prefix = self::PREFIX.'/'.trim($group, '/');

            $endpoints = array_values(array_filter(
                $endpoints,
                static fn (array $endpoint): bool => $endpoint['uri'] === $prefix
                    || str_starts_with($endpoint['uri'], $prefix.'/')
            ));
        }

        $search = $search !== null ? trim($search) : '';

        if ($search !== '') {
            $endpoints = array_values(array_filter(
                $endpoints,
                static fn (array $endpoint): bool => stripos($endpoint['uri'], $search) !== false
                    || stripos($endpoint['name'], $search) !== false
            ));
        }

        return [
            'total' => count($all),
            'returned' => count($endpoints),
            'endpoints' => $endpoints,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function abilitiesFor(string $method, string $uri): array
    {
        $abilities = [$this->methodAbility($method)];

        if (str_starts_with($uri, self::PREFIX.'/system')) {
            $abilities[] = (string) config('plugins.mcp-admin-api.general.abilities.system', 'mcp:system');
        }

        return array_values(array_unique($abilities));
    }

    public function methodAbility(string $method): string
    {
        return match (strtoupper($method)) {
            'DELETE' => (string) config('plugins.mcp-admin-api.general.abilities.delete', 'mcp:delete'),
            'GET' => (string) config('plugins.mcp-admin-api.general.abilities.read', 'mcp:read'),
            default => (string) config('plugins.mcp-admin-api.general.abilities.write', 'mcp:write'),
        };
    }
}

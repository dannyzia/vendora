<?php

namespace Botble\McpAdminApi\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Translates one MCP tool call into the equivalent Admin MCP REST request and
 * dispatches it through the application's own router.
 *
 * Nothing is reimplemented here: the call runs the same route, the same middleware
 * (Sanctum token, admin account check, per-method ability, mcp:system gate,
 * throttling, dry-run and idempotency handling) and the same controller as a
 * direct API call. A connector can therefore never reach a code path a bearer
 * token could not reach, and no new authorisation logic exists to get wrong.
 */
class AdminInvoker
{
    /**
     * @var array<int, string>
     */
    public const METHODS = ['GET', 'POST', 'PATCH', 'DELETE'];

    public function __construct(protected AdminEndpointCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array{status: int, payload: array<string, mixed>, request: array<string, mixed>}
     */
    public function call(
        Request $origin,
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        ?bool $dryRun = null,
        ?string $idempotencyKey = null
    ): array {
        $method = strtoupper(trim($method));

        if (! in_array($method, self::METHODS, true)) {
            throw new ToolInputException(
                'unsupported_method',
                sprintf('method must be one of: %s.', implode(', ', self::METHODS))
            );
        }

        $path = $this->normalizePath($path);

        if (str_contains($path, '?')) {
            [$path, $inline] = explode('?', $path, 2);
            parse_str($inline, $inlineQuery);
            $query = array_merge(is_array($inlineQuery) ? $inlineQuery : [], $query);
        }

        if ($method !== 'GET' && $dryRun !== null) {
            $body['dry_run'] = $dryRun;
        }

        $route = $this->route($method, $path);

        [$status, $payload] = $this->dispatch($origin, $method, $path, $query, $body, $idempotencyKey);

        return [
            'status' => $status,
            'payload' => $payload,
            'request' => [
                'method' => $method,
                'path' => $path,
                'route' => (string) $route->getName(),
                'abilities' => $this->catalog->abilitiesFor($method, $path),
            ],
        ];
    }

    protected function normalizePath(string $path): string
    {
        $path = trim($path);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $parsed = parse_url($path);
            $path = (string) ($parsed['path'] ?? '');

            if (isset($parsed['query'])) {
                $path .= '?'.$parsed['query'];
            }
        }

        $path = '/'.ltrim($path, '/');

        if ($path === '/'.AdminEndpointCatalog::PREFIX.'/mcp' || str_starts_with($path, '/'.AdminEndpointCatalog::PREFIX.'/mcp?')) {
            throw new ToolInputException(
                'self_reference',
                'The MCP endpoint itself is not callable as a tool.'
            );
        }

        $path = ltrim($path, '/');

        if (! str_starts_with($path, AdminEndpointCatalog::PREFIX.'/')) {
            throw new ToolInputException(
                'endpoint_out_of_scope',
                sprintf('path must start with %s/. Call admin_describe for the endpoint list.', AdminEndpointCatalog::PREFIX)
            );
        }

        return $path;
    }

    protected function route(string $method, string $path): mixed
    {
        try {
            $route = Route::getRoutes()->match(Request::create('/'.$path, $method));
        } catch (Throwable) {
            throw new ToolInputException(
                'unknown_endpoint',
                sprintf('[%s /%s] is not a registered admin MCP endpoint. Call admin_describe for the list.', $method, $path)
            );
        }

        $name = (string) $route->getName();

        if (! str_starts_with($name, 'mcp-admin-api.') || $name === 'mcp-admin-api.mcp') {
            throw new ToolInputException(
                'endpoint_out_of_scope',
                sprintf('[%s /%s] is not an admin MCP endpoint.', $method, $path)
            );
        }

        return $route;
    }

    /**
     * Run the equivalent API request inside this process, with the caller's own
     * bearer token. The outer request instance is restored afterwards.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    protected function dispatch(
        Request $origin,
        string $method,
        string $path,
        array $query,
        array $body,
        ?string $idempotencyKey
    ): array {
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => (string) $origin->headers->get('Authorization'),
        ];

        if ($idempotencyKey !== null && trim($idempotencyKey) !== '') {
            $server['HTTP_IDEMPOTENCY_KEY'] = trim($idempotencyKey);
        }

        $target = $query === [] ? $path : $path.'?'.http_build_query($query);

        $request = $method === 'GET'
            ? Request::create($target, 'GET', [], [], [], $server)
            : Request::create($target, $method, [], [], [], $server, (string) json_encode($body === [] ? (object) [] : $body));

        $previous = app('request');

        try {
            $response = app()->handle($request);
        } finally {
            app()->instance('request', $previous);
        }

        $decoded = json_decode((string) $response->getContent(), true);

        return [
            $response->getStatusCode(),
            is_array($decoded) ? $decoded : ['raw' => (string) $response->getContent()],
        ];
    }
}

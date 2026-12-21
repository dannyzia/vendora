<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\McpAdminApi\Mcp\AdminEndpointCatalog;
use Botble\McpAdminApi\Mcp\AdminInvoker;
use Botble\McpAdminApi\Mcp\ToolInputException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/**
 * Model Context Protocol endpoint (Streamable HTTP, JSON responses).
 *
 * Remote connector clients (Claude, ChatGPT, Gemini) speak MCP over HTTP, not REST:
 * they POST `initialize`, then `tools/list`, then `tools/call` to the one URL they
 * were given. That URL is the OAuth resource this plugin publishes, so the protocol
 * lives here rather than on a second host.
 *
 * Two tools cover the whole surface. `admin_describe` lists every registered admin
 * endpoint with the abilities it needs; `admin_request` runs one of them with the
 * caller's own token, through the same routes and middleware as a direct API call.
 */
class McpProtocolController extends Controller
{
    /**
     * @var array<int, string>
     */
    protected const SUPPORTED_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    protected const LATEST_VERSION = '2025-06-18';

    public function __construct(
        protected AdminEndpointCatalog $catalog,
        protected AdminInvoker $invoker
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $payload = json_decode((string) $request->getContent(), true);

        if (! is_array($payload)) {
            return $this->error(null, -32700, 'Parse error: the body is not a JSON-RPC object.');
        }

        // A batch is an array of requests; each one is answered independently.
        if (array_is_list($payload) && $payload !== []) {
            $responses = [];

            foreach ($payload as $item) {
                if (! is_array($item)) {
                    $responses[] = $this->errorPayload(null, -32600, 'Invalid Request.');

                    continue;
                }

                $response = $this->handle($item);

                if ($response !== null) {
                    $responses[] = $response;
                }
            }

            if ($responses === []) {
                return response()->noContent(202);
            }

            return response()->json($responses, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $response = $this->handle($payload);

        return $response === null ? response()->noContent(202) : response()->json(
            $response,
            200,
            [],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null null for a notification, which gets no body
     */
    protected function handle(array $payload): ?array
    {
        $method = $payload['method'] ?? null;

        if (($payload['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
            return $this->errorPayload($payload['id'] ?? null, -32600, 'Invalid Request: jsonrpc must be 2.0 and method a string.');
        }

        // Notifications (notifications/initialized, notifications/cancelled) carry no
        // id and must never receive a body.
        if (! array_key_exists('id', $payload)) {
            return null;
        }

        $id = $payload['id'];
        $params = $payload['params'] ?? [];

        if (! is_array($params)) {
            return $this->errorPayload($id, -32602, 'Invalid params: params must be an object.');
        }

        return match ($method) {
            'initialize' => $this->resultPayload($id, $this->initializeResult($params)),
            'ping' => $this->resultPayload($id, (object) []),
            'tools/list' => $this->resultPayload($id, ['tools' => $this->tools()]),
            'tools/call' => $this->callTool($id, $params),
            'resources/list', 'resources/templates/list' => $this->resultPayload($id, ['resources' => []]),
            'prompts/list' => $this->resultPayload($id, ['prompts' => []]),
            default => $this->errorPayload($id, -32601, sprintf('Method not found: [%s].', $method)),
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function initializeResult(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;

        $version = is_string($requested) && in_array($requested, self::SUPPORTED_VERSIONS, true)
            ? $requested
            : self::LATEST_VERSION;

        return [
            'protocolVersion' => $version,
            'capabilities' => [
                'tools' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => 'vendora-admin-mcp',
                'title' => 'Vendora Admin MCP',
                'version' => '1.0.0',
            ],
            'instructions' => 'Admin tools for the Vendora marketplace. '
                .'Call admin_describe first: it lists every endpoint, its HTTP method and the token ability it needs. '
                .'Then call admin_request with {method, path, query, body} using a path from that list, for example '
                .'GET api/v1/admin-mcp/orders?per_page=10 or PATCH api/v1/admin-mcp/products/12/inventory. '
                .'Writes default to dry_run=true, so pass dry_run=false to actually change data, and pass idempotency_key to make a retry safe. '
                .'Every call runs through the same permissions, audit log and rate limits as the admin panel API.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function tools(): array
    {
        return [
            [
                'name' => 'admin_describe',
                'title' => 'List admin endpoints',
                'description' => 'List the admin API endpoints this connection can call. Each entry has a route name, HTTP method, URI (with {placeholders} to fill in) and the token abilities it requires. '
                    .'Use it before building an admin_request path, and to discover what exists for products, orders, customers, stores, subscriptions, tax, shipping, media, reports, ops and system administration.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'group' => [
                            'type' => 'string',
                            'description' => 'Optional group filter, for example system, marketplace, ops, reports, data-sync or resources.',
                        ],
                        'search' => [
                            'type' => 'string',
                            'description' => 'Optional case-insensitive substring matched against the URI and route name.',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'title' => 'List admin endpoints',
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'admin_request',
                'title' => 'Call an admin endpoint',
                'description' => 'Run one admin API request with this connection\'s token. path must be an endpoint returned by admin_describe, starting with api/v1/admin-mcp/. '
                    .'Writes default to dry_run=true and return a before/after preview; pass dry_run=false to apply them. '
                    .'Pass idempotency_key on writes so a retry cannot duplicate the change. '
                    .'Failures come back as the API error body (missing_token_ability, missing_admin_permission, missing_system_ability, 404, 422 with validation errors).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'method' => [
                            'type' => 'string',
                            'enum' => AdminInvoker::METHODS,
                            'description' => 'HTTP method. GET needs mcp:read, POST/PATCH mcp:write, DELETE mcp:delete; anything under api/v1/admin-mcp/system also needs mcp:system.',
                        ],
                        'path' => [
                            'type' => 'string',
                            'description' => 'Endpoint path from admin_describe, for example api/v1/admin-mcp/products or api/v1/admin-mcp/orders/{id}. Replace {placeholders} with real values.',
                        ],
                        'query' => [
                            'type' => 'object',
                            'description' => 'Query string parameters, for example {"per_page": 25, "page": 2}.',
                            'additionalProperties' => true,
                        ],
                        'body' => [
                            'type' => 'object',
                            'description' => 'JSON request body for POST and PATCH.',
                            'additionalProperties' => true,
                        ],
                        'dry_run' => [
                            'type' => 'boolean',
                            'description' => 'Writes only: true previews the change, false applies it. Defaults to the API convention (true).',
                        ],
                        'idempotency_key' => [
                            'type' => 'string',
                            'description' => 'Writes only: 8-120 character key reused when retrying the same change.',
                        ],
                    ],
                    'required' => ['method', 'path'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'title' => 'Call an admin endpoint',
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function callTool(mixed $id, array $params): array
    {
        $name = $params['name'] ?? null;

        if (! is_string($name) || ! in_array($name, ['admin_describe', 'admin_request'], true)) {
            return $this->errorPayload($id, -32602, 'Invalid params: unknown tool name.');
        }

        $arguments = $params['arguments'] ?? [];

        if (! is_array($arguments)) {
            return $this->errorPayload($id, -32602, 'Invalid params: arguments must be an object.');
        }

        try {
            if ($name === 'admin_describe') {
                $group = $arguments['group'] ?? null;
                $search = $arguments['search'] ?? null;

                return $this->toolResult(
                    $id,
                    $this->catalog->describe(
                        is_string($group) ? $group : null,
                        is_string($search) ? $search : null
                    ),
                    false
                );
            }

            $method = $arguments['method'] ?? null;
            $path = $arguments['path'] ?? null;

            if (! is_string($method) || ! is_string($path)) {
                throw new ToolInputException('invalid_arguments', 'method and path are required strings.');
            }

            $query = isset($arguments['query']) && is_array($arguments['query']) ? $arguments['query'] : [];
            $body = isset($arguments['body']) && is_array($arguments['body']) ? $arguments['body'] : [];
            $dryRun = isset($arguments['dry_run']) && is_bool($arguments['dry_run']) ? $arguments['dry_run'] : null;
            $key = isset($arguments['idempotency_key']) && is_string($arguments['idempotency_key'])
                ? $arguments['idempotency_key']
                : null;

            $outcome = $this->invoker->call(request(), $method, $path, $query, $body, $dryRun, $key);

            return $this->toolResult(
                $id,
                array_merge($outcome['request'], [
                    'status' => $outcome['status'],
                    'ok' => $outcome['status'] < 400,
                    'data' => $outcome['payload'],
                ]),
                $outcome['status'] >= 400
            );
        } catch (ToolInputException $exception) {
            return $this->toolResult($id, $exception->toArray(), true);
        }
    }

    /**
     * @param  array<string, mixed>|object  $payload
     * @return array<string, mixed>
     */
    protected function toolResult(mixed $id, array|object $payload, bool $isError): array
    {
        $text = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $result = [
            'content' => [
                ['type' => 'text', 'text' => $text === false ? '{}' : $text],
            ],
        ];

        if ($isError) {
            $result['isError'] = true;
        }

        return $this->resultPayload($id, $result);
    }

    /**
     * @param  array<string, mixed>|object  $result
     * @return array<string, mixed>
     */
    protected function resultPayload(mixed $id, array|object $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function errorPayload(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ];
    }

    protected function error(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json($this->errorPayload($id, $code, $message), 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

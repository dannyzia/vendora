<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\McpVendorApi\Mcp\PromptCatalog;
use Botble\McpVendorApi\Mcp\ResourceCatalog;
use Botble\McpVendorApi\Mcp\ToolCatalog;
use Botble\McpVendorApi\Mcp\ToolInputException;
use Botble\McpVendorApi\Mcp\ToolInvoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Model Context Protocol endpoint (Streamable HTTP, JSON responses).
 *
 * Remote connector clients (Claude, ChatGPT and similar) speak MCP over HTTP,
 * not REST: they POST `initialize`, then `tools/list`, then `tools/call` to the
 * one URL they were given. That URL is the OAuth resource this plugin already
 * publishes, so the protocol lives here rather than in a second host.
 *
 * Every tool call is dispatched to the matching vendor API route with the
 * caller's own token, so authentication, store resolution, abilities and
 * throttling are enforced by the same middleware as a direct call.
 */
class McpProtocolController extends Controller
{
    /**
     * @var array<int, string>
     */
    protected const SUPPORTED_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    protected const LATEST_VERSION = '2025-06-18';

    public function __construct(
        protected ToolCatalog $catalog,
        protected ToolInvoker $invoker,
        protected ResourceCatalog $resources,
        protected PromptCatalog $prompts,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $payload = json_decode((string) $request->getContent(), true);

        if (! is_array($payload)) {
            return $this->error(null, -32700, 'Parse error: the body is not a JSON-RPC object.');
        }

        $method = $payload['method'] ?? null;

        if (($payload['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
            return $this->error($payload['id'] ?? null, -32600, 'Invalid Request: jsonrpc must be 2.0 and method a string.');
        }

        // Notifications (notifications/initialized, notifications/cancelled) carry no
        // id and must never receive a body.
        if (! array_key_exists('id', $payload)) {
            return response()->noContent(202);
        }

        $id = $payload['id'];
        $params = $payload['params'] ?? [];

        if (! is_array($params)) {
            return $this->error($id, -32602, 'Invalid params: params must be an object.');
        }

        return match ($method) {
            'initialize' => $this->result($id, $this->initializeResult($params)),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => $this->listTools($this->grantedAbilities($request))]),
            'tools/call' => $this->callTool($request, $id, $params),
            'resources/list' => $this->result($id, ['resources' => $this->resources->all()]),
            'resources/read' => $this->readResource($id, $params),
            'prompts/list' => $this->result($id, ['prompts' => $this->prompts->all()]),
            'prompts/get' => $this->getPrompt($id, $params),
            default => $this->error($id, -32601, sprintf('Method not found: [%s].', $method)),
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
                // Reference material and task recipes: both are read-only and need no
                // ability of their own, so an agent can orient itself with any token.
                'resources' => ['subscribe' => false, 'listChanged' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => 'vendora-vendor-mcp',
                'title' => 'Vendora Vendor MCP',
                'version' => '1.0.0',
            ],
            'instructions' => 'Tools manage the single marketplace store bound to this connection. '
                .'The store is taken from the access token and can never be chosen by a tool call. '
                .'Call vendor_health first when something looks wrong: it reports the vendor, the store and the token abilities. '
                .'Read vendora://vendor/catalog for every tool and its arguments, vendora://vendor/scopes for what each token scope unlocks, '
                .'and vendora://vendor/guide for the connection and confirmation rules.',
        ];
    }

    /**
     * @param  array<int, string>|null  $abilities  null means the token cannot be used here
     * @return array<int, array<string, mixed>>
     */
    protected function listTools(?array $abilities): array
    {
        if ($abilities === null) {
            return [];
        }

        $tools = [];

        foreach ($this->catalog->all() as $tool) {
            $required = $this->catalog->abilitiesFor((string) $tool['name']);

            if ($required !== [] && array_intersect($abilities, $required) === []) {
                continue;
            }

            $tools[] = $tool;
        }

        return $tools;
    }

    /**
     * Abilities of the bearer token, exactly as the REST surface reads them.
     *
     * A session cookie resolves to a TransientToken and a wildcard `*` token is
     * refused outright by the API, so both are useless here: null means "call
     * nothing", never "call everything".
     *
     * @return array<int, string>|null
     */
    protected function grantedAbilities(Request $request): ?array
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        $granted = array_values(array_unique(array_filter(array_map(
            'strval',
            (array) $token->abilities
        ))));

        if (in_array('*', $granted, true)) {
            return null;
        }

        return $granted;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function readResource(mixed $id, array $params): JsonResponse
    {
        $uri = $params['uri'] ?? null;

        if (! is_string($uri) || ! $this->resources->has($uri)) {
            return $this->error($id, -32602, 'Invalid params: unknown resource uri.');
        }

        $contents = $this->resources->read($uri);

        if ($contents === null) {
            return $this->error($id, -32602, 'Invalid params: unknown resource uri.');
        }

        return $this->result($id, ['contents' => [$contents]]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function getPrompt(mixed $id, array $params): JsonResponse
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];

        if (! is_string($name) || ! $this->prompts->has($name)) {
            return $this->error($id, -32602, 'Invalid params: unknown prompt name.');
        }

        if (! is_array($arguments)) {
            return $this->error($id, -32602, 'Invalid params: arguments must be an object.');
        }

        $prompt = $this->prompts->get($name, $arguments);

        if ($prompt === null) {
            return $this->error($id, -32602, 'Invalid params: unknown prompt name.');
        }

        return $this->result($id, $prompt);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function callTool(Request $request, mixed $id, array $params): JsonResponse
    {
        $name = $params['name'] ?? null;

        if (! is_string($name) || ! $this->catalog->has($name)) {
            return $this->error($id, -32602, 'Invalid params: unknown tool name.');
        }

        $arguments = $params['arguments'] ?? [];

        if (! is_array($arguments)) {
            return $this->error($id, -32602, 'Invalid params: arguments must be an object.');
        }

        $abilities = $this->grantedAbilities($request);

        if ($abilities === null) {
            return $this->toolResult($id, [
                'ok' => false,
                'code' => 'wildcard_token_not_allowed',
                'message' => 'The wildcard [*] ability is not accepted. Create a token with explicit vendor abilities.',
            ], true);
        }

        $required = $this->catalog->abilitiesFor($name);

        if ($required !== [] && array_intersect($abilities, $required) === []) {
            return $this->toolResult($id, [
                'ok' => false,
                'code' => 'missing_token_ability',
                'message' => sprintf('The current token is missing one of the [%s] abilities.', implode(', ', $required)),
                'required_abilities' => $required,
            ], true);
        }

        try {
            [$status, $payload] = $this->invoker->call($request, $name, $arguments);
        } catch (ToolInputException $exception) {
            return $this->toolResult($id, $exception->toArray(), true);
        }

        return $this->toolResult($id, $payload, $status >= 400);
    }

    /**
     * @param  array<string, mixed>|object  $result
     */
    protected function result(mixed $id, array|object $result): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>|object  $payload
     */
    protected function toolResult(mixed $id, array|object $payload, bool $isError): JsonResponse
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

        return $this->result($id, $result);
    }

    protected function error(mixed $id, int $code, string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

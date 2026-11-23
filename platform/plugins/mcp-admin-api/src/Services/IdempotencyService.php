<?php

namespace Botble\McpAdminApi\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class IdempotencyService
{
    public function key(Request $request): ?string
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));

        return $key === '' ? null : $key;
    }

    public function cacheKey(Request $request, string $idempotencyKey): string
    {
        return sprintf(
            'mcp_admin:idem:%s:%s:%s',
            $request->user()?->getAuthIdentifier() ?? 'guest',
            trim($request->path(), '/'),
            $idempotencyKey
        );
    }

    public function get(Request $request, string $idempotencyKey): ?array
    {
        return Cache::get($this->cacheKey($request, $idempotencyKey));
    }

    public function put(Request $request, string $idempotencyKey, int $status, array $body): void
    {
        Cache::put(
            $this->cacheKey($request, $idempotencyKey),
            ['status' => $status, 'body' => $body],
            now()->addHours((int) config('plugins.mcp-admin-api.general.idempotency.ttl_hours', 24))
        );
    }
}

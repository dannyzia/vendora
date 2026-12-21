<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Base class for the panel screens moved onto the admin MCP in workstream D5.
 *
 * These endpoints serve the operations a running marketplace needs every day
 * (abandoned carts, order returns, shipments, license codes, store locators).
 * Each one reuses the model, service or helper the panel screen uses, so a rule
 * change moves both surfaces together; the write pipeline itself lives in
 * HandlesAdminWrite, exactly as it does for every other admin endpoint.
 */
abstract class OpsController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * @return array{page: int, per_page: int}
     */
    protected function pagination(Request $request): array
    {
        return [
            'page' => max(1, (int) $request->input('page', 1)),
            'per_page' => min(100, max(1, (int) $request->input('per_page', 20))),
        ];
    }

    /**
     * A write is a dry run unless the caller says otherwise.
     */
    protected function isDryRun(Request $request): bool
    {
        return $request->boolean('dry_run', true);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $data
     */
    protected function writeResponse(bool $dryRun, array $before, array $after, array $data = []): JsonResponse
    {
        return response()->json([
            'dry_run' => $dryRun,
            'before' => $before,
            'after' => $after,
            'data' => $data === [] ? (object) [] : $data,
        ]);
    }
}

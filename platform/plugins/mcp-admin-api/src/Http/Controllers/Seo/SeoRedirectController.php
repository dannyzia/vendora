<?php

namespace Botble\McpAdminApi\Http\Controllers\Seo;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSeoRequest;
use Botble\McpAdminApi\Seo\SeoTechnicalService;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * URL redirects through the url-redirector plugin's own model.
 *
 * The rules the panel's screen implies are enforced here: a path or absolute
 * URL, no self-reference, one redirect per original, and no two-row loop.
 */
class SeoRedirectController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSeoRequest;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SeoTechnicalService $technical,
    ) {}

    /**
     * GET /seo/redirects
     */
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'url-redirector.index', 'url_redirect')) {
            return $denied;
        }

        if (! $this->technical->redirectAvailable()) {
            return $this->errorResponse('redirects_unavailable', 'The url-redirector plugin is not active.', 409);
        }

        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $page = max(1, (int) $request->integer('page', 1));

        $result = $this->technical->redirects(
            ['search' => is_string($request->input('search')) ? (string) $request->input('search') : null],
            $perPage,
            $page
        );

        return response()->json($result);
    }

    /**
     * POST /seo/redirects
     */
    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'url-redirector.create', 'url_redirect')) {
            return $denied;
        }

        if (! $this->technical->redirectAvailable()) {
            return $this->errorResponse('redirects_unavailable', 'The url-redirector plugin is not active.', 409);
        }

        $key = $this->idempotencyKeyOrFail($request, 'url_redirect');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $this->validateOrFail($request, [
            'original' => ['required', 'string', 'max:255'],
            'target' => ['required', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if ($error = $this->technical->redirectValidationError((string) $validated['original'], (string) $validated['target'])) {
            return $this->reject(
                $request,
                'url_redirect',
                null,
                (string) $error['code'],
                (string) $error['message'],
                (int) $error['status'],
                array_diff_key($error, array_flip(['code', 'message', 'status'])),
                $key
            );
        }

        $plan = [
            'original' => (string) $validated['original'],
            'target' => (string) $validated['target'],
            'visits' => 0,
        ];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'url_redirect', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan, $plan);
        }

        $row = $this->technical->saveRedirect(null, $plan);

        $this->auditSuccess($request, 'url_redirect', (int) $row['id'], $key, false, [], $row);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $row,
            'data' => $row,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * PATCH /seo/redirects/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'url-redirector.edit', 'url_redirect', $id)) {
            return $denied;
        }

        if (! $this->technical->redirectAvailable()) {
            return $this->errorResponse('redirects_unavailable', 'The url-redirector plugin is not active.', 409);
        }

        $key = $this->idempotencyKeyOrFail($request, 'url_redirect', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $this->validateOrFail($request, [
            'original' => ['sometimes', 'string', 'max:255'],
            'target' => ['sometimes', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $row = $this->technical->findRedirect($id);

        if (! $row) {
            return $this->reject($request, 'url_redirect', $id, 'redirect_not_found', sprintf('No redirect with id %d.', $id), 404, [], $key);
        }

        $before = $this->technical->redirectRow($row);

        $merged = [
            'original' => (string) ($validated['original'] ?? $before['original']),
            'target' => (string) ($validated['target'] ?? $before['target']),
        ];

        if ($merged === ['original' => $before['original'], 'target' => $before['target']]) {
            return $this->reject($request, 'url_redirect', $id, 'nothing_to_update', 'Supply a new original or target.', 422, [], $key);
        }

        if ($error = $this->technical->redirectValidationError($merged['original'], $merged['target'], $id)) {
            return $this->reject(
                $request,
                'url_redirect',
                $id,
                (string) $error['code'],
                (string) $error['message'],
                (int) $error['status'],
                array_diff_key($error, array_flip(['code', 'message', 'status'])),
                $key
            );
        }

        $after = $merged + ['visits' => $before['visits']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'url_redirect', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after, $after);
        }

        $row = $this->technical->saveRedirect($row, $merged);

        $this->auditSuccess($request, 'url_redirect', $id, $key, false, $before, $row);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $row,
            'data' => $row,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * DELETE /seo/redirects/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'url-redirector.destroy', 'url_redirect', $id)) {
            return $denied;
        }

        if (! $this->technical->redirectAvailable()) {
            return $this->errorResponse('redirects_unavailable', 'The url-redirector plugin is not active.', 409);
        }

        $key = $this->idempotencyKeyOrFail($request, 'url_redirect', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $row = $this->technical->findRedirect($id);

        if (! $row) {
            return $this->reject($request, 'url_redirect', $id, 'redirect_not_found', sprintf('No redirect with id %d.', $id), 404, [], $key);
        }

        $before = $this->technical->redirectRow($row);

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'url_redirect', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, [], ['id' => $id, 'deleted' => false]);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'url_redirect',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $this->technical->deleteRedirect($row);

        $this->auditSuccess($request, 'url_redirect', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

<?php

namespace Botble\McpAdminApi\Http\Controllers\Seo;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSeoRequest;
use Botble\McpAdminApi\Seo\SeoAuditService;
use Botble\McpAdminApi\Seo\SeoStructuredDataService;
use Botble\McpAdminApi\Seo\SeoTargetRegistry;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Read-only SEO audits. Nothing in this controller writes.
 */
class SeoAuditController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSeoRequest;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SeoAuditService $audit,
        protected SeoStructuredDataService $structuredData,
    ) {}

    /**
     * GET /seo/audit/{target}/{id}
     */
    public function resource(Request $request, string $target, int $id): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['permissions']['read'], 'seo_audit', $id)) {
            return $denied;
        }

        $model = $this->resolveRecord($target, $definition, $id);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        return $this->ok($this->audit->record($target, $model, $definition));
    }

    /**
     * GET /seo/audit
     */
    public function site(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));
        $page = max(1, (int) $request->integer('page', 1));
        $scanLimit = max(1, min(5000, (int) $request->integer('scan_limit', 1000)));

        $requested = array_values(array_filter((array) $request->input('targets', []), 'is_string'));

        if ($requested === []) {
            $requested = array_keys(SeoTargetRegistry::definitions());
        }

        $unknown = array_values(array_diff($requested, array_keys(SeoTargetRegistry::definitions())));

        if ($unknown !== []) {
            return $this->errorResponse(
                'seo_target_unknown',
                'Unknown SEO targets: '.implode(', ', $unknown).'.',
                404,
                ['allowed_targets' => array_keys(SeoTargetRegistry::definitions())]
            );
        }

        $allowed = [];
        $skipped = [];

        foreach ($requested as $target) {
            $definition = SeoTargetRegistry::get($target);

            if ($definition === null || ! SeoTargetRegistry::definitionAvailable($definition)) {
                $skipped[$target] = 'unavailable';

                continue;
            }

            if (! $this->adminAllows($request, (string) $definition['permissions']['read'])) {
                if (count($requested) === 1) {
                    return $this->errorResponse(
                        'missing_admin_permission',
                        sprintf('The admin account is missing the [%s] permission.', (string) $definition['permissions']['read']),
                        403,
                        ['required_permission' => $definition['permissions']['read']]
                    );
                }

                $skipped[$target] = 'missing_permission';

                continue;
            }

            $allowed[] = $target;
        }

        $filters = [
            'issue' => is_string($request->input('issue')) ? (string) $request->input('issue') : null,
            'status' => is_string($request->input('status')) ? (string) $request->input('status') : null,
            'search' => is_string($request->input('search')) ? (string) $request->input('search') : null,
            'only_with_issues' => (bool) $request->boolean('only_with_issues', false),
        ];

        $result = $this->audit->site($allowed, $filters, $perPage, $page, $scanLimit);

        $result['meta']['skipped'] = $skipped;
        $result['meta']['filters'] = array_filter($filters, static fn (mixed $value): bool => $value !== null && $value !== false);

        return response()->json($result);
    }

    /**
     * GET /seo/structured-data/{target}/{id}
     */
    public function structuredData(Request $request, string $target, int $id): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['permissions']['read'], 'seo_structured_data', $id)) {
            return $denied;
        }

        $model = $this->resolveRecord($target, $definition, $id);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        return $this->ok($this->structuredData->inspect($target, $model));
    }
}

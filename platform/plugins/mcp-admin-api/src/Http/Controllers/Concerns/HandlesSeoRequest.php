<?php

namespace Botble\McpAdminApi\Http\Controllers\Concerns;

use Botble\McpAdminApi\Seo\SeoMetadataService;
use Botble\McpAdminApi\Seo\SeoTargetRegistry;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Target/model resolution and the small response helpers shared by the SEO
 * controllers. It complements HandlesAdminWrite, which owns permission checks,
 * idempotency and audit rows.
 */
trait HandlesSeoRequest
{
    /**
     * @return array<string, mixed>|JsonResponse
     */
    protected function resolveTarget(string $target): array|JsonResponse
    {
        $definition = SeoTargetRegistry::get($target);

        if ($definition === null) {
            return $this->errorResponse(
                'seo_target_unknown',
                sprintf('Unknown SEO target [%s].', $target),
                404,
                ['allowed_targets' => array_keys(SeoTargetRegistry::definitions())]
            );
        }

        if (! SeoTargetRegistry::definitionAvailable($definition)) {
            return $this->errorResponse(
                'seo_target_unavailable',
                sprintf('The target [%s] is unavailable: its model or plugin is missing.', $target),
                404
            );
        }

        return $definition;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function resolveRecord(string $target, array $definition, int $id): Model|JsonResponse
    {
        $modelClass = (string) $definition['model'];

        /** @var Model|null $model */
        $model = $modelClass::query()->find($id);

        if (! $model) {
            return $this->errorResponse(
                'record_not_found',
                sprintf('No %s record with id %d.', $target, $id),
                404
            );
        }

        return $model;
    }

    /**
     * Validate and answer the same `{message, code, errors}` shape as the other
     * write controllers instead of Laravel's default 422 body.
     *
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, mixed>|JsonResponse
     */
    protected function validateOrFail(Request $request, array $rules): array|JsonResponse
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return $this->errorResponse(
                'validation_failed',
                'The request fields are invalid.',
                422,
                ['errors' => $validator->errors()->toArray()]
            );
        }

        return $validator->validated();
    }

    /**
     * The seo_image field accepts an absolute http(s) URL or a local media path,
     * because that is exactly what RvMedia::getImageUrl() can turn into a usable
     * og:image. Any other scheme is refused before it reaches meta_boxes.
     *
     * @return array<int, mixed>
     */
    protected function seoImageRules(): array
    {
        return [
            'sometimes',
            'nullable',
            'string',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }

                if (! SeoMetadataService::isValidImageReference((string) $value)) {
                    $fail('The seo_image must be an absolute http(s) URL or a local media path.');
                }
            },
        ];
    }

    protected function isDryRun(Request $request): bool
    {
        return (bool) $request->boolean('dry_run', (bool) config('plugins.mcp-admin-api.general.default_dry_run', true));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function ok(array $data = []): JsonResponse
    {
        return response()->json(['data' => $data]);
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
            'data' => $data === [] ? $after : $data,
        ]);
    }
}

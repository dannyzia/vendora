<?php

namespace Botble\McpAdminApi\Http\Controllers\Seo;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSeoRequest;
use Botble\McpAdminApi\Seo\SeoMetadataService;
use Botble\McpAdminApi\Seo\SeoTargetRegistry;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Throwable;

/**
 * SEO metadata read and write for one record, plus a bounded bulk update.
 *
 * Every write goes through the panel's own `seo_meta` box, is dry-run by
 * default, idempotent, audited and read back before it is reported as applied.
 */
class SeoMetadataController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSeoRequest;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'idempotency_key', 'reset'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SeoMetadataService $metadata,
    ) {}

    /**
     * GET /seo/targets
     */
    public function targets(): JsonResponse
    {
        $targets = [];

        foreach (SeoTargetRegistry::definitions() as $key => $definition) {
            $targets[] = SeoTargetRegistry::describe($key, $definition);
        }

        return $this->ok([
            'targets' => $targets,
            'meta_box' => SeoMetadataService::META_KEY,
            'fields' => SeoMetadataService::FIELDS,
            'limits' => [
                'seo_title' => SeoMetadataService::TITLE_LIMIT,
                'seo_description' => SeoMetadataService::DESCRIPTION_LIMIT,
            ],
            'read_only_outputs' => ['open_graph', 'twitter', 'canonical', 'robots'],
        ]);
    }

    /**
     * GET /seo/metadata/{target}/{id}
     */
    public function show(Request $request, string $target, int $id): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['permissions']['read'], 'seo_metadata', $id)) {
            return $denied;
        }

        $model = $this->resolveRecord($target, $definition, $id);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        return $this->ok($this->payload($target, $model, $definition));
    }

    /**
     * PATCH /seo/metadata/{target}/{id}
     */
    public function update(Request $request, string $target, int $id): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['permissions']['edit'], 'seo_metadata', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'seo_metadata', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($unknown = $this->rejectUnknownFields($request)) {
            return $this->reject($request, 'seo_metadata', $id, 'unknown_seo_field', $unknown, 422, [], $key);
        }

        $validated = $this->validateOrFail($request, [
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'seo_image' => $this->seoImageRules(),
            'index' => ['sometimes', 'nullable', 'string', 'in:index,noindex'],
            'reset' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        if ($this->hasNoChanges($validated)) {
            return $this->reject(
                $request,
                'seo_metadata',
                $id,
                'nothing_to_update',
                'Supply at least one of seo_title, seo_description, seo_image, index or reset.',
                422,
                [],
                $key
            );
        }

        $model = $this->resolveRecord($target, $definition, $id);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        $input = Arr::except($validated, self::CONTROL_KEYS);
        $input['reset'] = (bool) ($validated['reset'] ?? false);

        $plan = $this->metadata->plan($model, $input, $definition);
        $dryRun = $this->isDryRun($request);

        if ($dryRun) {
            $this->auditSuccess($request, 'seo_metadata', $id, $key, true, $plan['before'], $plan['after']);

            return $this->writeResponse(true, $plan['before'], $plan['after'], [
                'target' => $target,
                'id' => $id,
                'changed' => $plan['changed'],
                'warnings' => $plan['warnings'],
            ]);
        }

        try {
            $after = $this->metadata->apply($model, $input);
        } catch (Throwable $exception) {
            $this->auditLogger->record($request, [
                'http_status' => 500,
                'target_type' => 'seo_metadata',
                'target_id' => $id,
                'dry_run' => false,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse(
                'seo_metadata_write_failed',
                'The SEO metadata could not be saved: '.$exception->getMessage(),
                500
            );
        }

        $read = $this->metadata->read($model->refresh(), $definition);

        $this->auditSuccess($request, 'seo_metadata', $id, $key, false, $plan['before'], $after);

        $payload = [
            'dry_run' => false,
            'before' => $plan['before'],
            'after' => $after,
            'data' => [
                'target' => $target,
                'id' => $id,
                'stored' => $after,
                'effective' => $read['effective'],
                'warnings' => $read['warnings'],
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * PATCH /seo/metadata/{target}
     */
    public function bulk(Request $request, string $target): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['permissions']['edit'], 'seo_metadata')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'seo_metadata');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        if ($unknown = $this->rejectUnknownFields($request, ['ids', 'changes'])) {
            return $this->reject($request, 'seo_metadata', null, 'unknown_seo_field', $unknown, 422, [], $key);
        }

        $validated = $this->validateOrFail($request, [
            'ids' => ['required', 'array', 'min:1', 'max:25'],
            'ids.*' => ['integer', 'min:1'],
            'changes' => ['required', 'array'],
            'changes.seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'changes.seo_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'changes.seo_image' => $this->seoImageRules(),
            'changes.index' => ['sometimes', 'nullable', 'string', 'in:index,noindex'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $changes = (array) ($validated['changes'] ?? []);

        if ($changes === []) {
            return $this->reject($request, 'seo_metadata', null, 'nothing_to_update', 'The changes object is empty.', 422, [], $key);
        }

        $unknown = array_values(array_diff(array_keys($changes), SeoMetadataService::FIELDS));

        if ($unknown !== []) {
            return $this->reject(
                $request,
                'seo_metadata',
                null,
                'unknown_seo_field',
                'Unsupported SEO fields: '.implode(', ', $unknown).'.',
                422,
                ['allowed_fields' => SeoMetadataService::FIELDS],
                $key
            );
        }

        $dryRun = $this->isDryRun($request);
        $ids = array_values(array_unique(array_map('intval', (array) $validated['ids'])));
        $results = [];
        $summary = ['updated' => 0, 'unchanged' => 0, 'failed' => 0];

        foreach ($ids as $id) {
            $model = $this->resolveRecord($target, $definition, $id);

            if ($model instanceof JsonResponse) {
                $results[] = ['id' => $id, 'status' => 'failed', 'error' => 'record_not_found'];
                $summary['failed']++;

                continue;
            }

            $plan = $this->metadata->plan($model, $changes, $definition);

            if ($dryRun) {
                $results[] = [
                    'id' => $id,
                    'status' => $plan['changed'] === [] ? 'unchanged' : 'would_update',
                    'before' => $plan['before'],
                    'after' => $plan['after'],
                    'warnings' => $plan['warnings'],
                ];
                $summary[$plan['changed'] === [] ? 'unchanged' : 'updated']++;

                continue;
            }

            try {
                $after = $this->metadata->apply($model, $changes);
            } catch (Throwable $exception) {
                $results[] = ['id' => $id, 'status' => 'failed', 'error' => $exception->getMessage()];
                $summary['failed']++;

                continue;
            }

            $status = $after === $plan['before'] ? 'unchanged' : 'updated';
            $summary[$status]++;

            $results[] = ['id' => $id, 'status' => $status, 'before' => $plan['before'], 'after' => $after];

            $this->auditSuccess($request, 'seo_metadata', $id, $key, false, $plan['before'], $after);
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'seo_metadata', null, $key, true, [], ['target' => $target, 'ids' => $ids, 'changes' => $changes]);
        }

        $payload = [
            'dry_run' => $dryRun,
            'before' => null,
            'after' => null,
            'data' => [
                'target' => $target,
                'results' => $results,
                'summary' => $summary,
            ],
        ];

        if (! $dryRun && $summary['failed'] === 0) {
            $this->idempotency->put($request, $key, 200, $payload);
        }

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    protected function payload(string $target, Model $model, array $definition): array
    {
        $read = $this->metadata->read($model, $definition);

        return [
            'target' => $target,
            'id' => (int) $model->getKey(),
            'name' => $this->metadata->fallbackTitle($model, $definition),
            'url' => $read['effective']['canonical'],
            'url_reason' => $read['effective']['canonical_reason'],
            'status' => $definition['status_column']
                ? SeoTargetRegistry::statusValue($model, (string) $definition['status_column'])
                : null,
        ] + $read;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function hasNoChanges(array $validated): bool
    {
        foreach (SeoMetadataService::FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  string[]  $extra
     */
    protected function rejectUnknownFields(Request $request, array $extra = []): ?string
    {
        $allowed = array_merge(SeoMetadataService::FIELDS, self::CONTROL_KEYS, $extra);

        $unknown = array_values(array_diff(array_keys($request->all()), $allowed));

        if ($unknown === []) {
            return null;
        }

        return 'Unsupported request fields: '.implode(', ', $unknown).'.';
    }
}

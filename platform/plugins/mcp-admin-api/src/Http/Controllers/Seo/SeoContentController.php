<?php

namespace Botble\McpAdminApi\Http\Controllers\Seo;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSeoRequest;
use Botble\McpAdminApi\Seo\SeoMetadataService;
use Botble\McpAdminApi\Seo\SeoTargetRegistry;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\SlugSync;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SEO content drafts and publication for pages and blog posts.
 *
 * A draft is created through the model and published in a second, explicit call,
 * so nothing becomes public merely because it was written. Both sides warn when
 * the SEO metadata is still incomplete but neither invents copy.
 */
class SeoContentController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSeoRequest;

    /**
     * @var string[]
     */
    protected const TARGETS = ['pages', 'blog_posts'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SeoMetadataService $metadata,
    ) {}

    /**
     * POST /seo/content/{target}
     */
    public function store(Request $request, string $target): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if (! in_array($target, self::TARGETS, true) || ! ($definition['content'] ?? false)) {
            return $this->errorResponse(
                'seo_content_target_unsupported',
                sprintf('Content drafts are only supported for pages and blog posts; [%s] is not one of them.', $target),
                422,
                ['supported_targets' => self::TARGETS]
            );
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['content_permissions']['create'], 'seo_content')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'seo_content');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
            'content' => ['sometimes', 'nullable', 'string'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:draft'],
            'dry_run' => ['sometimes', 'boolean'],
        ];

        if ($target === 'pages') {
            $rules['template'] = ['sometimes', 'nullable', 'string', 'max:255'];
        }

        $validated = $this->validateOrFail($request, $rules);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $data = array_filter([
            'name' => (string) $validated['name'],
            'description' => $validated['description'] ?? null,
            'content' => $validated['content'] ?? null,
            'template' => $validated['template'] ?? null,
            'status' => 'draft',
        ], static fn (mixed $value): bool => $value !== null);

        $plan = $data + ['slug' => $validated['slug'] ?? null];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'seo_content', null, $key, true, [], $plan);

            return $this->writeResponse(true, [], $plan, $plan + [
                'note' => 'A live call creates the record with status draft and writes its slug row.',
            ]);
        }

        try {
            /** @var Model $model */
            $model = DB::transaction(function () use ($definition, $data, $validated, $request): Model {
                $modelClass = (string) $definition['model'];

                /** @var Model $model */
                $model = new $modelClass;
                $model->fill($data);

                if ($model->isFillable('user_id')) {
                    $model->setAttribute('user_id', $request->user()?->getAuthIdentifier());
                }

                $model->save();

                SlugSync::ensure($model, (string) $definition['name_column'], $validated['slug'] ?? null);

                return $model;
            });
        } catch (Throwable $exception) {
            $this->auditLogger->record($request, [
                'http_status' => 500,
                'target_type' => 'seo_content',
                'dry_run' => false,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse('seo_content_write_failed', 'The draft could not be created: '.$exception->getMessage(), 500);
        }

        $this->dispatchContentEvent(CreatedContentEvent::class, (string) $definition['screen'], $request, $model);

        $read = $this->metadata->read($model, $definition);
        $row = $this->contentRow($target, $model, $definition);

        $this->auditSuccess($request, 'seo_content', (int) $model->getKey(), $key, false, [], $row);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $row,
            'data' => $row + [
                'seo' => [
                    'stored' => $read['stored'],
                    'warnings' => $read['warnings'],
                ],
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /seo/content/{target}/{id}/publish
     */
    public function publish(Request $request, string $target, int $id): JsonResponse
    {
        $definition = $this->resolveTarget($target);

        if ($definition instanceof JsonResponse) {
            return $definition;
        }

        if (! in_array($target, self::TARGETS, true) || ! ($definition['content'] ?? false)) {
            return $this->errorResponse(
                'seo_content_target_unsupported',
                sprintf('Publication is only supported for pages and blog posts; [%s] is not one of them.', $target),
                422,
                ['supported_targets' => self::TARGETS]
            );
        }

        if ($denied = $this->denyMissingPermission($request, (string) $definition['content_permissions']['publish'], 'seo_content', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'seo_content', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $model = $this->resolveRecord($target, $definition, $id);

        if ($model instanceof JsonResponse) {
            return $model;
        }

        $statusColumn = (string) $definition['status_column'];
        $before = $this->contentRow($target, $model, $definition);

        if (SeoTargetRegistry::statusValue($model, $statusColumn) === 'published') {
            return $this->reject(
                $request,
                'seo_content',
                $id,
                'content_already_published',
                'The record is already published; nothing changed.',
                409,
                ['status' => 'published'],
                $key
            );
        }

        $read = $this->metadata->read($model, $definition);

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'seo_content', $id, $key, true, $before, ['status' => 'published']);

            return $this->writeResponse(true, $before, ['status' => 'published'], [
                'target' => $target,
                'id' => $id,
                'status' => 'published',
                'seo_warnings' => $read['warnings'],
            ]);
        }

        if (! $request->boolean('confirm_publish', false)) {
            return $this->reject(
                $request,
                'seo_content',
                $id,
                'publish_confirmation_required',
                'Publishing makes the record public. Resend with confirm_publish=true after a human approved it.',
                422,
                ['seo_warnings' => $read['warnings']],
                $key
            );
        }

        $model->setAttribute($statusColumn, 'published');
        $model->save();

        $this->dispatchContentEvent(UpdatedContentEvent::class, (string) $definition['screen'], $request, $model);

        $after = $this->contentRow($target, $model->refresh(), $definition);

        $this->auditSuccess($request, 'seo_content', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $after + ['seo_warnings' => $read['warnings']],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    protected function contentRow(string $target, Model $model, array $definition): array
    {
        return [
            'target' => $target,
            'id' => (int) $model->getKey(),
            'name' => $model->getAttribute((string) $definition['name_column']),
            'status' => SeoTargetRegistry::statusValue($model, (string) $definition['status_column']),
            'url' => SeoTargetRegistry::url($model),
        ];
    }

    /**
     * @param  class-string  $eventClass
     */
    protected function dispatchContentEvent(string $eventClass, string $screen, Request $request, Model $model): void
    {
        try {
            if (class_exists($eventClass)) {
                event(new $eventClass($screen, $request, $model));
            }
        } catch (Throwable) {
            // A listener must never fail an otherwise valid content write.
        }
    }
}

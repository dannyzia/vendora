<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Registry\ResourceDefinition;
use Botble\McpAdminApi\Registry\ResourceRegistry;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\ContentChangeService;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\ResourceSerializer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ResourceController extends Controller
{
    public function __construct(
        protected ResourceRegistry $registry,
        protected ResourceSerializer $serializer,
        protected ContentChangeService $contentChanges,
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    /**
     * GET /resources
     */
    public function index(Request $request): JsonResponse
    {
        $group = $request->query('group');
        $group = is_string($group) && $group !== '' ? $group : null;

        $keys = $request->query('resource', []);
        $keys = is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [(string) $keys];
        $keys = array_values(array_filter($keys, static fn (string $key): bool => $key !== ''));

        // The full registry (35 resources with rules) is far too large for a
        // discovery call, so summary is the default. Asking for specific
        // resources opts into their full write contract.
        $detail = strtolower((string) $request->query('detail', ''));

        if (! in_array($detail, ['summary', 'full'], true)) {
            $detail = $keys !== [] ? 'full' : 'summary';
        }

        return response()->json($this->registry->describe($group, $keys, $detail === 'full'));
    }

    /**
     * GET /resources/{resource}
     */
    public function list(Request $request, string $resource): JsonResponse
    {
        $definition = $this->registry->get($resource);

        if (! $definition) {
            return $this->unknownResource($resource);
        }

        if (! $definition->isAvailable()) {
            return $this->unavailable($resource);
        }

        if ($denied = $this->denyMissingPermission($request, $definition->permissions['list'], $resource)) {
            return $denied;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $definition->model;
        $query = $modelClass::query();

        // Morph slugs live in the `slugs` table. Eager loading keeps the
        // serialized slug real instead of null and avoids one query per row.
        if ($definition->usesSlug && $definition->slugMode === 'morph') {
            try {
                $query->with('slugable');
            } catch (\Throwable) {
                // A model without a resolved slugable relation still lists.
            }
        }

        $search = trim((string) $request->query('search', ''));

        if ($search !== '' && $definition->searchableColumns !== []) {
            $query->where(function ($builder) use ($definition, $search): void {
                foreach ($definition->searchableColumns as $index => $column) {
                    $method = $index === 0 ? 'where' : 'orWhere';
                    $builder->{$method}($column, 'like', '%'.$search.'%');
                }
            });
        }

        $filters = $this->filtersFrom($request);
        $filterError = $this->validateFilters($definition, $filters);

        if ($filterError !== null) {
            return $filterError;
        }

        foreach ($filters as $column => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $query->where($column, $value);
        }

        $sortBy = (string) $request->query('sort_by', $definition->defaultSort[0]);
        $sortDir = strtolower((string) $request->query('sort_dir', $definition->defaultSort[1]));

        if (! in_array($sortBy, $definition->sortableColumns, true)) {
            return $this->error(
                'invalid_sort_column',
                sprintf('sort_by must be one of: %s.', implode(', ', $definition->sortableColumns)),
                422,
                ['allowed_sort_columns' => $definition->sortableColumns]
            );
        }

        if (! in_array($sortDir, ['asc', 'desc'], true)) {
            return $this->error('invalid_sort_direction', 'sort_dir must be asc or desc.', 422);
        }

        $query->orderBy($sortBy, $sortDir);

        $perPage = max(1, min((int) $request->integer('per_page', 20), $this->maxPerPage()));

        try {
            $page = $query->paginate($perPage);
        } catch (\Throwable $exception) {
            return $this->error(
                'resource_query_failed',
                'The resource table could not be queried. Run the plugin migrations for this resource.',
                500,
                ['reason' => $exception->getMessage()]
            );
        }

        $page->setCollection($page->getCollection()->map(
            fn (Model $model): array => $this->serializer->serialize($model, $definition)
        ));

        // Match the other list endpoints: data + links + meta (ResourceCollection shape).
        return response()->json(array_merge($page->toArray(), [
            'meta' => [
                'current_page' => $page->currentPage(),
                'from' => $page->firstItem(),
                'last_page' => $page->lastPage(),
                'links' => $page->linkCollection()->toArray(),
                'path' => $page->path(),
                'per_page' => $page->perPage(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
        ]));
    }

    /**
     * GET /resources/{resource}/{id}
     */
    public function show(Request $request, string $resource, int $id): JsonResponse
    {
        $definition = $this->registry->get($resource);

        if (! $definition) {
            return $this->unknownResource($resource);
        }

        if (! $definition->isAvailable()) {
            return $this->unavailable($resource);
        }

        if ($denied = $this->denyMissingPermission($request, $definition->permissions['list'], $resource)) {
            return $denied;
        }

        $model = $this->find($definition, $id);

        if (! $model) {
            return $this->notFound($resource, $id);
        }

        $this->loadRelations($model, $definition);

        return response()->json([
            'data' => $this->serializer->serialize($model, $definition),
        ]);
    }

    /**
     * POST /resources/{resource}
     */
    public function store(Request $request, string $resource): JsonResponse
    {
        $definition = $this->registry->get($resource);

        if (! $definition) {
            return $this->unknownResource($resource);
        }

        if (! $definition->isAvailable()) {
            return $this->unavailable($resource);
        }

        return $this->write($request, $definition, null);
    }

    /**
     * PATCH /resources/{resource}/{id}
     */
    public function update(Request $request, string $resource, int $id): JsonResponse
    {
        $definition = $this->registry->get($resource);

        if (! $definition) {
            return $this->unknownResource($resource);
        }

        if (! $definition->isAvailable()) {
            return $this->unavailable($resource);
        }

        return $this->write($request, $definition, $id);
    }

    /**
     * DELETE /resources/{resource}/{id}
     */
    public function destroy(Request $request, string $resource, int $id): JsonResponse
    {
        $definition = $this->registry->get($resource);

        if (! $definition) {
            return $this->unknownResource($resource);
        }

        if (! $definition->isAvailable()) {
            return $this->unavailable($resource);
        }

        if ($definition->readOnly || ! $definition->canDelete()) {
            return $this->denyReadOnlyOrUnsupported($request, $definition, 'delete', $id);
        }

        if ($denied = $this->denyMissingPermission($request, $definition->permissions['delete'], $resource, $id)) {
            return $denied;
        }

        $idempotencyKey = $this->idempotency->key($request);

        if (! $idempotencyKey) {
            return $this->idempotencyRequired($request, $definition, $id);
        }

        if ($cached = $this->idempotency->get($request, $idempotencyKey)) {
            return response()
                ->json($cached['body'], $cached['status'])
                ->header('Idempotency-Replayed', 'true');
        }

        $dryRun = $request->boolean('dry_run', true);
        $confirmed = $request->boolean('confirm_delete', false);

        if (! $dryRun && ! $confirmed) {
            $this->auditLogger->record($request, [
                'http_status' => 422,
                'target_type' => $definition->key,
                'target_id' => $id,
                'dry_run' => false,
                'idempotency_key' => $idempotencyKey,
            ]);

            return $this->error(
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['resource' => $definition->key, 'id' => $id]
            );
        }

        $model = $this->find($definition, $id);

        if (! $model) {
            return $this->notFound($definition->key, $id);
        }

        $before = $this->serializer->serialize($model, $definition);

        if ($dryRun) {
            $this->auditLogger->record($request, [
                'http_status' => 200,
                'target_type' => $definition->key,
                'target_id' => $id,
                'dry_run' => true,
                'idempotency_key' => $idempotencyKey,
                'before_state' => $before,
            ]);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        DB::transaction(function () use ($model): void {
            $model->delete();
        });

        $this->contentChanges->deleted($model, $request, $definition);

        $this->auditLogger->record($request, [
            'http_status' => 200,
            'target_type' => $definition->key,
            'target_id' => $id,
            'dry_run' => false,
            'idempotency_key' => $idempotencyKey,
            'before_state' => $before,
        ]);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $idempotencyKey, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Shared create/update pipeline: idempotency, dry run, validation, audit.
     */
    protected function write(Request $request, ResourceDefinition $definition, ?int $id): JsonResponse
    {
        $isCreate = $id === null;

        if ($definition->readOnly || ($isCreate ? ! $definition->canCreate() : ! $definition->canEdit())) {
            return $this->denyReadOnlyOrUnsupported($request, $definition, $isCreate ? 'create' : 'edit', $id);
        }

        $permission = $isCreate ? $definition->permissions['create'] : $definition->permissions['edit'];

        if ($denied = $this->denyMissingPermission($request, $permission, $definition->key, $id)) {
            return $denied;
        }

        if ($isCreate ? $definition->createFields() === [] : $definition->updateFields() === []) {
            return $this->error(
                'resource_not_writable',
                sprintf('The [%s] resource declares no writable fields.', $definition->key),
                422
            );
        }

        $idempotencyKey = $this->idempotency->key($request);

        if (! $idempotencyKey) {
            return $this->idempotencyRequired($request, $definition, $id);
        }

        if ($cached = $this->idempotency->get($request, $idempotencyKey)) {
            return response()
                ->json($cached['body'], $cached['status'])
                ->header('Idempotency-Replayed', 'true');
        }

        $dryRun = $request->boolean('dry_run', true);
        $payload = $request->except(['dry_run', 'confirm_delete', 'idempotency_key']);
        // create_only_fields (e.g. auctions.starting_price) are accepted on POST
        // and never on PATCH, so an existing record keeps its original value.
        $rules = $isCreate ? $definition->createFields() : $definition->updateFields();

        if (! $isCreate) {
            $rules = array_map(
                static fn (array $fieldRules): array => array_merge(['sometimes'], $fieldRules),
                $rules
            );
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            $this->auditLogger->record($request, [
                'http_status' => 422,
                'target_type' => $definition->key,
                'target_id' => $id,
                'dry_run' => $dryRun,
                'idempotency_key' => $idempotencyKey,
            ]);

            return $this->error(
                'validation_failed',
                (string) $validator->errors()->first(),
                422,
                ['errors' => $validator->errors()->toArray()]
            );
        }

        $validated = $validator->validated();

        if ($isCreate) {
            return $this->createRecord($request, $definition, $validated, $idempotencyKey, $dryRun);
        }

        return $this->updateRecord($request, $definition, (int) $id, $validated, $idempotencyKey, $dryRun);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function createRecord(
        Request $request,
        ResourceDefinition $definition,
        array $validated,
        string $idempotencyKey,
        bool $dryRun
    ): JsonResponse {
        /** @var class-string<Model> $modelClass */
        $modelClass = $definition->model;
        $fields = array_keys($validated);

        if ($dryRun) {
            $this->auditLogger->record($request, [
                'http_status' => 200,
                'target_type' => $definition->key,
                'dry_run' => true,
                'idempotency_key' => $idempotencyKey,
                'after_state' => $validated,
            ]);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $validated,
                'data' => $validated,
            ]);
        }

        /** @var Model $model */
        $model = new $modelClass;
        $model->fill($validated);
        $model->save();

        $this->contentChanges->created($model, $request, $definition);

        $serialized = $this->serializer->serialize($model, $definition);
        $after = $this->serializer->snapshot($model, $fields, $definition);

        $this->auditLogger->record($request, [
            'http_status' => 200,
            'target_type' => $definition->key,
            'target_id' => (int) $model->getKey(),
            'dry_run' => false,
            'idempotency_key' => $idempotencyKey,
            'after_state' => $after,
        ]);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $after,
            'data' => $serialized,
        ];

        $this->idempotency->put($request, $idempotencyKey, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function updateRecord(
        Request $request,
        ResourceDefinition $definition,
        int $id,
        array $validated,
        string $idempotencyKey,
        bool $dryRun
    ): JsonResponse {
        $fields = array_keys($validated);

        if ($dryRun) {
            $model = $this->find($definition, $id);

            if (! $model) {
                return $this->notFound($definition->key, $id);
            }

            $before = $this->serializer->snapshot($model, $fields, $definition);
            $after = array_merge($before, $validated);

            $this->auditLogger->record($request, [
                'http_status' => 200,
                'target_type' => $definition->key,
                'target_id' => $id,
                'dry_run' => true,
                'idempotency_key' => $idempotencyKey,
                'before_state' => $before,
                'after_state' => $after,
            ]);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $model = $this->find($definition, $id);

        if (! $model) {
            return $this->notFound($definition->key, $id);
        }

        /** @var array{0: Model, 1: array<string, mixed>, 2: array<string, mixed>} $result */
        $result = DB::transaction(function () use ($definition, $id, $validated, $fields): array {
            /** @var Model $locked */
            $locked = $definition->model::query()->lockForUpdate()->findOrFail($id);
            $before = $this->serializer->snapshot($locked, $fields, $definition);

            $locked->fill($validated);
            $locked->save();

            $after = $this->serializer->snapshot($locked, $fields, $definition);

            return [$locked, $before, $after];
        });

        [$model, $before, $after] = $result;

        $this->contentChanges->updated($model, $request, $definition);

        $this->auditLogger->record($request, [
            'http_status' => 200,
            'target_type' => $definition->key,
            'target_id' => $id,
            'dry_run' => false,
            'idempotency_key' => $idempotencyKey,
            'before_state' => $before,
            'after_state' => $after,
        ]);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $this->serializer->serialize($model, $definition),
        ];

        $this->idempotency->put($request, $idempotencyKey, 200, $payload);

        return response()->json($payload);
    }

    protected function find(ResourceDefinition $definition, int $id): ?Model
    {
        try {
            /** @var Model|null $model */
            $model = $definition->model::query()->find($id);

            return $model;
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    protected function loadRelations(Model $model, ResourceDefinition $definition): void
    {
        $relations = $definition->relations;

        if ($definition->usesSlug && method_exists($model, 'slugable')) {
            $relations[] = 'slugable';
        }

        if ($relations === []) {
            return;
        }

        try {
            $model->loadMissing($relations);
        } catch (\Throwable) {
            // Optional relations must never break a read.
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function filtersFrom(Request $request): array
    {
        $filters = $request->query('filter', []);

        if (is_string($filters)) {
            $decoded = json_decode($filters, true);
            $filters = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($filters)) {
            return [];
        }

        $clean = [];

        foreach ($filters as $key => $value) {
            if (! is_string($key) || is_array($value) || is_object($value)) {
                continue;
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function validateFilters(ResourceDefinition $definition, array $filters): ?JsonResponse
    {
        foreach ($filters as $column => $value) {
            if (! array_key_exists($column, $definition->filterableColumns)) {
                return $this->error(
                    'unknown_filter',
                    sprintf('[%s] is not a filterable column for [%s].', $column, $definition->key),
                    422,
                    ['filterable_columns' => array_keys($definition->filterableColumns)]
                );
            }

            $allowed = $definition->filterableColumns[$column];

            if (is_array($allowed) && $value !== null && $value !== '' && ! in_array((string) $value, $allowed, true)) {
                return $this->error(
                    'invalid_filter_value',
                    sprintf('[%s] must be one of: %s.', $column, implode(', ', $allowed)),
                    422,
                    ['allowed_values' => $allowed]
                );
            }
        }

        return null;
    }

    protected function denyMissingPermission(
        Request $request,
        ?string $permission,
        string $resource,
        ?int $id = null
    ): ?JsonResponse {
        if ($permission === null) {
            return null;
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        if ($user->isSuperUser() || $user->hasPermission($permission)) {
            return null;
        }

        if (! $request->isMethod('GET')) {
            $this->auditLogger->record($request, [
                'http_status' => 403,
                'target_type' => $resource,
                'target_id' => $id,
            ]);
        }

        return $this->error(
            'missing_admin_permission',
            sprintf('The admin account is missing the [%s] permission.', $permission),
            403,
            ['required_permission' => $permission]
        );
    }

    protected function denyReadOnlyOrUnsupported(
        Request $request,
        ResourceDefinition $definition,
        string $operation,
        ?int $id
    ): JsonResponse {
        if ($definition->readOnly) {
            $this->auditLogger->record($request, [
                'http_status' => 403,
                'target_type' => $definition->key,
                'target_id' => $id,
            ]);

            return $this->error(
                'resource_read_only',
                sprintf('The [%s] resource is read-only.', $definition->key),
                403
            );
        }

        $this->auditLogger->record($request, [
            'http_status' => 403,
            'target_type' => $definition->key,
            'target_id' => $id,
        ]);

        return $this->error(
            'resource_operation_unsupported',
            sprintf('The [%s] resource does not support %s.', $definition->key, $operation),
            403
        );
    }

    protected function idempotencyRequired(
        Request $request,
        ResourceDefinition $definition,
        ?int $id
    ): JsonResponse {
        $this->auditLogger->record($request, [
            'http_status' => 422,
            'target_type' => $definition->key,
            'target_id' => $id,
        ]);

        return $this->error(
            'idempotency_key_required',
            'The Idempotency-Key header is required for write requests.',
            422
        );
    }

    protected function unknownResource(string $resource): JsonResponse
    {
        return $this->error(
            'unknown_resource',
            sprintf('[%s] is not a registered resource. Call GET /resources to list the registry.', $resource),
            404
        );
    }

    protected function unavailable(string $resource): JsonResponse
    {
        return $this->error(
            'resource_unavailable',
            sprintf(
                'The [%s] resource is unavailable: its plugin is disabled or its model class is not installed.',
                $resource
            ),
            404
        );
    }

    protected function notFound(string $resource, int $id): JsonResponse
    {
        return $this->error(
            'resource_not_found',
            sprintf('No [%s] record with id %d.', $resource, $id),
            404
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function error(string $code, string $message, int $status, array $meta = []): JsonResponse
    {
        return response()->json(array_merge([
            'message' => $message,
            'code' => $code,
        ], $meta), $status);
    }

    protected function maxPerPage(): int
    {
        return (int) config('plugins.mcp-admin-api.general.resources.max_per_page', 100);
    }
}

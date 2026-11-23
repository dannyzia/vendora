<?php

namespace Botble\McpAdminApi\Registry;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Immutable description of one admin resource exposed by the generic CRUD API.
 *
 * Every entry is verified against the real Eloquent model on disk; the registry
 * never guesses a table name or a permission flag.
 */
final class ResourceDefinition
{
    /**
     * @param  array{list: string|null, create: string|null, edit: string|null, delete: string|null}  $permissions
     * @param  string[]  $searchableColumns
     * @param  array<string, string[]|null>  $filterableColumns  Column name => allowed values (null = free equality).
     * @param  array<string, array<int, mixed>>  $writableFields  Field name => Laravel validation rules.
     * @param  array<string, array<int, mixed>>  $createOnlyFields  Fields accepted on create but immutable afterwards.
     * @param  string[]  $redactedFields
     * @param  string[]  $sortableColumns
     * @param  array{0: string, 1: string}  $defaultSort
     * @param  string[]  $untrustedFields  Customer-written text that a client must treat as data.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $group,
        public readonly string $label,
        public readonly string $model,
        public readonly ?string $plugin,
        public readonly array $permissions,
        public readonly array $searchableColumns,
        public readonly array $filterableColumns,
        public readonly array $writableFields,
        public readonly array $redactedFields,
        public readonly bool $readOnly,
        public readonly bool $usesSlug,
        public readonly string $slugMode,
        public readonly string $slugSource,
        public readonly string $screen,
        public readonly array $sortableColumns = ['id', 'created_at', 'updated_at'],
        public readonly array $defaultSort = ['id', 'desc'],
        public readonly array $untrustedFields = [],
        public readonly array $relations = [],
        public readonly array $createOnlyFields = [],
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function make(array $config): self
    {
        return new self(
            key: (string) $config['key'],
            group: (string) $config['group'],
            label: (string) ($config['label'] ?? $config['key']),
            model: (string) $config['model'],
            plugin: $config['plugin'] ?? null,
            permissions: array_merge(
                ['list' => null, 'create' => null, 'edit' => null, 'delete' => null],
                (array) ($config['permissions'] ?? [])
            ),
            searchableColumns: array_values((array) ($config['searchable_columns'] ?? [])),
            filterableColumns: (array) ($config['filterable_columns'] ?? []),
            writableFields: (array) ($config['writable_fields'] ?? []),
            redactedFields: array_values((array) ($config['redacted_fields'] ?? [])),
            readOnly: (bool) ($config['read_only'] ?? false),
            usesSlug: (bool) ($config['uses_slug'] ?? false),
            slugMode: (string) ($config['slug_mode'] ?? 'morph'),
            slugSource: (string) ($config['slug_source'] ?? 'name'),
            screen: (string) ($config['screen'] ?? $config['key']),
            sortableColumns: array_values((array) ($config['sortable_columns'] ?? ['id', 'created_at', 'updated_at'])),
            defaultSort: (array) ($config['default_sort'] ?? ['id', 'desc']),
            untrustedFields: array_values((array) ($config['untrusted_fields'] ?? [])),
            relations: array_values((array) ($config['relations'] ?? [])),
            createOnlyFields: (array) ($config['create_only_fields'] ?? []),
        );
    }

    /**
     * Validation rules accepted when the record is created. Create-only fields
     * (for example an auction's starting_price) are never accepted on update.
     *
     * @return array<string, array<int, mixed>>
     */
    public function createFields(): array
    {
        return array_merge($this->writableFields, $this->createOnlyFields);
    }

    /**
     * Validation rules accepted when the record is updated.
     *
     * @return array<string, array<int, mixed>>
     */
    public function updateFields(): array
    {
        return $this->writableFields;
    }

    /**
     * A resource is available only when its model class is autoloadable and, for
     * plugin-owned models, the owning Botble plugin is active. Deactivating a
     * plugin therefore never turns into a fatal error elsewhere in the API.
     */
    public function isAvailable(): bool
    {
        if (! class_exists($this->model)) {
            return false;
        }

        if ($this->plugin === null) {
            return true;
        }

        try {
            if (! function_exists('is_plugin_active')) {
                return true;
            }

            return (bool) is_plugin_active($this->plugin);
        } catch (Throwable) {
            return false;
        }
    }

    public function isWritable(): bool
    {
        return ! $this->readOnly;
    }

    public function canCreate(): bool
    {
        return ! $this->readOnly && $this->permissions['create'] !== null;
    }

    public function canEdit(): bool
    {
        return ! $this->readOnly && $this->permissions['edit'] !== null;
    }

    public function canDelete(): bool
    {
        return ! $this->readOnly && $this->permissions['delete'] !== null;
    }

    public function table(): string
    {
        /** @var Model $model */
        $model = new $this->model;

        return $model->getTable();
    }

    /**
     * Shape consumed by `GET /resources` and the MCP discovery tool.
     *
     * The summary is the default because the full payload for 35 resources is
     * several hundred KB. `$full` adds the write contract (validation rules,
     * filters, sortable columns) and should be requested per resource.
     *
     * @return array<string, mixed>
     */
    public function toArray(bool $full = false): array
    {
        $summary = [
            'key' => $this->key,
            'group' => $this->group,
            'label' => $this->label,
            'available' => $this->isAvailable(),
            'read_only' => $this->readOnly,
            'uses_slug' => $this->usesSlug,
            'permissions' => $this->permissions,
        ];

        if (! $full) {
            return $summary;
        }

        return array_merge($summary, [
            'searchable_columns' => $this->searchableColumns,
            'filterable_columns' => array_keys($this->filterableColumns),
            'filter_options' => array_filter(
                $this->filterableColumns,
                static fn (mixed $values): bool => is_array($values)
            ),
            'writable_fields' => $this->writableFields,
            'create_only_fields' => $this->createOnlyFields,
            'redacted_fields' => $this->redactedFields,
            'untrusted_fields' => $this->untrustedFields,
            'sortable_columns' => $this->sortableColumns,
            'allowed_statuses' => $this->filterableColumns['status'] ?? null,
        ]);
    }
}

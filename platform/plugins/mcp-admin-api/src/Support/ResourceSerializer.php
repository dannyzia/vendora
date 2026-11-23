<?php

namespace Botble\McpAdminApi\Support;

use Botble\McpAdminApi\Registry\ResourceDefinition;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Converts an arbitrary Eloquent model into a deterministic JSON-safe array
 * without relying on custom Botble enum casts being JSON serializable.
 */
class ResourceSerializer
{
    /**
     * Attributes that must never leave the API, whatever the resource.
     *
     * @var string[]
     */
    protected array $alwaysRedacted = ['password', 'remember_token'];

    /**
     * @return array<string, mixed>
     */
    public function serialize(Model $model, ResourceDefinition $definition): array
    {
        $attributes = [];
        $casts = $model->getCasts();
        $redacted = array_merge($this->alwaysRedacted, $definition->redactedFields);

        foreach ($model->getAttributes() as $key => $raw) {
            if (in_array($key, $redacted, true)) {
                continue;
            }

            $attributes[$key] = $this->castValue($model, (string) $key, $raw, $casts[$key] ?? null);
        }

        if ($definition->usesSlug) {
            $attributes['slug'] = $this->slugFor($model);
        }

        $attributes['created_at'] = $this->date($model, 'created_at');
        $attributes['updated_at'] = $this->date($model, 'updated_at');

        return $attributes;
    }

    /**
     * Snapshot only the fields the caller asked about, so audit rows stay small.
     *
     * @param  string[]  $fields
     * @return array<string, mixed>
     */
    public function snapshot(Model $model, array $fields, ResourceDefinition $definition): array
    {
        $serialized = $this->serialize($model, $definition);

        if ($fields === []) {
            return $serialized;
        }

        $snapshot = [];

        foreach ($fields as $field) {
            $snapshot[$field] = $serialized[$field] ?? null;
        }

        return $snapshot;
    }

    protected function castValue(Model $model, string $key, mixed $raw, mixed $cast): mixed
    {
        $castName = is_string($cast) ? $cast : null;

        if ($castName !== null) {
            if (in_array($castName, ['datetime', 'date', 'immutable_datetime', 'immutable_date', 'timestamp'], true)) {
                return $this->date($model, $key);
            }

            if (in_array($castName, ['array', 'json', 'object', 'collection'], true)) {
                if ($raw === null || $raw === '') {
                    return null;
                }

                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

                return is_array($decoded) ? $decoded : null;
            }

            if (in_array($castName, ['bool', 'boolean'], true)) {
                return (bool) $raw;
            }

            if (in_array($castName, ['int', 'integer'], true)) {
                return (int) $raw;
            }

            if (in_array($castName, ['float', 'double', 'decimal:0', 'decimal:1', 'decimal:2', 'decimal:3', 'decimal:4'], true)) {
                return $raw === null ? null : (float) $raw;
            }
        }

        // A custom cast (e.g. Botble's Enum, whose $value is protected).
        if ($raw instanceof \BackedEnum) {
            return $raw->value;
        }

        if (is_object($raw) && method_exists($raw, 'getValue')) {
            $value = $raw->getValue();

            return is_scalar($value) || $value === null ? $value : $raw;
        }

        return $raw;
    }

    protected function date(Model $model, string $key): ?string
    {
        try {
            $value = $model->{$key};

            return $value === null ? null : $value->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Botble registers `slugable` as a runtime relation (resolveRelationUsing),
     * so method_exists() is false even when the relation resolves. Reading the
     * relation is the only reliable way to get the real slug.
     */
    protected function slugFor(Model $model): ?string
    {
        try {
            $key = $model->slugable?->key;

            if (is_string($key) && $key !== '') {
                return $key;
            }
        } catch (Throwable) {
            // The model is not slug-supported: fall through to a slug column.
        }

        return $model->getAttributes()['slug'] ?? null;
    }
}

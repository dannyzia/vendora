<?php

namespace Botble\McpAdminApi\Support;

use Botble\Slug\Facades\SlugHelper;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Writes Botble's morph `slugs` row for a model that is saved outside its own
 * admin controller. Every call is defensive: a missing slug package or an
 * unregistered module must never fail an otherwise valid write.
 */
final class SlugSync
{
    public static function ensure(Model $model, string $sourceField = 'name', ?string $slug = null): void
    {
        try {
            if (! class_exists(SlugHelper::class)) {
                return;
            }

            $modelClass = $model::class;

            if (! SlugHelper::isSupportedModel($modelClass)) {
                SlugHelper::registerModule($modelClass);
            }

            $value = $slug;
            $slug = trim((string) $slug);

            if ($slug === '') {
                $source = $model->getAttribute($sourceField);
                $value = $source !== null && $source !== '' ? (string) $source : null;
            }

            SlugHelper::createSlug($model, $value);
        } catch (Throwable) {
            // Slug generation is best-effort; the record itself is already saved.
        }
    }
}

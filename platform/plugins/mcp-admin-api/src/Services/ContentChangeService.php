<?php

namespace Botble\McpAdminApi\Services;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\McpAdminApi\Registry\ResourceDefinition;
use Botble\Slug\Facades\SlugHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

/**
 * Keeps Botble's storefront-facing side effects working after a generic write:
 * content events (search index, sitemap, cache) and slug rows so new pages,
 * posts, categories and brands resolve instead of 404ing.
 *
 * Every call is defensive: a missing slug package or an unregistered module
 * must never fail an otherwise valid write.
 */
class ContentChangeService
{
    public function created(Model $model, Request $request, ResourceDefinition $definition): void
    {
        $this->syncSlug($model, $definition);

        $this->dispatch(CreatedContentEvent::class, $definition, $request, $model);
    }

    public function updated(Model $model, Request $request, ResourceDefinition $definition): void
    {
        $this->syncSlug($model, $definition);

        $this->dispatch(UpdatedContentEvent::class, $definition, $request, $model);
    }

    public function deleted(Model $model, Request $request, ResourceDefinition $definition): void
    {
        try {
            if ($definition->usesSlug && method_exists($model, 'slugable')) {
                $model->slugable?->delete();
            }
        } catch (Throwable) {
            // Slug cleanup is best-effort; the model delete already succeeded.
        }

        $this->dispatch(DeletedContentEvent::class, $definition, $request, $model);
    }

    /**
     * Models with a `slug` column (HasSlug trait) already generate their slug on
     * save. Only morph-slug models (pages, posts, categories, brands) need
     * SlugHelper to write the `slugs` row.
     */
    protected function syncSlug(Model $model, ResourceDefinition $definition): void
    {
        if (! $definition->usesSlug || $definition->slugMode !== 'morph') {
            return;
        }

        try {
            if (! class_exists(SlugHelper::class)) {
                return;
            }

            if (! SlugHelper::isSupportedModel($definition->model)) {
                SlugHelper::registerModule($definition->model);
            }

            $source = $model->getAttribute($definition->slugSource);
            $name = $source !== null && $source !== '' ? (string) $source : null;

            SlugHelper::createSlug($model, $name);
        } catch (Throwable) {
            // A slug failure must not roll back a valid content write.
        }
    }

    /**
     * @param  class-string  $eventClass
     */
    protected function dispatch(string $eventClass, ResourceDefinition $definition, Request $request, Model $model): void
    {
        try {
            if (! class_exists($eventClass)) {
                return;
            }

            event(new $eventClass($definition->screen, $request, $model));
        } catch (Throwable) {
            // Listeners are third-party; never let them break the API response.
        }
    }
}

<?php

namespace Botble\McpAdminApi\Seo;

use Botble\Base\Facades\MetaBox;
use Botble\Media\Facades\RvMedia;
use Botble\Theme\Facades\Theme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Reads and writes the single SEO store Botble already has: the `seo_meta` row
 * in `meta_boxes`, written by SeoHelper::saveMetaData() from the admin panel.
 *
 * The four stored keys are exactly the four the panel's SEO box renders:
 * seo_title, seo_description, seo_image and index. Everything else a page emits
 * (open graph, twitter card, canonical, robots) is derived at render time and is
 * reported here as read-only.
 */
class SeoMetadataService
{
    public const TITLE_LIMIT = 70;

    public const DESCRIPTION_LIMIT = 160;

    public const META_KEY = 'seo_meta';

    /**
     * @var string[]
     */
    public const FIELDS = ['seo_title', 'seo_description', 'seo_image', 'index'];

    /**
     * The stored box, normalised. `index` is always present because Botble
     * stores nothing for the default "index" state.
     *
     * @return array{seo_title: string|null, seo_description: string|null, seo_image: string|null, index: string}
     */
    public function stored(Model $model): array
    {
        $meta = [];

        try {
            // When the caller eager-loaded `metadata` (the audit scan does), this read
            // costs no query. Otherwise it falls back to the panel's own lookup, which
            // always reflects the database rather than a per-process cache.
            $meta = $model->relationLoaded('metadata')
                ? $this->metaFromRelation($model)
                : MetaBox::getMetaData($model, self::META_KEY, true);
        } catch (Throwable) {
            $meta = [];
        }

        if (! is_array($meta)) {
            $meta = [];
        }

        return [
            'seo_title' => $this->stringOrNull(Arr::get($meta, 'seo_title')),
            'seo_description' => $this->stringOrNull(Arr::get($meta, 'seo_description')),
            'seo_image' => $this->stringOrNull(Arr::get($meta, 'seo_image')),
            'index' => Arr::get($meta, 'index') === 'noindex' ? 'noindex' : 'index',
        ];
    }

    /**
     * Stored box plus the values the storefront would actually render.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function read(Model $model, array $definition): array
    {
        $stored = $this->stored($model);
        $resolvedUrl = SeoTargetRegistry::resolveUrl($model);
        $image = $this->resolveImage($model, $definition, $stored['seo_image']);
        $effectiveTitle = $stored['seo_title'] ?? $this->fallbackTitle($model, $definition);
        $effectiveDescription = $stored['seo_description'] ?? $this->fallbackDescription($model, $definition);

        return [
            'stored' => $stored,
            'effective' => [
                'title' => $effectiveTitle,
                'description' => $effectiveDescription,
                'image' => $image['url'],
                'image_source' => $image['source'],
                'robots' => $stored['index'] === 'noindex' ? 'noindex, nofollow' : 'index, follow',
                'canonical' => $resolvedUrl['url'],
                'canonical_reason' => $resolvedUrl['reason'],
            ],
            'lengths' => [
                'title' => $effectiveTitle === null ? 0 : mb_strlen($effectiveTitle),
                'description' => $effectiveDescription === null ? 0 : mb_strlen($effectiveDescription),
            ],
            'limits' => [
                'title' => self::TITLE_LIMIT,
                'description' => self::DESCRIPTION_LIMIT,
            ],
            'derived' => [
                'open_graph' => [
                    'title' => $effectiveTitle,
                    'description' => $effectiveDescription,
                    'image' => $image['url'],
                    'image_source' => $image['source'],
                    'image_emitted' => $image['url'] !== null,
                    'type' => 'website',
                ],
                'twitter' => [
                    'title' => $effectiveTitle,
                    'description' => $effectiveDescription,
                    'image' => null,
                    'image_emitted' => false,
                    'card' => 'summary',
                    'note' => 'The seo-helper package only sets the Open Graph image, so no twitter:image tag is rendered anywhere.',
                ],
                'canonical_source' => 'generated',
            ],
            'warnings' => $this->warnings($stored, $effectiveTitle, $effectiveDescription, $image),
        ];
    }

    /**
     * Compute the box that a write would produce, without writing.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function plan(Model $model, array $input, array $definition): array
    {
        $before = $this->stored($model);
        $after = $this->merge($before, $input);
        $image = $this->resolveImage($model, $definition, $after['seo_image']);

        $effectiveTitle = $after['seo_title'] ?? $this->fallbackTitle($model, $definition);
        $effectiveDescription = $after['seo_description'] ?? $this->fallbackDescription($model, $definition);

        return [
            'before' => $before,
            'after' => $after,
            'changed' => array_keys(array_filter(
                $after,
                static fn (mixed $value, string $key): bool => $before[$key] !== $value,
                ARRAY_FILTER_USE_BOTH
            )),
            'effective' => [
                'title' => $effectiveTitle,
                'description' => $effectiveDescription,
                'image' => $image['url'],
                'image_source' => $image['source'],
                'robots' => $after['index'] === 'noindex' ? 'noindex, nofollow' : 'index, follow',
            ],
            'warnings' => $this->warnings($after, $effectiveTitle, $effectiveDescription, $image),
        ];
    }

    /**
     * The image the storefront would render, in the same order the controllers
     * and the seo-helper hook apply it: the stored SEO image wins, then the
     * record's own image, then the site-wide social image.
     *
     * @param  array<string, mixed>  $definition
     * @return array{url: string|null, source: string|null, path: string|null}
     */
    public function resolveImage(Model $model, array $definition, ?string $storedImage = null): array
    {
        if ($storedImage !== null && self::isValidImageReference($storedImage)) {
            $url = $this->imageUrl($storedImage);

            if ($url !== null) {
                return ['url' => $url, 'source' => 'seo_image', 'path' => $storedImage];
            }
        }

        $column = $definition['image_column'] ?? null;

        if (is_string($column) && $column !== '') {
            try {
                $path = $model->getAttribute($column);
            } catch (Throwable) {
                $path = null;
            }

            if (is_string($path) && trim($path) !== '') {
                $url = $this->imageUrl(trim($path));

                if ($url !== null) {
                    return ['url' => $url, 'source' => 'record_image', 'path' => trim($path)];
                }
            }
        }

        $url = $this->siteImageUrl();

        if ($url !== null) {
            return ['url' => $url, 'source' => 'site_default', 'path' => null];
        }

        return ['url' => null, 'source' => null, 'path' => null];
    }

    /**
     * An absolute URL for a stored image reference, or null when it cannot be
     * turned into a usable URL. A half-resolved path is never returned, because a
     * broken og:image is worse than none.
     */
    public function imageUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $value)) {
            return SeoTargetRegistry::absoluteUrl($value);
        }

        try {
            $resolved = RvMedia::getImageUrl($value);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($resolved) || $resolved === '') {
            return null;
        }

        return SeoTargetRegistry::absoluteUrl($resolved);
    }

    /**
     * The site-wide social image the seo-helper package falls back to.
     */
    protected function siteImageUrl(): ?string
    {
        try {
            $fallback = theme_option('seo_og_image') ?: Theme::getLogo();
        } catch (Throwable) {
            return null;
        }

        if (! is_string($fallback) || trim($fallback) === '') {
            return null;
        }

        try {
            $resolved = RvMedia::url(trim($fallback));
        } catch (Throwable) {
            return null;
        }

        if (! is_string($resolved) || $resolved === '') {
            return null;
        }

        return SeoTargetRegistry::absoluteUrl($resolved);
    }

    /**
     * An absolute http(s) URL or a local media path. Anything else, including a
     * second scheme, a parent-directory segment or a protocol-relative URL, is
     * refused before it is stored.
     */
    public static function isValidImageReference(string $value): bool
    {
        $value = trim($value);

        if ($value === '' || mb_strlen($value) > 255) {
            return false;
        }

        if (preg_match('#^https?://#i', $value)) {
            return SeoTargetRegistry::absoluteUrl($value) !== null;
        }

        if (str_contains($value, ':') || str_starts_with($value, '//')) {
            return false;
        }

        if (preg_match('#(^|/)\.\.(/|$)#', $value)) {
            return false;
        }

        return (bool) preg_match('#^[A-Za-z0-9][A-Za-z0-9 _.\-/%()+]*$#', $value);
    }

    /**
     * Write the merged box through MetaBox, then read it back so the response
     * proves what the database holds instead of what was intended.
     *
     * @param  array<string, mixed>  $input
     * @return array{seo_title: string|null, seo_description: string|null, seo_image: string|null, index: string}
     */
    public function apply(Model $model, array $input): array
    {
        $after = $this->merge($this->stored($model), $input);

        if (($input['reset'] ?? false) === true || $this->isEmpty($after)) {
            MetaBox::deleteMetaData($model, self::META_KEY);

            return $this->stored($model);
        }

        $payload = [];

        foreach (Arr::only($after, ['seo_title', 'seo_description', 'seo_image']) as $key => $value) {
            if ($value !== null && $value !== '') {
                $payload[$key] = $value;
            }
        }

        if ($after['index'] === 'noindex') {
            $payload['index'] = 'noindex';
        }

        MetaBox::saveMetaBoxData($model, self::META_KEY, $payload);

        return $this->stored($model);
    }

    /**
     * The stored box read from an eager-loaded `metadata` relation, shaped exactly
     * like MetaBox::getMetaData($model, 'seo_meta', true): one row, value at [0].
     *
     * @return array<string, mixed>
     */
    protected function metaFromRelation(Model $model): array
    {
        $field = $model->getRelation('metadata')->firstWhere('meta_key', self::META_KEY);

        if (! $field) {
            return [];
        }

        $value = $field->meta_value;

        if (! is_array($value)) {
            return [];
        }

        return is_array($value[0] ?? null) ? $value[0] : [];
    }

    /**
     * Audit snapshot used in `before` / `after` blocks of the audit table.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function snapshot(Model $model, array $definition): array
    {
        $read = $this->read($model, $definition);

        return [
            'stored' => $read['stored'],
            'effective' => $read['effective'],
            'lengths' => $read['lengths'],
        ];
    }

    /**
     * @param  array{seo_title: string|null, seo_description: string|null, seo_image: string|null, index: string}  $stored
     * @param  array<string, mixed>  $input
     * @return array{seo_title: string|null, seo_description: string|null, seo_image: string|null, index: string}
     */
    protected function merge(array $stored, array $input): array
    {
        $after = $stored;

        foreach (['seo_title', 'seo_description', 'seo_image'] as $key) {
            if (array_key_exists($key, $input)) {
                $after[$key] = $this->stringOrNull($input[$key]);
            }
        }

        if (array_key_exists('index', $input)) {
            $after['index'] = $input['index'] === 'noindex' ? 'noindex' : 'index';
        }

        return $after;
    }

    /**
     * @param  array<string, mixed>  $stored
     */
    protected function isEmpty(array $stored): bool
    {
        return $stored['seo_title'] === null
            && $stored['seo_description'] === null
            && $stored['seo_image'] === null
            && $stored['index'] === 'index';
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<int, array<string, mixed>>
     */
    /**
     * @param  array{url: string|null, source: string|null, path: string|null}  $image
     * @return array<int, array<string, mixed>>
     */
    public function warnings(array $stored, ?string $title, ?string $description, array $image = ['url' => null, 'source' => null, 'path' => null]): array
    {
        $warnings = [];

        if ($stored['seo_image'] !== null && $image['source'] !== 'seo_image') {
            $warnings[] = [
                'code' => 'seo_image_unusable',
                'message' => 'The stored SEO image cannot be turned into an absolute URL, so the record image or the site default is used instead.',
            ];
        }

        if ($title === null || trim($title) === '') {
            $warnings[] = ['code' => 'title_missing', 'message' => 'No title is set and the record has no name to fall back to.'];
        } elseif (mb_strlen($title) > self::TITLE_LIMIT) {
            $warnings[] = [
                'code' => 'title_over_limit',
                'message' => sprintf('The title is %d characters; search results usually truncate after %d.', mb_strlen($title), self::TITLE_LIMIT),
                'length' => mb_strlen($title),
            ];
        }

        if ($description === null || trim($description) === '') {
            $warnings[] = ['code' => 'description_missing', 'message' => 'No description is set and the record has no description or content to fall back to.'];
        } elseif (mb_strlen($description) > self::DESCRIPTION_LIMIT) {
            $warnings[] = [
                'code' => 'description_over_limit',
                'message' => sprintf('The description is %d characters; search results usually truncate after %d.', mb_strlen($description), self::DESCRIPTION_LIMIT),
                'length' => mb_strlen($description),
            ];
        }

        if ($stored['index'] === 'noindex') {
            $warnings[] = ['code' => 'noindex', 'message' => 'The record is stored as noindex; search engines are told not to list it.'];
        }

        if ($image['url'] === null) {
            $warnings[] = ['code' => 'no_social_image', 'message' => 'No SEO image, record image or site default is available, so no og:image is emitted.'];
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public function fallbackTitle(Model $model, array $definition): ?string
    {
        $column = (string) ($definition['name_column'] ?? 'name');
        $value = $model->getAttribute($column);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Botble renders `description ?: content` when no SEO description is stored.
     *
     * @param  array<string, mixed>  $definition
     */
    public function fallbackDescription(Model $model, array $definition): ?string
    {
        foreach ((array) ($definition['description_columns'] ?? []) as $column) {
            $value = $model->getAttribute($column);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/', ' ', strip_tags($value)));

            if ($text !== '') {
                return mb_substr($text, 0, 250);
            }
        }

        return null;
    }

    protected function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}

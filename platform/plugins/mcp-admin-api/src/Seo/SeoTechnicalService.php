<?php

namespace Botble\McpAdminApi\Seo;

use ArchiElite\UrlRedirector\Models\UrlRedirector;
use Botble\Setting\Supports\SettingStore;
use Botble\Sitemap\Events\SitemapUpdatedEvent;
use Botble\Theme\Supports\SiteMapManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Technical SEO: robots.txt, sitemap settings and redirects.
 *
 * robots.txt is read and written exactly where the panel's Theme → robots.txt
 * screen writes it, and the sitemap switches are the same setting keys
 * SiteMapManager reads. Permalink settings are reported read-only because
 * changing them rewrites live URLs and belongs to a human decision.
 */
class SeoTechnicalService
{
    public const ROBOTS_MAX_BYTES = 20000;

    /**
     * @var string[]
     */
    public const SITEMAP_KEYS = [
        'sitemap_enabled',
        'sitemap_items_per_page',
        'sitemap_pages_enabled',
        'sitemap_blog_posts_enabled',
        'sitemap_blog_categories_enabled',
        'sitemap_blog_tags_enabled',
    ];

    public function robotsPath(): string
    {
        if (defined('FILTER_ROBOTS_TXT_PATH')) {
            try {
                return (string) apply_filters(FILTER_ROBOTS_TXT_PATH, public_path('robots.txt'));
            } catch (Throwable) {
                // Fall through to the default path.
            }
        }

        return public_path('robots.txt');
    }

    /**
     * @return array<string, mixed>
     */
    public function inspect(): array
    {
        $path = $this->robotsPath();
        $exists = File::exists($path);
        $content = $exists ? (string) File::get($path) : '';

        return [
            'robots' => [
                'path' => $path,
                'exists' => $exists,
                'bytes' => $exists ? File::size($path) : 0,
                'sha256' => $exists ? hash('sha256', $content) : null,
                'content' => $content,
                'served_by' => 'static_file',
                'warnings' => $this->robotsWarnings($content),
            ],
            'sitemap' => [
                'enabled' => (bool) setting('sitemap_enabled', true),
                'items_per_page' => (int) setting('sitemap_items_per_page', 1000),
                'content_types' => $this->sitemapContentTypes(),
                'indexnow_enabled' => (bool) setting('indexnow_enabled', false),
                'indexnow_key_configured' => trim((string) setting('indexnow_api_key', '')) !== '',
                'llms_txt_enabled' => (bool) setting('llms_txt_enabled', true),
                'url' => url('sitemap.xml'),
            ],
            'permalink' => [
                'read_only' => true,
                'settings' => $this->permalinkSettings(),
            ],
            'redirects' => [
                'count' => $this->redirectCount(),
                'model' => UrlRedirector::class,
                'permissions' => [
                    'read' => 'url-redirector.index',
                    'create' => 'url-redirector.create',
                    'edit' => 'url-redirector.edit',
                    'delete' => 'url-redirector.destroy',
                ],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function sitemapContentTypes(): array
    {
        $types = [];

        foreach (SiteMapManager::getExcludableKeys() as $key) {
            $types[$key] = (bool) setting('sitemap_'.str_replace('-', '_', $key).'_enabled', true);
        }

        return $types;
    }

    /**
     * @return array<string, mixed>
     */
    public function permalinkSettings(): array
    {
        $store = app(SettingStore::class);
        $keys = [
            'permalink_single',
            'permalink_category',
            'permalink_tag',
            'permalink_page',
            'permalink_post',
            'permalink_product',
            'permalink_product_category',
            'permalink_product_tag',
            'permalink_product_brand',
            'permalink_store',
        ];

        $values = [];

        foreach ($keys as $key) {
            $value = $store->get($key);

            if ($value !== null) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function robotsWarnings(string $content): array
    {
        $warnings = [];

        if ($this->blocksEverything($content)) {
            $warnings[] = [
                'code' => 'bots_blocked',
                'message' => 'A "User-agent: *" group disallows /, so every crawler is blocked.',
            ];
        }

        if (! preg_match('/^\s*sitemap\s*:/im', $content)) {
            $warnings[] = [
                'code' => 'sitemap_not_declared',
                'message' => 'The file declares no Sitemap: line.',
            ];
        }

        return $warnings;
    }

    public function blocksEverything(string $content): bool
    {
        $currentAgent = null;
        $blocking = [];

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));

            if ($line === '') {
                continue;
            }

            if (preg_match('/^user-agent\s*:\s*(.+)$/i', $line, $matches)) {
                $currentAgent = strtolower(trim($matches[1]));

                continue;
            }

            if ($currentAgent === null) {
                continue;
            }

            if (preg_match('/^disallow\s*:\s*(\S*)$/i', $line, $matches) && trim($matches[1]) === '/') {
                $blocking[$currentAgent] = true;
            }

            if (preg_match('/^allow\s*:\s*(\S*)$/i', $line, $matches) && trim($matches[1]) === '/') {
                $blocking[$currentAgent] = false;
            }
        }

        return ($blocking['*'] ?? false) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function planRobots(string $content): array
    {
        $path = $this->robotsPath();
        $beforeContent = File::exists($path) ? (string) File::get($path) : '';

        return [
            'path' => $path,
            'before' => [
                'exists' => File::exists($path),
                'bytes' => strlen($beforeContent),
                'sha256' => File::exists($path) ? hash('sha256', $beforeContent) : null,
            ],
            'after' => [
                'bytes' => strlen($content),
                'sha256' => hash('sha256', $content),
                'warnings' => $this->robotsWarnings($content),
            ],
            'warnings' => $this->robotsWarnings($content),
        ];
    }

    public function writeRobots(string $content): void
    {
        File::put($this->robotsPath(), $content);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function planSitemap(array $changes): array
    {
        $before = [];
        $after = [];

        foreach (array_keys($changes) as $key) {
            $before[$key] = $this->sitemapSettingValue($key);
        }

        $after = array_merge($before, $changes);

        return [
            'before' => $before,
            'after' => $after,
            'changed' => array_keys(array_filter(
                $after,
                static fn (mixed $value, string $key): bool => $before[$key] !== $value,
                ARRAY_FILTER_USE_BOTH
            )),
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function writeSitemap(array $changes): void
    {
        $store = app(SettingStore::class);
        $store->set($changes)->save();

        try {
            if (class_exists(SitemapUpdatedEvent::class)) {
                event(new SitemapUpdatedEvent);
            }
        } catch (Throwable) {
            // An event listener must never fail an otherwise valid setting write.
        }
    }

    public function sitemapSettingValue(string $key): mixed
    {
        return match ($key) {
            'sitemap_enabled' => (bool) setting('sitemap_enabled', true),
            'sitemap_items_per_page' => (int) setting('sitemap_items_per_page', 1000),
            'sitemap_pages_enabled' => (bool) setting('sitemap_pages_enabled', true),
            'sitemap_blog_posts_enabled' => (bool) setting('sitemap_blog_posts_enabled', true),
            'sitemap_blog_categories_enabled' => (bool) setting('sitemap_blog_categories_enabled', true),
            'sitemap_blog_tags_enabled' => (bool) setting('sitemap_blog_tags_enabled', true),
            default => setting($key),
        };
    }

    // ---------------------------------------------------------------------
    // Redirects
    // ---------------------------------------------------------------------

    public function redirectModel(): string
    {
        return UrlRedirector::class;
    }

    public function redirectAvailable(): bool
    {
        return class_exists($this->redirectModel()) && function_exists('is_plugin_active')
            ? (bool) is_plugin_active('url-redirector')
            : class_exists($this->redirectModel());
    }

    public function redirectCount(): int
    {
        if (! $this->redirectAvailable()) {
            return 0;
        }

        $model = $this->redirectModel();

        return (int) $model::query()->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function redirects(array $filters, int $perPage, int $page): array
    {
        $model = $this->redirectModel();
        $query = $model::query();

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($query) use ($search): void {
                $query->where('original', 'like', '%'.$search.'%')
                    ->orWhere('target', 'like', '%'.$search.'%');
            });
        }

        $total = (clone $query)->count();

        $rows = $query->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();

        return [
            'data' => $rows->map(fn ($row): array => $this->redirectRow($row))->all(),
            'meta' => [
                'per_page' => $perPage,
                'page' => $page,
                'total' => $total,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRedirect(int $id): ?object
    {
        if (! $this->redirectAvailable()) {
            return null;
        }

        $model = $this->redirectModel();

        return $model::query()->find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function redirectByOriginal(string $original): ?object
    {
        if (! $this->redirectAvailable()) {
            return null;
        }

        $model = $this->redirectModel();

        return $model::query()->where('original', $original)->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function redirectRow(object $row): array
    {
        return [
            'id' => (int) $row->getKey(),
            'original' => (string) $row->getAttribute('original'),
            'target' => (string) $row->getAttribute('target'),
            'visits' => (int) $row->getAttribute('visits'),
            'created_at' => optional($row->getAttribute('created_at'))->toIso8601String(),
            'updated_at' => optional($row->getAttribute('updated_at'))->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function redirectValidationError(string $original, string $target, ?int $ignoreId = null): ?array
    {
        if (! $this->isUrl($original) || ! $this->isUrl($target)) {
            return [
                'code' => 'invalid_redirect_url',
                'message' => 'Both original and target must be a site-relative path starting with / or an absolute http(s) URL.',
                'status' => 422,
            ];
        }

        if ($original === $target) {
            return [
                'code' => 'redirect_self_reference',
                'message' => 'A URL cannot redirect to itself.',
                'status' => 422,
            ];
        }

        $existing = $this->redirectByOriginal($original);

        if ($existing && (int) $existing->getKey() !== (int) $ignoreId) {
            return [
                'code' => 'redirect_exists',
                'message' => sprintf('A redirect for %s already exists (id %d).', $original, (int) $existing->getKey()),
                'status' => 409,
                'redirect_id' => (int) $existing->getKey(),
            ];
        }

        $reverse = $this->redirectByOriginal($target);

        if ($reverse && (string) $reverse->getAttribute('target') === $original) {
            return [
                'code' => 'redirect_loop',
                'message' => sprintf('%s already redirects to %s, so this pair would loop.', $target, $original),
                'status' => 422,
                'redirect_id' => (int) $reverse->getKey(),
            ];
        }

        return null;
    }

    protected function isUrl(string $value): bool
    {
        if (str_starts_with($value, '/')) {
            return strlen($value) <= 255;
        }

        return (bool) preg_match('#^https?://[^\s]+$#i', $value) && strlen($value) <= 255;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function saveRedirect(?object $existing, array $data): array
    {
        if ($existing) {
            $existing->fill(Arr::only($data, ['original', 'target']))->save();

            return $this->redirectRow($existing->refresh());
        }

        $model = $this->redirectModel();
        $row = $model::query()->create([
            'original' => $data['original'],
            'target' => $data['target'],
            'visits' => 0,
        ]);

        return $this->redirectRow($row);
    }

    public function deleteRedirect(object $row): void
    {
        $row->delete();
    }
}

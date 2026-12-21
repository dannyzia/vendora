<?php

namespace Botble\McpAdminApi\Http\Controllers\Seo;

use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSeoRequest;
use Botble\McpAdminApi\Seo\SeoTechnicalService;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Technical SEO: robots.txt and the sitemap switches.
 *
 * Two guards exist because both writes can silently take the site out of search:
 * a robots.txt that disallows / and disabling the sitemap each need an explicit
 * confirmation flag. Permalink settings stay read-only.
 */
class SeoTechnicalController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSeoRequest;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SeoTechnicalService $technical,
    ) {}

    /**
     * GET /seo/technical
     */
    public function show(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'settings.index', 'seo_technical')) {
            return $denied;
        }

        return $this->ok($this->technical->inspect());
    }

    /**
     * POST /seo/technical/robots-txt
     */
    public function updateRobots(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'theme.robots-txt', 'robots_txt')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'robots_txt');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $this->validateOrFail($request, [
            'content' => ['required', 'string', 'max:20000'],
            'confirm_bot_block' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $content = (string) $validated['content'];
        $plan = $this->technical->planRobots($content);
        $dryRun = $this->isDryRun($request);

        if ($this->technical->blocksEverything($content) && ! $request->boolean('confirm_bot_block', false)) {
            return $this->reject(
                $request,
                'robots_txt',
                null,
                'bots_blocked_requires_confirmation',
                'This robots.txt disallows / for every crawler. Resend with confirm_bot_block=true after a human approved it.',
                422,
                ['warnings' => $plan['warnings']],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'robots_txt', null, $key, true, $plan['before'], $plan['after']);

            return $this->writeResponse(true, $plan['before'], $plan['after'], [
                'path' => $plan['path'],
                'warnings' => $plan['warnings'],
            ]);
        }

        $path = $plan['path'];

        if (File::exists($path) && ! File::isWritable($path)) {
            return $this->reject(
                $request,
                'robots_txt',
                null,
                'robots_txt_not_writable',
                'The robots.txt file is not writable.',
                422,
                ['path' => $path],
                $key
            );
        }

        try {
            $this->technical->writeRobots($content);
        } catch (Throwable $exception) {
            $this->auditLogger->record($request, [
                'http_status' => 500,
                'target_type' => 'robots_txt',
                'dry_run' => false,
                'idempotency_key' => $key,
            ]);

            return $this->errorResponse('robots_txt_write_failed', 'The robots.txt file could not be written: '.$exception->getMessage(), 500);
        }

        $after = $this->technical->inspect()['robots'];

        $this->auditSuccess($request, 'robots_txt', null, $key, false, $plan['before'], [
            'bytes' => $after['bytes'],
            'sha256' => $after['sha256'],
        ]);

        $payload = [
            'dry_run' => false,
            'before' => $plan['before'],
            'after' => [
                'bytes' => $after['bytes'],
                'sha256' => $after['sha256'],
                'warnings' => $after['warnings'],
            ],
            'data' => [
                'path' => $after['path'],
                'bytes' => $after['bytes'],
                'sha256' => $after['sha256'],
                'warnings' => $after['warnings'],
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * PATCH /seo/technical/sitemap
     */
    public function updateSitemap(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'sitemap.settings', 'seo_sitemap')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'seo_sitemap');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $this->validateOrFail($request, [
            'settings' => ['required', 'array'],
            'settings.sitemap_enabled' => ['sometimes', 'boolean'],
            'settings.sitemap_items_per_page' => ['sometimes', 'integer', 'min:10', 'max:100000'],
            'settings.sitemap_pages_enabled' => ['sometimes', 'boolean'],
            'settings.sitemap_blog_posts_enabled' => ['sometimes', 'boolean'],
            'settings.sitemap_blog_categories_enabled' => ['sometimes', 'boolean'],
            'settings.sitemap_blog_tags_enabled' => ['sometimes', 'boolean'],
            'confirm_sitemap_disable' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $changes = (array) ($validated['settings'] ?? []);

        if ($changes === []) {
            return $this->reject($request, 'seo_sitemap', null, 'nothing_to_update', 'The settings object is empty.', 422, [], $key);
        }

        $unknown = array_values(array_diff(array_keys($changes), SeoTechnicalService::SITEMAP_KEYS));

        if ($unknown !== []) {
            return $this->reject(
                $request,
                'seo_sitemap',
                null,
                'unknown_sitemap_setting',
                'Unsupported sitemap settings: '.implode(', ', $unknown).'.',
                422,
                ['allowed_settings' => SeoTechnicalService::SITEMAP_KEYS],
                $key
            );
        }

        $disabling = Arr::get($changes, 'sitemap_enabled') === false
            && (bool) setting('sitemap_enabled', true) === true;

        if ($disabling && ! $request->boolean('confirm_sitemap_disable', false)) {
            return $this->reject(
                $request,
                'seo_sitemap',
                null,
                'sitemap_disable_requires_confirmation',
                'Disabling the sitemap makes sitemap.xml unavailable to crawlers. Resend with confirm_sitemap_disable=true after a human approved it.',
                422,
                ['sitemap_url' => url('sitemap.xml')],
                $key
            );
        }

        $plan = $this->technical->planSitemap($changes);
        $dryRun = $this->isDryRun($request);

        if ($dryRun) {
            $this->auditSuccess($request, 'seo_sitemap', null, $key, true, $plan['before'], $plan['after']);

            return $this->writeResponse(true, $plan['before'], $plan['after'], [
                'changed' => $plan['changed'],
            ]);
        }

        $this->technical->writeSitemap($changes);

        $after = [];

        foreach (array_keys($changes) as $settingKey) {
            $after[$settingKey] = $this->technical->sitemapSettingValue($settingKey);
        }

        $this->auditSuccess($request, 'seo_sitemap', null, $key, false, $plan['before'], $after);

        $payload = [
            'dry_run' => false,
            'before' => $plan['before'],
            'after' => $after,
            'data' => [
                'changed' => $plan['changed'],
                'sitemap' => $this->technical->inspect()['sitemap'],
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}

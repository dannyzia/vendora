<?php

namespace Botble\McpAdminApi\Seo;

use Botble\Slug\Facades\SlugHelper;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Read-only SEO audit over the stored `seo_meta` box and the record's own
 * columns. Nothing here writes or calls out to a third party.
 */
class SeoAuditService
{
    public function __construct(protected SeoMetadataService $metadata) {}

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function record(string $target, Model $model, array $definition): array
    {
        $read = $this->metadata->read($model, $definition);
        $issues = [];

        $title = $read['effective']['title'];
        $description = $read['effective']['description'];

        if ($title === null) {
            $issues[] = $this->issue('title_missing', 'The record renders no title.');
        } elseif (mb_strlen($title) > SeoMetadataService::TITLE_LIMIT) {
            $issues[] = $this->issue(
                'title_over_limit',
                sprintf('The title is %d characters; the guidance is at most %d.', mb_strlen($title), SeoMetadataService::TITLE_LIMIT),
                ['length' => mb_strlen($title)]
            );
        }

        if ($description === null) {
            $issues[] = $this->issue('description_missing', 'The record renders no meta description.');
        } elseif (mb_strlen($description) > SeoMetadataService::DESCRIPTION_LIMIT) {
            $issues[] = $this->issue(
                'description_over_limit',
                sprintf('The description is %d characters; the guidance is at most %d.', mb_strlen($description), SeoMetadataService::DESCRIPTION_LIMIT),
                ['length' => mb_strlen($description)]
            );
        }

        if ($read['stored']['index'] === 'noindex') {
            $issues[] = $this->issue('noindex', 'The record is stored as noindex.');
        }

        if ($read['effective']['image'] === null) {
            $issues[] = $this->issue(
                'missing_social_image',
                'No SEO image, record image or site default is available, so no og:image is emitted.'
            );
        }

        $status = $this->status($model, $definition);

        if ($status !== null && $status !== 'published') {
            $issues[] = $this->issue('not_published', sprintf('The record status is %s.', $status), ['status' => $status]);
        }

        $resolvedUrl = SeoTargetRegistry::resolveUrl($model);
        $url = $resolvedUrl['url'];

        if ($url === null) {
            $issues[] = $this->issue(
                'url_unresolved',
                'No storefront URL could be resolved: '.$resolvedUrl['reason'].'.',
                ['reason' => $resolvedUrl['reason']]
            );
        }

        return [
            'target' => $target,
            'id' => (int) $model->getKey(),
            'name' => $this->metadata->fallbackTitle($model, $definition),
            'url' => $url,
            'url_reason' => $resolvedUrl['reason'],
            'status' => $status,
            'lengths' => $read['lengths'],
            'limits' => $read['limits'],
            'stored' => $read['stored'],
            'effective' => $read['effective'],
            'issues' => $issues,
            'issue_count' => count($issues),
            'score' => $this->score($issues),
        ];
    }

    /**
     * Scan a bounded slice of each requested target and filter by issue.
     *
     * The scan limit is reported in `meta.scanned`, so a caller can tell a clean
     * result from a truncated one instead of assuming the whole catalog is clean.
     *
     * @param  string[]  $targets
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function site(array $targets, array $filters, int $perPage, int $page, int $scanLimit): array
    {
        $rows = [];
        $scanned = [];
        $truncated = [];
        $issueCounts = [];

        foreach ($targets as $target) {
            $definition = SeoTargetRegistry::get($target);

            if ($definition === null || ! SeoTargetRegistry::definitionAvailable($definition)) {
                $scanned[$target] = 0;
                $truncated[$target] = false;

                continue;
            }

            $query = SeoTargetRegistry::query($definition);

            // Both relations are read for every record: `metadata` by getMetaData()
            // and `slugable` by the URL accessors. Eager loading keeps the scan at a
            // constant query count instead of two per row.
            $query->with($this->relationsFor($definition));

            if (! empty($filters['status']) && ! empty($definition['status_column'])) {
                $query->where((string) $definition['status_column'], (string) $filters['status']);
            }

            if (! empty($filters['search'])) {
                $query->where((string) $definition['name_column'], 'like', '%'.$filters['search'].'%');
            }

            $count = 0;

            // chunk() keeps memory bounded and lets the eager loads above run once
            // per chunk. cursor() hydrates a single model at a time, which would
            // fire one metadata query and one slug query per record.
            $query->orderByDesc('id')->chunk(200, function ($models) use (
                &$count,
                &$truncated,
                &$rows,
                &$issueCounts,
                $target,
                $definition,
                $filters,
                $scanLimit
            ): bool {
                foreach ($models as $model) {
                    if ($count >= $scanLimit) {
                        $truncated[$target] = true;

                        return false;
                    }

                    $count++;

                    $row = $this->record($target, $model, $definition);

                    foreach ($row['issues'] as $issue) {
                        $issueCounts[$issue['code']] = ($issueCounts[$issue['code']] ?? 0) + 1;
                    }

                    if (! empty($filters['issue']) && ! $this->hasIssue($row, (string) $filters['issue'])) {
                        continue;
                    }

                    if (($filters['only_with_issues'] ?? false) && $row['issue_count'] === 0) {
                        continue;
                    }

                    $rows[] = $row;
                }

                return true;
            });

            $scanned[$target] = $count;
            $truncated[$target] = $truncated[$target] ?? false;
        }

        usort($rows, static fn (array $a, array $b): int => [$a['issue_count'], $a['id']] <=> [$b['issue_count'], $b['id']]);

        $total = count($rows);
        $slice = array_slice($rows, max(0, ($page - 1) * $perPage), $perPage);

        arsort($issueCounts);

        return [
            'data' => array_values($slice),
            'meta' => [
                'per_page' => $perPage,
                'page' => $page,
                'total' => $total,
                'targets' => $targets,
                'scanned' => $scanned,
                'truncated' => $truncated,
                'scan_limit' => $scanLimit,
                'issue_counts' => $issueCounts,
            ],
        ];
    }

    /**
     * Relations that exist on this target's model. A missing relation is not an
     * error: the scan simply falls back to lazy loading for that relation.
     *
     * @param  array<string, mixed>  $definition
     * @return string[]
     */
    protected function relationsFor(array $definition): array
    {
        /** @var Model $model */
        $model = new $definition['model'];
        $relations = [];

        try {
            $model->metadata();
            $relations[] = 'metadata';
        } catch (Throwable) {
            // model has no metadata relation
        }

        try {
            if (class_exists(SlugHelper::class) && SlugHelper::isSupportedModel($model::class)) {
                $model->slugable();
                $relations[] = 'slugable';
            }
        } catch (Throwable) {
            // model is not registered with the slug package
        }

        return $relations;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function hasIssue(array $row, string $code): bool
    {
        foreach ($row['issues'] as $issue) {
            if ($issue['code'] === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $issues
     */
    protected function score(array $issues): int
    {
        $weights = [
            'title_missing' => 25,
            'title_over_limit' => 15,
            'description_missing' => 25,
            'description_over_limit' => 15,
            'noindex' => 10,
            'missing_social_image' => 5,
            'url_unresolved' => 10,
            'not_published' => 0,
        ];

        $score = 100;

        foreach ($issues as $issue) {
            $score -= $weights[$issue['code']] ?? 5;
        }

        return max(0, min(100, $score));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    protected function status(Model $model, array $definition): ?string
    {
        $column = $definition['status_column'] ?? null;

        if (! is_string($column)) {
            return null;
        }

        return SeoTargetRegistry::statusValue($model, $column);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function issue(string $code, string $message, array $meta = []): array
    {
        return array_merge(['code' => $code, 'message' => $message], $meta);
    }
}

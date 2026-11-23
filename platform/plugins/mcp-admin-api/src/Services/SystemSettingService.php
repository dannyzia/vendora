<?php

namespace Botble\McpAdminApi\Services;

use Botble\Base\Facades\DashboardMenu;
use Botble\McpAdminApi\Support\SecretMasker;
use Botble\Setting\Supports\SettingStore;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads and writes the Botble `settings` table for the Platform Admin API.
 *
 * Values are always returned through SecretMasker, so a gateway key, mail
 * password or SMS token never leaves the API in plaintext.
 */
class SystemSettingService
{
    /**
     * Keys Botble's own SettingStore refuses to overwrite without a force flag.
     * They decide which plugins load and which theme renders, so a settings PATCH
     * must never touch them: plugin activation has its own endpoint.
     *
     * @var string[]
     */
    public const PROTECTED_KEYS = [
        'activated_plugins',
        'theme',
        'licensed_to',
        'media_random_hash',
    ];

    public function __construct(protected SecretMasker $masker) {}

    /**
     * @return array<string, array<int, string>>
     */
    public function groups(): array
    {
        return (array) config('plugins.mcp-admin-api.general.settings.groups', []);
    }

    /**
     * @return string[]
     */
    public function groupNames(): array
    {
        return array_merge(['general', 'all'], array_keys($this->groups()));
    }

    /**
     * @return string[]
     */
    public function prefixesFor(?string $group): array
    {
        if ($group === null || $group === '' || $group === 'general') {
            return (array) config('plugins.mcp-admin-api.general.settings.groups.general', []);
        }

        if ($group === 'all') {
            return [];
        }

        return (array) ($this->groups()[$group] ?? []);
    }

    public function permissionForGroup(string $group): ?string
    {
        $permissions = (array) config('plugins.mcp-admin-api.general.settings.group_permissions', []);

        return $permissions[$group] ?? null;
    }

    /**
     * The group a flat setting key belongs to, used to decide which Botble
     * permission the write needs.
     */
    public function groupForKey(string $key): string
    {
        foreach ($this->groups() as $group => $prefixes) {
            foreach ((array) $prefixes as $prefix) {
                if ($prefix !== '' && str_starts_with($key, $prefix)) {
                    return $group;
                }
            }
        }

        return 'general';
    }

    /**
     * @return array{total: int, rows: array<int, array{key: string, value: mixed, is_secret: bool, is_set: bool}>}
     */
    public function rows(
        ?string $group,
        ?string $prefix = null,
        ?string $search = null,
        int $limit = 100,
        int $offset = 0
    ): array {
        $query = DB::table('settings')->select(['key', 'value']);

        $prefixes = $prefix !== null && $prefix !== ''
            ? [$prefix]
            : $this->prefixesFor($group);

        $excludeNamedGroups = $group === 'general' && ($prefix === null || $prefix === '');

        if ($excludeNamedGroups) {
            // "general" is every key that does not belong to a known module, so the
            // response is the core settings list rather than the whole table.
            $namedPrefixes = [];

            foreach ($this->groups() as $prefixesForGroup) {
                foreach ((array) $prefixesForGroup as $item) {
                    if ($item !== '') {
                        $namedPrefixes[] = $item;
                    }
                }
            }

            $query->where(function ($query) use ($namedPrefixes): void {
                foreach (array_unique($namedPrefixes) as $item) {
                    $query->where('key', 'not like', $item.'%');
                }
            });
        } elseif ($prefixes !== []) {
            $query->where(function ($query) use ($prefixes): void {
                foreach ($prefixes as $item) {
                    $query->orWhere('key', 'like', $item.'%');
                }
            });
        }

        if ($search !== null && $search !== '') {
            $query->where('key', 'like', '%'.$this->sanitizeSearch($search).'%');
        }

        $total = (clone $query)->count();

        $rows = $query->orderBy('key')->offset($offset)->limit($limit)->get()
            ->map(fn (object $row): array => [
                'key' => (string) $row->key,
                'value' => $this->masker->maskValue((string) $row->key, $row->value),
                'is_secret' => $this->masker->isSecretKey((string) $row->key),
                'is_set' => $row->value !== null && $row->value !== '',
            ])
            ->all();

        return ['total' => $total, 'rows' => $rows];
    }

    /**
     * Stored (unmasked) values for the keys, used to build the before/after diff.
     *
     * @param  string[]  $keys
     * @return array<string, mixed>
     */
    public function storedValues(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        return DB::table('settings')
            ->whereIn('key', $keys)
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{written: array<string, mixed>, skipped_masked: string[], skipped_protected: string[]}
     */
    public function write(array $settings): array
    {
        /** @var SettingStore $store */
        $store = app(SettingStore::class);

        $written = [];
        $skippedMasked = [];
        $skippedProtected = [];

        foreach ($settings as $key => $value) {
            $key = (string) $key;

            if ($key === '') {
                continue;
            }

            if (in_array($key, self::PROTECTED_KEYS, true)) {
                $skippedProtected[] = $key;

                continue;
            }

            if ($this->masker->isSecretKey($key) && $this->masker->isMaskPlaceholder($value)) {
                $skippedMasked[] = $key;

                continue;
            }

            $store->set($key, $this->encode($value));
            $written[$key] = $value;
        }

        if ($written !== []) {
            $store->save();
            $this->flush();
        }

        return [
            'written' => $written,
            'skipped_masked' => $skippedMasked,
            'skipped_protected' => $skippedProtected,
        ];
    }

    public function flush(): void
    {
        try {
            app(SettingStore::class)->load(true);
            DashboardMenu::clearCaches();
        } catch (Throwable) {
            // A menu cache rebuild must never fail a committed settings write.
        }
    }

    protected function encode(mixed $value): ?string
    {
        if (is_array($value)) {
            return (string) json_encode($value);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    /**
     * LIKE runs without an ESCAPE clause on both MySQL and SQLite, so a
     * backslash-escaped pattern would never match on SQLite. Wildcards in a
     * user-supplied search term are therefore removed instead of escaped.
     */
    protected function sanitizeSearch(string $value): string
    {
        return str_replace(['%', '_', '\\'], '', $value);
    }
}

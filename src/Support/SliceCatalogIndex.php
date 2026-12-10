<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Core\Discovery\SliceManager;

/**
 * Cached, searchable, domain-grouped Slice Catalog Index (Phase 2 Item 2).
 *
 * Avoids N*M synchronous DB schema introspection across hundreds of slices on
 * Studio open by caching lightweight summary descriptors keyed by manifest
 * fingerprint and providing an explicit invalidation bump when any slice is
 * written, toggled, scaffolded, or removed.
 */
final class SliceCatalogIndex
{
    public const CACHE_PREFIX = 'laraslice:catalog';

    public const VERSION_KEY = 'laraslice:catalog:version';

    /** @var list<string>|null */
    private static ?array $memoVersion = null;

    /** Bump cache version so all nodes/workers immediately see a fresh catalog index. */
    public static function invalidate(): void
    {
        self::$memoVersion = null;
        try {
            $next = (int) Cache::get(self::VERSION_KEY, 1) + 1;
            Cache::forever(self::VERSION_KEY, $next);
        } catch (\Throwable) {
        }
    }

    public static function version(): int
    {
        try {
            return (int) Cache::get(self::VERSION_KEY, 1);
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * Build/fetch lightweight catalog summaries (cached until any slice manifest changes or invalidate() runs).
     *
     * @return list<array<string, mixed>>
     */
    public static function summaries(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $discovered = $manager->discoveredSlices();
        $fingerprint = self::fingerprint($discovered);
        $cacheKey = self::CACHE_PREFIX.':v'.self::version().':'.$fingerprint;

        try {
            return Cache::rememberForever($cacheKey, fn (): array => self::buildSummaries($discovered));
        } catch (\Throwable) {
            return self::buildSummaries($discovered);
        }
    }

    /**
     * Search, filter by domain, paginate, and optionally group catalog items on the server.
     *
     * @param  array{q?: string, domain?: string, page?: int, per_page?: int, grouped?: bool}  $options
     * @return array<string, mixed>
     */
    public static function query(array $options = [], ?SliceManager $manager = null): array
    {
        $items = self::summaries($manager);
        $totalInstalled = count($items);

        $q = strtolower(trim((string) ($options['q'] ?? '')));
        $domainFilter = strtolower(trim((string) ($options['domain'] ?? '')));

        $filtered = array_values(array_filter($items, static function (array $item) use ($q, $domainFilter): bool {
            if ($domainFilter !== '' && strtolower((string) ($item['domain_label'] ?? $item['domain'] ?? '')) !== $domainFilter) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            $haystack = strtolower(implode(' ', [
                (string) ($item['name'] ?? ''),
                (string) ($item['handle'] ?? ''),
                (string) ($item['title'] ?? ''),
                (string) ($item['domain_label'] ?? ''),
                (string) ($item['domain'] ?? ''),
                (string) ($item['module'] ?? ''),
                (string) ($item['app'] ?? ''),
            ]));

            return str_contains($haystack, $q);
        }));

        $totalFiltered = count($filtered);
        $perPage = isset($options['per_page']) ? max(1, min(500, (int) $options['per_page'])) : $totalFiltered;
        $page = isset($options['page']) ? max(1, (int) $options['page']) : 1;
        $offset = ($page - 1) * ($perPage > 0 ? $perPage : 1);
        $paged = $perPage > 0 ? array_slice($filtered, $offset, $perPage) : $filtered;

        $result = [
            'total_installed' => $totalInstalled,
            'total' => $totalFiltered,
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => ($offset + count($paged)) < $totalFiltered,
            'data' => $paged,
        ];

        if (! empty($options['grouped'])) {
            $result['groups'] = self::groupByDomain($paged);
        }

        return $result;
    }

    /**
     * Group lightweight slice entries by Domain label (matching Studio accordion semantics).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function groupByDomain(array $items): array
    {
        // Phase 1 item 6 budget fix: groups are domain METADATA
        // (counts/status). They previously embedded a second
        // full copy of every item, doubling the catalog page
        // to ~98 KB at 500 slices — over the 50 KB budget. The
        // Studio client groups the `data` items itself; API
        // consumers get the counts here.
        $groups = [];
        foreach ($items as $s) {
            $domain = (string) ($s['domain_label'] ?? 'General / Core');
            if (! isset($groups[$domain])) {
                $groups[$domain] = ['domain' => $domain, 'count' => 0, 'totalModels' => 0, 'activeCount' => 0];
            }
            $groups[$domain]['count']++;
            $groups[$domain]['totalModels'] += max(1, (int) ($s['model_count'] ?? 1));
            if (($s['active'] ?? true) !== false) {
                $groups[$domain]['activeCount']++;
            }
        }

        return array_values(array_map(static function (array $g): array {
            $g['status'] = $g['activeCount'] === 0 ? 'disabled' : ($g['activeCount'] < $g['count'] ? 'partial' : 'active');

            return $g;
        }, $groups));
    }

    /** @return list<array<string, mixed>> */
    private static function buildSummaries(array $discovered): array
    {
        $nameCounts = array_count_values(array_map(fn ($s) => (string) $s->name, $discovered));
        $packageRoot = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
        $out = [];

        foreach ($discovered as $slice) {
            $manifestFile = $slice->path.'/slice.yaml';
            $raw = file_exists($manifestFile)
                ? ManifestRepository::read($manifestFile)
                : ManifestRepository::normalize($slice->toArray());

            $normPath = str_replace('\\', '/', (string) $slice->path);
            if (preg_match('#/Slices/([^/]+)/([^/]+)/([^/]+)$#i', $normPath, $pMatches)) {
                $raw['app'] = $raw['app'] ?? $pMatches[1];
                $raw['super_domain'] = $raw['super_domain'] ?? $pMatches[1];
                $raw['module'] = $raw['module'] ?? $pMatches[2];
                $raw['domain'] = $raw['domain'] ?? $pMatches[2];
            }

            $appName = trim((string) ($raw['app'] ?? $raw['super_domain'] ?? ''));
            $modName = trim((string) ($raw['module'] ?? $raw['domain'] ?? $raw['navigation']['group'] ?? ''));
            $domainLabel = ($appName !== '' && $modName !== '' && strcasecmp($appName, $modName) !== 0)
                ? "{$appName} › {$modName}"
                : ($appName !== '' ? $appName : ($modName !== '' ? $modName : 'General / Core'));

            $isCore = $packageRoot !== '' && str_starts_with($normPath, $packageRoot);
            $models = is_array($raw['models'] ?? null) ? $raw['models'] : [];
            $fields = is_array($raw['fields'] ?? null) ? $raw['fields'] : [];

            $out[] = [
                'name' => (string) $slice->name,
                'handle' => strtolower((string) ($raw['handle'] ?? $slice->name)),
                'title' => (string) ($raw['title'] ?? $slice->name),
                'description' => (string) ($raw['description'] ?? ''),
                'version' => (string) ($raw['version'] ?? '1.0.0'),
                'active' => ($raw['active'] ?? true) !== false,
                'domain' => (string) ($raw['domain'] ?? ''),
                'module' => (string) ($raw['module'] ?? ''),
                'app' => $appName,
                'super_domain' => $appName,
                'domain_label' => $domainLabel,
                'navigation' => $raw['navigation'] ?? [],
                'model_count' => max(1, count($models)),
                'field_count' => count($fields),
                'ui_url' => self::resolveUiUrl((string) $slice->name, $raw),
                'path' => (string) $slice->path,
                'name_collision' => ($nameCounts[(string) $slice->name] ?? 0) > 1,
                'is_core' => $isCore,
                'locked' => $isCore,
                '_summary' => true,
            ];
        }

        return $out;
    }

    private static function resolveUiUrl(string $name, array $raw): string
    {
        $snake = Str::snake($name);
        $pluralSnake = Str::plural($snake);
        $singularSnake = Str::singular($snake);
        foreach ([
            $raw['navigation']['route'] ?? null,
            $snake.'.index',
            $pluralSnake.'.index',
            $singularSnake.'.index',
            'admin.'.$snake.'.index',
            'admin.'.$pluralSnake.'.index',
            'admin.'.$singularSnake.'.index',
        ] as $cand) {
            if ($cand && Route::has($cand)) {
                return route($cand);
            }
        }

        return function_exists('url') ? url('/'.$pluralSnake) : '/'.$pluralSnake;
    }

    private static function fingerprint(array $discovered): string
    {
        $parts = [];
        foreach ($discovered as $slice) {
            $file = $slice->path.'/slice.yaml';
            clearstatcache(true, $file);
            $parts[] = $slice->path.':'.(is_file($file) ? (string) @filemtime($file).':'.(string) @filesize($file) : '0');
        }

        return sha1(implode('|', $parts));
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Catalog;

use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Support\SliceCatalogIndex;
use LaraSlice\Tests\TestCase;

/**
 * Phase 1 item 6: the 500-slice fixture + budget gate.
 * Replaces the old extrapolation ("163 slices feel fine")
 * with measurement against the plan budgets:
 *   first catalog page ≤ 50 KB · warm search ≤ 200 ms.
 */
final class CatalogScaleTest extends TestCase
{
    public function test_five_hundred_slice_catalog_meets_budgets(): void
    {
        $slicesPath = (string) config('laraslice.slices_path');
        for ($i = 1; $i <= 500; $i++) {
            $name = 'Slice'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $dir = $slicesPath.'/'.$name;
            mkdir($dir, 0755, true);
            $domain = 'Domain'.($i % 10);
            file_put_contents($dir.'/slice.yaml', "name: {$name}\ntitle: {$name} title\ndomain: {$domain}\nactive: true\nversion: 1.0.0\nmodels:\n  -\n    handle: item{$i}\n    table: items_{$i}\n    fields:\n      -\n        handle: title\n        type: string\n");
        }
        SliceCatalogIndex::invalidate();
        $manager = app(SliceManager::class);
        $manager->clearCache();
        $manager->discover(true);

        $coldStart = microtime(true);
        $all = SliceCatalogIndex::summaries($manager);
        $coldMs = (microtime(true) - $coldStart) * 1000;
        $fixture = array_filter($all, static fn (array $i): bool => preg_match('/^Slice\d{3}$/', (string) ($i['name'] ?? '')) === 1);
        $this->assertCount(500, $fixture, 'Fixture must discover all 500 slices (the catalog also contains the package\'s own built-in slices)');

        // First catalog page, exactly as the endpoint serves it.
        $page = SliceCatalogIndex::query(['page' => 1, 'per_page' => 100, 'grouped' => true], $manager);
        $pageBytes = strlen((string) json_encode($page));
        $this->assertLessThanOrEqual(50 * 1024, $pageBytes, "First catalog page is {$pageBytes} bytes (budget 50 KB)");

        // Warm search.
        $searchStart = microtime(true);
        $found = SliceCatalogIndex::query(['q' => 'Slice042'], $manager);
        $searchMs = (microtime(true) - $searchStart) * 1000;
        $this->assertSame(1, $found['total'] ?? null, 'Search must find exactly the one matching slice');
        $this->assertLessThanOrEqual(200, $searchMs, "Warm search took {$searchMs} ms (budget 200 ms)");

        fwrite(STDERR, sprintf("\n[CatalogScale] cold build: %.1f ms · page: %d bytes · warm search: %.2f ms\n", $coldMs, $pageBytes, $searchMs));
    }
}

<?php

namespace LaraSlice\Tests\Feature;

use Illuminate\Support\Facades\DB;
use LaraSlice\Tests\TestCase;

/**
 * Performance budgets (D6 as amended) — query-count + server
 * time FIRST, in WARN mode: breaches are recorded to
 * conformance/perf/last-run.json and echoed, but do not fail
 * the build until budgets.json mode graduates to "error"
 * (after two clean cycles). Transfer budget is measured on
 * production builds only; CWV is deferred until hosting.
 */
class PerfBudgetTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.media.enabled', true);
    }

    public function test_golden_route_budgets_warn_mode(): void
    {
        $root = dirname(__DIR__, 2);
        $budgets = json_decode((string) file_get_contents($root.'/conformance/perf/budgets.json'), true);
        $mode = $budgets['mode'] ?? 'warn';

        $admin = $this->makeUserWithPermissions(['media.view', 'settings.view', 'users.view']);
        $results = [];
        foreach ($budgets['routes'] as $route) {
            $guest = str_contains($route['name'], 'guest');
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = microtime(true);
            $response = $guest ? $this->get($route['path']) : $this->actingAs($admin)->get($route['path']);
            $ms = (int) round((microtime(true) - $start) * 1000);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $breaches = [];
            if ($queries > $route['max_queries']) {
                $breaches[] = "queries {$queries} > {$route['max_queries']}";
            }
            if ($ms > $route['max_ms']) {
                $breaches[] = "server {$ms}ms > {$route['max_ms']}ms";
            }
            $results[] = ['route' => $route['name'], 'status' => $response->getStatusCode(), 'queries' => $queries, 'ms' => $ms, 'breaches' => $breaches];
            if ($breaches) {
                fwrite(STDERR, "\nPERF BUDGET [{$mode}] {$route['name']}: ".implode('; ', $breaches)."\n");
            }
            $response->assertOk();
        }
        file_put_contents($root.'/conformance/perf/last-run.json', json_encode(['mode' => $mode, 'at' => date('c'), 'results' => $results], JSON_PRETTY_PRINT));

        if ($mode === 'error') {
            foreach ($results as $r) {
                $this->assertSame([], $r['breaches'], "budget breach on {$r['route']}");
            }
        }
        $this->addToAssertionCount(1);
    }
}

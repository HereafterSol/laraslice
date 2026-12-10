<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use LaraSlice\Tests\TestCase;

/**
 * Phase 0 item 10 — CI guard for F4: no Studio button may render
 * with an empty accessible name. A button passes when it has
 * visible inner content (text or an icon element), an `x-text`
 * binding, or an `aria-label`. (The rendered-DOM Playwright check
 * is the stronger form; this source-level gate is what runs in
 * every CI pass so the stripped-icon regression cannot return
 * silently.)
 */
final class StudioAccessibleButtonsTest extends TestCase
{
    public function test_no_studio_button_is_empty(): void
    {
        $viewsDir = dirname(__DIR__, 3).'/src/Wizard/views';
        $offenders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($viewsDir));
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (! preg_match_all('/<button\b([^>]*)>(.*?)<\/button>/s', $src, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $i => $m) {
                [$full, $attrs, $inner] = $m;
                $visible = trim((string) preg_replace('/\{\{--.*?--\}\}/s', '', $inner));
                if ($visible !== '' || str_contains($attrs, 'aria-label') || str_contains($attrs, 'x-text') || str_contains($inner, 'x-text')) {
                    continue;
                }
                $line = substr_count(substr($src, 0, (int) strpos($src, $full)), "\n") + 1;
                $offenders[] = $file->getFilename().':'.$line;
            }
        }
        $this->assertSame([], $offenders, 'Empty Studio buttons found: '.implode(', ', $offenders));
    }
}

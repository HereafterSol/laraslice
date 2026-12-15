<?php

namespace LaraSlice\Tests\Architecture;

use LaraSlice\Support\SettingsUi;
use LaraSlice\Support\ThemeRuntime;
use LaraSlice\Tests\TestCase;

/**
 * Design System Step 3+4 gates.
 *
 * Step 3 — theme runtime contract: ONE table
 * (ThemeRuntime::DIMENSIONS) drives the pre-paint restorer,
 * the Alpine store, save validation and the CSS dimension
 * selectors. These tests fail on drift between any two legs,
 * and run the shared fixture matrix (switching / dark /
 * system / fallback / untouched defaults) against the PHP
 * mirror; tools/check-theme-runtime.mjs runs the same
 * fixtures against the generated restorer JS.
 *
 * Step 4 — sc-* core sheet (7 layout shells, adapter-zero
 * tokens, .dark mechanism) and the BlatUI vendored-snapshot
 * manifest (hashes must match the shipped starter tree).
 */
class ThemeRuntimeContractTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    private function read(string $relative): string
    {
        return (string) file_get_contents($this->root.'/'.$relative);
    }

    public function test_fixture_matrix_resolves_as_declared(): void
    {
        $data = json_decode($this->read('conformance/ui/theme-runtime-fixtures.json'), true);
        $this->assertNotEmpty($data['fixtures'] ?? null);
        foreach ($data['fixtures'] as $fx) {
            $got = ThemeRuntime::resolve($fx['server'], $fx['local'], $fx['osDark']);
            $this->assertSame($fx['expect']['mode'], $got['mode'], $fx['name']);
            $this->assertSame($fx['expect']['dark'], $got['dark'], $fx['name']);
            $want = $fx['expect']['attrs'];
            ksort($want);
            $attrs = $got['attrs'];
            ksort($attrs);
            $this->assertSame($want, $attrs, $fx['name']);
        }
    }

    public function test_settings_dimensions_match_contract(): void
    {
        $this->assertSame(
            ThemeRuntime::dimensionNames(),
            SettingsUi::THEME_DIMENSIONS,
            'SettingsUi::THEME_DIMENSIONS drifted from ThemeRuntime::DIMENSIONS'
        );
    }

    public function test_every_allowed_value_has_a_css_selector_and_vice_versa(): void
    {
        $css = $this->read('resources/stubs/starter/css/blatui.css');
        foreach (ThemeRuntime::DIMENSIONS as $dimension => $spec) {
            foreach ($spec['allowed'] as $value) {
                if ($value === $spec['omit']) {
                    continue; // :root/.dark already carry this look
                }
                $this->assertStringContainsString(
                    "[{$spec['attr']}='{$value}']",
                    $css,
                    "{$dimension}={$value} has no CSS selector in blatui.css"
                );
            }
            preg_match_all('/\['.preg_quote($spec['attr'], '/')."='([^']+)'\]/", $css, $m);
            foreach (array_unique($m[1]) as $selectorValue) {
                $this->assertContains(
                    $selectorValue,
                    $spec['allowed'],
                    "blatui.css selector {$spec['attr']}='{$selectorValue}' is not in the contract allow-list"
                );
            }
        }
    }

    public function test_alpine_store_mirrors_contract_table(): void
    {
        $js = $this->read('resources/stubs/starter/js/blatui-core.js');
        foreach (ThemeRuntime::DIMENSIONS as $dimension => $spec) {
            $this->assertStringContainsString("{$dimension}: ['{$spec['default']}'", $js, "store default drift: {$dimension}");
            foreach ($spec['allowed'] as $value) {
                $this->assertStringContainsString("'{$value}'", $js, "store allow-list missing {$dimension}={$value}");
            }
        }
        // Radius default is the declared token default everywhere.
        $this->assertStringNotContainsString("radius: __lsSeed('radius', '0.625')", $js);
        $this->assertStringNotContainsString("this.radius = '0.625'", $js);
    }

    public function test_every_document_shell_emits_generated_restorer(): void
    {
        foreach ([
            'resources/stubs/starter/views/layouts/partials/head.blade.php',
            'src/Wizard/views/studio-layout.blade.php',
            'src/Slices/Auth/Resources/views/partials/head.blade.php',
        ] as $head) {
            $this->assertStringContainsString(
                'ThemeRuntime::restorerScript',
                $this->read($head),
                "{$head} does not emit the generated pre-paint restorer (no-flash gap)"
            );
        }
        // No hand-copied dimension logic left in heads.
        $this->assertStringNotContainsString(
            "localStorage.getItem('theme:'",
            $this->read('resources/stubs/starter/views/layouts/partials/head.blade.php')
        );
    }

    public function test_restorer_is_exception_proof_and_complete(): void
    {
        $script = ThemeRuntime::restorerScript(['preset' => 'emerald']);
        foreach (ThemeRuntime::DIMENSIONS as $spec) {
            $this->assertStringContainsString($spec['attr'], $script);
        }
        $this->assertStringContainsString('colorScheme', $script);
        $this->assertStringContainsString('data-mode', $script);
        $this->assertStringContainsString('catch', $script);
    }

    public function test_every_doctype_shell_is_theme_aware_or_exempt(): void
    {
        // Print/public record documents: standalone, no app CSS,
        // no theme — exempt by name with reason (agy NF-04).
        $exempt = [
            'src/Wizard/views/documents/record.blade.php',
            'src/Wizard/views/layouts/print.blade.php',
            'src/Wizard/views/public/record.blade.php',
        ];
        $shells = [];
        foreach (['src', 'resources/stubs'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/'.$dir));
            foreach ($it as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')
                    && str_contains((string) file_get_contents($file->getPathname()), '<!DOCTYPE')) {
                    $shells[] = ltrim(str_replace($this->root, '', $file->getPathname()), '/');
                }
            }
        }
        $this->assertNotEmpty($shells);
        foreach ($shells as $shell) {
            if (in_array($shell, $exempt, true)) {
                continue;
            }
            $text = $this->read($shell);
            $aware = str_contains($text, 'ThemeRuntime::restorerScript')
                || str_contains($text, "include('auth::partials.head'")
                || str_contains($text, "includeIf('layouts.partials.head')");
            $this->assertTrue($aware, "{$shell} is a document shell with no theme restorer (no-flash gap)");
        }
        // Welcome must not resurrect its legacy conflicting store.
        $welcome = $this->read('resources/stubs/starter/views/welcome.blade.php');
        $this->assertStringNotContainsString("localStorage.getItem('theme')", $welcome);
        $this->assertStringNotContainsString("Alpine.store('theme'", $welcome);
        // Soul is zero-specificity defaults; dimensions win (NF-01).
        $css = $this->read('resources/stubs/starter/css/blatui.css');
        $this->assertStringContainsString(":where([data-soul='enterprise'])", $css);
    }

    public function test_sc_sheet_seven_shells_and_dark_mechanism(): void
    {
        $css = $this->read('resources/assets/sc-design-system.css');
        foreach (['sidebar', 'topbar', 'horizontal', 'compact-sidebar', 'two-column-sidebar', 'dual-header', 'dark-sidebar'] as $layout) {
            $this->assertStringContainsString(
                '.sc-shell[data-layout="'.$layout.'"]',
                $css,
                "missing layout shell: {$layout}"
            );
        }
        // Dark is the .dark class; data-theme is the preset dimension.
        $this->assertStringContainsString('.dark {', $css);
        $this->assertStringNotContainsString('[data-theme="dark"]', $css);
        // Adapter-zero: consumes canonical tokens with fallbacks.
        foreach (['var(--background,', 'var(--primary,', 'var(--radius,'] as $token) {
            $this->assertStringContainsString($token, $css);
        }
        foreach (['prefers-reduced-motion', 'forced-colors', '@media print', 'focus-visible', 'sc-tabbar', 'sc-skip-link'] as $mechanic) {
            $this->assertStringContainsString($mechanic, $css, "sc sheet missing {$mechanic}");
        }
    }

    public function test_blatui_vendored_manifest_matches_shipped_tree(): void
    {
        $manifest = json_decode($this->read('conformance/ui/blatui-vendored-manifest.json'), true);
        $this->assertNotEmpty($manifest['files'] ?? null);
        $this->assertNotEmpty($manifest['patches'] ?? null, 'patch list must not be empty');
        $this->assertArrayHasKey('license', $manifest);
        $this->assertArrayHasKey('upstream', $manifest);
        foreach ($manifest['files'] as $path => $meta) {
            $full = $this->root.'/'.$path;
            $this->assertFileExists($full, "manifest file missing on disk: {$path}");
            $this->assertSame($meta['sha256'], hash_file('sha256', $full), "vendored drift: {$path} — regenerate manifest and review");
        }
        $this->assertSame(count($manifest['files']), $manifest['snapshot']['file_count']);
        // Every shipped starter file is inventoried (no silent additions).
        $onDisk = [];
        $base = $this->root.'/resources/stubs/starter';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $onDisk[] = 'resources/stubs/starter/'.str_replace($base.'/', '', $file->getPathname());
            }
        }
        sort($onDisk);
        $inventoried = array_keys($manifest['files']);
        sort($inventoried);
        $this->assertSame($onDisk, $inventoried);
        foreach ($manifest['design_assets'] ?? [] as $path => $meta) {
            $this->assertSame($meta['sha256'], hash_file('sha256', $this->root.'/'.$path), "design asset drift: {$path}");
        }
        $this->assertArrayHasKey('resources/assets/sc-design-system.css', $manifest['design_assets'] ?? []);
    }
}

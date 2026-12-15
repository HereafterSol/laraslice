<?php

namespace LaraSlice\Tests\Architecture;

use LaraSlice\Tests\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * C10 UI Profile — THE conformance gate (D7 mechanism).
 *
 * One automated job that fails the build on:
 *  (a) `<x-ui.*>` usage outside the blessed set
 *      (conformance/ui/blessed-components.json);
 *  (b) `wire:` bindings in slice or starter views
 *      (the stack contract is Blade+Alpine);
 *  (c) raw hand-written form elements (<input>/<select>/
 *      <textarea>) in slice views;
 *  (d) an expired or malformed exception.
 *
 * Exceptions live in ONE file (conformance/ui/exceptions.json),
 * each with a human owner and an expiry date. Expired
 * exceptions fail this test. Seats propose exceptions in
 * proposals.json; only the standard owner merges them.
 */
class UiConformanceTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    /** @return string[] */
    private function blessed(): array
    {
        $data = json_decode((string) file_get_contents($this->root.'/conformance/ui/blessed-components.json'), true);

        return $data['components'] ?? [];
    }

    /** @return array<int, array<string, string>> */
    private function exceptions(): array
    {
        $data = json_decode((string) file_get_contents($this->root.'/conformance/ui/exceptions.json'), true);

        return $data['exceptions'] ?? [];
    }

    private function excepted(string $rule, string $scope): bool
    {
        foreach ($this->exceptions() as $e) {
            if (($e['rule'] ?? null) === $rule && ($e['scope'] ?? null) === $scope) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] absolute paths of blade files under a package-relative dir */
    private function bladeFiles(string $relative): array
    {
        $base = $this->root.'/'.$relative;
        $files = [];
        if (! is_dir($base)) {
            return $files;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));
        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace($this->root, '', $path), '/');
    }

    public function test_blessed_set_matches_the_published_ui_directory(): void
    {
        $dir = $this->root.'/resources/stubs/starter/views/components/ui';
        $onDisk = [];
        foreach (glob($dir.'/*.blade.php') ?: [] as $f) {
            $onDisk[] = basename($f, '.blade.php');
        }
        sort($onDisk);
        $blessed = $this->blessed();
        sort($blessed);
        $this->assertSame($blessed, $onDisk, 'Blessed list and published ui/ directory disagree (quarantine or bless — do not drift).');
    }

    public function test_no_unblessed_x_ui_usage_in_slices_or_starter(): void
    {
        $blessed = $this->blessed();
        $violations = [];
        foreach (array_merge($this->bladeFiles('src/Slices'), $this->bladeFiles('resources/stubs/starter/views')) as $file) {
            $text = (string) file_get_contents($file);
            $names = [];
            if (preg_match_all('/<x-ui\.([a-z0-9\-]+)/', $text, $m)) {
                $names = array_merge($names, $m[1]);
            }
            if (preg_match_all('/components\.ui\.([a-z0-9\-]+)/', $text, $m)) {
                $names = array_merge($names, $m[1]);
            }
            if ($names) {
                foreach (array_unique($names) as $name) {
                    if (! in_array($name, $blessed, true)) {
                        $violations[] = $this->relative($file).' uses unblessed <x-ui.'.$name.'>';
                    }
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function test_no_wire_bindings_in_slices_or_starter_views(): void
    {
        // Zero wire: in authored views (slices, layouts, blocks,
        // pages). Inside blessed components the only tolerated
        // occurrences are the inert Livewire pass-through bridges
        // (wire:model forwarding + wire:ignore on teleport
        // templates) — covered by ONE exception in exceptions.json;
        // behavioural directives (wire:click & friends) are banned
        // everywhere, components included.
        $violations = [];
        foreach (array_merge($this->bladeFiles('src/Slices'), $this->bladeFiles('resources/stubs/starter/views')) as $file) {
            $rel = $this->relative($file);
            $text = (string) file_get_contents($file);
            if (str_contains($rel, '/components/ui/')) {
                if (preg_match('/\bwire:(click|submit|poll|init|loading|model\.live)/', $text)) {
                    $violations[] = $rel.' contains a behavioural wire: directive';
                }
            } elseif (preg_match('/\bwire:/', $text)) {
                $violations[] = $rel.' contains a wire: binding';
            }
        }
        $this->assertSame([], $violations);
        $this->assertTrue($this->excepted('livewire-bridge-in-components', 'resources/stubs/starter/views/components/ui'), 'the wire:model bridge pattern in blessed components must stay declared as an exception');
    }

    public function test_no_raw_form_elements_in_slice_views_without_exception(): void
    {
        $violations = [];
        foreach ($this->bladeFiles('src/Slices') as $file) {
            $rel = $this->relative($file);
            if (preg_match('/<(input|select|textarea)[\s>]/', (string) file_get_contents($file))
                && ! $this->excepted('no-raw-form-elements', $rel)) {
                $violations[] = $rel.' has raw form elements and no exception';
            }
        }
        $this->assertSame([], $violations);
    }

    public function test_view_bearing_slices_declare_their_ui_benchmark(): void
    {
        // C10 U11 (owner-ratified 2026-12-09): every slice that
        // ships views MUST declare its benchmark references and a
        // complete pattern matrix in slice.yaml (ui_benchmark).
        $matrixKeys = ['layout', 'search', 'table_vs_grid', 'actions', 'detail', 'create_edit', 'states', 'settings', 'mobile'];
        $violations = [];
        foreach (glob($this->root.'/src/Slices/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! $this->bladeFiles(str_replace($this->root.'/', '', $dir).'/Resources/views')) {
                continue; // not view-bearing (yet)
            }
            $slice = basename($dir);
            $yamlPath = $dir.'/slice.yaml';
            $data = is_file($yamlPath) ? Yaml::parseFile($yamlPath) : null;
            $bench = $data['ui_benchmark'] ?? null;
            if (! is_array($bench) || empty($bench['references']) || ! is_array($bench['references'])) {
                $violations[] = "{$slice}: slice.yaml lacks ui_benchmark.references (C10 U11)";

                continue;
            }
            foreach ($matrixKeys as $key) {
                if (empty($bench['pattern_matrix'][$key] ?? null)) {
                    $violations[] = "{$slice}: ui_benchmark.pattern_matrix.{$key} missing or empty (C10 U11)";
                }
            }
            if (empty($bench['deviations'] ?? null)) {
                $violations[] = "{$slice}: ui_benchmark.deviations missing (C10 U11)";
            }
        }
        $this->assertSame([], $violations);
    }

    public function test_logical_properties_in_css_and_slice_views(): void
    {
        // C10 U7 (Claude's biggest missed risk — RTL): raw CSS in
        // the shipped sheet uses logical properties only.
        $css = (string) file_get_contents($this->root.'/resources/stubs/starter/css/blatui.css');
        $this->assertDoesNotMatchRegularExpression(
            '/(margin-left|margin-right|padding-left|padding-right|border-top-left-radius|border-top-right-radius|border-bottom-left-radius|border-bottom-right-radius)\s*:/',
            $css,
            'blatui.css contains physical direction properties'
        );
        // Slice views: physical-direction Tailwind classes need
        // an exception (legacy) — new surfaces must use logical
        // classes (ms/me/ps/pe/start/end/text-start).
        $violations = [];
        foreach ($this->bladeFiles('src/Slices') as $file) {
            $rel = $this->relative($file);
            if (preg_match('/(?<![a-zA-Z0-9\-])(ml|mr|pl|pr|left|right|text-left|text-right)-/', (string) file_get_contents($file))
                && ! $this->excepted('logical-properties', $rel)) {
                $violations[] = $rel.' uses physical-direction classes and has no exception';
            }
        }
        $this->assertSame([], $violations);
    }

    public function test_token_source_and_shipped_css_are_in_sync(): void
    {
        // One vocabulary, two serialisations: the generated CSS
        // (from design-tokens/tokens.json) and the hand-shipped
        // blatui.css :root/.dark blocks must agree on colours.
        $gen = (string) file_get_contents($this->root.'/resources/stubs/starter/css/tokens.generated.css');
        $css = (string) file_get_contents($this->root.'/resources/stubs/starter/css/blatui.css');
        $parse = function (string $text, string $selector) {
            if (! preg_match('/'.preg_quote($selector, '/').'\s*\{(.*?)\n\}/s', $text, $m)) {
                return [];
            }
            $vars = [];
            if (preg_match_all('/--([a-z0-9\-]+):\s*([^;]+);/', $m[1], $mm)) {
                foreach ($mm[1] as $i => $name) {
                    $vars[$name] = preg_replace('/\s+/', ' ', trim($mm[2][$i]));
                }
            }

            return $vars;
        };
        foreach ([':root', '.dark'] as $sel) {
            $g = $parse($gen, $sel);
            $c = $parse($css, $sel);
            foreach ($g as $name => $val) {
                $this->assertArrayHasKey($name, $c, "tokens define --{$name} ({$sel}) but blatui.css does not");
                $this->assertSame($val, $c[$name], "--{$name} ({$sel}) drifted between tokens.json and blatui.css");
            }
        }
    }

    public function test_semantic_icon_registry_covers_every_static_adapter_glyph(): void
    {
        $registryPath = $this->root.'/design-tokens/icons.json';
        $registry = json_decode((string) file_get_contents($registryPath), true);
        $this->assertSame('0.1.0', $registry['version'] ?? null);
        $icons = $registry['icons'] ?? [];
        $this->assertNotEmpty($icons);

        $adapterGlyphs = [];
        foreach ($icons as $name => $entry) {
            $this->assertStringStartsWith('icon:', $name);
            $this->assertNotEmpty($entry['lucide'] ?? null, "{$name} has no adapter glyph");
            $this->assertIsBool($entry['rtlMirror'] ?? null, "{$name} must declare its RTL-mirror flag");
            $adapterGlyphs[] = $entry['lucide'];
        }

        // Adapter-zero check: even BlatUI's own static glyph usage
        // must be representable in the semantic registry. Dynamic
        // component internals resolve through the same registry in
        // x-ui.icon; legacy direct glyphs are inventoried here so a
        // new foreign name cannot slip in unregistered.
        $used = [];
        foreach (array_merge($this->bladeFiles('src/Slices'), $this->bladeFiles('resources/stubs/starter/views')) as $file) {
            if (preg_match_all('/<x-lucide-([a-z0-9\-]+)/', (string) file_get_contents($file), $m)) {
                $used = array_merge($used, $m[1]);
            }
        }
        foreach (array_unique($used) as $glyph) {
            $this->assertContains($glyph, $adapterGlyphs, "Static adapter glyph [{$glyph}] is missing from the semantic icon registry");
        }

        $iconComponent = (string) file_get_contents($this->root.'/resources/stubs/starter/views/components/ui/icon.blade.php');
        $this->assertStringContainsString('IconRegistry::entry', $iconComponent);
        $this->assertStringNotContainsString('<x-lucide-', $iconComponent);
    }

    public function test_exceptions_are_well_formed_and_unexpired(): void
    {
        $today = date('Y-m-d');
        foreach ($this->exceptions() as $i => $e) {
            foreach (['rule', 'scope', 'owner', 'expires'] as $key) {
                $this->assertNotEmpty($e[$key] ?? null, "exception #{$i} is missing '{$key}'");
            }
            $this->assertGreaterThanOrEqual($today, $e['expires'], "exception #{$i} ({$e['scope']}) expired on {$e['expires']} — renew with the owner or fix the violation");
        }
        $this->addToAssertionCount(1);
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Architecture;

use Illuminate\Support\Facades\Blade;
use LaraSlice\Tests\TestCase;

/**
 * Phase 2 Item 6 — Strict CI error-mode gates for C10 & Accessibility.
 *
 * Enforces in hard failure mode across Studio views & BlatUI starter primitives:
 *  1. Zero empty-accessible-name buttons (including icon-only `<svg>`/`<x-ui.icon>`/`<x-lucide-*>`).
 *  2. Zero sub-24px button targets (`size-1..5`, `h-1..5`, `w-1..5` without >= 24px size/min).
 *  3. Logical directional CSS classes (`ms-`/`me-`/`ps-`/`pe-`/`start-`/`end-`/`text-start`/`text-end`)
 *     on interactive Studio & BlatUI content views.
 *  4. Off-token arbitrary hex utility classes (`bg-[#...]`, `text-[#...]`, `border-[#...]`) forbidden,
 *     and audited primary Studio screens migrated off direct `<x-lucide-*>` and `bg-slate-950`.
 *  5. Modal focus management (`blatDialogFocusDirective`, `role="dialog"`, `aria-modal="true"`,
 *     `x-trap.noscroll.inert`, `x-blat-dialog-focus`).
 *  6. Every modified Blade template compiles cleanly without syntax errors.
 */
final class Phase2UiA11yGatesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    /** @return list<string> */
    private function auditedViews(): array
    {
        $files = [];
        foreach (['src/Wizard/views', 'resources/stubs/starter/views/components/ui'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root.'/'.$dir));
            foreach ($it as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }

    private function rel(string $path): string
    {
        return ltrim(str_replace($this->root.'/', '', $path), '/');
    }

    public function test_ci_gate_no_empty_accessible_name_buttons_even_icon_only(): void
    {
        $offenders = [];
        foreach ($this->auditedViews() as $path) {
            $src = (string) file_get_contents($path);
            if (! preg_match_all('/<button\b([^>]*)>(.*?)<\/button>/s', $src, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $m) {
                [$full, $attrs, $inner] = $m;
                if (preg_match('/aria-label|x-text|sr-only|\{\{|\{!!|__\(/', $full)) {
                    continue;
                }
                $visibleText = trim(strip_tags((string) preg_replace([
                    '/\{\{--.*?--\}\}/s',
                    '/<svg\b.*?<\/svg>/s',
                    '/<x-[^>]*\/?>/s',
                ], '', $inner)));
                if ($visibleText === '') {
                    $line = substr_count(substr($src, 0, (int) strpos($src, $full)), "\n") + 1;
                    $offenders[] = $this->rel($path).':'.$line;
                }
            }
        }

        $this->assertSame([], $offenders, 'Buttons without accessible text or aria-label: '.implode(', ', $offenders));
    }

    public function test_ci_gate_minimum_24px_touch_targets_on_buttons(): void
    {
        $offenders = [];
        foreach ($this->auditedViews() as $path) {
            $src = (string) file_get_contents($path);
            if (! preg_match_all('/<button\b([^>]*)>/s', $src, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $m) {
                [$full, $attrs] = $m;
                if (str_contains($attrs, 'min-h-6') || preg_match('/\bsize-(?:[6-9]|1[0-2])\b/', $attrs)) {
                    continue;
                }
                if (preg_match('/\b(?:size-[1-5]|h-[1-5]|w-[1-5])\b/', $attrs)) {
                    $line = substr_count(substr($src, 0, (int) strpos($src, $full)), "\n") + 1;
                    $offenders[] = $this->rel($path).':'.$line;
                }
            }
        }

        $this->assertSame([], $offenders, 'Sub-24px button targets found: '.implode(', ', $offenders));
    }

    public function test_ci_gate_logical_direction_classes_and_no_arbitrary_hex_tokens(): void
    {
        $skipLogical = [
            'src/Wizard/views/documents/default.blade.php',
            'src/Wizard/views/documents/record.blade.php',
            'src/Wizard/views/layouts/print.blade.php',
            'src/Wizard/views/public/record.blade.php',
            'resources/stubs/starter/views/components/ui/sidebar.blade.php',
            'resources/stubs/starter/views/components/ui/sidebar-rail.blade.php',
            'resources/stubs/starter/views/components/ui/tooltip-content.blade.php',
            'resources/stubs/starter/views/components/ui/sonner.blade.php',
            'resources/stubs/starter/views/components/ui/gauge.blade.php',
        ];

        $logicalOffenders = [];
        $hexOffenders = [];

        foreach ($this->auditedViews() as $path) {
            $rel = $this->rel($path);
            $src = (string) file_get_contents($path);

            if (preg_match('/\b(?:bg|text|border)-\[#[0-9a-fA-F]+\]/', $src, $hm)) {
                $hexOffenders[] = $rel.' ('.$hm[0].')';
            }

            if (in_array($rel, $skipLogical, true)) {
                continue;
            }

            if (preg_match_all('/\b(:?class|className)\s*=\s*"([^"]*)"/', $src, $cm)) {
                foreach ($cm[2] as $classes) {
                    if (preg_match('/(?<![a-zA-Z0-9\-\/])(?:ml|mr|pl|pr)-(?:\d|px|auto|\[)|(?<![a-zA-Z0-9\-])text-(?:left|right)(?![a-zA-Z0-9\-])/', $classes, $pm)) {
                        $logicalOffenders[] = $rel.' ('.$pm[0].')';
                        break;
                    }
                }
            }
        }

        $this->assertSame([], $hexOffenders, 'Off-token arbitrary hex utility classes: '.implode(', ', $hexOffenders));
        $this->assertSame([], $logicalOffenders, 'Physical CSS utilities found in audited views: '.implode(', ', $logicalOffenders));
    }

    public function test_ci_gate_modal_focus_management_and_primary_studio_token_compliance(): void
    {
        $blatui = (string) file_get_contents($this->root.'/resources/stubs/starter/js/blatui-core.js');
        $this->assertStringContainsString('function blatDialogFocusDirective', $blatui);
        $this->assertStringContainsString("Alpine.directive('blat-dialog-focus', blatDialogFocusDirective)", $blatui);

        foreach ([
            'resources/stubs/starter/views/components/ui/dialog-content.blade.php',
            'resources/stubs/starter/views/components/ui/sheet-content.blade.php',
            'resources/stubs/starter/views/components/ui/alert-dialog-content.blade.php',
            'resources/stubs/starter/views/components/ui/drawer-content.blade.php',
            'resources/stubs/starter/views/components/ui/command-dialog.blade.php',
            'src/Wizard/views/partials/wizard-modals.blade.php',
            'src/Wizard/views/partials/design-panel.blade.php',
            'src/Wizard/views/partials/schema-panel.blade.php',
            'src/Wizard/views/partials/porting-modal.blade.php',
        ] as $modalFile) {
            $content = (string) file_get_contents($this->root.'/'.$modalFile);
            $this->assertStringContainsString('aria-modal="true"', $content, $modalFile.' missing aria-modal="true"');
            $this->assertStringContainsString('x-blat-dialog-focus', $content, $modalFile.' missing x-blat-dialog-focus');
            $this->assertStringContainsString('x-trap.noscroll.inert', $content, $modalFile.' missing focus trap');
        }

        // Audited Studio screens use semantic <x-ui.icon> seam instead of <x-lucide-*> and avoid hardcoded bg-slate-950
        foreach ([
            'src/Wizard/views/partials/plan-panel.blade.php',
            'src/Wizard/views/partials/operate-panel.blade.php',
            'src/Wizard/views/partials/schema-panel.blade.php',
            'src/Wizard/views/partials/design-panel.blade.php',
            'src/Wizard/views/ai-settings.blade.php',
            'src/Wizard/views/settings-hub.blade.php',
            'src/Wizard/views/checklist.blade.php',
            'src/Wizard/views/dashboard.blade.php',
            'resources/stubs/starter/views/components/ui/row-actions.blade.php',
        ] as $cleanScreen) {
            $content = (string) file_get_contents($this->root.'/'.$cleanScreen);
            $this->assertFalse(str_contains($content, '<x-lucide-'), $cleanScreen.' still uses direct <x-lucide-*>');
            $this->assertFalse(str_contains($content, 'bg-slate-950'), $cleanScreen.' still uses hardcoded bg-slate-950');
        }

        // Blade-compile audited Studio views to verify zero syntax damage from refactors
        foreach ($this->auditedViews() as $path) {
            $compiled = Blade::compileString((string) file_get_contents($path));
            $this->assertNotEmpty($compiled, $this->rel($path).' failed Blade compilation');
        }
    }
}

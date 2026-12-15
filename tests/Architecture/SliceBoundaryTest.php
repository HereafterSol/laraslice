<?php

namespace LaraSlice\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Architecture Boundary Test
 *
 * Enforces strict bounded context isolation between Slices.
 * Slices must NEVER directly import another Slice's internal Models or private classes.
 * Cross-slice communication is only allowed via Contracts (DTOs) or public Services.
 *
 * Named deferrals: an exact (file, import) pair may be listed in
 * KNOWN_DEFERRALS with a reason and a decision date. This is NOT
 * a blanket exemption — any other violation still fails, and a
 * deferral whose import no longer exists fails as stale, so the
 * list can only shrink. Deferrals are reported in the failure
 * message of any real violation and pinned by count.
 */
class SliceBoundaryTest extends TestCase
{
    /**
     * Identity-cluster coupling — decision at INSANIFI start
     * (owner hybrid decision, 10 Dec 2026). Party is the
     * identity root and Users its principal; whether Party→Users
     * goes behind a Users contract or Party+Users becomes a
     * declared identity cluster is decided when INSANIFI starts
     * on LaraSlice. The 3 Settings imports from the same census
     * were fixed via Support\SettingsStore the same day.
     *
     * @var array<string, string> relative path => imported class
     */
    private const KNOWN_DEFERRALS = [
        'Party/Models/PartyPrincipal.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        'Party/Services/PartyService.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        'Party/Services/PartyActivationService.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        'Party/Controllers/PartyWebController.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        // Surfaced 15 Dec 2026 when Pint converted fully-qualified
        // references to imports; same identity-cluster decision.
        'Audit/Controllers/AuditWebController.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        'FileMedia/Controllers/MediaWebController.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
        'Notifications/Models/Notification.php' => 'LaraSlice\\Slices\\Users\\Models\\User',
    ];

    public function test_slices_do_not_import_internal_models_of_other_slices(): void
    {
        $slicesDir = realpath(__DIR__.'/../../src/Slices');
        if (! $slicesDir || ! is_dir($slicesDir)) {
            $this->markTestSkipped('Slices directory not found for boundary testing.');
        }

        $sliceNames = array_map('basename', glob($slicesDir.'/*', GLOB_ONLYDIR) ?: []);
        $violations = [];
        $deferredSeen = [];

        foreach ($sliceNames as $sliceName) {
            $slicePath = $slicesDir.'/'.$sliceName;
            $phpFiles = $this->getPhpFiles($slicePath);

            foreach ($phpFiles as $file) {
                $content = file_get_contents($file);
                $lines = explode("\n", $content);

                foreach ($lines as $lineNum => $line) {
                    $trimmed = trim($line);
                    if (! str_starts_with($trimmed, 'use ')) {
                        continue;
                    }

                    foreach ($sliceNames as $otherSlice) {
                        if ($otherSlice === $sliceName) {
                            continue;
                        }

                        // Users, Roles, and Auth form the core authentication cluster
                        $authCluster = ['Users', 'Roles', 'Auth'];
                        if (in_array($sliceName, $authCluster, true) && in_array($otherSlice, $authCluster, true)) {
                            continue;
                        }

                        // Check for forbidden import of other slice's internal Models
                        // e.g. use LaraSlice\Slices\Products\Models\Product;
                        if (preg_match('/use\s+([\\\\A-Za-z0-9_]*Slices\\\\'.preg_quote($otherSlice, '/').'\\\\Models\\\\[A-Za-z0-9_]+)/i', $trimmed, $im)) {
                            $relPath = str_replace(realpath($slicesDir).DIRECTORY_SEPARATOR, '', $file);
                            $import = ltrim($im[1], '\\');
                            if ((self::KNOWN_DEFERRALS[$relPath] ?? null) === $import) {
                                $deferredSeen[$relPath] = $import;

                                continue;
                            }
                            $violations[] = "[Boundary Violation] {$relPath}:".($lineNum + 1)." imports internal Model from '{$otherSlice}': {$trimmed}";
                        }
                    }
                }
            }
        }

        // A deferral that no longer matches a real import is
        // stale: remove it. The list may only shrink.
        $stale = array_diff_key(self::KNOWN_DEFERRALS, $deferredSeen);
        $this->assertEmpty($stale, 'Stale SliceBoundary deferrals (import gone — remove the entry): '.implode(', ', array_keys($stale)));

        $this->assertCount(
            count(self::KNOWN_DEFERRALS),
            $deferredSeen,
            'Known-deferred boundary couplings changed count — update KNOWN_DEFERRALS deliberately, with a dated reason.'
        );

        $this->assertEmpty($violations, "Cross-slice boundary violations detected:\n".implode("\n", $violations).
            "\n\nUse Contracts (DTOs) or public Services instead.".
            "\nKnown-deferred (identity-cluster coupling, decision at INSANIFI start, owner 10 Dec 2026): ".
            implode(', ', array_keys($deferredSeen)));
    }

    protected function getPhpFiles(string $dir): array
    {
        $files = [];
        $items = glob($dir.'/*') ?: [];
        foreach ($items as $item) {
            if (is_dir($item)) {
                $files = array_merge($files, $this->getPhpFiles($item));
            } elseif (str_ends_with($item, '.php')) {
                $files[] = $item;
            }
        }

        return $files;
    }
}

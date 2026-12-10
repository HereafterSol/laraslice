<?php

namespace LaraSlice\Tests\Unit\Slices;

use LaraSlice\Slices\Users\Services\UserLifecycleService;
use PHPUnit\Framework\TestCase;

/**
 * B12 drift check: the shipped lifecycle machine
 * (UserLifecycleService::TRANSITIONS) must match the trilogy
 * declaration — slices/users/spec.md §2's transition table and
 * slice.yaml's lifecycle block — exactly: same states, same
 * from → to pairs, same actor kinds.
 *
 * Approach: the declaration is PARSED, not mirrored. The spec's
 * markdown table is read row by row (multi-source rows such as
 * "invited / active / suspended" are expanded); actor kinds are
 * derived from each row's Trigger cell by keyword — "privileged
 * principal", "system actor", "the subject" — with the table's two
 * textual traps handled explicitly: "(never the subject)" denies
 * the subject kind, and "a recorded subject request" names the
 * request's origin, not the executing actor. Creation (— →
 * invited) is asserted separately: the shipped slice creates
 * principals through its forms, not through the machine, so the
 * machine declares no creation transition (flagged in B12 report).
 */
class UsersLifecycleDeclarationParityTest extends TestCase
{
    private string $declarationDir;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);
        $this->declarationDir = $root.'/../../trilogy/slices/users';
        if (! is_file($this->declarationDir.'/spec.md')) {
            $this->markTestSkipped('Trilogy declaration tree not present beside the framework tree.');
        }
    }

    /** @return array<string, array<string, list<string>>> from => [to => kinds] */
    private function specTransitions(): array
    {
        $spec = file_get_contents($this->declarationDir.'/spec.md');
        $this->assertMatchesRegularExpression('/## 2\. Lifecycle state machine(.*?)## 3\. Rules/s', $spec, 'spec.md §2 not found');
        preg_match('/## 2\. Lifecycle state machine(.*?)## 3\. Rules/s', $spec, $m);

        $transitions = [];
        foreach (explode("\n", $m[1]) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, '|')) {
                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '|')));
            if (count($cells) < 3 || $cells[0] === 'From' || str_contains($cells[0], '---')) {
                continue;
            }
            [$fromCell, $to, $trigger] = $cells;

            $kinds = [];
            if (str_contains($trigger, 'privileged principal')) {
                $kinds[] = 'privileged';
            }
            if (str_contains($trigger, 'system actor')) {
                $kinds[] = 'system';
            }
            if (str_contains($trigger, 'the subject')
                && ! str_contains($trigger, 'never the subject')
                && ! str_contains($trigger, 'recorded subject request')) {
                $kinds[] = 'subject';
            }
            sort($kinds);

            foreach (array_map('trim', explode('/', $fromCell)) as $from) {
                $transitions[$from][$to] = $kinds;
            }
        }

        return $transitions;
    }

    public function test_spec_state_vocabulary_matches_shipped_machine(): void
    {
        $spec = file_get_contents($this->declarationDir.'/spec.md');
        $this->assertMatchesRegularExpression('/States: \*\*(.+?)\*\*/s', $spec, 'spec.md §2 state list not found');
        preg_match('/States: \*\*(.+?)\*\*/s', $spec, $m);
        $declared = array_map('trim', explode('→', $m[1]));

        $this->assertSame($declared, UserLifecycleService::STATES,
            'Declared lifecycle states drifted from UserLifecycleService::STATES.');

        $yaml = file_get_contents($this->declarationDir.'/slice.yaml');
        preg_match_all('/- \{ slug: (\w+)(, terminal: true)? \}/', $yaml, $ym);
        $this->assertSame($declared, $ym[1], 'slice.yaml lifecycle states drifted from spec.md §2.');
    }

    public function test_spec_transition_table_matches_shipped_machine(): void
    {
        $spec = $this->specTransitions();

        // Creation is declared but not a machine transition (see class docblock).
        $this->assertArrayHasKey('—', $spec, 'spec.md §2 creation row (— → invited) not found');
        $this->assertSame(['invited'], array_keys($spec['—']));
        unset($spec['—']);

        $shipped = [];
        foreach (UserLifecycleService::TRANSITIONS as $from => $tos) {
            foreach ($tos as $to => $kinds) {
                $sorted = $kinds;
                sort($sorted);
                $shipped[$from][$to] = $sorted;
            }
        }

        $this->assertSame($this->sortDeep($spec), $this->sortDeep($shipped),
            'UserLifecycleService::TRANSITIONS drifted from spec.md §2 (pairs or actor kinds).');
    }

    public function test_yaml_transitions_match_spec_table(): void
    {
        $yaml = file_get_contents($this->declarationDir.'/slice.yaml');
        preg_match_all('/\{ name: \w+, from: (\[[^\]]*\]|\w+), to: (\w+)/', $yaml, $m, PREG_SET_ORDER);

        $pairs = [];
        foreach ($m as $row) {
            $froms = str_starts_with($row[1], '[')
                ? array_map('trim', explode(',', trim($row[1], '[]')))
                : [$row[1]];
            foreach ($froms as $from) {
                $pairs[$from][] = $row[2];
            }
        }

        $specPairs = [];
        foreach ($this->specTransitions() as $from => $tos) {
            if ($from === '—') {
                continue;
            }
            foreach ($tos as $to => $_) {
                $specPairs[$from][] = $to;
            }
        }

        $this->assertSame($this->sortDeep($specPairs), $this->sortDeep($pairs),
            'slice.yaml lifecycle transitions drifted from spec.md §2.');
    }

    private function sortDeep(array $input): array
    {
        if (array_is_list($input)) {
            sort($input);

            return $input;
        }
        ksort($input);
        foreach ($input as &$value) {
            if (is_array($value)) {
                $value = $this->sortDeep($value);
            }
        }

        return $input;
    }
}

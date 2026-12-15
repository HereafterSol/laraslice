<?php

/**
 * ExportBridge — the Export profile of the LaraSlice
 * conformance bridge: a faithful PHP port of run_export in
 * the standard's reference runtime (reference_runtime.py).
 * P-EXPORT: visibility-bounded, erasure-bound, audited
 * export with a completeness manifest. The X5 checksum is
 * SHA-256 over the exported row forms in row-id order, each
 * encoded as canonical JSON (sorted keys, no insignificant
 * whitespace — BridgeCommon::pyDumps), joined by a single LF.
 */

declare(strict_types=1);

namespace LaraSlice\Bridge;

use stdClass;

final class ExportBridge
{
    /** @var array<string, mixed> */
    private array $world;

    private $persist;

    public function run(array $vector, stdClass $vectorObj, callable $persist): array
    {
        $this->persist = $persist;
        $given = $vector['given'] ?? [];
        $clock = new BridgeClock(is_array($given) ? $given : []);
        $shapes = $given['declared_shapes'] ?? [];
        $posture = $given['held_posture'] ?? 'flagged';
        $actors = $given['actors'] ?? [];
        $rows = [];
        foreach (($given['rows'] ?? []) as $row) {
            $rows[$row['id']] = $row;
        }
        $this->world = ['rows' => $rows, 'audit' => [], 'exports' => []];
        $this->world = ($this->persist)($this->world);

        $result = [];
        $firstError = null;

        foreach (($given['steps'] ?? []) as $step) {
            $clock->step($step);
            $op = $step['op'] ?? null;
            if ($op !== 'export') {
                throw new \RuntimeException('unsupported export step: '.json_encode($step));
            }
            $actorId = $step['actor'];
            $subject = $step['subject'];
            $shape = $step['shape'];
            if (! in_array($shape, $shapes, true)) {
                $err = BridgeCommon::validation('export.undeclared_shape', 'That export shape is not declared.');
                if ($firstError === null) {
                    $firstError = $err;
                }
                $this->world['audit'][] = [
                    'action' => 'export.refused',
                    'actor' => 'principal:'.$actorId,
                    'subject' => $subject,
                    'reason' => 'validation',
                ];
                $this->world['exports'][] = ['error' => $err, 'refused' => true];
                $this->world = ($this->persist)($this->world);

                continue;
            }
            $outRows = [];
            $counts = [];
            $withheldHeld = 0;
            $heldHandled = 0;
            $sortedIds = array_keys($this->world['rows']);
            // Python sorts homogeneous ids in their own
            // order: numbers numerically, strings
            // lexicographically (PHP's SORT_REGULAR would
            // compare numeric strings as numbers).
            sort($sortedIds, is_string($sortedIds[0] ?? null) ? SORT_STRING : SORT_REGULAR);
            foreach ($sortedIds as $rid) {
                $row = $this->world['rows'][$rid];
                if (($row['owner'] ?? null) !== $subject) {
                    continue;
                }
                if (($row['erased'] ?? null) === 'purged') {
                    continue;
                }
                if (! $this->readable($actors, $actorId, $row)) {
                    continue;
                }
                if (! empty($row['held'])) {
                    $heldHandled++;
                }
                if (! empty($row['held']) && $posture === 'withheld') {
                    $withheldHeld++;

                    continue;
                }
                if (($row['erased'] ?? null) === 'anonymised') {
                    $form = ['anonymised' => true, 'id' => $rid, 'model' => $row['model']];
                } else {
                    $form = ['id' => $rid, 'model' => $row['model']];
                }
                if (! empty($row['held'])) {
                    $form['held'] = true;
                }
                $outRows[] = $form;
                $counts[$row['model']] = ($counts[$row['model']] ?? 0) + 1;
            }
            $canonical = implode("\n", array_map(fn ($r) => BridgeCommon::pyDumps($r), $outRows));
            $checksum = hash('sha256', $canonical);
            $manifest = [
                'counts' => $counts === [] ? new JObj([]) : $counts,
                'held_handled' => $heldHandled,
                'partial' => false,
                'shape' => $shape,
                'subject' => $subject,
                'total' => count($outRows),
                'withheld_held' => $withheldHeld,
                'checksum' => $checksum,
            ];
            $this->world['audit'][] = [
                'action' => 'export.completed',
                'actor' => 'principal:'.$actorId,
                'subject' => $subject,
                'total' => count($outRows),
            ];
            $this->world['exports'][] = ['manifest' => $manifest, 'rows' => $outRows];
            $this->world = ($this->persist)($this->world);
        }

        $result['exports'] = $this->world['exports'];
        $result['audit'] = $this->world['audit'];
        if ($firstError !== null) {
            $result['error'] = $firstError;
        }

        return $result;
    }

    private function readable(array $actors, $actorId, array $row): bool
    {
        if (($row['owner'] ?? null) === $actorId) {
            return true;
        }
        $actor = $actors[$actorId] ?? [];
        $cross = is_array($actor) ? ($actor['cross_scopes'] ?? []) : [];

        return in_array($row['scope'] ?? null, $cross, true);
    }
}

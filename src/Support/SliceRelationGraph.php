<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Str;
use LaraSlice\Core\Discovery\SliceManager;

/**
 * Slice Relation Graph & Impact Analyzer (Phase 2 Item 2).
 *
 * Traces declared relations (`belongsTo`, `hasMany`, `hasOne`, `belongsToMany`,
 * `composition.depends_on`, foreign-key fields, and Plan journeys) across all
 * discovered slices to answer "what breaks if I change this slice?".
 */
final class SliceRelationGraph
{
    /**
     * Build the full directed relation graph across discovered slices.
     *
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    public static function build(?SliceManager $manager = null): array
    {
        $manager ??= app(SliceManager::class);
        $slices = $manager->discoveredSlices();

        $byHandle = [];
        $byTable = [];
        $nodes = [];

        foreach ($slices as $slice) {
            $raw = (array) ($slice->raw ?? []);
            $name = (string) $slice->name;
            $handle = strtolower((string) ($raw['handle'] ?? $name));
            $table = $slice->primaryTable() ?: Str::plural(Str::snake($name));

            $node = [
                'name' => $name,
                'handle' => $handle,
                'domain' => (string) ($raw['domain'] ?? $raw['module'] ?? 'General'),
                'table' => $table,
                'version' => (string) ($raw['version'] ?? '1.0.0'),
                'path' => (string) $slice->path,
            ];
            $nodes[] = $node;

            $byHandle[$handle] = $name;
            $byHandle[strtolower($name)] = $name;
            $byHandle[strtolower(Str::singular($name))] = $name;
            $byTable[strtolower($table)] = $name;
            $byTable[strtolower(Str::singular($table))] = $name;
        }

        $edges = [];
        $seen = [];
        $addEdge = static function (string $from, string $to, string $kind, string $via) use (&$edges, &$seen): void {
            if ($from === '' || $to === '' || strcasecmp($from, $to) === 0) {
                return;
            }
            $key = strtolower($from.'->'.$to.'|'.$kind.'|'.$via);
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $edges[] = [
                'from' => $from,
                'to' => $to,
                'kind' => $kind,
                'via' => $via,
            ];
        };

        $resolveTarget = static function (string $candidate) use ($byHandle, $byTable): string {
            $norm = strtolower(trim($candidate));
            if ($norm === '') {
                return '';
            }
            if (isset($byHandle[$norm])) {
                return $byHandle[$norm];
            }
            if (isset($byTable[$norm])) {
                return $byTable[$norm];
            }
            $singular = strtolower(Str::singular($norm));
            if (isset($byHandle[$singular])) {
                return $byHandle[$singular];
            }
            if (isset($byTable[$singular])) {
                return $byTable[$singular];
            }

            return '';
        };

        foreach ($slices as $slice) {
            $raw = (array) ($slice->raw ?? []);
            $source = (string) $slice->name;

            // 1. composition.depends_on declarations
            foreach ((array) ($raw['composition']['depends_on'] ?? []) as $dep) {
                $targetRaw = is_array($dep) ? (string) ($dep['slice'] ?? '') : (string) $dep;
                $target = $resolveTarget($targetRaw);
                if ($target !== '') {
                    $addEdge($source, $target, 'depends_on', 'composition.depends_on');
                }
            }

            // 2. Top-level & model relations
            $relationLists = [(array) ($raw['relations'] ?? [])];
            foreach ((array) ($raw['models'] ?? []) as $model) {
                if (is_array($model) && ! empty($model['relations'])) {
                    $relationLists[] = (array) $model['relations'];
                }
            }
            foreach ($relationLists as $relList) {
                foreach ($relList as $rel) {
                    if (! is_array($rel)) {
                        continue;
                    }
                    $relType = (string) ($rel['type'] ?? $rel['kind'] ?? 'relation');
                    $targetRaw = (string) ($rel['related'] ?? $rel['model'] ?? $rel['target'] ?? $rel['slice'] ?? $rel['name'] ?? '');
                    $target = $resolveTarget($targetRaw);
                    if ($target === '' && ! empty($rel['foreign_key'])) {
                        $fkBase = preg_replace('/_id$/', '', (string) $rel['foreign_key']);
                        $target = $resolveTarget((string) $fkBase);
                    }
                    if ($target !== '') {
                        $addEdge($source, $target, $relType, (string) ($rel['name'] ?? $rel['foreign_key'] ?? $target));
                    }
                }
            }

            // 3. Field-level foreign_id / relation pointers
            $fieldLists = [(array) ($raw['fields'] ?? [])];
            foreach ((array) ($raw['models'] ?? []) as $model) {
                if (is_array($model) && ! empty($model['fields'])) {
                    $fieldLists[] = (array) $model['fields'];
                }
            }
            foreach ($fieldLists as $fields) {
                foreach ($fields as $key => $field) {
                    if (! is_array($field)) {
                        continue;
                    }
                    $handle = (string) ($field['handle'] ?? $field['name'] ?? $key);
                    $relTarget = (string) ($field['relation'] ?? $field['references'] ?? '');
                    if ($relTarget === '' && (($field['type'] ?? '') === 'foreign_id' || str_ends_with($handle, '_id'))) {
                        $relTarget = preg_replace('/_id$/', '', $handle) ?? '';
                    }
                    $target = $resolveTarget($relTarget);
                    if ($target !== '') {
                        $addEdge($source, $target, 'foreign_key', $handle);
                    }
                }
            }
        }

        usort($edges, fn ($a, $b) => strcmp($a['from'].$a['to'], $b['from'].$b['to']));

        return ['nodes' => $nodes, 'edges' => $edges];
    }

    /**
     * Impact analysis for changing or removing `$sliceName`: what depends on it,
     * what it depends on, and which planned user journeys reference it.
     *
     * @return array<string, mixed>
     */
    public static function impactFor(string $sliceName, ?SliceManager $manager = null, ?array $mind = null): array
    {
        $graph = self::build($manager);
        $target = self::resolveCanonicalName($sliceName, $graph['nodes']);

        $inbound = [];
        $outbound = [];
        foreach ($graph['edges'] as $edge) {
            if (strcasecmp($edge['to'], $target) === 0) {
                $inbound[] = $edge;
            }
            if (strcasecmp($edge['from'], $target) === 0) {
                $outbound[] = $edge;
            }
        }

        $mind ??= SystemMind::load() ?? [];
        $affectedJourneys = [];
        $needle = strtolower($target);
        $singular = strtolower(Str::singular($target));
        foreach ((array) ($mind['journeys'] ?? []) as $j) {
            if (! is_array($j)) {
                continue;
            }
            $haystack = strtolower(
                (string) ($j['name'] ?? '').' '.implode(' ', (array) ($j['steps'] ?? [])).' '.(string) ($j['outcome'] ?? '')
            );
            if ($needle !== '' && (str_contains($haystack, $needle) || ($singular !== '' && str_contains($haystack, $singular)))) {
                $affectedJourneys[] = [
                    'id' => $j['id'] ?? null,
                    'name' => (string) ($j['name'] ?? ''),
                    'actor' => (string) ($j['actor'] ?? ''),
                ];
            }
        }

        $inboundSlices = array_values(array_unique(array_map(fn ($e) => $e['from'], $inbound)));
        $outboundSlices = array_values(array_unique(array_map(fn ($e) => $e['to'], $outbound)));

        return [
            'slice' => $target,
            'inbound_dependents' => $inbound,
            'outbound_dependencies' => $outbound,
            'affected_slices' => $inboundSlices,
            'depends_on_slices' => $outboundSlices,
            'affected_journeys' => $affectedJourneys,
            'breaking_risk' => count($inbound) > 0 || count($affectedJourneys) > 0 ? 'high' : 'low',
            'summary' => sprintf(
                '%s is referenced by %d slice(s), depends on %d slice(s), and appears in %d planned journey(s).',
                $target,
                count($inboundSlices),
                count($outboundSlices),
                count($affectedJourneys)
            ),
        ];
    }

    private static function resolveCanonicalName(string $candidate, array $nodes): string
    {
        $needle = strtolower(trim($candidate));
        foreach ($nodes as $n) {
            if (strtolower($n['name']) === $needle || strtolower($n['handle']) === $needle) {
                return (string) $n['name'];
            }
        }

        return $candidate;
    }
}

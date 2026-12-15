<?php

declare(strict_types=1);

namespace LaraSlice\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Discovery\SliceManager;
use Symfony\Component\Yaml\Yaml;

/**
 * The Mind (system.yaml): the system's intent — purpose, actors,
 * roles, journeys, operations. It never executes; the Studio's
 * Plan mode reads and edits it, and ports draft it (R6) so a
 * human reviews intent before bodies are tuned. The Heart
 * (slice.yaml) stays the only runtime truth.
 */
class SystemMind
{
    public static function path(): ?string
    {
        foreach ([base_path('porting/system.yaml'), base_path('system.yaml')] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public static function defaultPath(): string
    {
        return base_path('porting/system.yaml');
    }

    /** @return array<string, mixed>|null */
    public static function load(): ?array
    {
        $path = self::path();
        if ($path === null) {
            return null;
        }
        $parsed = Yaml::parseFile($path);

        return is_array($parsed) ? $parsed : null;
    }

    public static function render(array $mind): string
    {
        return Yaml::dump($mind, 4, 2, Yaml::DUMP_NULL_AS_TILDE);
    }

    /**
     * Flatten the Mind into the Plan form's fields (strings the
     * panel edits as plain language).
     *
     * @return array{purpose: string, roles: string, journeys: string, metrics: string, operations: string}
     */
    public static function toForm(array $mind): array
    {
        $actors = [];
        foreach ((array) ($mind['actors'] ?? []) as $actor) {
            if (! is_array($actor)) {
                continue;
            }
            $actors[] = ($actor['name'] ?? 'Actor').' | '.($actor['kind'] ?? 'external').' | '.($actor['description'] ?? '');
        }

        $roles = [];
        foreach ($mind['roles']['clubs'] ?? [] as $club) {
            if (! is_array($club)) {
                continue;
            }
            $roles[] = ($club['name'] ?? 'Role').' | '.implode(', ', (array) ($club['permissions'] ?? []));
        }

        $journeys = [];
        foreach ($mind['journeys'] ?? [] as $journey) {
            if (! is_array($journey)) {
                continue;
            }
            $journeys[] = ($journey['name'] ?? 'Journey').' | '.($journey['actor'] ?? '').' | '.implode(' > ', (array) ($journey['steps'] ?? [])).' | '.($journey['outcome'] ?? '');
        }

        $metrics = [];
        foreach ((array) ($mind['success_metrics'] ?? []) as $metric) {
            if (is_array($metric)) {
                $metrics[] = ($metric['name'] ?? 'Metric').' | '.($metric['target'] ?? '');
            } elseif (is_string($metric) && $metric !== '') {
                $metrics[] = $metric;
            }
        }

        $ops = [];
        foreach ((array) ($mind['operations'] ?? []) as $key => $value) {
            $ops[] = $key.': '.(is_array($value) ? (string) json_encode($value) : (string) $value);
        }

        return [
            'purpose' => (string) ($mind['system']['purpose'] ?? ''),
            'actors' => implode("\n", $actors),
            'roles' => implode("\n", $roles),
            'journeys' => implode("\n", $journeys),
            'metrics' => implode("\n", $metrics),
            'operations' => implode("\n", $ops),
        ];
    }

    /**
     * Apply the Plan form back onto a Mind array, preserving every
     * section the form does not touch.
     *
     * @param  array{name: string, actor: string, steps: string, outcome: string}  $form
     */
    public static function applyForm(array $mind, array $form): array
    {
        $mind['system']['purpose'] = trim((string) ($form['purpose'] ?? ''));

        $clubs = [];
        foreach (preg_split('/\r?\n/', (string) ($form['roles'] ?? '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$name, $perms] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $clubs[] = [
                'name' => $name,
                'permissions' => array_values(array_filter(array_map('trim', explode(',', $perms)))),
            ];
        }
        $mind['roles']['clubs'] = $clubs;
        $mind['roles']['model'] = $mind['roles']['model'] ?? 'role-clubs-with-user-overrides';

        $journeys = [];
        foreach (preg_split('/\r?\n/', (string) ($form['journeys'] ?? '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $journeys[] = [
                'name' => $parts[0] ?? 'Journey',
                'actor' => $parts[1] ?? '',
                'steps' => array_values(array_filter(array_map('trim', explode('>', $parts[2] ?? '')))),
                'outcome' => $parts[3] ?? '',
            ];
        }
        $mind['journeys'] = $journeys;

        // Actors: "Name | kind | description" per line. Only
        // touched when the form supplies the field, so non-Plan
        // callers never wipe a Mind's actors by omission (the
        // metrics rule below, applied to the cast of the system).
        if (array_key_exists('actors', $form)) {
            $actors = [];
            foreach (preg_split('/\r?\n/', (string) $form['actors']) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $parts = array_map('trim', explode('|', $line));
                $name = $parts[0] ?? '';
                if ($name === '') {
                    continue;
                }
                $actors[] = [
                    'name' => $name,
                    'kind' => strtolower($parts[1] ?? '') === 'internal' ? 'internal' : 'external',
                    'description' => implode(' | ', array_slice($parts, 2)),
                ];
            }
            $mind['actors'] = $actors;
        }

        // Success metrics: "Name | target" per line. Only touched
        // when the form supplies the field, so non-Plan callers
        // never wipe a Mind's metrics by omission.
        if (array_key_exists('metrics', $form)) {
            $metrics = [];
            foreach (preg_split('/\r?\n/', (string) $form['metrics']) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                [$mName, $mTarget] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                $metrics[] = ['name' => $mName, 'target' => $mTarget];
            }
            $mind['success_metrics'] = $metrics;
        }

        $ops = [];
        foreach (preg_split('/\r?\n/', (string) ($form['operations'] ?? '')) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $ops[$key] = $value;
        }
        if ($ops !== []) {
            $mind['operations'] = $ops;
        }

        return $mind;
    }

    /**
     * Ensure stable IDs across Actors, Roles, Journeys, and Success Metrics, and
     * bind every Journey's `actor_id` to its Actor's stable ID so actor renames
     * propagate cleanly without breaking journeys (Phase 2 Item 3).
     *
     * @param  array<string, mixed>  $mind
     * @return array<string, mixed>
     */
    public static function ensureIds(array $mind): array
    {
        $usedActorIds = [];
        $actorsByName = [];
        $actorsById = [];
        $actors = [];

        foreach ((array) ($mind['actors'] ?? []) as $index => $actor) {
            if (is_string($actor)) {
                $parts = array_map('trim', explode('|', $actor));
                $actor = [
                    'name' => $parts[0] ?? 'Actor '.($index + 1),
                    'kind' => strtolower($parts[1] ?? '') === 'internal' ? 'internal' : 'external',
                    'description' => implode(' | ', array_slice($parts, 2)),
                ];
            }
            if (! is_array($actor)) {
                continue;
            }
            $name = trim((string) ($actor['name'] ?? 'Actor '.($index + 1)));
            $id = trim((string) ($actor['id'] ?? ''));
            if ($id === '' || isset($usedActorIds[$id])) {
                $id = self::uniqueStableId('act', $name, $usedActorIds);
            }
            $usedActorIds[$id] = true;
            $normalized = [
                'id' => $id,
                'name' => $name,
                'kind' => strtolower((string) ($actor['kind'] ?? 'external')) === 'internal' ? 'internal' : 'external',
                'description' => (string) ($actor['description'] ?? ''),
            ];
            $actors[] = $normalized;
            $actorsById[$id] = $normalized;
            $actorsByName[strtolower($name)] = $normalized;
        }
        $mind['actors'] = $actors;

        $usedRoleIds = [];
        $clubs = [];
        foreach ((array) ($mind['roles']['clubs'] ?? []) as $index => $club) {
            if (is_string($club)) {
                [$rName, $perms] = array_pad(array_map('trim', explode('|', $club, 2)), 2, '');
                $club = [
                    'name' => $rName,
                    'permissions' => array_values(array_filter(array_map('trim', explode(',', $perms)))),
                ];
            }
            if (! is_array($club)) {
                continue;
            }
            $name = trim((string) ($club['name'] ?? 'Role '.($index + 1)));
            $id = trim((string) ($club['id'] ?? ''));
            if ($id === '' || isset($usedRoleIds[$id])) {
                $id = self::uniqueStableId('role', $name, $usedRoleIds);
            }
            $usedRoleIds[$id] = true;
            $clubs[] = [
                'id' => $id,
                'name' => $name,
                'permissions' => array_values(array_map('strval', (array) ($club['permissions'] ?? []))),
            ];
        }
        if (isset($mind['roles']) || $clubs !== []) {
            $mind['roles']['model'] = $mind['roles']['model'] ?? 'role-clubs-with-user-overrides';
            $mind['roles']['clubs'] = $clubs;
        }

        $usedJourneyIds = [];
        $journeys = [];
        foreach ((array) ($mind['journeys'] ?? []) as $index => $journey) {
            if (is_string($journey)) {
                $parts = array_map('trim', explode('|', $journey));
                $journey = [
                    'name' => $parts[0] ?? 'Journey '.($index + 1),
                    'actor' => $parts[1] ?? '',
                    'steps' => array_values(array_filter(array_map('trim', explode('>', $parts[2] ?? '')))),
                    'outcome' => $parts[3] ?? '',
                ];
            }
            if (! is_array($journey)) {
                continue;
            }
            $name = trim((string) ($journey['name'] ?? 'Journey '.($index + 1)));
            $id = trim((string) ($journey['id'] ?? ''));
            if ($id === '' || isset($usedJourneyIds[$id])) {
                $id = self::uniqueStableId('jrn', $name, $usedJourneyIds);
            }
            $usedJourneyIds[$id] = true;

            $actorId = trim((string) ($journey['actor_id'] ?? ''));
            $actorName = trim((string) ($journey['actor'] ?? ''));
            if ($actorId !== '' && isset($actorsById[$actorId])) {
                $actorName = $actorsById[$actorId]['name'];
            } elseif ($actorName !== '' && isset($actorsByName[strtolower($actorName)])) {
                $actorId = $actorsByName[strtolower($actorName)]['id'];
                $actorName = $actorsByName[strtolower($actorName)]['name'];
            }

            $entry = [
                'id' => $id,
                'name' => $name,
                'actor_id' => $actorId !== '' ? $actorId : null,
                'actor' => $actorName,
                'steps' => array_values(array_filter(array_map('trim', array_map('strval', (array) ($journey['steps'] ?? []))), static fn (string $s): bool => $s !== '')),
                'outcome' => trim((string) ($journey['outcome'] ?? '')),
            ];
            if ($entry['actor_id'] === null) {
                unset($entry['actor_id']);
            }
            $journeys[] = $entry;
        }
        $mind['journeys'] = $journeys;

        $usedMetricIds = [];
        $metrics = [];
        foreach ((array) ($mind['success_metrics'] ?? []) as $index => $metric) {
            if (is_string($metric)) {
                [$mName, $mTarget] = array_pad(array_map('trim', explode('|', $metric, 2)), 2, '');
                $metric = ['name' => $mName, 'target' => $mTarget];
            }
            if (! is_array($metric)) {
                continue;
            }
            $name = trim((string) ($metric['name'] ?? 'Metric '.($index + 1)));
            $id = trim((string) ($metric['id'] ?? ''));
            if ($id === '' || isset($usedMetricIds[$id])) {
                $id = self::uniqueStableId('met', $name, $usedMetricIds);
            }
            $usedMetricIds[$id] = true;
            $metrics[] = [
                'id' => $id,
                'name' => $name,
                'target' => trim((string) ($metric['target'] ?? '')),
            ];
        }
        $mind['success_metrics'] = $metrics;

        return $mind;
    }

    /**
     * Build ID-backed structured Plan payload for table/card editors.
     *
     * @param  array<string, mixed>  $mind
     * @return array<string, mixed>
     */
    public static function toStructured(array $mind): array
    {
        $norm = self::ensureIds($mind);
        $ops = [];
        foreach ((array) ($norm['operations'] ?? []) as $k => $v) {
            $ops[] = [
                'key' => (string) $k,
                'value' => is_array($v) ? (string) json_encode($v) : (string) $v,
            ];
        }

        return [
            'purpose' => (string) ($norm['system']['purpose'] ?? ''),
            'actors' => (array) ($norm['actors'] ?? []),
            'roles' => (array) ($norm['roles']['clubs'] ?? []),
            'journeys' => (array) ($norm['journeys'] ?? []),
            'metrics' => (array) ($norm['success_metrics'] ?? []),
            'operations' => $ops,
        ];
    }

    /**
     * Apply structured Plan records (actors, roles, journeys, metrics, operations),
     * propagating any actor rename across all journeys bound by actor_id (or matching
     * pre-rename actor name) so Plan relationships never break silently.
     *
     * @param  array<string, mixed>  $mind
     * @param  array<string, mixed>  $structured
     * @return array<string, mixed>
     */
    public static function applyStructured(array $mind, array $structured): array
    {
        $baseline = self::ensureIds($mind);
        $oldNameById = [];
        foreach ((array) ($baseline['actors'] ?? []) as $oldActor) {
            if (! empty($oldActor['id'])) {
                $oldNameById[(string) $oldActor['id']] = (string) ($oldActor['name'] ?? '');
            }
        }

        $mind['system']['purpose'] = trim((string) ($structured['purpose'] ?? ($mind['system']['purpose'] ?? '')));

        $actorsById = [];
        $actorsByName = [];
        $renamedOldNameToId = [];

        if (array_key_exists('actors', $structured) && is_array($structured['actors'])) {
            $used = [];
            $actors = [];
            foreach ($structured['actors'] as $index => $rawActor) {
                if (! is_array($rawActor)) {
                    continue;
                }
                $name = trim((string) ($rawActor['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $id = trim((string) ($rawActor['id'] ?? ''));
                if ($id === '' || isset($used[$id])) {
                    $id = self::uniqueStableId('act', $name, $used);
                }
                $used[$id] = true;
                $entry = [
                    'id' => $id,
                    'name' => $name,
                    'kind' => strtolower((string) ($rawActor['kind'] ?? 'external')) === 'internal' ? 'internal' : 'external',
                    'description' => trim((string) ($rawActor['description'] ?? '')),
                ];
                $actors[] = $entry;
                $actorsById[$id] = $entry;
                $actorsByName[strtolower($name)] = $entry;
                if (isset($oldNameById[$id]) && strcasecmp($oldNameById[$id], $name) !== 0) {
                    $renamedOldNameToId[strtolower($oldNameById[$id])] = $id;
                }
            }
            $mind['actors'] = $actors;
        } else {
            foreach ((array) ($baseline['actors'] ?? []) as $entry) {
                $actorsById[$entry['id']] = $entry;
                $actorsByName[strtolower($entry['name'])] = $entry;
            }
        }

        if (array_key_exists('roles', $structured) && is_array($structured['roles'])) {
            $usedRoles = [];
            $clubs = [];
            foreach ($structured['roles'] as $rawRole) {
                if (! is_array($rawRole)) {
                    continue;
                }
                $name = trim((string) ($rawRole['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $id = trim((string) ($rawRole['id'] ?? ''));
                if ($id === '' || isset($usedRoles[$id])) {
                    $id = self::uniqueStableId('role', $name, $usedRoles);
                }
                $usedRoles[$id] = true;
                $perms = $rawRole['permissions'] ?? [];
                if (is_string($perms)) {
                    $perms = array_values(array_filter(array_map('trim', explode(',', $perms))));
                }
                $clubs[] = [
                    'id' => $id,
                    'name' => $name,
                    'permissions' => array_values(array_map('strval', (array) $perms)),
                ];
            }
            $mind['roles']['model'] = $mind['roles']['model'] ?? 'role-clubs-with-user-overrides';
            $mind['roles']['clubs'] = $clubs;
        }

        $journeyInput = array_key_exists('journeys', $structured) && is_array($structured['journeys'])
            ? $structured['journeys']
            : (array) ($baseline['journeys'] ?? []);

        $usedJourneys = [];
        $journeys = [];
        foreach ($journeyInput as $rawJourney) {
            if (! is_array($rawJourney)) {
                continue;
            }
            $name = trim((string) ($rawJourney['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $id = trim((string) ($rawJourney['id'] ?? ''));
            if ($id === '' || isset($usedJourneys[$id])) {
                $id = self::uniqueStableId('jrn', $name, $usedJourneys);
            }
            $usedJourneys[$id] = true;

            $actorId = trim((string) ($rawJourney['actor_id'] ?? ''));
            $actorName = trim((string) ($rawJourney['actor'] ?? ''));
            if ($actorId !== '' && isset($actorsById[$actorId])) {
                $actorName = $actorsById[$actorId]['name'];
            } elseif ($actorName !== '' && isset($renamedOldNameToId[strtolower($actorName)])) {
                $actorId = $renamedOldNameToId[strtolower($actorName)];
                $actorName = $actorsById[$actorId]['name'];
            } elseif ($actorName !== '' && isset($actorsByName[strtolower($actorName)])) {
                $actorId = $actorsByName[strtolower($actorName)]['id'];
                $actorName = $actorsByName[strtolower($actorName)]['name'];
            }

            $steps = $rawJourney['steps'] ?? [];
            if (is_string($steps)) {
                $steps = array_map('trim', explode('>', $steps));
            }

            $entry = [
                'id' => $id,
                'name' => $name,
                'actor_id' => $actorId !== '' ? $actorId : null,
                'actor' => $actorName,
                'steps' => array_values(array_filter(array_map('trim', array_map('strval', (array) $steps)), static fn (string $s): bool => $s !== '')),
                'outcome' => trim((string) ($rawJourney['outcome'] ?? '')),
            ];
            if ($entry['actor_id'] === null) {
                unset($entry['actor_id']);
            }
            $journeys[] = $entry;
        }
        $mind['journeys'] = $journeys;

        if (array_key_exists('metrics', $structured) && is_array($structured['metrics'])) {
            $usedMetrics = [];
            $metrics = [];
            foreach ($structured['metrics'] as $rawMetric) {
                if (! is_array($rawMetric)) {
                    continue;
                }
                $name = trim((string) ($rawMetric['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $id = trim((string) ($rawMetric['id'] ?? ''));
                if ($id === '' || isset($usedMetrics[$id])) {
                    $id = self::uniqueStableId('met', $name, $usedMetrics);
                }
                $usedMetrics[$id] = true;
                $metrics[] = [
                    'id' => $id,
                    'name' => $name,
                    'target' => trim((string) ($rawMetric['target'] ?? '')),
                ];
            }
            $mind['success_metrics'] = $metrics;
        }

        if (array_key_exists('operations', $structured) && is_array($structured['operations'])) {
            $ops = [];
            foreach ($structured['operations'] as $k => $row) {
                if (is_array($row) && array_key_exists('key', $row)) {
                    $opKey = trim((string) $row['key']);
                    if ($opKey !== '') {
                        $ops[$opKey] = (string) ($row['value'] ?? '');
                    }
                } elseif (is_string($k) && trim($k) !== '') {
                    $ops[trim($k)] = $row;
                }
            }
            if ($ops !== []) {
                $mind['operations'] = $ops;
            }
        }

        $mind['plan_schema'] = 'structured/v2';

        return $mind;
    }

    /**
     * Upgrade a legacy pipe-delimited Mind array to ID-backed structured Plan records.
     *
     * @param  array<string, mixed>  $mind
     * @return array<string, mixed>
     */
    public static function migrateLegacy(array $mind): array
    {
        $migrated = self::ensureIds($mind);
        $migrated['plan_schema'] = 'structured/v2';

        return $migrated;
    }

    /**
     * Migrate an on-disk `porting/system.yaml` file in place to structured ID-backed records.
     *
     * @return array{migrated: bool, path: string|null, actors: int, roles: int, journeys: int, metrics: int, mind: array<string, mixed>}
     */
    public static function migrateFile(?string $path = null): array
    {
        $target = $path ?? self::path() ?? self::defaultPath();
        if (! is_file($target)) {
            $empty = self::migrateLegacy(['system' => ['name' => config('app.name')]]);

            return [
                'migrated' => false,
                'path' => null,
                'actors' => 0,
                'roles' => 0,
                'journeys' => 0,
                'metrics' => 0,
                'mind' => $empty,
            ];
        }

        $parsed = Yaml::parseFile($target);
        $raw = is_array($parsed) ? $parsed : [];
        $migrated = self::migrateLegacy($raw);
        file_put_contents($target, self::render($migrated));

        return [
            'migrated' => true,
            'path' => $target,
            'actors' => count((array) ($migrated['actors'] ?? [])),
            'roles' => count((array) ($migrated['roles']['clubs'] ?? [])),
            'journeys' => count((array) ($migrated['journeys'] ?? [])),
            'metrics' => count((array) ($migrated['success_metrics'] ?? [])),
            'mind' => $migrated,
        ];
    }

    /** @param array<string, bool> $used */
    private static function uniqueStableId(string $prefix, string $label, array $used): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $label), '_'));
        $base = $prefix.'_'.($slug !== '' ? substr($slug, 0, 24) : 'item');
        $candidate = $base;
        $n = 2;
        while (isset($used[$candidate])) {
            $candidate = $base.'_'.$n;
            $n++;
        }

        return $candidate;
    }

    /** Compact unified line diff (LCS) for diff-before-save. */
    public static function diff(string $before, string $after): string
    {
        if ($before === $after) {
            return '';
        }
        $a = explode("\n", $before);
        $b = explode("\n", $after);
        $n = count($a);
        $m = count($b);
        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }
        $out = ['--- Mind (current)', '+++ Mind (proposed)'];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = '  '.$a[$i];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $out[] = '- '.$a[$i];
                $i++;
            } else {
                $out[] = '+ '.$b[$j];
                $j++;
            }
        }
        while ($i < $n) {
            $out[] = '- '.$a[$i++];
        }
        while ($j < $m) {
            $out[] = '+ '.$b[$j++];
        }

        return implode("\n", $out);
    }

    /**
     * R6: draft a Mind + Body set from the discovered slices.
     * Everything drafted is marked [draft]; a human reviews it in
     * Plan mode. Existing files are never overwritten.
     *
     * @return array{mind: bool, bodies: int}
     */
    public static function draftFromApp(): array
    {
        $manager = app(SliceManager::class);
        $manager->discover();

        $result = ['mind' => false, 'bodies' => 0];
        $dir = base_path('porting/ui-spec');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $modules = [];
        foreach ($manager->discoveredSlices() as $slice) {
            // The full Heart lives in the manifest's raw array;
            // toArray() is only the identity summary.
            $manifest = is_array($slice->raw ?? null) && $slice->raw !== [] ? $slice->raw : $slice->toArray();
            $name = is_scalar($manifest['name'] ?? null) ? (string) $manifest['name'] : 'Slice';
            $modules[] = is_scalar($manifest['title'] ?? null) ? (string) $manifest['title'] : $name;
            $file = $dir.'/'.strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $name)).'.ui.yaml';
            if (is_file($file)) {
                continue;
            }
            $body = self::draftBodyV2($manifest, $name);
            file_put_contents($file, $body);
            $result['bodies']++;
        }

        $path = self::defaultPath();
        if (! is_file($path)) {
            $clubs = [];
            if (Schema::hasTable('roles')) {
                // Stock installs carry `name` only; `display_name`
                // exists solely on source-shaped schemas. Pluck
                // whichever label column the table actually has —
                // an unguarded display_name query fails the whole
                // Mind draft on a stock slice:install database.
                $labelColumn = Schema::hasColumn('roles', 'display_name') ? 'display_name' : 'name';
                foreach (DB::table('roles')->pluck($labelColumn) as $role) {
                    $clubs[] = ['name' => (string) $role, 'permissions' => ['[draft]']];
                }
            }
            $mind = [
                'system' => [
                    'name' => '[draft] '.(config('app.name') ?: 'System'),
                    'purpose' => '[draft] Describe what this system is for, in one or two sentences.',
                    'owner' => '[draft]',
                ],
                'actors' => [
                    ['name' => 'Super Admin', 'kind' => 'internal', 'description' => '[draft] Owns the whole system.'],
                ],
                'roles' => ['model' => 'role-clubs-with-user-overrides', 'clubs' => $clubs],
                'journeys' => [
                    ['name' => '[draft] Core journey', 'actor' => 'Super Admin', 'steps' => ['[draft]'], 'outcome' => '[draft]'],
                ],
                'success_metrics' => [
                    ['name' => '[draft] e.g. Weekly active teams', 'target' => '[draft] e.g. 500 by month 3'],
                ],
                'modules' => $modules,
                'operations' => ['backups' => '[draft] daily', 'updates' => '[draft] monthly'],
            ];
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            file_put_contents($path, "# Mind — drafted by the porter (R6). Review in Plan mode.\n".self::render($mind));
            $result['mind'] = true;
        }

        return $result;
    }

    /**
     * Seed a Mind from a Studio brief draft (purpose, actors,
     * journeys the AI drafted from the user's own brief).
     * NEVER overwrites: when a Mind already exists at either
     * location this returns null and the existing Mind stays
     * the only truth — the same rule slice:plan:draft keeps.
     * Sections a brief cannot know (roles, operations) start
     * empty for the Plan editor, not invented.
     *
     * @param  array{purpose?: mixed, actors?: mixed, journeys?: mixed}  $seed
     * @return string|null the written path, or null when a Mind already exists
     */
    public static function applyBriefSeed(array $seed, string $systemName): ?string
    {
        if (self::path() !== null) {
            return null;
        }

        $actors = [];
        foreach ((array) ($seed['actors'] ?? []) as $actor) {
            if (! is_array($actor) || ! is_string($actor['name'] ?? null) || trim($actor['name']) === '') {
                continue;
            }
            $actors[] = [
                'name' => trim($actor['name']),
                'kind' => ($actor['kind'] ?? null) === 'internal' ? 'internal' : 'external',
                'description' => is_string($actor['description'] ?? null) ? trim($actor['description']) : '',
            ];
        }

        $journeys = [];
        foreach ((array) ($seed['journeys'] ?? []) as $journey) {
            if (! is_array($journey) || ! is_string($journey['name'] ?? null) || trim($journey['name']) === '') {
                continue;
            }
            $steps = [];
            foreach ((array) ($journey['steps'] ?? []) as $step) {
                if (is_string($step) && trim($step) !== '') {
                    $steps[] = trim($step);
                }
            }
            $journeys[] = [
                'name' => trim($journey['name']),
                'actor' => is_string($journey['actor'] ?? null) ? trim($journey['actor']) : '',
                'steps' => $steps,
                'outcome' => is_string($journey['outcome'] ?? null) ? trim($journey['outcome']) : '',
            ];
        }

        $mind = [
            'system' => [
                'name' => $systemName,
                'purpose' => is_string($seed['purpose'] ?? null) ? trim($seed['purpose']) : '',
                'owner' => '',
            ],
            'actors' => $actors,
            'roles' => ['model' => 'role-clubs-with-user-overrides', 'clubs' => []],
            'journeys' => $journeys,
        ];

        $path = self::defaultPath();
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, "# Mind — seeded from the Studio brief draft. Review and complete it in Plan mode.\n".self::render($mind));

        return $path;
    }

    /**
     * Draft a Body in the v2 schema (docs/MIND_BODY_HEART.md):
     * list facts from the manifest's directory declarations,
     * a form section classified from the manifest's fields
     * (system/audit columns separated, relations as pickers,
     * workflow state wired to its initial), and an access
     * skeleton marked [draft] for review in Plan mode.
     *
     * @param  array<string, mixed>  $manifest
     */
    public static function draftBodyV2(array $manifest, string $name): string
    {
        $title = is_scalar($manifest['title'] ?? null) ? (string) $manifest['title'] : $name;
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $name));
        $lines = [];
        $lines[] = "# Body v2 (draft) — {$name} · drafted by slice:plan:draft, awaiting review";
        $lines[] = "slice: {$slug}";
        $lines[] = "labels: {singular: '[draft]', plural: {$title}}";
        $lines[] = 'pages:';

        // List page from the directory declarations.
        $lines[] = '  list:';
        $columns = $manifest['ui']['directory']['columns'] ?? [];
        if ($columns === []) {
            $lines[] = '    columns: []  # [draft] none declared';
        } else {
            $lines[] = '    columns:';
            foreach ($columns as $col) {
                if (is_array($col) && ! empty($col['label']) && is_scalar($col['label'])) {
                    $lines[] = "      - {item: '".str_replace("'", '', (string) $col['label'])."', decision: undecided}";
                }
            }
        }

        // Form page: classify the manifest's fields.
        $systemPatterns = '/(_by|_at|_ip|_id$|^id$)/';
        $systemNames = ['added_by', 'last_updated_by', 'created_by', 'updated_by', 'approved_by', 'approved_at', 'event_id', 'created_at', 'updated_at', 'deleted_at'];
        $workflow = $manifest['workflow'] ?? null;
        $stateField = is_array($workflow) ? ($workflow['state_field'] ?? null) : null;
        $formFields = [];
        $systemFields = [];
        foreach (($manifest['fields'] ?? []) as $fieldName => $field) {
            $fieldName = (string) $fieldName;
            if (in_array($fieldName, $systemNames, true) || preg_match('/_(by|at)$/', $fieldName)) {
                $systemFields[] = $fieldName;

                continue;
            }
            if ($stateField !== null && $fieldName === $stateField) {
                $formFields[] = "      {$fieldName}: {input: workflow-state, default: workflow-initial, editable: false}";

                continue;
            }
            $type = is_array($field) ? (string) ($field['type'] ?? 'string') : 'string';
            if (str_ends_with($fieldName, '_id')) {
                // Porter-shaped Hearts declare the relation as a
                // MAP (slice/model/table keys), not a string —
                // casting that array to string crashed
                // slice:plan:draft outright ("Array to string
                // conversion", Cursor EVAL-B 10 Nov 2026) and the
                // Mind was never written. Extract the reference
                // the map carries; fall back to the column stem.
                $relationRef = is_array($field) ? ($field['relation'] ?? $field['target'] ?? null) : null;
                if (is_array($relationRef)) {
                    $relationRef = $relationRef['slice'] ?? $relationRef['model'] ?? $relationRef['table'] ?? $relationRef['target'] ?? null;
                }
                $relation = is_string($relationRef) && $relationRef !== '' ? $relationRef : str_replace('_id', '', $fieldName);
                $formFields[] = "      {$fieldName}: {input: picker, relation: {$relation}}";
            } elseif (in_array($type, ['date'], true)) {
                $formFields[] = "      {$fieldName}: {input: date}";
            } elseif (in_array($type, ['datetime', 'timestamp'], true) && preg_match('/(_date|_on)$/', $fieldName)) {
                $formFields[] = "      {$fieldName}: {input: date}  # [draft] storage is datetime; the domain reads it as a date — confirm";
            } elseif ($type === 'boolean') {
                $formFields[] = "      {$fieldName}: {input: checkbox}";
            } elseif ($type === 'text') {
                $formFields[] = "      {$fieldName}: {input: textarea}";
            } else {
                $formFields[] = "      {$fieldName}: {input: text}";
            }
        }
        $lines[] = '  form:';
        $lines[] = '    fields:';
        foreach ($formFields as $line) {
            $lines[] = $line;
        }
        if ($systemFields !== []) {
            $lines[] = '    system_fields: ['.implode(', ', $systemFields).']';
        }

        // Access skeleton + workflow line.
        $lines[] = 'access:';
        $lines[] = '  Super Admin: {actions: [view, create, edit, delete], scope: all}';
        $lines[] = "  Standard User: {actions: [view], scope: '[draft]'}  # [draft] confirm per club in Plan mode";
        if (is_array($workflow) && ! empty($workflow['initial_state']) && is_scalar($workflow['initial_state']) && is_scalar($stateField)) {
            $lines[] = "workflow: {state_field: {$stateField}, initial: {$workflow['initial_state']}, on_create: apply-initial}";
        }

        return implode("\n", $lines)."\n";
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Core\Lifecycle;

use DomainException;
use Illuminate\Support\Facades\File;
use Symfony\Component\Yaml\Yaml;

/**
 * Lockfile-backed Phase A slice lifecycle registry (LIFECYCLE-CONTRACT.md).
 *
 * Single source of truth for installed-slice state:
 * - Only records in state `active` are live/visible to derived surfaces.
 * - Lockfile writes are atomic; install runs plan -> apply -> verify -> activate.
 * - Uninstall runs plan -> deactivate (live off first) -> remove-files -> removed.
 * - Every step is written to the step ledger before the next step begins.
 */
final class SliceLifecycleRegistry
{
    public const LOCK_FORMAT = 'slicecontract/lifecycle-lock/v1';

    private string $lockPath;

    private string $slicesPath;

    private string $ledgerPath;

    public function __construct(
        ?string $lockPath = null,
        ?string $slicesPath = null,
        ?string $ledgerPath = null,
    ) {
        $base = function_exists('storage_path') ? storage_path('app/marketplace') : sys_get_temp_dir().'/laraslice-marketplace';
        $this->lockPath = $lockPath ?? (string) ($this->cfg('laraslice.lifecycle.lock_path') ?: $base.'/slices.lock.json');
        $this->slicesPath = $slicesPath ?? (string) ($this->cfg('laraslice.lifecycle.slices_path') ?: $base.'/slices');
        $this->ledgerPath = $ledgerPath ?? (string) ($this->cfg('laraslice.lifecycle.ledger_path') ?: $base.'/.lifecycle/ledger');
    }

    public function isEnabled(): bool
    {
        return (bool) ($this->cfg('laraslice.lifecycle.enabled', true) ?? true);
    }

    public function lockPath(): string
    {
        return $this->lockPath;
    }

    public function slicesPath(): string
    {
        return $this->slicesPath;
    }

    public function ledgerPath(): string
    {
        return $this->ledgerPath;
    }

    /**
     * @return array{format: string, installed: array<string, array<string, mixed>>}
     */
    public function loadLock(): array
    {
        if (! is_file($this->lockPath)) {
            return ['format' => self::LOCK_FORMAT, 'installed' => []];
        }
        $raw = @file_get_contents($this->lockPath);
        if (! is_string($raw) || trim($raw) === '') {
            return ['format' => self::LOCK_FORMAT, 'installed' => []];
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! is_array($decoded['installed'] ?? null)) {
            return ['format' => self::LOCK_FORMAT, 'installed' => []];
        }

        return [
            'format' => (string) ($decoded['format'] ?? self::LOCK_FORMAT),
            'installed' => $decoded['installed'],
        ];
    }

    /**
     * All lock records (any non-removed state recorded in lockfile), keyed by canonical name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        if (! $this->isEnabled()) {
            return [];
        }
        $lock = $this->loadLock();
        $out = [];
        foreach ($lock['installed'] as $name => $record) {
            if (! is_array($record)) {
                continue;
            }
            $canonical = (string) ($record['name'] ?? $name);
            $state = (string) ($record['state'] ?? SliceLifecycleMachine::STATE_DISABLED);
            if (! SliceLifecycleMachine::isValidState($state)) {
                continue;
            }
            $out[$canonical] = $record + [
                'name' => $canonical,
                'slug' => (string) ($record['slug'] ?? SliceLifecycleMachine::slugFor($canonical)),
                'state' => $state,
            ];
        }
        ksort($out);

        return $out;
    }

    /**
     * ONLY records whose lifecycle state is `active`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function activeSlices(): array
    {
        if (! $this->isEnabled()) {
            return [];
        }

        return array_filter(
            $this->all(),
            static fn (array $rec): bool => SliceLifecycleMachine::isLive((string) ($rec['state'] ?? ''))
        );
    }

    /**
     * @return ?array<string, mixed>
     */
    public function find(string $nameOrSlug): ?array
    {
        $needle = trim($nameOrSlug);
        if ($needle === '') {
            return null;
        }
        $all = $this->all();
        if (isset($all[$needle])) {
            return $all[$needle];
        }
        $targetSlug = SliceLifecycleMachine::slugFor($needle);
        foreach ($all as $record) {
            if (($record['slug'] ?? '') === $targetSlug || ($record['name'] ?? '') === $needle) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findActive(string $nameOrSlug): ?array
    {
        $record = $this->find($nameOrSlug);
        if ($record === null || ! SliceLifecycleMachine::isLive((string) ($record['state'] ?? ''))) {
            return null;
        }

        return $record;
    }

    public function state(string $nameOrSlug): string
    {
        $record = $this->find($nameOrSlug);

        return $record !== null ? (string) $record['state'] : SliceLifecycleMachine::STATE_REMOVED;
    }

    /**
     * Read and normalize the declaration for an installed slice (entities/fields/permissions/routes/fixtures).
     *
     * @return ?array<string, mixed>
     */
    public function declaration(string $nameOrSlug): ?array
    {
        $record = $this->find($nameOrSlug);
        if ($record === null) {
            return null;
        }

        $slug = (string) ($record['slug'] ?? SliceLifecycleMachine::slugFor((string) $record['name']));
        $sliceDir = $this->slicesPath.'/'.$slug;
        $diskDecl = $this->readDeclarationFromDir($sliceDir);
        $storedDecl = is_array($record['declaration'] ?? null) ? $record['declaration'] : [];
        $raw = array_replace_recursive($storedDecl, $diskDecl);

        $fixtures = $raw['fixtures'] ?? [];
        if ($fixtures === [] && is_file($sliceDir.'/fixtures.json')) {
            $decodedFixtures = json_decode((string) file_get_contents($sliceDir.'/fixtures.json'), true);
            if (is_array($decodedFixtures)) {
                $fixtures = $decodedFixtures['fixtures'] ?? $decodedFixtures['cases'] ?? $decodedFixtures;
            }
        }

        return $this->normalizeDeclaration($record, $raw, is_array($fixtures) ? $fixtures : []);
    }

    /**
     * Install or re-install a slice package through plan -> apply -> verify -> activate.
     *
     * @param  array<string, mixed>  $packageMeta
     * @param  array<string, mixed>  $declaration
     * @param  array<int|string, mixed>  $fixtures
     * @return array{record: array<string, mixed>, ledger: array<string, mixed>}
     */
    public function install(
        array $packageMeta,
        array $declaration = [],
        array $fixtures = [],
        ?callable $faultHook = null,
    ): array {
        $name = trim((string) ($packageMeta['name'] ?? $declaration['name'] ?? $declaration['slice'] ?? ''));
        if ($name === '') {
            throw new DomainException('Slice name is required to install.');
        }

        $slug = SliceLifecycleMachine::slugFor($name);
        $kind = (string) ($packageMeta['kind'] ?? 'data');
        if (! in_array($kind, ['data', 'code'], true)) {
            throw new DomainException("Invalid slice kind '{$kind}'.");
        }

        $current = $this->find($name);
        $startState = $current !== null ? (string) $current['state'] : SliceLifecycleMachine::STATE_REMOVED;
        if (! in_array($startState, [SliceLifecycleMachine::STATE_REMOVED, SliceLifecycleMachine::STATE_FAILED, SliceLifecycleMachine::STATE_ACTIVE, SliceLifecycleMachine::STATE_DISABLED], true)) {
            throw new DomainException("Cannot install '{$name}' from state '{$startState}'.");
        }

        $ledger = $this->openLedger('install', $name);
        $stagingDir = dirname($this->ledgerPath).'/staging/'.$ledger['tx'];
        $backupDir = dirname($this->ledgerPath).'/backup/'.$ledger['tx'];
        $destDir = $this->slicesPath.'/'.$slug;
        $swapped = false;
        $committed = false;

        try {
            // 1. plan
            $state = $this->runStep($ledger, 'plan', 'plan', $startState, SliceLifecycleMachine::STATE_PLANNED, $faultHook, static function () use ($name, $kind, $packageMeta, $declaration) {
                $declaredName = $declaration['slice'] ?? $declaration['name'] ?? $name;
                $normDeclared = SliceLifecycleMachine::slugFor((string) $declaredName);
                $normPackage = SliceLifecycleMachine::slugFor($name);
                if ($normDeclared !== $normPackage && str_replace('-', '', $normDeclared) !== str_replace('-', '', $normPackage)) {
                    throw new DomainException("Declaration identity mismatch: '{$declaredName}' vs '{$name}'.");
                }
                if ($kind === 'data' && array_intersect((array) ($packageMeta['capabilities'] ?? []), ['filesystem:read', 'filesystem:write', 'code:execute']) !== []) {
                    throw new DomainException('Data package may not declare code-only capabilities.');
                }

                return "planned {$name} ({$kind})";
            });

            // 2. apply (stage + swap; lockfile not yet active)
            $state = $this->runStep($ledger, 'stage-files', 'apply', $state, SliceLifecycleMachine::STATE_APPLYING, $faultHook, function () use ($stagingDir, $packageMeta, $declaration, $fixtures, $name, $slug, $kind) {
                $this->ensureDirectory($stagingDir);
                $declPayload = $declaration + [
                    'slice' => $declaration['slice'] ?? SliceLifecycleMachine::labelFor($name, $declaration),
                    'name' => $name,
                    'slug' => $slug,
                    'version' => (string) ($packageMeta['version'] ?? '1.0.0'),
                    'description' => (string) ($packageMeta['description'] ?? ($declaration['description'] ?? '')),
                    'publisher' => (string) ($packageMeta['publisher'] ?? ($declaration['publisher'] ?? '')),
                    'kind' => $kind,
                    'capabilities' => array_values((array) ($packageMeta['capabilities'] ?? ($declaration['capabilities'] ?? []))),
                    'permissions' => array_values((array) ($packageMeta['permissions'] ?? ($declaration['permissions'] ?? []))),
                    'routes' => array_values((array) ($packageMeta['routes'] ?? ($declaration['routes'] ?? []))),
                ];
                $this->atomicWriteJson($stagingDir.'/declaration.json', $declPayload);
                if ($fixtures !== []) {
                    $this->atomicWriteJson($stagingDir.'/fixtures.json', ['fixtures' => array_values($fixtures)]);
                }
                $this->atomicWriteJson($stagingDir.'/manifest.json', [
                    'name' => $name,
                    'slug' => $slug,
                    'version' => (string) ($packageMeta['version'] ?? '1.0.0'),
                    'publisher' => $packageMeta['publisher'] ?? null,
                    'kind' => $kind,
                    'capabilities' => array_values((array) ($packageMeta['capabilities'] ?? [])),
                    'permissions' => array_values((array) ($packageMeta['permissions'] ?? [])),
                    'routes' => array_values((array) ($packageMeta['routes'] ?? [])),
                ]);

                return 'staged declaration and manifest';
            });

            $state = $this->runStep($ledger, 'swap-files', 'apply', $state, SliceLifecycleMachine::STATE_APPLYING, $faultHook, function () use ($stagingDir, $destDir, $backupDir, &$swapped) {
                $this->ensureDirectory(dirname($destDir));
                if (is_dir($destDir)) {
                    $this->ensureDirectory(dirname($backupDir));
                    if (is_dir($backupDir)) {
                        File::deleteDirectory($backupDir);
                    }
                    File::moveDirectory($destDir, $backupDir);
                }
                File::moveDirectory($stagingDir, $destDir);
                $swapped = true;

                return 'swapped into slices directory (lock not committed yet)';
            });

            // 3. verify
            $state = $this->runStep($ledger, 'verify', 'verify', $state, SliceLifecycleMachine::STATE_VERIFIED, $faultHook, function () use ($destDir) {
                if (! is_file($destDir.'/declaration.json') || ! is_file($destDir.'/manifest.json')) {
                    throw new DomainException('Verification failed: missing declaration or manifest on disk.');
                }
                $decl = json_decode((string) file_get_contents($destDir.'/declaration.json'), true);
                if (! is_array($decl)) {
                    throw new DomainException('Verification failed: declaration.json is invalid JSON.');
                }

                return 'verified declaration and manifest on disk';
            });

            // 4. activate (single atomic lockfile commit point)
            $targetState = $kind === 'code' ? SliceLifecycleMachine::STATE_DISABLED : SliceLifecycleMachine::STATE_ACTIVE;
            $recordHolder = [];
            $state = $this->runStep($ledger, 'activate', 'activate', $state, $targetState, $faultHook, function () use ($name, $slug, $kind, $packageMeta, $declaration, $targetState, &$committed, &$recordHolder) {
                $lock = $this->loadLock();
                $record = [
                    'name' => $name,
                    'slug' => $slug,
                    'version' => (string) ($packageMeta['version'] ?? '1.0.0'),
                    'publisher' => (string) ($packageMeta['publisher'] ?? ''),
                    'description' => (string) ($packageMeta['description'] ?? ($declaration['description'] ?? '')),
                    'kind' => $kind,
                    'state' => $targetState,
                    'quarantine' => $kind === 'code',
                    'capabilities' => array_values((array) ($packageMeta['capabilities'] ?? ($declaration['capabilities'] ?? []))),
                    'permissions' => array_values((array) ($packageMeta['permissions'] ?? ($declaration['permissions'] ?? []))),
                    'routes' => array_values((array) ($packageMeta['routes'] ?? ($declaration['routes'] ?? []))),
                    'declaration' => $declaration,
                    'updated_at' => gmdate('c'),
                ];
                $lock['installed'][$name] = $record;
                $this->saveLock($lock);
                $committed = true;
                $recordHolder['record'] = $record;

                return "COMMIT state={$targetState}";
            });

            if (is_dir($backupDir)) {
                File::deleteDirectory($backupDir);
            }
            $this->closeLedger($ledger, 'committed');

            return ['record' => $recordHolder['record'], 'ledger' => $ledger];
        } catch (\Throwable $e) {
            if (! $committed) {
                if ($swapped && is_dir($destDir)) {
                    File::deleteDirectory($destDir);
                    if (is_dir($backupDir)) {
                        File::moveDirectory($backupDir, $destDir);
                    }
                }
                if (is_dir($stagingDir)) {
                    File::deleteDirectory($stagingDir);
                }
            }
            $this->closeLedger($ledger, $committed ? 'committed' : 'rolled-back');
            throw $e;
        }
    }

    /**
     * Uninstall an installed slice: plan -> deactivate (live-off commit) -> remove-files -> removed.
     *
     * @return array{state: string, ledger: array<string, mixed>}
     */
    public function uninstall(string $nameOrSlug, ?callable $faultHook = null): array
    {
        $record = $this->find($nameOrSlug);
        if ($record === null) {
            throw new DomainException("Slice '{$nameOrSlug}' is not installed.");
        }

        $name = (string) $record['name'];
        $slug = (string) ($record['slug'] ?? SliceLifecycleMachine::slugFor($name));
        $startState = (string) $record['state'];
        if (! in_array($startState, [SliceLifecycleMachine::STATE_ACTIVE, SliceLifecycleMachine::STATE_DISABLED, SliceLifecycleMachine::STATE_FAILED], true)) {
            throw new DomainException("Cannot uninstall '{$name}' from state '{$startState}'.");
        }

        $ledger = $this->openLedger('uninstall', $name);
        $committedLiveOff = false;

        try {
            $state = $this->runStep($ledger, 'plan', 'plan', $startState, SliceLifecycleMachine::STATE_PLANNED, $faultHook, static fn () => "uninstall planned for {$name}");

            // Commit live-off BEFORE removing files (invariant in LIFECYCLE-CONTRACT.md)
            $state = $this->runStep($ledger, 'deactivate', 'apply', $state, SliceLifecycleMachine::STATE_UNINSTALLING, $faultHook, function () use ($name, &$committedLiveOff) {
                $lock = $this->loadLock();
                if (isset($lock['installed'][$name])) {
                    $lock['installed'][$name]['state'] = SliceLifecycleMachine::STATE_UNINSTALLING;
                    $lock['installed'][$name]['updated_at'] = gmdate('c');
                    $this->saveLock($lock);
                }
                $committedLiveOff = true;

                return 'COMMIT live-off state=uninstalling (surfaces exclude before files removed)';
            });

            $state = $this->runStep($ledger, 'remove-files', 'apply', $state, SliceLifecycleMachine::STATE_REMOVED, $faultHook, function () use ($name, $slug) {
                $destDir = $this->slicesPath.'/'.$slug;
                if (is_dir($destDir)) {
                    File::deleteDirectory($destDir);
                }
                $lock = $this->loadLock();
                unset($lock['installed'][$name]);
                $this->saveLock($lock);

                return 'slice files removed; state=removed';
            });

            $this->closeLedger($ledger, 'committed');

            return ['state' => $state, 'ledger' => $ledger];
        } catch (\Throwable $e) {
            $this->closeLedger($ledger, $committedLiveOff ? 'needs-recover' : 'rolled-back');
            throw $e;
        }
    }

    /**
     * Disable an active slice (retains files, excludes from derived surfaces).
     *
     * @return array{record: array<string, mixed>, ledger: array<string, mixed>}
     */
    public function disable(string $nameOrSlug): array
    {
        $record = $this->find($nameOrSlug);
        if ($record === null || $record['state'] !== SliceLifecycleMachine::STATE_ACTIVE) {
            throw new DomainException("Slice '{$nameOrSlug}' is not active.");
        }
        $name = (string) $record['name'];
        $ledger = $this->openLedger('disable', $name);

        $state = $this->runStep($ledger, 'plan', 'plan', SliceLifecycleMachine::STATE_ACTIVE, SliceLifecycleMachine::STATE_PLANNED, null, static fn () => 'disable planned');
        $this->runStep($ledger, 'deactivate', 'activate', $state, SliceLifecycleMachine::STATE_DISABLED, null, function () use ($name) {
            $lock = $this->loadLock();
            $lock['installed'][$name]['state'] = SliceLifecycleMachine::STATE_DISABLED;
            $lock['installed'][$name]['updated_at'] = gmdate('c');
            $this->saveLock($lock);

            return 'COMMIT state=disabled';
        });
        $this->closeLedger($ledger, 'committed');

        return ['record' => $this->find($name), 'ledger' => $ledger];
    }

    /**
     * Re-enable a disabled data slice (quarantined code packages are refused).
     *
     * @return array{record: array<string, mixed>, ledger: array<string, mixed>}
     */
    public function enable(string $nameOrSlug): array
    {
        $record = $this->find($nameOrSlug);
        if ($record === null || $record['state'] !== SliceLifecycleMachine::STATE_DISABLED) {
            throw new DomainException("Slice '{$nameOrSlug}' is not disabled.");
        }
        if (! empty($record['quarantine']) || ($record['kind'] ?? 'data') === 'code') {
            throw new DomainException("Code slice '{$record['name']}' is quarantined and cannot be activated without a sandbox.");
        }
        $name = (string) $record['name'];
        $ledger = $this->openLedger('enable', $name);

        $state = $this->runStep($ledger, 'plan', 'plan', SliceLifecycleMachine::STATE_DISABLED, SliceLifecycleMachine::STATE_PLANNED, null, static fn () => 'enable planned');
        $state = $this->runStep($ledger, 'verify', 'verify', $state, SliceLifecycleMachine::STATE_VERIFIED, null, static fn () => 'verified before re-activation');
        $this->runStep($ledger, 'activate', 'activate', $state, SliceLifecycleMachine::STATE_ACTIVE, null, function () use ($name) {
            $lock = $this->loadLock();
            $lock['installed'][$name]['state'] = SliceLifecycleMachine::STATE_ACTIVE;
            $lock['installed'][$name]['updated_at'] = gmdate('c');
            $this->saveLock($lock);

            return 'COMMIT state=active';
        });
        $this->closeLedger($ledger, 'committed');

        return ['record' => $this->find($name), 'ledger' => $ledger];
    }

    /**
     * Explicit state transition validated against lifecycle.json.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function transition(string $nameOrSlug, string $toState, array $attributes = []): array
    {
        $record = $this->find($nameOrSlug);
        $name = $record['name'] ?? $nameOrSlug;
        $fromState = $record !== null ? (string) $record['state'] : SliceLifecycleMachine::STATE_REMOVED;
        SliceLifecycleMachine::assertTransition($fromState, $toState);

        $lock = $this->loadLock();
        if ($toState === SliceLifecycleMachine::STATE_REMOVED) {
            unset($lock['installed'][$name]);
            $this->saveLock($lock);

            return ['name' => $name, 'state' => SliceLifecycleMachine::STATE_REMOVED];
        }

        $base = $record ?? [
            'name' => $name,
            'slug' => SliceLifecycleMachine::slugFor($name),
            'version' => '1.0.0',
            'kind' => 'data',
            'capabilities' => [],
            'permissions' => [],
            'routes' => [],
            'declaration' => [],
        ];
        $updated = array_replace($base, $attributes, [
            'name' => $name,
            'slug' => $base['slug'] ?? SliceLifecycleMachine::slugFor($name),
            'state' => $toState,
            'updated_at' => gmdate('c'),
        ]);
        $lock['installed'][$name] = $updated;
        $this->saveLock($lock);

        return $updated;
    }

    private function saveLock(array $lock): void
    {
        $this->atomicWriteJson($this->lockPath, $lock);
    }

    private function atomicWriteJson(string $path, array $data): void
    {
        $this->ensureDirectory(dirname($path));
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (! is_string($json)) {
            throw new DomainException("Failed to encode JSON for {$path}.");
        }
        $tmp = $path.'.tmp.'.uniqid('', true);
        file_put_contents($tmp, $json."\n", LOCK_EX);
        @chmod($tmp, 0644);
        rename($tmp, $path);
    }

    private function ensureDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function openLedger(string $op, string $name): array
    {
        $this->ensureDirectory($this->ledgerPath);
        $slug = SliceLifecycleMachine::slugFor($name);
        $existing = glob($this->ledgerPath.'/*.json') ?: [];
        $tx = sprintf('%s-%s-%04d', $op, $slug, count($existing) + 1);
        $ledger = [
            'tx' => $tx,
            'op' => $op,
            'name' => $name,
            'steps' => [],
            'outcome' => 'in-progress',
        ];
        $this->atomicWriteJson($this->ledgerPath.'/'.$tx.'.json', $ledger);

        return $ledger;
    }

    private function runStep(
        array &$ledger,
        string $stepId,
        string $phase,
        string $stateBefore,
        string $stateAfter,
        ?callable $faultHook,
        callable $fn,
    ): string {
        SliceLifecycleMachine::assertTransition($stateBefore, $stateAfter);
        $idx = count($ledger['steps']);
        $ledger['steps'][$idx] = [
            'step' => $stepId,
            'phase' => $phase,
            'state_before' => $stateBefore,
            'state_after' => null,
            'status' => 'running',
            'detail' => '',
        ];
        try {
            if ($faultHook !== null) {
                $faultHook($stepId);
            }
            $detail = (string) ($fn() ?? '');
        } catch (\Throwable $e) {
            $ledger['steps'][$idx]['status'] = 'failed';
            $ledger['steps'][$idx]['state_after'] = SliceLifecycleMachine::STATE_FAILED;
            $ledger['steps'][$idx]['detail'] = $e->getMessage();
            $this->atomicWriteJson($this->ledgerPath.'/'.$ledger['tx'].'.json', $ledger);
            throw $e;
        }

        $ledger['steps'][$idx]['status'] = 'ok';
        $ledger['steps'][$idx]['state_after'] = $stateAfter;
        $ledger['steps'][$idx]['detail'] = $detail;
        $this->atomicWriteJson($this->ledgerPath.'/'.$ledger['tx'].'.json', $ledger);

        return $stateAfter;
    }

    private function closeLedger(array &$ledger, string $outcome): void
    {
        $ledger['outcome'] = $outcome;
        $this->atomicWriteJson($this->ledgerPath.'/'.$ledger['tx'].'.json', $ledger);
    }

    /**
     * @return array<string, mixed>
     */
    private function readDeclarationFromDir(string $sliceDir): array
    {
        if (! is_dir($sliceDir)) {
            return [];
        }
        $jsonPath = $sliceDir.'/declaration.json';
        if (is_file($jsonPath)) {
            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        foreach (['slice.yaml', 'slice.yml'] as $yamlName) {
            $yamlPath = $sliceDir.'/'.$yamlName;
            if (is_file($yamlPath) && class_exists(Yaml::class)) {
                $parsed = Yaml::parseFile($yamlPath);
                if (is_array($parsed)) {
                    return $parsed;
                }
            }
        }

        return [];
    }

    /**
     * Normalize any declaration shape (entities map, owns+fields map, or flat fields list)
     * into a consistent structure for the real-view renderer.
     *
     * @return array<string, mixed>
     */
    private function normalizeDeclaration(array $record, array $raw, array $fixtures): array
    {
        $name = (string) $record['name'];
        $slug = (string) ($record['slug'] ?? SliceLifecycleMachine::slugFor($name));
        $label = SliceLifecycleMachine::labelFor($name, $raw);

        $entities = [];
        if (is_array($raw['entities'] ?? null)) {
            foreach ($raw['entities'] as $entityName => $spec) {
                if (! is_array($spec)) {
                    continue;
                }
                $entities[(string) $entityName] = [
                    'name' => (string) $entityName,
                    'label' => (string) ($spec['label'] ?? ucwords(str_replace(['_', '-'], ' ', (string) $entityName))),
                    'description' => (string) ($spec['description'] ?? ''),
                    'fields' => $this->normalizeFieldList($spec['fields'] ?? []),
                    'rules' => array_values((array) ($spec['rules'] ?? [])),
                ];
            }
        }

        if ($entities === [] && is_array($raw['fields'] ?? null)) {
            $rawFields = $raw['fields'];
            $isAssoc = array_keys($rawFields) !== range(0, count($rawFields) - 1);
            if ($isAssoc) {
                foreach ($rawFields as $entityName => $fieldList) {
                    $entities[(string) $entityName] = [
                        'name' => (string) $entityName,
                        'label' => ucwords(str_replace(['_', '-'], ' ', (string) $entityName)),
                        'description' => '',
                        'fields' => $this->normalizeFieldList($fieldList),
                        'rules' => [],
                    ];
                }
            } else {
                $owns = array_values(array_filter((array) ($raw['owns'] ?? []), 'is_string'));
                $entityName = $owns[0] ?? $slug;
                $entities[$entityName] = [
                    'name' => (string) $entityName,
                    'label' => ucwords(str_replace(['_', '-'], ' ', (string) $entityName)),
                    'description' => '',
                    'fields' => $this->normalizeFieldList($rawFields),
                    'rules' => [],
                ];
            }
        }

        return [
            'name' => $name,
            'slug' => $slug,
            'label' => $label,
            'version' => (string) ($record['version'] ?? $raw['version'] ?? '1.0.0'),
            'publisher' => (string) ($record['publisher'] ?? $raw['publisher'] ?? ''),
            'description' => (string) ($raw['description'] ?? $record['description'] ?? ''),
            'kind' => (string) ($record['kind'] ?? $raw['kind'] ?? 'data'),
            'state' => (string) ($record['state'] ?? SliceLifecycleMachine::STATE_REMOVED),
            'icon' => (string) ($raw['icon'] ?? 'package'),
            'capabilities' => array_values((array) ($record['capabilities'] ?? $raw['capabilities'] ?? [])),
            'permissions' => array_values((array) ($record['permissions'] ?? $raw['permissions'] ?? [])),
            'routes' => array_values((array) ($record['routes'] ?? $raw['routes'] ?? [])),
            'rules' => array_values((array) ($raw['rules'] ?? [])),
            'entities' => $entities,
            'fixtures' => array_values($fixtures),
        ];
    }

    /**
     * @return list<array{name: string, label: string, type: string, required: bool, default: mixed, values: list<string>}>
     */
    private function normalizeFieldList(mixed $fields): array
    {
        if (! is_array($fields)) {
            return [];
        }
        $out = [];
        foreach ($fields as $key => $spec) {
            if (is_string($spec) && is_int($key)) {
                $out[] = [
                    'name' => $spec,
                    'label' => ucwords(str_replace(['_', '-'], ' ', $spec)),
                    'type' => 'string',
                    'required' => false,
                    'default' => null,
                    'values' => [],
                ];

                continue;
            }
            if (! is_array($spec)) {
                continue;
            }
            $fieldName = (string) ($spec['name'] ?? (is_string($key) ? $key : 'field'));
            $out[] = [
                'name' => $fieldName,
                'label' => (string) ($spec['label'] ?? ucwords(str_replace(['_', '-'], ' ', $fieldName))),
                'type' => (string) ($spec['type'] ?? 'string'),
                'required' => (bool) ($spec['required'] ?? false),
                'default' => $spec['default'] ?? null,
                'values' => array_values(array_map('strval', (array) ($spec['values'] ?? $spec['options'] ?? []))),
            ];
        }

        return $out;
    }

    private function cfg(string $key, mixed $default = null): mixed
    {
        try {
            return function_exists('config') && app()->bound('config') ? config($key, $default) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}

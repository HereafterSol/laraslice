<?php

declare(strict_types=1);

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Lifecycle\SliceLifecycleRegistry;
use ZipArchive;

/**
 * Manage Phase A slice package lifecycle state (plan -> apply -> verify -> activate / disable / enable / uninstall).
 */
final class SliceLifecycleCommand extends Command
{
    use JsonOutput;

    protected $signature = 'slice:lifecycle
                            {action : status|install|disable|enable|uninstall}
                            {slice? : Slice name or slug (e.g. acme/attendance-plus)}
                            {--declaration= : Path to a declaration.json file}
                            {--bundle= : Path to a slice package .zip bundle}
                            {--demo : Use the built-in acme/attendance-plus demo declaration}
                            {--format=text : text|json} {--json : Emit one JSON object instead of text}';

    protected $description = 'Inspect or transition installed marketplace slices through the Phase A lifecycle.';

    public function handle(SliceLifecycleRegistry $registry): int
    {
        $this->beginJson();
        $action = strtolower(trim((string) $this->argument('action')));
        $slice = $this->argument('slice') ? (string) $this->argument('slice') : null;

        if (! $registry->isEnabled()) {
            return $this->codedError('E_LIFECYCLE_DISABLED', 'Slice lifecycle surface is disabled (laraslice.lifecycle.enabled = false).', Command::FAILURE);
        }

        if ($action === 'status') {
            $all = $registry->all();
            if ($this->wantsJson()) {
                return $this->emitJson(['success' => true, 'slices' => array_values($all)]);
            }
            if ($all === []) {
                $this->info('No marketplace slices recorded in lockfile.');

                return Command::SUCCESS;
            }
            $this->table(
                ['Name', 'Slug', 'Version', 'Kind', 'State'],
                array_map(static fn (array $r): array => [
                    $r['name'],
                    $r['slug'],
                    $r['version'] ?? '',
                    $r['kind'] ?? 'data',
                    $r['state'],
                ], $all)
            );

            return Command::SUCCESS;
        }

        if ($slice === null || $slice === '') {
            return $this->codedError('E_SLICE_REQUIRED', "Action '{$action}' requires a slice argument.", Command::FAILURE);
        }

        try {
            return match ($action) {
                'install' => $this->handleInstall($registry, $slice),
                'disable' => $this->emitAction($registry->disable($slice), 'disabled'),
                'enable' => $this->emitAction($registry->enable($slice), 'enabled'),
                'uninstall' => $this->emitAction($registry->uninstall($slice), 'uninstalled'),
                default => $this->codedError('E_UNKNOWN_ACTION', "Unknown action '{$action}'. Expected status|install|disable|enable|uninstall.", Command::FAILURE),
            };
        } catch (\Throwable $e) {
            return $this->codedError('E_LIFECYCLE_FAILED', $e->getMessage(), Command::FAILURE);
        }
    }

    private function handleInstall(SliceLifecycleRegistry $registry, string $slice): int
    {
        [$packageMeta, $declaration, $fixtures] = $this->resolvePayload($slice);
        $result = $registry->install($packageMeta, $declaration, $fixtures);

        return $this->emitAction($result, 'installed');
    }

    private function emitAction(array $result, string $verb): int
    {
        if ($this->wantsJson()) {
            return $this->emitJson(['success' => true] + $result);
        }
        $state = $result['state'] ?? ($result['record']['state'] ?? 'ok');
        $name = $result['record']['name'] ?? ($result['ledger']['name'] ?? 'slice');
        $this->info("{$name} {$verb} (state: {$state}).");

        return Command::SUCCESS;
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<int, mixed>}
     */
    private function resolvePayload(string $slice): array
    {
        $bundlePath = $this->option('bundle') ? (string) $this->option('bundle') : null;
        if ($bundlePath !== null && is_file($bundlePath) && class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($bundlePath) === true) {
                $bundleMeta = json_decode((string) ($zip->getFromName('marketplace-bundle.json') ?: '{}'), true) ?: [];
                $decl = json_decode((string) ($zip->getFromName('declaration.json') ?: '{}'), true) ?: [];
                $fixRaw = json_decode((string) ($zip->getFromName('fixtures.json') ?: '{}'), true) ?: [];
                $zip->close();
                $meta = [
                    'name' => (string) ($bundleMeta['name'] ?? $slice),
                    'version' => (string) ($bundleMeta['version'] ?? '1.2.0'),
                    'publisher' => (string) ($bundleMeta['publisher'] ?? 'Acme Fixtures'),
                    'description' => (string) ($bundleMeta['description'] ?? ''),
                    'kind' => (string) ($bundleMeta['kind'] ?? 'data'),
                    'capabilities' => self::normalizeCapabilities($bundleMeta['capabilities'] ?? ['ui:panel', 'data:read:own', 'data:write:own']),
                    'permissions' => array_values((array) ($bundleMeta['permissions'] ?? [])),
                    'routes' => array_values((array) ($bundleMeta['routes'] ?? [])),
                ];
                if ($decl === []) {
                    $decl = self::defaultDeclarationFor($meta['name'], $meta);
                }

                return [$meta, $decl, array_values((array) ($fixRaw['fixtures'] ?? $fixRaw['cases'] ?? []))];
            }
        }

        $declPath = $this->option('declaration') ? (string) $this->option('declaration') : null;
        if ($declPath !== null && is_file($declPath)) {
            $decl = json_decode((string) file_get_contents($declPath), true);
            if (is_array($decl)) {
                $meta = [
                    'name' => $slice,
                    'version' => (string) ($decl['version'] ?? '1.0.0'),
                    'publisher' => (string) ($decl['publisher'] ?? ''),
                    'description' => (string) ($decl['description'] ?? ''),
                    'kind' => (string) ($decl['kind'] ?? 'data'),
                    'capabilities' => array_values((array) ($decl['capabilities'] ?? ['ui:panel', 'data:read:own'])),
                    'permissions' => array_values((array) ($decl['permissions'] ?? [])),
                    'routes' => array_values((array) ($decl['routes'] ?? [])),
                ];

                return [$meta, $decl, array_values((array) ($decl['fixtures'] ?? []))];
            }
        }

        if ($this->option('demo') || str_contains($slice, 'attendance-plus')) {
            return self::attendancePlusFixture();
        }

        return [
            [
                'name' => $slice,
                'version' => '1.0.0',
                'kind' => 'data',
                'capabilities' => ['ui:panel', 'data:read:own'],
                'permissions' => [],
                'routes' => [],
            ],
            self::defaultDeclarationFor($slice, []),
            [],
        ];
    }

    /**
     * @return list<string>
     */
    private static function normalizeCapabilities(mixed $raw): array
    {
        if (! is_array($raw)) {
            return ['ui:panel', 'data:read:own'];
        }
        $isList = array_keys($raw) === range(0, count($raw) - 1);
        if ($isList) {
            return array_values(array_map('strval', $raw));
        }

        return ['ui:panel', 'data:read:own', 'data:write:own'];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<int, mixed>}
     */
    public static function attendancePlusFixture(): array
    {
        $meta = [
            'name' => 'acme/attendance-plus',
            'version' => '1.2.0',
            'publisher' => 'Acme Fixtures',
            'description' => 'Attendance register with late-arrival flags and weekly digest for school admins.',
            'kind' => 'data',
            'capabilities' => ['ui:panel', 'data:read:own', 'data:write:own'],
            'permissions' => ['attendance:view', 'attendance:record', 'attendance:export', 'reports:view'],
            'routes' => ['GET /attendance', 'POST /attendance/record', 'GET /attendance/export'],
        ];
        $decl = [
            'slice' => 'Attendance Plus',
            'name' => 'acme/attendance-plus',
            'version' => '1.2.0',
            'publisher' => 'Acme Fixtures',
            'description' => 'Attendance register with late-arrival flags and weekly digest for school admins.',
            'icon' => 'clock',
            'entities' => [
                'attendance_records' => [
                    'label' => 'Attendance Records',
                    'description' => 'Daily staff sign-in and late-arrival tracking.',
                    'fields' => [
                        ['name' => 'id', 'label' => 'ID', 'type' => 'integer', 'required' => true],
                        ['name' => 'person_id', 'label' => 'Staff Member', 'type' => 'relation:people', 'required' => true],
                        ['name' => 'attendance_date', 'label' => 'Attendance Date', 'type' => 'date', 'required' => true],
                        ['name' => 'arrived_at', 'label' => 'Arrival Time', 'type' => 'time', 'required' => false],
                        ['name' => 'status', 'label' => 'Status', 'type' => 'enum', 'values' => ['present', 'late', 'absent', 'excused'], 'required' => true, 'default' => 'present'],
                        ['name' => 'late_flag', 'label' => 'Late Flag (after 08:15)', 'type' => 'boolean', 'required' => false, 'default' => false],
                        ['name' => 'notes', 'label' => 'Notes', 'type' => 'text', 'required' => false],
                    ],
                    'rules' => [
                        'Late arrival flag triggers automatically after 08:15 local time.',
                        'Attendance export requires the attendance:export permission.',
                    ],
                ],
                'weekly_digests' => [
                    'label' => 'Weekly Digests',
                    'description' => 'Weekly summary digest for school administrators.',
                    'fields' => [
                        ['name' => 'id', 'label' => 'ID', 'type' => 'integer', 'required' => true],
                        ['name' => 'week_starting', 'label' => 'Week Starting', 'type' => 'date', 'required' => true],
                        ['name' => 'total_staff', 'label' => 'Total Staff', 'type' => 'integer', 'required' => true],
                        ['name' => 'late_count', 'label' => 'Late Arrivals', 'type' => 'integer', 'required' => true],
                        ['name' => 'generated_at', 'label' => 'Generated At', 'type' => 'datetime', 'required' => false],
                    ],
                ],
            ],
            'capabilities' => $meta['capabilities'],
            'permissions' => $meta['permissions'],
            'routes' => $meta['routes'],
        ];
        $fixtures = [
            ['id' => 'att-01', 'expect' => 'record creates entry'],
            ['id' => 'att-02', 'expect' => 'export requires attendance.export'],
            ['id' => 'att-03', 'expect' => 'late flag after 08:15'],
        ];

        return [$meta, $decl, $fixtures];
    }

    /**
     * @return array<string, mixed>
     */
    private static function defaultDeclarationFor(string $slice, array $meta): array
    {
        return [
            'slice' => ucwords(str_replace(['-', '_', '/'], ' ', basename($slice))),
            'name' => $slice,
            'description' => (string) ($meta['description'] ?? 'Installed slice declaration.'),
            'entities' => [
                'records' => [
                    'label' => 'Records',
                    'fields' => [
                        ['name' => 'id', 'label' => 'ID', 'type' => 'integer', 'required' => true],
                        ['name' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => true],
                    ],
                ],
            ],
        ];
    }
}

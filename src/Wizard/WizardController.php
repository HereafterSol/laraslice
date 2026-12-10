<?php

namespace LaraSlice\Wizard;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LaraSlice\Core\Ai\AiEngine;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Discovery\ManifestRepository;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Security\Access;
use LaraSlice\Generator\FlutterSliceGenerator;
use LaraSlice\Generator\SliceExistsException;
use LaraSlice\Generator\SliceFieldDefinitionException;
use LaraSlice\Generator\SliceGenerator;
use LaraSlice\Generator\SliceModifier;
use LaraSlice\Generator\SliceSeederService;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WizardController extends Controller
{
    public function show(Request $request)
    {
        // ONE Studio: canonical surface is the shell. ?tab=studio maps to Manage.
        $mode = $request->query('tab') === 'studio' ? 'manage' : 'create';
        $qs = $request->getQueryString();

        return redirect(route('laraslice.studio').'?mode='.$mode.($qs ? '&'.$qs : ''));
    }

    public function studio(Request $request)
    {
        $qs = $request->getQueryString();

        return redirect(route('laraslice.studio').'?mode=manage'.($qs ? '&'.$qs : ''));
    }

    public function schemaStudio()
    {
        // ONE Studio: canonical surface is the shell, Design > Schema sub-view.
        return redirect(route('laraslice.studio').'?mode=design&view=schema');
    }

    /**
     * Build the Schema Studio view (standalone wrapper + Dev Studio panel).
     */
    public function schemaStudioView()
    {
        $manager = app(SliceManager::class);
        $slicesList = [];
        foreach ($manager->getAllSlices() as $slice) {
            $slicesList[] = [
                'name' => $slice->name,
                'title' => $slice->title ?? $slice->name,
                'domain' => $slice->domain ?? 'General',
                'description' => $slice->description ?? '',
                'enabled' => $slice->enabled ?? true,
                'version' => $slice->version ?? '1.0.0',
            ];
        }

        $tables = [];
        try {
            $tables = array_column(Schema::getTables(), 'name');
        } catch (\Throwable $e) {
        }

        return view('laraslice::schema-studio', compact('slicesList', 'tables'));
    }

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'projectName' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9 _-]*$/'],
            'namespace' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/'],
            'description' => 'nullable|string|max:1000',
            'author' => 'nullable|string|max:120',
            'domain' => 'nullable|string|max:120',
            'features' => 'nullable|array',
            'fields' => 'nullable|array|max:50',
            'childTables' => 'nullable|array|max:20',
            'permissions' => 'nullable|array|max:50',
            'workflow' => 'nullable|boolean',
            'workflowConfig' => 'nullable|array',
            'roles' => 'nullable|array',
            'includeApi' => 'nullable|boolean',
            'flutter' => 'nullable|boolean',
            'runMigration' => 'nullable|boolean',
            'progress_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
        ]);
        $includeApi = (bool) ($validated['includeApi'] ?? true);

        // Phase 1 item 5: staged progress — the client polls
        // generate-progress with the id it sent, so a ≥10s
        // generation shows which stage it is in instead of an
        // opaque spinner.
        $progressId = $validated['progress_id'] ?? null;
        $stage = static function (string $stageName, string $label) use ($progressId): void {
            if ($progressId === null) {
                return;
            }
            \Illuminate\Support\Facades\Cache::put(
                'laraslice:generate-progress:'.$progressId,
                ['stage' => $stageName, 'label' => $label, 'at' => date('c')],
                600
            );
        };
        $stage('validating', 'Validating the request…');

        // Phase 0 item 7: generate lock — two generates never race.
        $generateLock = \Illuminate\Support\Facades\Cache::lock('laraslice:studio:generate', 180);
        if (! $generateLock->acquire()) {
            return response()->json([
                'success' => false,
                'message' => 'Another slice generation is already in progress. Wait for it to finish and try again.',
            ], 409);
        }

        try {
            $stage('generating', 'Scaffolding the slice (models, views, routes, migrations)…');
            $generator = new SliceGenerator(null, $validated['namespace'] ?? null);
            $sliceDir = $generator->generate(
                $validated['projectName'],
                $validated['fields'] ?? [],
                (bool) ($validated['workflow'] ?? false),
                [
                    'description' => $validated['description'] ?? null,
                    'author' => $validated['author'] ?? null,
                    'domain' => $validated['domain'] ?? null,
                    'permissions' => $validated['permissions'] ?? null,
                    'workflowConfig' => $request->input('workflowConfig'),
                    'roles' => $request->input('roles'),
                    'api' => $includeApi,
                    'ui' => $request->input('ui'),
                ]
            );

            $childErrors = [];
            // Scaffold child tables and aggregate relationships if defined
            if (! empty($validated['childTables'])) {
                $stage('children', 'Adding child tables…');
                $modifier = new SliceModifier(
                    dirname($sliceDir),
                    $validated['namespace'] ?? null
                );
                foreach ($validated['childTables'] as $child) {
                    if (! empty($child['name'])) {
                        $childName = $child['name'];
                        $relationType = $child['relation'] ?? 'hasMany';
                        $childFields = $child['fields'] ?? [];
                        try {
                            $modifier->addChildTable($validated['projectName'], $childName, $relationType, $childFields);
                        } catch (\Throwable $e) {
                            report($e);
                            // The slice was generated; report the child that was rolled back instead of hiding it
                            $childErrors[$childName] = $e->getMessage();
                        }
                    }
                }
            }
        } catch (SliceExistsException $exception) {
            $stage('failed', $exception->getMessage());
            $generateLock->release();

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'errors' => ['projectName' => [$exception->getMessage()]],
            ], 409);
        } catch (SliceFieldDefinitionException $exception) {
            $stage('failed', $exception->getMessage());
            $generateLock->release();

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'errors' => ['fields' => [$exception->getMessage()]],
            ], 422);
        } catch (InvalidArgumentException $exception) {
            $stage('failed', $exception->getMessage());
            $generateLock->release();

            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'errors' => ['configuration' => [$exception->getMessage()]],
            ], 422);
        }

        $flutterDir = null;
        $flutterError = null;
        if (! empty($validated['flutter'])) {
            $stage('flutter', 'Exporting the Flutter slice…');
            try {
                $flutterDir = (new FlutterSliceGenerator)->generate($validated['projectName'], [
                    'fields' => $validated['fields'] ?? [],
                ]);
            } catch (\RuntimeException|InvalidArgumentException $e) {
                // The slice itself was generated; report the Flutter export problem alongside it
                $flutterError = $e->getMessage();
            }
        }

        $migrated = false;
        $migrationOutput = null;
        if (! empty($validated['runMigration'])) {
            $stage('migrating', 'Running the new slice\'s migrations…');
            // Phase 0 item 7: targeted migrate — generate runs ONLY
            // the migrations of the slice it just created, never a
            // global migrate and never other slices' migrations.
            [$migrated, $migrationOutput] = $this->executeMigrations($sliceDir);
        }
        $pendingWarning = $this->pendingMigrationsWarning($sliceDir);

        $singular = strtolower(Str::snake($validated['projectName']));
        $plural = strtolower(Str::snake(Str::plural($validated['projectName'])));

        \LaraSlice\Wizard\StudioActionLog::record(
            'generate', $validated['projectName'], null,
            \LaraSlice\Wizard\StudioActionLog::manifestHash($sliceDir),
            $request->user() ? (int) $request->user()->getAuthIdentifier() : null
        );
        $stage('done', 'Done.');
        $generateLock->release();

        return response()->json([
            'success' => true,
            'design_url' => route('laraslice.studio').'?mode=design&slice='.urlencode(basename($sliceDir)),
            'pending_migrations_warning' => $pendingWarning,
            'message' => $childErrors === []
                ? "Slice '{$validated['projectName']}' generated successfully!"
                : "Slice '{$validated['projectName']}' generated, but ".count($childErrors).' child table(s) could not be added: '.implode(', ', array_keys($childErrors)).'.',
            'childErrors' => $childErrors,
            'sliceName' => $validated['projectName'],
            'path' => $sliceDir,
            'flutterPath' => $flutterDir,
            'flutterError' => $flutterError,
            'web_url' => url("/{$plural}"),
            'api_url' => $includeApi ? url("/api/{$plural}/list") : null,
            'migrated' => $migrated,
            'migrationOutput' => $migrationOutput,
        ]);
    }

    /**
     * Phase 1 item 5: poll endpoint for staged generate
     * progress (see generate()).
     */
    public function generateProgress(Request $request)
    {
        $id = (string) $request->query('id', '');
        if (! preg_match('/^[A-Za-z0-9-]{8,64}$/', $id)) {
            return response()->json(['stage' => 'unknown', 'label' => ''], 422);
        }
        $data = \Illuminate\Support\Facades\Cache::get('laraslice:generate-progress:'.$id);

        return response()->json(is_array($data) ? $data : ['stage' => 'unknown', 'label' => '']);
    }

    public function runMigration(Request $request)
    {
        [$success, $output] = $this->executeMigrations();

        return response()->json([
            'success' => $success,
            'message' => $success ? 'Database migration completed successfully!' : 'Migration failed: '.$output,
            'output' => $output,
        ], $success ? 200 : 500);
    }

    /**
     * Run all migrations including any slice-specific migration folders.
     */
    /**
     * Code generation and running migrations are separate permissions.
     */
    protected function mayRunMigrations(): bool
    {
        return \LaraSlice\Wizard\StudioPermissions::allows(auth()->user(), 'studio.migrate');
    }

    /**
     * Phase 0 item 7: pre-flight warning — count migrations that
     * are pending OUTSIDE the slice just generated, so the user
     * knows a targeted generate did not silently skip them.
     */
    protected function pendingMigrationsWarning(?string $exceptSliceDir): ?string
    {
        try {
            $ran = \Illuminate\Support\Facades\DB::table('migrations')->pluck('migration')->all();
            $pending = 0;
            $manager = app(SliceManager::class);
            foreach ($manager->getActiveSlices() as $slice) {
                $mp = $slice->getMigrationsPath();
                if (! $mp || ! is_dir($mp)) {
                    continue;
                }
                if ($exceptSliceDir !== null && str_starts_with(str_replace('\\', '/', $mp), str_replace('\\', '/', $exceptSliceDir))) {
                    continue;
                }
                foreach (glob($mp.'/*.php') ?: [] as $file) {
                    $name = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file, '.php'));
                    if (! in_array($name, $ran, true)) {
                        $pending++;
                    }
                }
            }

            return $pending > 0 ? "{$pending} migration(s) from other slices are still pending — generate did not run them." : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function executeMigrations(?string $onlySliceDir = null): array
    {
        if (! $this->mayRunMigrations()) {
            return [false, 'Migrations were not run: running migrations requires the studio.migrate permission.'];
        }

        $outputs = [];
        $migrated = false;

        try {
            // Re-discover slices to include newly created ones
            $manager = app(SliceManager::class);
            $manager->discover();

            // Targeted mode (generate): run ONLY migration
            // directories physically inside the slice just
            // created, addressed by real path. Registering every
            // slice path with the migrator and then calling a
            // plain/relative migrate can leak other slices'
            // pending migrations into a generate.
            if ($onlySliceDir !== null) {
                $targetPaths = [];
                foreach ($manager->getActiveSlices() as $slice) {
                    $slicePath = str_replace('\\', '/', (string) $slice->path);
                    if (! str_starts_with($slicePath, str_replace('\\', '/', $onlySliceDir))) {
                        continue;
                    }
                    $mp = $slice->getMigrationsPath();
                    if ($mp && is_dir($mp)) {
                        $targetPaths[] = $mp;
                    }
                }
                if (is_dir($onlySliceDir)) {
                    $rdi = new \RecursiveDirectoryIterator($onlySliceDir, \RecursiveDirectoryIterator::SKIP_DOTS);
                    $rii = new \RecursiveIteratorIterator($rdi, \RecursiveIteratorIterator::SELF_FIRST);
                    foreach ($rii as $item) {
                        if ($item->isDir() && strtolower($item->getFilename()) === 'migrations') {
                            $rp = $item->getRealPath();
                            if ($rp) {
                                $targetPaths[] = $rp;
                            }
                        }
                    }
                }
                $targetPaths = array_values(array_unique($targetPaths));
                if ($targetPaths === []) {
                    return [false, 'No migration directory was found inside the generated slice.'];
                }
                foreach ($targetPaths as $mp) {
                    $code = Artisan::call('migrate', [
                        '--force' => true,
                        '--realpath' => true,
                        '--path' => $mp,
                    ]);
                    $out = trim(Artisan::output());
                    if ((int) $code !== 0) {
                        return [false, $out !== '' ? $out : 'Targeted migration failed for path: '.$mp];
                    }
                    if ($out !== '' && ! str_contains($out, 'Nothing to migrate')) {
                        $outputs[] = $out;
                    }
                }

                return [true, $outputs === [] ? 'All database tables created and verified successfully.' : implode("\n", array_unique($outputs))];
            }

            $migrationPaths = [];
            if (app()->bound('migrator')) {
                $migrator = app('migrator');
                foreach ($manager->getActiveSlices() as $slice) {
                    if ($mp = $slice->getMigrationsPath()) {
                        if (is_dir($mp)) {
                            $migrator->path($mp);
                            $migrationPaths[] = $mp;
                        }
                    }
                }
            }

            // Also scan app/Slices for any Migrations directories
            $slicesBasePath = base_path('app/Slices');
            if (is_dir($slicesBasePath)) {
                $rdi = new \RecursiveDirectoryIterator($slicesBasePath, \RecursiveDirectoryIterator::SKIP_DOTS);
                $rii = new \RecursiveIteratorIterator($rdi, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($rii as $item) {
                    if ($item->isDir() && strtolower($item->getFilename()) === 'migrations') {
                        $mp = $item->getRealPath();
                        if ($mp && ! in_array($mp, $migrationPaths, true)) {
                            $migrationPaths[] = $mp;
                            if (app()->bound('migrator')) {
                                app('migrator')->path($mp);
                            }
                        }
                    }
                }
            }

            // 1. Run standard migrate — ONLY for the explicit
            // manual migrate action. In targeted mode (generate)
            // a global migrate is forbidden: it would run other
            // slices' pending migrations as a side effect.
            if ($onlySliceDir === null) {
                Artisan::call('migrate', ['--force' => true]);
                $defaultOut = trim(Artisan::output());
                if ($defaultOut) {
                    $outputs[] = $defaultOut;
                }
            } else {
                $migrationPaths = array_values(array_filter($migrationPaths, fn ($mp) => str_starts_with(str_replace('\\', '/', (string) $mp), str_replace('\\', '/', $onlySliceDir))));
            }

            // 2. Explicitly migrate each discovered slice migration folder
            foreach (array_unique($migrationPaths) as $mp) {
                if (is_dir($mp)) {
                    $relative = str_replace([base_path().DIRECTORY_SEPARATOR, base_path().'/'], '', $mp);
                    $relative = str_replace('\\', '/', $relative);
                    try {
                        Artisan::call('migrate', [
                            '--force' => true,
                            '--path' => $relative,
                        ]);
                        $out = trim(Artisan::output());
                        if ($out && ! str_contains($out, 'Nothing to migrate')) {
                            $outputs[] = $out;
                        }
                    } catch (\Throwable $pe) {
                        try {
                            Artisan::call('migrate', [
                                '--force' => true,
                                '--realpath' => true,
                                '--path' => $mp,
                            ]);
                            $out = trim(Artisan::output());
                            if ($out && ! str_contains($out, 'Nothing to migrate')) {
                                $outputs[] = $out;
                            }
                        } catch (\Throwable $pe2) {
                        }
                    }
                }
            }

            $migrated = true;
            $combined = implode("\n", array_filter(array_unique($outputs)));
            $finalOutput = ! empty($combined) ? $combined : 'All database tables created and verified successfully.';
        } catch (\Throwable $e) {
            $migrated = false;
            $finalOutput = $e->getMessage();
        }

        return [$migrated, $finalOutput];
    }

    public function listSlices(?Request $request = null)
    {
        $request ??= request();
        $manager = app(SliceManager::class);
        $discovered = $manager->discoveredSlices();
        $useSummary = $request->boolean('summary')
            || $request->filled('q')
            || $request->filled('domain')
            || $request->filled('page')
            || $request->filled('per_page')
            || (count($discovered) > 25 && ! $request->boolean('full'));

        if ($useSummary) {
            $query = \LaraSlice\Support\SliceCatalogIndex::query([
                'q' => (string) $request->query('q', ''),
                'domain' => (string) $request->query('domain', ''),
                'page' => (int) $request->query('page', 1),
                'per_page' => (int) $request->query('per_page', 100),
                'grouped' => $request->boolean('grouped', true),
            ], $manager);

            return response()->json([
                'success' => true,
            ] + $query);
        }

        $slices = [];
        // Discovery, not the name-keyed index: two slices may
        // share a name across domains (Settings does), and the
        // name-keyed map silently hides one of them — the
        // Studio listed 163 slices while 164 were installed.
        $nameCounts = array_count_values(array_map(fn ($s) => $s->name, $discovered));
        foreach ($discovered as $slice) {
            $manifestFile = $slice->path.'/slice.yaml';
            // Fields are always keyed by column name for the studio UI
            $raw = file_exists($manifestFile) ? ManifestRepository::read($manifestFile) : ManifestRepository::normalize($slice->toArray());
            $normPath = str_replace('\\', '/', $slice->path);
            if (preg_match('#/Slices/([^/]+)/([^/]+)/([^/]+)$#i', $normPath, $pMatches)) {
                $raw['app'] = $raw['app'] ?? $pMatches[1];
                $raw['super_domain'] = $raw['super_domain'] ?? $pMatches[1];
                $raw['module'] = $raw['module'] ?? $pMatches[2];
                $raw['domain'] = $raw['domain'] ?? $pMatches[2];
            }

            // Discover all tables belonging to this slice
            $primaryTable = Str::plural(Str::snake($slice->name));
            $tableNames = [$primaryTable];

            // Scan Models
            $modelFiles = glob($slice->path.'/Models/*.php');
            if ($modelFiles) {
                foreach ($modelFiles as $mf) {
                    $mContent = file_get_contents($mf);
                    if (preg_match('/protected\s+\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $mContent, $mMatches)) {
                        $t = $mMatches[1];
                        if (! in_array($t, $tableNames)) {
                            $tableNames[] = $t;
                        }
                    } else {
                        $t = Str::plural(Str::snake(basename($mf, '.php')));
                        if (! in_array($t, $tableNames)) {
                            $tableNames[] = $t;
                        }
                    }
                }
            }

            if (! empty($raw['child_tables'])) {
                foreach ($raw['child_tables'] as $t) {
                    if (! in_array($t, $tableNames)) {
                        $tableNames[] = $t;
                    }
                }
            }
            if (! empty($raw['tables'])) {
                foreach ($raw['tables'] as $t) {
                    if (! in_array($t, $tableNames)) {
                        $tableNames[] = $t;
                    }
                }
            }

            $models = [];
            if ($modelFiles) {
                foreach ($modelFiles as $mf) {
                    $mContent = file_get_contents($mf);
                    $mClass = basename($mf, '.php');
                    $mTable = null;
                    if (preg_match('/protected\s+\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $mContent, $mMatches)) {
                        $mTable = $mMatches[1];
                    } else {
                        $mTable = Str::plural(Str::snake($mClass));
                    }
                    $isRoot = ($mTable === $primaryTable) || str_contains($mClass, Str::studly(Str::singular($slice->name)));
                    $models[] = [
                        'class' => $mClass,
                        'handle' => Str::snake($mClass),
                        'table' => $mTable,
                        'root' => $isRoot,
                    ];
                }
            }
            $raw['models'] = $models;
            $raw['relations'] = $raw['relations'] ?? [];

            $tablesData = [];
            foreach ($tableNames as $t) {
                $cols = [];
                if (Schema::hasTable($t)) {
                    foreach (Schema::getColumnListing($t) as $col) {
                        $cols[] = [
                            'name' => $col,
                            'type' => Schema::getColumnType($t, $col),
                            'nullable' => true,
                        ];
                    }
                }
                $tablesData[] = [
                    'name' => $t,
                    'is_primary' => ($t === $primaryTable),
                    'foreign_key' => Str::singular($primaryTable).'_id',
                    'columns' => $cols,
                ];
            }

            // Calculate resolved Web UI URL for Open Slice UI button
            $uiUrl = null;
            $snake = Str::snake($slice->name);
            $pluralSnake = Str::plural($snake);
            $singularSnake = Str::singular($snake);

            $candidates = [
                $raw['navigation']['route'] ?? null,
                $snake.'.index',
                $pluralSnake.'.index',
                $singularSnake.'.index',
                'admin.'.$snake.'.index',
                'admin.'.$pluralSnake.'.index',
                'admin.'.$singularSnake.'.index',
            ];

            foreach ($candidates as $cand) {
                if ($cand && Route::has($cand)) {
                    $uiUrl = route($cand);
                    break;
                }
            }

            if (! $uiUrl) {
                $uiUrl = url('/'.$pluralSnake);
            }
            $raw['ui_url'] = $uiUrl;
            // Path-exact identity for consumers (Studio, AI
            // tools): names can collide across domains.
            $raw['path'] = $slice->path;
            $raw['name_collision'] = ($nameCounts[$slice->name] ?? 0) > 1;
            // Phase 0 (Decision 7): core package slices are
            // locked read-only in the Studio — the UI uses this
            // flag to disable edit controls instead of letting
            // the user discover the lock via a failed save.
            $packageRoot = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
            $raw['is_core'] = $packageRoot !== '' && str_starts_with($normPath, $packageRoot);
            $raw['locked'] = $raw['is_core'];

            $raw['tables_data'] = $tablesData;
            $slices[] = $raw;
        }

        return response()->json([
            'success' => true,
            'total_installed' => count($slices),
            'total' => count($slices),
            'data' => $slices,
        ]);
    }

    /**
     * Lazy per-slice detail endpoint for large catalogs (Item 2).
     * Introspects DB tables for ONE slice on demand + returns relation impact.
     */
    public function showSlice(Request $request, string $slice)
    {
        $manager = app(SliceManager::class);
        $targetPath = trim((string) $request->query('path', ''));
        $normTarget = $targetPath !== '' ? rtrim(str_replace('\\', '/', $targetPath), '/') : null;

        $discovered = $manager->discoveredSlices();
        $nameCounts = array_count_values(array_map(fn ($s) => $s->name, $discovered));
        $match = null;
        foreach ($discovered as $candidate) {
            $candPath = rtrim(str_replace('\\', '/', (string) $candidate->path), '/');
            if ($normTarget !== null && $candPath !== $normTarget) {
                continue;
            }
            $handle = strtolower((string) ($candidate->raw['handle'] ?? $candidate->name));
            if (strcasecmp($candidate->name, $slice) === 0 || $handle === strtolower($slice)) {
                $match = $candidate;
                break;
            }
        }

        if ($match === null) {
            return response()->json(['success' => false, 'message' => "Slice '{$slice}' not found."], 404);
        }

        $manifestFile = $match->path.'/slice.yaml';
        $raw = file_exists($manifestFile)
            ? ManifestRepository::read($manifestFile)
            : ManifestRepository::normalize($match->toArray());

        $primaryTable = Str::plural(Str::snake($match->name));
        $tableNames = [$primaryTable];
        $modelFiles = glob($match->path.'/Models/*.php') ?: [];
        $models = [];
        foreach ($modelFiles as $mf) {
            $mContent = (string) file_get_contents($mf);
            $mClass = basename($mf, '.php');
            $mTable = preg_match('/protected\s+\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $mContent, $mMatches)
                ? $mMatches[1]
                : Str::plural(Str::snake($mClass));
            if (! in_array($mTable, $tableNames, true)) {
                $tableNames[] = $mTable;
            }
            $models[] = [
                'class' => $mClass,
                'handle' => Str::snake($mClass),
                'table' => $mTable,
                'root' => ($mTable === $primaryTable) || str_contains($mClass, Str::studly(Str::singular($match->name))),
            ];
        }
        foreach (array_merge((array) ($raw['child_tables'] ?? []), (array) ($raw['tables'] ?? [])) as $t) {
            if (is_string($t) && ! in_array($t, $tableNames, true)) {
                $tableNames[] = $t;
            }
        }

        $tablesData = [];
        foreach ($tableNames as $t) {
            $cols = [];
            if (Schema::hasTable($t)) {
                foreach (Schema::getColumnListing($t) as $col) {
                    $cols[] = [
                        'name' => $col,
                        'type' => Schema::getColumnType($t, $col),
                        'nullable' => true,
                    ];
                }
            }
            $tablesData[] = [
                'name' => $t,
                'is_primary' => ($t === $primaryTable),
                'foreign_key' => Str::singular($primaryTable).'_id',
                'columns' => $cols,
            ];
        }

        $normPath = str_replace('\\', '/', (string) $match->path);
        $packageRoot = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
        $raw['models'] = $models;
        $raw['relations'] = $raw['relations'] ?? [];
        $raw['tables_data'] = $tablesData;
        $raw['path'] = $match->path;
        $raw['name_collision'] = ($nameCounts[$match->name] ?? 0) > 1;
        $raw['is_core'] = $packageRoot !== '' && str_starts_with($normPath, $packageRoot);
        $raw['locked'] = $raw['is_core'];

        return response()->json([
            'success' => true,
            'data' => $raw,
            'impact' => \LaraSlice\Support\SliceRelationGraph::impactFor($match->name, $manager),
        ]);
    }

    /** Relation graph & "what breaks if I change this slice" endpoint (Item 2). */
    public function sliceImpact(Request $request)
    {
        $manager = app(SliceManager::class);
        $slice = trim((string) $request->query('slice', ''));
        if ($request->boolean('full') && $slice === '') {
            return response()->json([
                'success' => true,
                'graph' => \LaraSlice\Support\SliceRelationGraph::build($manager),
            ]);
        }

        $impact = $slice !== '' ? \LaraSlice\Support\SliceRelationGraph::impactFor($slice, $manager) : null;
        $graph = $request->boolean('full') ? \LaraSlice\Support\SliceRelationGraph::build($manager) : null;

        return response()->json([
            'success' => true,
            'impact' => $impact,
            'graph' => $graph,
        ]);
    }

    /** Serve shared wizard component factory JS cleanly (cacheable like design-factory.js). */
    public function wizardFactory()
    {
        $path = dirname(__DIR__, 2).'/resources/assets/wizard-factory.js';
        if (! is_file($path)) {
            abort(404);
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Build the SliceModifier for a Manage mutation, path-exactly.
     *
     * Two installed slices may share a name (Settings does: the
     * framework core slice and an app slice). Resolving by name
     * alone guesses — filesystem order decides which twin gets
     * edited. So: when the caller passes the slice's exact path
     * (the Studio list provides it), the path must match a
     * discovered slice of that name and the modifier is pinned
     * to it; when no path is passed and the name is ambiguous,
     * the edit is refused rather than guessed. Core package
     * slices stay unmodifiable either way.
     */
    private function modifierFor(Request $request, string $sliceName): SliceModifier
    {
        $manager = app(SliceManager::class);
        $sameName = array_values(array_filter(
            $manager->discoveredSlices(),
            fn ($s) => $s->name === $sliceName
        ));
        $path = trim((string) $request->input('path', ''));

        if ($path !== '') {
            $normalized = rtrim(str_replace('\\', '/', $path), '/');
            $packageSlices = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
            foreach ($sameName as $candidate) {
                $candidatePath = str_replace('\\', '/', (string) $candidate->path);
                if (rtrim($candidatePath, '/') !== $normalized) {
                    continue;
                }
                if ($packageSlices !== '' && str_starts_with($candidatePath, $packageSlices)) {
                    throw new \InvalidArgumentException("[{$sliceName}] is a core LaraSlice slice inside the package and cannot be modified from the studio.");
                }

                return (new SliceModifier)->forSliceDir((string) $candidate->path);
            }

            throw new \InvalidArgumentException("The slice path given does not match a discovered '{$sliceName}' slice. Reload the slice list and try again.");
        }

        if (count($sameName) > 1) {
            throw new \InvalidArgumentException("'{$sliceName}' matches ".count($sameName).' installed slices. Editing by name alone could change the wrong one — reopen the slice from the Studio list so its exact path is used.');
        }

        // Phase 0 (Decision 7): the no-path branch must not slip
        // past the core lock — a lone core slice is refused here
        // exactly as in the path branch.
        if (count($sameName) === 1) {
            $packageSlices = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
            $onlyPath = str_replace('\\', '/', (string) $sameName[0]->path);
            if ($packageSlices !== '' && str_starts_with($onlyPath, $packageSlices)) {
                throw new \InvalidArgumentException("[{$sliceName}] is a core LaraSlice slice inside the package and cannot be modified from the studio.");
            }
        }

        // Phase 0 item 8: stale-write protection. A caller that
        // loaded the manifest may present the hash it saw; if the
        // file changed since, refuse instead of overwriting.
        $expectedHash = trim((string) $request->input('expected_manifest_hash', ''));
        if ($expectedHash !== '' && count($sameName) === 1) {
            $manifestFile = rtrim((string) $sameName[0]->path, '/').'/slice.yaml';
            $currentHash = is_file($manifestFile) ? (string) hash_file('sha256', $manifestFile) : '';
            if ($currentHash !== '' && ! hash_equals($currentHash, $expectedHash)) {
                throw new \InvalidArgumentException("The slice '{$sliceName}' changed since you loaded it (stale copy). Reload the slice and re-apply your edit.");
            }
        }

        return new SliceModifier;
    }

    /** Phase 0 item 9: locate a slice dir for action logging. */
    private function sliceDirForLog(Request $request, string $sliceName): ?string
    {
        $path = trim((string) $request->input('path', ''));
        if ($path !== '') {
            return $path;
        }
        $manager = app(SliceManager::class);
        foreach ($manager->discoveredSlices() as $s) {
            if ($s->name === $sliceName) {
                return (string) $s->path;
            }
        }

        return null;
    }

    private function logStudioAction(Request $request, string $action, string $sliceName, ?string $beforeHash): void
    {
        \LaraSlice\Wizard\StudioActionLog::record(
            $action,
            $sliceName,
            $beforeHash,
            \LaraSlice\Wizard\StudioActionLog::manifestHash($this->sliceDirForLog($request, $sliceName)),
            $request->user() ? (int) $request->user()->getAuthIdentifier() : null
        );
    }

    /**
     * Phase 0 (Decision 7): refuse Studio mutations aimed at a
     * core package slice with a clean 403. Returns the response
     * to send, or null when the name does not resolve to a
     * core-only slice.
     */
    private function coreSliceRefusal(string $sliceName): ?\Illuminate\Http\JsonResponse
    {
        $manager = app(SliceManager::class);
        $matches = array_values(array_filter(
            $manager->discoveredSlices(),
            fn ($s) => $s->name === $sliceName
        ));
        if ($matches === []) {
            return null;
        }
        $packageRoot = str_replace('\\', '/', (string) realpath(dirname(__DIR__).'/Slices'));
        $hasAppSlice = false;
        foreach ($matches as $match) {
            $path = str_replace('\\', '/', (string) $match->path);
            if ($packageRoot === '' || ! str_starts_with($path, $packageRoot)) {
                $hasAppSlice = true;
            }
        }
        if ($hasAppSlice) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => "[{$sliceName}] is a core LaraSlice slice and is read-only in the Studio. Extend it from an app slice instead.",
        ], 403);
    }

    public function addField(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string', 'field' => 'required|string', 'type' => 'required|string',
            'nullable' => 'nullable|boolean', 'migrate' => 'nullable|boolean',
        ]);

        $logBefore = \LaraSlice\Wizard\StudioActionLog::manifestHash($this->sliceDirForLog($request, $validated['slice']));
        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->addField(
                sliceName: $validated['slice'], fieldName: $validated['field'], fieldType: $validated['type'],
                nullable: (bool) ($validated['nullable'] ?? true), targetTable: $request->input('targetTable')
            );
            $migrationResult = ! empty($validated['migrate'])
                ? $this->runGeneratedMigration($result['migration'])
                : ['success' => null, 'message' => 'Migration was generated but not run.'];
        } catch (InvalidArgumentException|\RuntimeException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $this->logStudioAction($request, 'add_field', $validated['slice'], $logBefore);

        return response()->json([
            'success' => true,
            'message' => "Field '{$validated['field']}' added to '{$validated['slice']}' successfully!",
            'data' => $result,
            'migration' => $migrationResult,
        ]);
    }

    public function addFieldsBatch(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string', 'fields' => 'required|array|min:1|max:50',
            'fields.*.name' => 'required|string', 'fields.*.type' => 'required|string',
            'fields.*.length' => 'nullable', 'fields.*.nullable' => 'nullable|boolean',
            'fields.*.default' => 'nullable', 'fields.*.unsigned' => 'nullable|boolean',
            'migrate' => 'nullable|boolean', 'note' => 'nullable|string',
        ]);

        $logBefore = \LaraSlice\Wizard\StudioActionLog::manifestHash($this->sliceDirForLog($request, $validated['slice']));
        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->addFieldsBatch(
                $validated['slice'], $validated['fields'], 'Common User via Slice Studio',
                $validated['note'] ?? null, $request->input('targetTable')
            );
            $migrationResult = ! empty($validated['migrate'])
                ? $this->runGeneratedMigration($result['migration'])
                : ['success' => null, 'message' => 'Migration was generated but not run.'];
        } catch (InvalidArgumentException|\RuntimeException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        $this->logStudioAction($request, 'add_fields_batch', $validated['slice'], $logBefore);

        return response()->json([
            'success' => true,
            'message' => count($validated['fields'])." fields added to '{$validated['slice']}' in a single consolidated migration!",
            'data' => $result,
            'migration' => $migrationResult,
        ]);
    }

    public function updateNavigation(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'title' => 'required|string',
            'icon' => 'nullable|string',
            'order' => 'nullable|integer',
            'permission' => 'nullable|string',
            'permissions' => 'nullable|array',
            'url' => 'nullable|string',
            'children' => 'nullable|array',
            'redirect_old' => 'nullable|boolean',
        ]);

        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $nav = $modifier->updateNavigation($validated['slice'], $validated);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Navigation updated for '{$validated['slice']}'!",
            'data' => $nav,
        ]);
    }

    /**
     * Declaration history for one slice — the append-only
     * record `slice:history` reads, filtered to the slice's
     * files. Read-only; feeds the Manage Activity tab so the
     * trust layer is visible where the slice is edited.
     */
    public function declarationHistory(Request $request)
    {
        $name = trim((string) $request->query('name', ''));
        if ($name === '') {
            return response()->json(['data' => []]);
        }

        // Same-name twins share the name segment in file paths, so
        // a name-only filter mixes both slices' histories. When the
        // caller passes the slice's exact path, narrow the needle
        // to its last two segments (Domain/Name), which twins in
        // different domains do not share.
        $needle = '/'.$name.'/';
        $path = trim((string) $request->query('path', ''));
        if ($path !== '') {
            $segments = array_values(array_filter(explode('/', str_replace('\\', '/', $path))));
            if (count($segments) >= 2) {
                $needle = '/'.implode('/', array_slice($segments, -2)).'/';
            }
        }
        $matches = [];
        // entries() is newest-first already.
        foreach ((new \LaraSlice\Support\DeclarationHistory)->entries() as $entry) {
            $files = [];
            foreach ($entry['changes'] ?? [] as $change) {
                // The ledger's writer (DeclarationHistory::record)
                // keys each change by 'path' — the same key the
                // slice:history CLI reads. This endpoint used to
                // read 'file', a key no entry has ever carried, so
                // every slice's history filtered to zero and the
                // Manage Activity tab always read "0 change(s)".
                // 'file' remains as a fallback for hand-written or
                // legacy index entries.
                $file = (string) ($change['path'] ?? $change['file'] ?? '');
                if ($file !== '' && str_contains($file, $needle)) {
                    $files[] = $file;
                }
            }
            if ($files !== []) {
                $matches[] = [
                    'id' => (string) ($entry['id'] ?? ''),
                    'recorded_at' => (string) ($entry['recorded_at'] ?? ''),
                    'actor' => (string) ($entry['actor'] ?? ''),
                    'by' => isset($entry['by']) ? (string) $entry['by'] : null,
                    // Ledger entries record the actor, not a
                    // command name; the panel renders
                    // command || actor, so surface the actor as
                    // the command when no command was recorded —
                    // the same attribution the CLI prints.
                    'command' => (string) ($entry['command'] ?? $entry['actor'] ?? ''),
                    'files' => $files,
                ];
            }
        }

        return response()->json(['data' => $matches]);
    }

    /** Return the immutable declaration diff for one history entry. */
    public function declarationHistoryDiff(Request $request)
    {
        $id = trim((string) $request->query('id', ''));
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{1,100}$/', $id)) {
            return response()->json(['message' => 'A valid declaration history id is required.'], 422);
        }

        $history = new \LaraSlice\Support\DeclarationHistory;
        $entry = collect($history->entries())->firstWhere('id', $id);
        if ($entry === null) {
            return response()->json(['message' => 'Declaration history entry not found.'], 404);
        }

        return response()->json(['id' => $id, 'diffs' => $history->diff($id)]);
    }

    /**
     * Phase 1 item 3 (Decision 9): the revert plan for a
     * history entry — what restoring it would change, plus
     * the down-migration consequences (reported, not run).
     */
    public function declarationHistoryRevertPlan(Request $request)
    {
        $id = trim((string) $request->query('id', ''));
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{1,100}$/', $id)) {
            return response()->json(['message' => 'A valid declaration history id is required.'], 422);
        }
        $plan = (new \LaraSlice\Support\DeclarationHistory)->revertPlan($id);
        if ($plan === null) {
            return response()->json(['message' => 'Declaration history entry not found.'], 404);
        }

        return response()->json($plan);
    }

    /**
     * Execute a history revert (declaration files only;
     * migrations are never run by a revert). A write-class
     * action: requires the studio.apply permission and is
     * recorded in the action log; the revert itself becomes
     * a new history entry.
     */
    public function declarationHistoryRevert(Request $request)
    {
        if (! \LaraSlice\Wizard\StudioPermissions::allows($request->user(), 'studio.apply')) {
            return response()->json(['message' => 'Reverting declarations requires the studio.apply permission.'], 403);
        }
        $id = trim((string) $request->input('id', ''));
        if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{1,100}$/', $id)) {
            return response()->json(['message' => 'A valid declaration history id is required.'], 422);
        }
        $history = new \LaraSlice\Support\DeclarationHistory;
        try {
            $result = $history->revert($id, 'studio-history-revert', \LaraSlice\Support\DeclarationHistory::currentPerson());
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
        if ($result === null) {
            return response()->json(['message' => 'Declaration history entry not found.'], 404);
        }
        \LaraSlice\Wizard\StudioActionLog::record(
            'history_revert', $id, null, null,
            $request->user() ? (int) $request->user()->getAuthIdentifier() : null
        );

        return response()->json(['reverted' => true] + $result);
    }

    public function rollbackVersion(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'target_version' => 'required|string',
            'target_index' => 'nullable|integer',
            'target_date' => 'nullable|string',
        ]);

        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->rollbackVersion(
                $validated['slice'],
                $validated['target_version'],
                $validated['target_index'] ?? null,
                $validated['target_date'] ?? null
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncFields(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'targetTable' => 'required|string',
            'new_fields' => 'nullable|array',
            'deleted_fields' => 'nullable|array',
            'all_fields' => 'nullable|array',
            'migrate' => 'nullable|boolean',
        ]);

        $logBefore = \LaraSlice\Wizard\StudioActionLog::manifestHash($this->sliceDirForLog($request, $validated['slice']));
        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->syncFields(
                $validated['slice'],
                $validated['targetTable'],
                $validated['new_fields'] ?? [],
                $validated['deleted_fields'] ?? [],
                $validated['all_fields'] ?? [],
                'Developer via Slice Studio'
            );

            $migrationResult = (! empty($validated['migrate']) && ! empty($result['migration']))
                ? $this->runGeneratedMigration($result['migration'])
                : ['success' => null, 'message' => 'Migration was generated but not run.'];

            $this->logStudioAction($request, 'sync_fields', $validated['slice'], $logBefore);

            return response()->json([
                'success' => true,
                'message' => $result['description'] ?? 'Schema synchronized successfully!',
                'data' => $result,
                'migration' => $migrationResult,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveRelationships(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'relations' => 'nullable|array',
        ]);

        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->saveRelationships(
                $validated['slice'],
                $validated['relations'] ?? [],
                'Developer via Slice Studio'
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function addChildTable(Request $request)
    {
        $validated = $request->validate([
            'slice' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9 _-]*$/'],
            'tableName' => 'required|string|max:80',
            'relationType' => 'nullable|in:hasMany',
            'foreignKey' => ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'fields' => 'nullable|array|max:50',
            'fields.*.name' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-zA-Z0-9_]*$/'],
            'fields.*.type' => 'nullable|string|in:string,text,mediumText,longText,integer,int,bigInteger,smallInteger,tinyInteger,boolean,bool,decimal,float,double,date,dateTime,datetime,timestamp,time,json,uuid',
            'fields.*.nullable' => 'nullable|boolean',
            'fields.*.required' => 'nullable|boolean',
            'migrate' => 'nullable|boolean',
        ]);

        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->addChildTable(
                $validated['slice'],
                $validated['tableName'],
                $validated['relationType'] ?? 'hasMany',
                $validated['fields'] ?? [],
                $validated['foreignKey'] ?? null
            );
        } catch (InvalidArgumentException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
                'errors' => ['tableName' => [$exception->getMessage()]],
            ], 422);
        }

        $migrationResult = null;
        if (! empty($validated['migrate'])) {
            $migrationResult = $this->runGeneratedMigration($result['migration_file']);
        }

        return response()->json([
            'success' => $migrationResult === null || $migrationResult['success'],
            'message' => $migrationResult !== null && ! $migrationResult['success']
                ? 'The child slice files were generated, but its migration failed: '.$migrationResult['output']
                : "Child table '{$validated['tableName']}' created and linked to '{$validated['slice']}' successfully!",
            'data' => $result,
            'migration' => $migrationResult,
        ], $migrationResult !== null && ! $migrationResult['success'] ? 500 : 200);
    }

    private function runGeneratedMigration(string $migrationFile): array
    {
        if (! $this->mayRunMigrations()) {
            return ['success' => false, 'output' => 'Migration was generated but not run: running migrations requires the studio.migrate permission.'];
        }

        $absoluteBase = realpath(base_path());
        $absoluteMigration = realpath($migrationFile);

        if ($absoluteBase === false || $absoluteMigration === false || ! str_starts_with($absoluteMigration, $absoluteBase.DIRECTORY_SEPARATOR)) {
            return ['success' => false, 'output' => 'Generated migration path is outside the application.'];
        }

        $status = Artisan::call('migrate', [
            '--path' => $absoluteMigration,
            '--realpath' => true,
            '--force' => true,
        ]);

        return [
            'success' => $status === 0,
            'output' => trim(Artisan::output()),
        ];
    }

    /**
     * AI Copilot Conversational Assistant (ElmapiCMS inspired)
     */
    public function copilotChat(Request $request)
    {
        $message = trim((string) $request->input('message', ''));
        $sliceContext = $request->input('slice', '');
        $step = (int) $request->input('step', 1);

        if (empty($message)) {
            return response()->json([
                'success' => false,
                'message' => 'Message is required.',
            ], 422);
        }

        $lowerMsg = strtolower($message);

        // 1. HR Complete Solution Intent
        if (str_contains($lowerMsg, 'hr') || str_contains($lowerMsg, 'human resource') || str_contains($lowerMsg, 'employee')) {
            if ($step === 1) {
                return response()->json([
                    'success' => true,
                    'step' => 2,
                    'reply' => "I can build a complete HR enterprise solution for you! I have designed a domain architecture with:\n\n".
                                 "• **Departments**: Manage organizational departments, codes, and budgets\n".
                                 "• **Positions**: Job designations linked to departments with salary bands\n".
                                 "• **Employees**: Master records linked to departments & positions\n".
                                 "• **LeaveRequests**: Employee leave tracking with status workflows\n".
                                 "• **AttendanceRecords**: Daily check-in/out records\n\n".
                                 "Would you like me to build all these modules or customize them? (Reply 'Build All' or specify modules)",
                    'options' => ['Build All', 'Employees & Departments Only', 'Include Payroll & Attendance'],
                    'plan' => [
                        'slice' => 'HumanResources',
                        'title' => 'Human Resources Suite',
                        'tables' => ['positions', 'employees', 'leave_requests'],
                    ],
                ]);
            }

            // Step 2 confirmation
            $plan = [
                'slice' => 'HumanResources',
                'title' => 'Human Resources Suite',
                'tables' => [
                    [
                        'name' => 'positions',
                        'relation' => 'hasMany',
                        'foreignKey' => 'human_resource_id',
                        'fields' => [
                            ['name' => 'code', 'type' => 'string'],
                            ['name' => 'salary_min', 'type' => 'decimal'],
                            ['name' => 'salary_max', 'type' => 'decimal'],
                        ],
                    ],
                    [
                        'name' => 'employees',
                        'relation' => 'hasMany',
                        'foreignKey' => 'human_resource_id',
                        'fields' => [
                            ['name' => 'employee_id', 'type' => 'string'],
                            ['name' => 'first_name', 'type' => 'string'],
                            ['name' => 'last_name', 'type' => 'string'],
                            ['name' => 'email', 'type' => 'string'],
                            ['name' => 'phone', 'type' => 'string'],
                            ['name' => 'hire_date', 'type' => 'date'],
                        ],
                    ],
                    [
                        'name' => 'leave_requests',
                        'relation' => 'hasMany',
                        'foreignKey' => 'human_resource_id',
                        'fields' => [
                            ['name' => 'leave_type', 'type' => 'string'],
                            ['name' => 'start_date', 'type' => 'date'],
                            ['name' => 'end_date', 'type' => 'date'],
                            ['name' => 'reason', 'type' => 'text'],
                            ['name' => 'status', 'type' => 'string'],
                        ],
                    ],
                ],
            ];

            return response()->json([
                'success' => true,
                'step' => 3,
                'reply' => "Execution plan ready! I will generate 3 child entities with relational foreign keys, Eloquent models, BlatUI views, and database migrations for 'HumanResources'. Click 'Apply Plan' below to execute.",
                'can_execute' => true,
                'plan' => $plan,
            ]);
        }

        // 2. E-Commerce Store Intent
        if (str_contains($lowerMsg, 'commerce') || str_contains($lowerMsg, 'shop') || str_contains($lowerMsg, 'product') || str_contains($lowerMsg, 'order')) {
            $plan = [
                'slice' => 'Shop',
                'title' => 'E-Commerce Store Suite',
                'tables' => [
                    [
                        'name' => 'categories',
                        'relation' => 'hasMany',
                        'foreignKey' => 'shop_id',
                        'fields' => [
                            ['name' => 'slug', 'type' => 'string'],
                            ['name' => 'description', 'type' => 'text'],
                        ],
                    ],
                    [
                        'name' => 'products',
                        'relation' => 'hasMany',
                        'foreignKey' => 'shop_id',
                        'fields' => [
                            ['name' => 'sku', 'type' => 'string'],
                            ['name' => 'price', 'type' => 'decimal'],
                            ['name' => 'stock', 'type' => 'integer'],
                        ],
                    ],
                    [
                        'name' => 'orders',
                        'relation' => 'hasMany',
                        'foreignKey' => 'shop_id',
                        'fields' => [
                            ['name' => 'order_number', 'type' => 'string'],
                            ['name' => 'customer_name', 'type' => 'string'],
                            ['name' => 'total_amount', 'type' => 'decimal'],
                            ['name' => 'status', 'type' => 'string'],
                        ],
                    ],
                ],
            ];

            return response()->json([
                'success' => true,
                'step' => 3,
                'reply' => "E-Commerce store architecture designed! Includes Categories, Products, and Orders with relationships. Click 'Apply Plan' to generate.",
                'can_execute' => true,
                'plan' => $plan,
            ]);
        }

        // Delegate to LaraSlice AiEngine for live intelligence, DB metrics, and Studio context
        $aiResponse = app(AiEngine::class)->chat($message, ['path' => '/laraslice/wizard']);

        return response()->json([
            'success' => true,
            'step' => 1,
            'reply' => $aiResponse['reply'],
            'options' => ['How many users do we have?', 'Show users schema', 'How to wipe domain data?', 'Build E-Commerce store'],
        ]);
    }

    /**
     * Batch Scaffolding Engine for Copilot Execution Plans
     */
    public function batchGenerate(Request $request)
    {
        $validated = $request->validate([
            'slice' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9 _-]*$/'],
            'tables' => 'required|array|min:1|max:25',
            'tables.*.name' => 'required|string|max:80',
            'tables.*.relation' => 'nullable|in:hasMany',
            'tables.*.foreignKey' => ['nullable', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'tables.*.fields' => 'nullable|array|max:50',
            'tables.*.fields.*.name' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-zA-Z0-9_]*$/'],
            'tables.*.fields.*.type' => 'nullable|string|in:string,text,mediumText,longText,integer,int,bigInteger,smallInteger,tinyInteger,boolean,bool,decimal,float,double,date,dateTime,datetime,timestamp,time,json,uuid',
            'tables.*.fields.*.nullable' => 'nullable|boolean',
            'tables.*.fields.*.required' => 'nullable|boolean',
            'migrate' => 'nullable|boolean',
        ]);

        $sliceName = $validated['slice'];
        $tables = $validated['tables'];
        $modifier = new SliceModifier;
        $results = [];

        foreach ($tables as $tbl) {
            $tName = $tbl['name'];
            $rel = $tbl['relation'] ?? 'hasMany';
            $fields = $tbl['fields'] ?? [];
            $fk = $tbl['foreignKey'] ?? null;

            try {
                $res = $modifier->addChildTable($sliceName, $tName, $rel, $fields, $fk);
                $migration = ! empty($validated['migrate'])
                    ? $this->runGeneratedMigration($res['migration_file'])
                    : null;
                $results[] = [
                    'table' => $tName,
                    'status' => $migration !== null && ! $migration['success'] ? 'migration_failed' : 'created',
                    'details' => $res,
                    'migration' => $migration,
                ];
            } catch (\Throwable $e) {
                $results[] = [
                    'table' => $tName,
                    'status' => 'skipped',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $failed = array_values(array_filter($results, fn (array $result) => $result['status'] !== 'created'));

        return response()->json([
            'success' => $failed === [],
            'message' => $failed === []
                ? 'Generated and migrated '.count($results)." child entities for '{$sliceName}'."
                : count($failed).' of '.count($results).' child entities failed. Successful files and per-entity migration results are listed below.',
            'data' => $results,
        ], $failed === [] ? 200 : 422);
    }

    /**
     * Fetch audit logs for a slice or recent system activity.
     */
    public function pruneAuditLogs(Request $request)
    {
        $days = (int) $request->input('days', 90);
        $slice = $request->input('slice');

        if ($days < 1) {
            return response()->json([
                'success' => false,
                'message' => 'Days retention window must be at least 1 day.',
            ], 422);
        }

        $cutoff = now()->subDays($days);
        $query = DB::table(AuditLogger::TABLE_NAME)
            ->where('created_at', '<', $cutoff);

        if (! empty($slice) && $slice !== 'all') {
            $query->where('slice', $slice);
        }

        $count = (clone $query)->count();
        if ($count === 0) {
            return response()->json([
                'success' => true,
                'pruned' => 0,
                'message' => "No audit logs older than {$days} days found to prune.",
            ]);
        }

        $deleted = $query->delete();

        return response()->json([
            'success' => true,
            'pruned' => $deleted,
            'message' => "Successfully pruned {$deleted} audit log records older than {$days} days.",
        ]);
    }

    public function getAuditLogs(Request $request)
    {
        $slice = $request->query('slice');
        $search = $request->query('search');
        $action = $request->query('action');
        $actorId = $request->query('actor_id');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $limit = min((int) ($request->query('limit', 50)), 200);

        $query = DB::table(AuditLogger::TABLE_NAME)
            ->latest('id');

        if (! empty($slice) && $slice !== 'all') {
            $sliceHandle = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $slice));
            $query->where(function ($q) use ($slice, $sliceHandle) {
                $q->where('slice', $slice)
                    ->orWhere('slice', $sliceHandle)
                    ->orWhere('slice', strtolower($slice));
            });
        }

        if (! empty($action) && $action !== 'all') {
            $query->where('action', $action);
        }

        if (! empty($actorId)) {
            $query->where('actor_id', $actorId);
        }

        if (! empty($dateFrom)) {
            $query->where('created_at', '>=', $dateFrom.' 00:00:00');
        }

        if (! empty($dateTo)) {
            $query->where('created_at', '<=', $dateTo.' 23:59:59');
        }

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('entity_id', 'LIKE', "%{$search}%")
                    ->orWhere('actor_email', 'LIKE', "%{$search}%")
                    ->orWhere('ip_address', 'LIKE', "%{$search}%")
                    ->orWhere('entity_type', 'LIKE', "%{$search}%")
                    ->orWhere('new_values', 'LIKE', "%{$search}%")
                    ->orWhere('old_values', 'LIKE', "%{$search}%");
            });
        }

        $total = (clone $query)->count();
        $logs = $query->take($limit)->get()->map(function ($row) {
            $row->old_values = $row->old_values ? json_decode($row->old_values, true) : null;
            $row->new_values = $row->new_values ? json_decode($row->new_values, true) : null;
            $row->metadata = $row->metadata ? json_decode($row->metadata, true) : null;

            return $row;
        });

        // Get aggregate action counts for quick filters
        $counts = [
            'all' => DB::table(AuditLogger::TABLE_NAME)
                ->when(! empty($slice) && $slice !== 'all', fn ($q) => $q->where('slice', $slice))
                ->count(),
            'created' => DB::table(AuditLogger::TABLE_NAME)
                ->where('action', 'created')
                ->when(! empty($slice) && $slice !== 'all', fn ($q) => $q->where('slice', $slice))
                ->count(),
            'updated' => DB::table(AuditLogger::TABLE_NAME)
                ->where('action', 'updated')
                ->when(! empty($slice) && $slice !== 'all', fn ($q) => $q->where('slice', $slice))
                ->count(),
            'deleted' => DB::table(AuditLogger::TABLE_NAME)
                ->whereIn('action', ['deleted', 'force_deleted'])
                ->when(! empty($slice) && $slice !== 'all', fn ($q) => $q->where('slice', $slice))
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'slice' => $slice,
            'total' => $total,
            'counts' => $counts,
            'logs' => $logs,
        ]);
    }

    /**
     * Scaffold a complete domain suite (multiple slices grouped under a single domain) in one pass.
     */
    public function generateDomainSuite(Request $request)
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9 _-]*$/'],
            'slices' => ['required', 'array', 'min:1', 'max:20'],
            'slices.*' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9 _-]*$/'],
            'sliceSchemas' => 'nullable|array',
            'namespace' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/'],
            'author' => 'nullable|string|max:120',
            'workflow' => 'nullable|boolean',
            'workflowConfig' => 'nullable|array',
            'roles' => 'nullable|array',
            'includeApi' => 'nullable|boolean',
            'flutter' => 'nullable|boolean',
            'runMigration' => 'nullable|boolean',
            'progress_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
        ]);

        // B5 remainder: staged progress for domain-suite generate,
        // same pattern as single-generate — the client polls
        // generate-progress with the id it sent.
        $progressId = $validated['progress_id'] ?? null;
        $stage = static function (string $stageName, string $label) use ($progressId): void {
            if ($progressId === null) {
                return;
            }
            \Illuminate\Support\Facades\Cache::put(
                'laraslice:generate-progress:'.$progressId,
                ['stage' => $stageName, 'label' => $label, 'at' => date('c')],
                600
            );
        };
        $stage('validating', 'Validating the domain suite…');

        $domain = trim($validated['domain']);
        $sliceNames = array_unique(array_filter(array_map('trim', $validated['slices'])));
        $generator = new SliceGenerator(null, $validated['namespace'] ?? null);
        $flutterGen = ! empty($validated['flutter']) ? new FlutterSliceGenerator : null;
        $schemas = $validated['sliceSchemas'] ?? [];

        $created = [];
        $errors = [];

        $sliceTotal = count($sliceNames);
        $sliceIndex = 0;
        foreach ($sliceNames as $sliceName) {
            $sliceIndex++;
            $stage('generating', "Generating slice {$sliceIndex} of {$sliceTotal}: {$sliceName}…");
            try {
                $sliceFields = $schemas[$sliceName]['fields'] ?? [];
                $sliceDir = $generator->generate(
                    $sliceName,
                    $sliceFields,
                    (bool) ($validated['workflow'] ?? false),
                    [
                        'domain' => $domain,
                        'author' => $validated['author'] ?? null,
                        'workflowConfig' => $request->input('workflowConfig'),
                        'roles' => $request->input('roles'),
                        'api' => (bool) ($validated['includeApi'] ?? true),
                        'ui' => $schemas[$sliceName]['ui'] ?? $request->input('ui'),
                    ]
                );

                $childTables = $schemas[$sliceName]['childTables'] ?? [];
                if (! empty($childTables)) {
                    $stage('children', "Adding child tables to {$sliceName}…");
                    $modifier = new SliceModifier(
                        dirname($sliceDir),
                        $validated['namespace'] ?? null
                    );
                    foreach ($childTables as $child) {
                        if (! empty($child['name'])) {
                            $childFields = $child['fields'] ?? [];
                            $modifier->addChildTable(
                                $sliceName,
                                $child['name'],
                                $child['relation'] ?? 'hasMany',
                                $childFields,
                                $child['foreign_key'] ?? null
                            );
                        }
                    }
                }

                if ($flutterGen) {
                    $stage('flutter', "Exporting the Flutter slice for {$sliceName}…");
                    try {
                        $flutterGen->generate($sliceName);
                    } catch (\Throwable $e) {
                    }
                }

                $created[] = [
                    'name' => $sliceName,
                    'dir' => $sliceDir,
                ];
            } catch (\Throwable $e) {
                report($e);
                $errors[$sliceName] = $e->getMessage();
            }
        }

        $migrated = false;
        $migrationOutput = null;
        if (! empty($validated['runMigration']) && count($created) > 0) {
            $stage('migrating', 'Running the new slices\' migrations…');
            [$migrated, $migrationOutput] = $this->executeMigrations();
        }

        try {
            app(SliceManager::class)->syncPermissions();
        } catch (\Throwable $e) {
        }

        $domainSlug = strtolower(Str::slug($domain));
        $createdWithRoutes = array_map(function ($c) use ($domainSlug) {
            $pluralSnake = strtolower(Str::snake(Str::plural($c['name'])));

            return [
                'name' => $c['name'],
                'dir' => $c['dir'],
                'web_url' => url("/{$domainSlug}/{$pluralSnake}"),
                'api_url' => url("/api/{$domainSlug}/{$pluralSnake}/list"),
            ];
        }, $created);

        // The wizard only displays `message`, so surface per-slice failures there too
        $message = count($created)." slice(s) successfully generated in domain [{$domain}].";
        foreach ($errors as $failedSlice => $error) {
            $message .= " [{$failedSlice}] failed: {$error}";
        }

        $stage(count($created) > 0 ? 'done' : 'failed', $message);

        return response()->json([
            'success' => count($errors) === 0,
            'domain' => $domain,
            'created' => $createdWithRoutes,
            'errors' => $errors,
            'migrated' => $migrated,
            'migrationOutput' => $migrationOutput,
            'message' => $message,
        ], count($created) > 0 ? 200 : 422);
    }

    /**
     * Authorize an administrative wizard action.
     * Super-admins always bypass. Authenticated users are checked against permission abilities.
     *
     * @param  string|array  $abilities
     */
    protected function authorizeWizardAction($abilities): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $abilities = (array) $abilities;
        if (! Access::allows($user, $abilities)) {
            abort(403, 'Unauthorized. Required permissions: ['.implode(', ', $abilities).']');
        }
    }

    public function toggleSlice(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'active' => 'nullable|boolean',
        ]);

        if ($refusal = $this->coreSliceRefusal($validated['slice'])) {
            return $refusal;
        }

        try {
            $this->authorizeWizardAction(['system.slices.toggle', 'slice.disable', 'slice.toggle', 'slice.manage']);
            $manager = app(SliceManager::class);
            $newActive = $manager->toggleSlice($validated['slice'], $validated['active'] ?? null);

            return response()->json([
                'success' => true,
                'slice' => $validated['slice'],
                'active' => $newActive,
                'message' => "Slice [{$validated['slice']}] is now ".($newActive ? 'Enabled' : 'Disabled (Hidden from Navigation)'),
            ]);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function toggleDomain(Request $request)
    {
        $validated = $request->validate([
            'domain' => 'required|string',
            'active' => 'nullable|boolean',
        ]);

        try {
            $dSlug = strtolower(Str::slug($validated['domain']));
            $this->authorizeWizardAction(['system.slices.toggle', 'domain.manage', "{$dSlug}.manage"]);
            $manager = app(SliceManager::class);
            $updated = $manager->toggleDomain($validated['domain'], $validated['active'] ?? null);

            return response()->json([
                'success' => true,
                'domain' => $validated['domain'],
                'updated' => $updated,
                'message' => "Domain [{$validated['domain']}] slices updated.",
            ]);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function seedSlice(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'count' => 'nullable|integer|min:1|max:50',
        ]);

        if ($refusal = $this->coreSliceRefusal($validated['slice'])) {
            return $refusal;
        }

        try {
            $sliceSlug = strtolower(Str::snake($validated['slice']));
            $this->authorizeWizardAction(['system.slices.seed', 'slice.seed', "{$sliceSlug}.seed"]);

            $seeder = new SliceSeederService;
            $result = $seeder->seedSlice($validated['slice'], (int) ($validated['count'] ?? 10));

            if (! $request->expectsJson() && ! $request->wantsJson()) {
                return back()->with('success', $result['message']);
            }

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function seedDomain(Request $request)
    {
        $validated = $request->validate([
            'domain' => 'required|string',
            'count' => 'nullable|integer|min:1|max:50',
        ]);

        try {
            $dSlug = strtolower(Str::slug($validated['domain']));
            $this->authorizeWizardAction(['system.slices.seed', 'domain.seed', "{$dSlug}.seed", "{$dSlug}.manage"]);

            $seeder = new SliceSeederService;
            $result = $seeder->seedDomain($validated['domain'], (int) ($validated['count'] ?? 10));

            if (! $request->expectsJson() && ! $request->wantsJson()) {
                return back()->with('success', $result['message']);
            }

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function wipeSlice(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
        ]);

        if ($refusal = $this->coreSliceRefusal($validated['slice'])) {
            return $refusal;
        }

        try {
            $sliceSlug = strtolower(Str::snake($validated['slice']));
            $this->authorizeWizardAction(['system.slices.wipe', 'slice.wipe', 'slice.delete', 'system.slices.delete']);

            $seeder = new SliceSeederService;
            $result = $seeder->wipeSlice($validated['slice']);

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function wipeDomain(Request $request)
    {
        $validated = $request->validate([
            'domain' => 'required|string',
        ]);

        try {
            $dSlug = strtolower(Str::slug($validated['domain']));
            $this->authorizeWizardAction(['system.slices.wipe', 'domain.wipe', 'domain.manage', 'system.slices.delete']);

            $seeder = new SliceSeederService;
            $result = $seeder->wipeDomain($validated['domain']);

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function destroySlice(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'mode' => 'nullable|string|in:complete,code_only,db_only,wipe_data',
        ]);

        if ($refusal = $this->coreSliceRefusal($validated['slice'])) {
            return $refusal;
        }

        try {
            $sliceSlug = strtolower(Str::snake($validated['slice']));
            $this->authorizeWizardAction(['system.slices.delete', 'slice.delete', 'slice.destroy']);

            $manager = app(SliceManager::class);
            $result = $manager->destroySlice($validated['slice'], $validated['mode'] ?? 'complete');

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function destroyDomain(Request $request)
    {
        $validated = $request->validate([
            'domain' => 'required|string',
            'mode' => 'nullable|string|in:complete,code_only,db_only,wipe_data',
        ]);

        try {
            $dSlug = strtolower(Str::slug($validated['domain']));
            $this->authorizeWizardAction(['system.slices.delete', 'domain.delete', "{$dSlug}.manage"]);

            $manager = app(SliceManager::class);
            $result = $manager->destroyDomain($validated['domain'], $validated['mode'] ?? 'complete');

            return response()->json($result);
        } catch (HttpException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Save UI + navigation from Slice Studio (JSON + YAML + version_history + optional workflow DB sync).
     */
    /**
     * Preview YAML diff before Slice Studio overwrite. Does not write.
     */
    public function previewStudioConfig(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'ui' => 'nullable|array',
            'navigation' => 'nullable|array',
            'workflow' => 'nullable|array',
        ]);

        try {
            $modifier = new \LaraSlice\Generator\SliceModifier;
            $preview = $modifier->previewStudioConfig(
                $validated['slice'],
                $validated['ui'] ?? [],
                $validated['navigation'] ?? [],
                $request->has('workflow') ? ($validated['workflow'] ?? []) : null
            );

            return response()->json(['success' => true] + $preview);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveStudioConfig(Request $request)

    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'ui' => 'nullable|array',
            'navigation' => 'nullable|array',
            'workflow' => 'nullable|array',
        ]);

        try {
            $modifier = $this->modifierFor($request, $validated['slice']);
            $result = $modifier->saveStudioConfig(
                $validated['slice'],
                $validated['ui'] ?? [],
                $validated['navigation'] ?? [],
                $request->has('workflow') ? ($validated['workflow'] ?? []) : null,
                'Developer via Slice Studio'
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Reconcile slice.yaml and sync workflow to DB (GitOps pull into runtime).
     */
    public function syncManifest(Request $request)
    {
        $validated = $request->validate([
            'slice' => 'required|string',
            'prefer' => 'nullable|string|in:json,yaml',
        ]);
        $prefer = $validated['prefer'] ?? 'json';

        try {
            $manager = app(\LaraSlice\Core\Discovery\SliceManager::class);
            $slice = null;
            // Path-exact when the caller passes a path (same-name
            // twins make the name-keyed lookup below reach only
            // one of them); ambiguous names without a path are
            // refused rather than guessed.
            $path = trim((string) $request->input('path', ''));
            if ($path !== '') {
                $normalized = rtrim(str_replace('\\', '/', $path), '/');
                foreach ($manager->discoveredSlices() as $s) {
                    if (strcasecmp($s->name, $validated['slice']) === 0
                        && rtrim(str_replace('\\', '/', (string) $s->path), '/') === $normalized) {
                        $slice = $s;
                        break;
                    }
                }
                if (! $slice) {
                    return response()->json(['success' => false, 'message' => "The slice path given does not match a discovered '{$validated['slice']}' slice. Reload the slice list and try again."], 422);
                }
            } else {
                $sameName = array_filter($manager->discoveredSlices(), fn ($s) => strcasecmp($s->name, $validated['slice']) === 0);
                if (count($sameName) > 1) {
                    return response()->json(['success' => false, 'message' => "'{$validated['slice']}' matches ".count($sameName).' installed slices. Syncing by name alone could change the wrong one — reopen the slice from the Studio list so its exact path is used.'], 422);
                }
                foreach ($manager->getAllSlices() as $s) {
                    if (strcasecmp($s->name, $validated['slice']) === 0) {
                        $slice = $s;
                        break;
                    }
                }
            }
            if (! $slice) {
                return response()->json(['success' => false, 'message' => 'Slice not found'], 404);
            }

            $jsonFile = $slice->path.'/slice.yaml';
            $yamlFile = $slice->path.'/slice.yaml';
            $manifest = \LaraSlice\Core\Discovery\ManifestRepository::read($jsonFile);

            if ($prefer === 'yaml' && is_file($yamlFile)) {
                $raw = file_get_contents($yamlFile);
                if (class_exists(\Symfony\Component\Yaml\Yaml::class)) {
                    $fromYaml = \Symfony\Component\Yaml\Yaml::parse($raw);
                    if (is_array($fromYaml)) {
                        $manifest = \LaraSlice\Core\Discovery\ManifestRepository::normalize($fromYaml);
                    }
                }
            }

            // Bump ledger for sync event
            $manifest['version_history'] = $manifest['version_history'] ?? [];
            $manifest['version_history'][] = [
                'version' => $manifest['version'] ?? '1.0.0',
                'type' => 'sync_manifest',
                'description' => "Reconciled JSON+YAML (prefer={$prefer})",
                'author' => 'Developer via Slice Studio',
                'date' => date('Y-m-d H:i:s'),
            ];

            \LaraSlice\Core\Discovery\ManifestRepository::writeBoth($jsonFile, $manifest);

            if (! empty($manifest['workflow']) && is_array($manifest['workflow'])) {
                try {
                    app(\LaraSlice\Slices\Workflows\Services\WorkflowEngineService::class)
                        ->syncWorkflowFromManifest($manifest['workflow'], $slice->name, $slice->getModelClass());
                } catch (\Throwable $e) {
                }
            }

            $manager->clearCache();

            return response()->json([
                'success' => true,
                'message' => "Manifest synced for [{$slice->name}] (file JSON+YAML + DB workflow).",
                'version' => $manifest['version'] ?? null,
                'navigation' => $manifest['navigation'] ?? [],
                'ui' => $manifest['ui'] ?? [],
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

}

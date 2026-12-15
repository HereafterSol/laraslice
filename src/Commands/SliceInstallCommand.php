<?php

namespace LaraSlice\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\View\TaskResult;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaraSlice\Commands\Concerns\JsonOutput;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Support\AgentGuide;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Users\Models\User;
use Symfony\Component\Process\Process;

class SliceInstallCommand extends Command
{
    use JsonOutput;

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'slice:install 
                            {--force : Overwrite existing welcome page and files}
                            {--skip-npm : Skip automatic npm install if node_modules is missing}
                            {--enable-studio : Opt in to Slice Studio (writes LARASLICE_WIZARD_ENABLED=true to .env, local only); Studio is off by default and the installer never enables it without this flag}
                            {--email=admin@laraslice.com : Super admin email}
                            {--password= : Super admin password (a random one is generated when omitted)} {--json : Emit one JSON object instead of text}';

    /**
     * The console command description.
     */
    protected $description = 'Install and initialize LaraSlice: publish landing page, run migrations, and seed default Super Admin';

    /** Files already in the app were left alone because they may be customised */
    protected int $skippedFiles = 0;

    /** No config/laraslice.php yet: the starter replaces Laravel's default welcome page, app.css and app.js */
    protected bool $firstInstall = false;

    /**
     * Steps that failed (frontend install/build, Vite wiring). A non-empty
     * list means the install is NOT a success: the final banner, the JSON
     * payload and the exit code all say so (R31: the installer used to
     * print 🎉 + exit 0 after a failed front-end build).
     *
     * @var list<string>
     */
    protected array $failures = [];

    public function handle(): int
    {
        $this->beginJson();
        $this->firstInstall = ! File::exists(config_path('laraslice.php'));

        $this->components->info('⚡ Installing LaraSlice Enterprise Framework...');

        // 1. Publish Configuration
        $this->components->task('Publishing LaraSlice configuration', function () {
            // An existing config/laraslice.php is kept unless --force is given
            Artisan::call('vendor:publish', ['--tag' => 'laraslice-config', '--force' => (bool) $this->option('force')]);
            Artisan::call('vendor:publish', ['--tag' => 'laraslice-kits', '--force' => (bool) $this->option('force')]);

            return true;
        });

        // 2. Publish Welcome Landing Page & BlatUI Starter Views
        $this->components->task('Publishing LaraSlice Starter Layout & BlatUI Components', function () {
            $starterViewsDir = __DIR__.'/../../resources/stubs/starter/views';

            if (File::isDirectory($starterViewsDir)) {
                // Copy welcome page
                $welcomeSource = $starterViewsDir.'/welcome.blade.php';
                $welcomeDest = resource_path('views/welcome.blade.php');
                if (File::exists($welcomeSource)) {
                    $this->publishFile($welcomeSource, $welcomeDest);
                }

                // Copy dashboard-01 layouts
                $layoutsSource = $starterViewsDir.'/layouts';
                $layoutsDest = resource_path('views/layouts');
                if (File::isDirectory($layoutsSource)) {
                    $this->publishDirectory($layoutsSource, $layoutsDest);
                }

                // Copy BlatUI UI components
                $componentsSource = $starterViewsDir.'/components';
                $componentsDest = resource_path('views/components');
                if (File::isDirectory($componentsSource)) {
                    $this->publishDirectory($componentsSource, $componentsDest);
                }
            }

            // Copy CSS assets (blatui.css, etc.)
            $cssSource = __DIR__.'/../../resources/stubs/starter/css';
            $cssDest = resource_path('css');
            if (File::isDirectory($cssSource)) {
                $this->publishDirectory($cssSource, $cssDest);
            }

            // Copy JS assets (blatui.js, blatui-core.js, etc.)
            $jsSource = __DIR__.'/../../resources/stubs/starter/js';
            $jsDest = resource_path('js');
            if (File::isDirectory($jsSource)) {
                $this->publishDirectory($jsSource, $jsDest);
            }

            return true;
        });

        // 2b. Generate the AI guide (AGENTS.md + CLAUDE.md import shim).
        // An existing AGENTS.md is kept (it may be hand-curated) unless
        // --force; existing installs can adopt it later via
        // `php artisan slice:index --agents`.
        $this->components->task('Generating AGENTS.md (AI guide) & CLAUDE.md shim', function () {
            $status = AgentGuide::write((bool) $this->option('force'));
            if ($status['AGENTS.md'] === 'kept') {
                $this->skippedFiles++;
            }
            if ($status['CLAUDE.md'] === 'kept') {
                $this->skippedFiles++;
            }

            return true;
        });

        // 3. Run Database Migrations (including Sanctum's token table for the API slices)
        $this->components->task('Running database migrations', function () {
            $existingTokens = glob(database_path('migrations/*_create_personal_access_tokens_table.php')) ?: [];
            if (count($existingTokens) > 1) {
                // Deduplicate any repeated sanctum migration files to prevent SQL 1050 crashes
                sort($existingTokens);
                for ($i = 1; $i < count($existingTokens); $i++) {
                    @unlink($existingTokens[$i]);
                }
            }

            // The ApiTokens slice ships a create-if-missing heal
            // migration for personal_access_tokens (with revocation
            // columns). Publishing Sanctum's create migration on top
            // of it crashes every fresh install: the heal (earlier
            // timestamp) creates the table, then Sanctum's published
            // create runs and dies with "table already exists"
            // (reproduced 2x, R31 installer P0). Heal shipped =>
            // publish skip; Sanctum's migration is only published
            // when no heal is present.
            $healShipped = File::exists(__DIR__.'/../Slices/ApiTokens/Migrations/2026_12_12_000011_create_personal_access_tokens_if_missing.php');
            if ($healShipped) {
                // An app that already published Sanctum's create
                // migration (e.g. a crashed earlier install) would
                // still crash on migrate; guard it idempotently.
                foreach ($existingTokens as $tokenMigration) {
                    $this->guardTokenCreateMigration($tokenMigration);
                }
            } elseif (! Schema::hasTable('personal_access_tokens') && empty($existingTokens)) {
                Artisan::call('vendor:publish', ['--tag' => 'sanctum-migrations']);
            }
            Artisan::call('migrate', ['--force' => true]);

            return true;
        });

        // 4. Seed Super Admin User, Role & Permissions
        $email = $this->option('email');
        $passwordGiven = filled($this->option('password'));
        $password = $passwordGiven ? (string) $this->option('password') : Str::password(20);
        $adminCreated = false;

        $this->components->task('Seeding Super Admin user ['.$email.'] & RBAC permissions', function () use ($email, $password, $passwordGiven, &$adminCreated) {
            // Find or create role
            $role = null;
            if (class_exists(Role::class)) {
                $role = Role::firstOrCreate(
                    ['slug' => 'super-admin'],
                    [
                        'name' => 'Super Administrator',
                        'description' => 'Full unrestricted system-wide access to all slices and settings',
                    ]
                );
            } elseif (Schema::hasTable('roles')) {
                DB::table('roles')->updateOrInsert(
                    ['slug' => 'super-admin'],
                    [
                        'name' => 'Super Administrator',
                        'description' => 'Full unrestricted system-wide access to all slices and settings',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $role = DB::table('roles')->where('slug', 'super-admin')->first();
            }

            // Provision the super-dev (platform developer) role. This role is the
            // developer master key: whole-system access including all studios, and
            // it is immune to legacy data ports (ETL never wipes auth tables).
            $devRole = null;
            if (class_exists(Role::class)) {
                $devRole = Role::firstOrCreate(
                    ['slug' => 'super-dev'],
                    [
                        'name' => 'Platform Developer',
                        'description' => 'Framework developer master key: whole-system access including Slice Studio, Blueprint Studio and Porting Studio. Immune to legacy data ports.',
                    ]
                );
            } elseif (Schema::hasTable('roles')) {
                DB::table('roles')->updateOrInsert(
                    ['slug' => 'super-dev'],
                    [
                        'name' => 'Platform Developer',
                        'description' => 'Framework developer master key: whole-system access including Slice Studio, Blueprint Studio and Porting Studio. Immune to legacy data ports.',
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $devRole = DB::table('roles')->where('slug', 'super-dev')->first();
            }

            // Create admin user using standard User model or Slice User model
            $userModelClass = config('auth.providers.users.model', User::class);
            if (! class_exists($userModelClass)) {
                $userModelClass = User::class;
            }

            // Re-running the installer never resets an existing account's password unless asked to
            $user = $userModelClass::where('email', $email)->first();
            if (! $user) {
                $user = $userModelClass::create([
                    'name' => 'Administrator',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'status' => 'active',
                ]);
                $adminCreated = true;
            } elseif ($passwordGiven) {
                $user->forceFill(['password' => Hash::make($password)])->save();
                $adminCreated = true;
            }

            // Ensure super-admin role is attached to user in role_user table
            if (isset($role) && isset($user->id) && Schema::hasTable('role_user')) {
                DB::table('role_user')->updateOrInsert(
                    ['role_id' => $role->id, 'user_id' => $user->id],
                    ['role_id' => $role->id, 'user_id' => $user->id]
                );
            }

            // The installing admin is also the platform developer: attach super-dev.
            // Whole-system access for the developer persona, surviving future data ports.
            if (isset($devRole) && isset($user->id) && Schema::hasTable('role_user')) {
                DB::table('role_user')->updateOrInsert(
                    ['role_id' => $devRole->id, 'user_id' => $user->id],
                    ['role_id' => $devRole->id, 'user_id' => $user->id]
                );
            }

            // Sync all permissions from active slices and assign to super-admin
            try {
                $sliceManager = app(SliceManager::class);
                $sliceManager->syncPermissions();
            } catch (\Throwable $e) {
            }

            // Inject HasSlicePermissions trait into app/Models/User.php if missing
            $userModelFile = app_path('Models/User.php');
            if (File::exists($userModelFile)) {
                $userModelContent = File::get($userModelFile);
                if (! str_contains($userModelContent, 'HasSlicePermissions')) {
                    // Append to the first trait `use` in the class body, whatever traits it lists
                    // (e.g. `use HasApiTokens, HasFactory, Notifiable;`), else add a new one.
                    $classTraitPattern = '/(class\s+User\b[^{]*\{.*?^\s*use\s+)([^;]+);/ms';
                    if (preg_match($classTraitPattern, $userModelContent)) {
                        $userModelContent = preg_replace($classTraitPattern, '$1$2, HasSlicePermissions;', $userModelContent, 1);
                    } else {
                        $userModelContent = preg_replace(
                            '/(class\s+User\b[^{]*\{)/',
                            "$1\n    use HasSlicePermissions;\n",
                            $userModelContent,
                            1
                        );
                    }

                    $userModelContent = preg_replace(
                        '/(namespace\s+App\\\\Models;)/',
                        "$1\n\nuse LaraSlice\\Core\\Security\\Traits\\HasSlicePermissions;",
                        $userModelContent,
                        1
                    );
                    File::put($userModelFile, $userModelContent);
                }
            }

            // Inject Sanctum's HasApiTokens trait into app/Models/User.php
            // if missing — the ApiTokens slice issues tokens through
            // $user->createToken(); without the trait, issuing fails with
            // BadMethodCallException on real installs (framework tests use
            // the package User model, which already carries it, so only
            // the install path exposed this). Sanctum is a hard
            // framework dependency, so the trait is always safe to add.
            if (File::exists($userModelFile)) {
                $userModelContent = File::get($userModelFile);
                if (! str_contains($userModelContent, 'HasApiTokens')) {
                    $classTraitPattern = '/(class\s+User\b[^{]*\{.*?^\s*use\s+)([^;]+);/ms';
                    if (preg_match($classTraitPattern, $userModelContent)) {
                        $userModelContent = preg_replace($classTraitPattern, '$1$2, HasApiTokens;', $userModelContent, 1);
                    } else {
                        $userModelContent = preg_replace(
                            '/(class\s+User\b[^{]*\{)/',
                            "$1\n    use HasApiTokens;\n",
                            $userModelContent,
                            1
                        );
                    }

                    $userModelContent = preg_replace(
                        '/(namespace\s+App\\\\Models;)/',
                        "$1\n\nuse Laravel\\Sanctum\\HasApiTokens;",
                        $userModelContent,
                        1
                    );
                    File::put($userModelFile, $userModelContent);
                }
            }

            return true;
        });

        // Slice Studio is off by default (it writes code) and stays off:
        // the installer enables it only on the explicit --enable-studio
        // opt-in, local only (R31: a local install used to silently turn
        // it on, contradicting the default-off contract).
        $studioEnabled = (bool) config('laraslice.wizard.enabled');
        if (self::studioEnableDecision((bool) $this->option('enable-studio'), $studioEnabled, app()->isLocal())) {
            $studioEnabled = $this->enableStudioInEnv();
        } elseif ($this->option('enable-studio') && ! $studioEnabled && ! app()->isLocal()) {
            $this->components->warn('--enable-studio ignored outside local: Slice Studio stays disabled (set LARASLICE_WIZARD_ENABLED=true yourself only where the wizard environment allowlist permits it).');
        }

        // 5. Ensure frontend dependencies & run npm install
        if (! $this->option('skip-npm') && File::exists(base_path('package.json'))) {
            $needed = [
                '@alpinejs/anchor' => '^3.14.8',
                '@alpinejs/collapse' => '^3.14.8',
                '@alpinejs/focus' => '^3.14.8',
                '@floating-ui/dom' => '^1.6.12',
                '@tailwindcss/vite' => '^4.0.0',
                'alpinejs' => '^3.14.8',
                'tailwindcss' => '^4.0.0',
            ];

            $this->components->task('Configuring frontend packages in package.json', function () use ($needed) {
                $pkgPath = base_path('package.json');
                $pkg = json_decode(File::get($pkgPath), true);
                if (is_array($pkg)) {
                    $changed = false;
                    foreach ($needed as $dep => $ver) {
                        if (! isset($pkg['devDependencies'][$dep]) && ! isset($pkg['dependencies'][$dep])) {
                            $pkg['devDependencies'][$dep] = $ver;
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        File::put($pkgPath, json_encode($pkg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    }
                }

                return true;
            });

            // blatui.css uses Tailwind v4 (`@import 'tailwindcss'`), which needs the Vite plugin
            $viteConfigPath = collect(['vite.config.js', 'vite.config.mjs', 'vite.config.ts'])
                ->map(fn ($file) => base_path($file))
                ->first(fn ($path) => File::exists($path));

            if ($viteConfigPath && ! str_contains(File::get($viteConfigPath), '@tailwindcss/vite')) {
                $this->components->task('Registering Tailwind CSS v4 plugin in '.basename($viteConfigPath), function () use ($viteConfigPath) {
                    $viteConfig = File::get($viteConfigPath);
                    if (! preg_match('/plugins\s*:\s*\[/', $viteConfig)) {
                        $this->components->warn("Add `tailwindcss()` from '@tailwindcss/vite' to the Vite plugins manually.");
                        $this->failures[] = 'vite_tailwind_plugin_not_registered';

                        return $this->taskResult(false);
                    }

                    $viteConfig = preg_replace('/plugins\s*:\s*\[/', "$0\n        tailwindcss(),", $viteConfig, 1);
                    $viteConfig = preg_replace('/^(import\s.+;[ \t]*\R)(?!\s*import\s)/m', "$1import tailwindcss from '@tailwindcss/vite';\n", $viteConfig, 1);
                    File::put($viteConfigPath, $viteConfig);

                    return true;
                });
            }

            $missingNodeModules = collect(array_keys($needed))
                ->contains(fn ($dep) => ! File::exists(base_path('node_modules/'.$dep)));

            if ($missingNodeModules) {
                $this->components->task('Installing Node dependencies (npm install)', function () {
                    try {
                        $process = Process::fromShellCommandline('npm install', base_path());
                        $process->setTimeout(600);
                        $process->run();
                        if (! $process->isSuccessful()) {
                            $this->failures[] = 'npm_install_failed';
                        }

                        return $this->taskResult($process->isSuccessful());
                    } catch (\Throwable $e) {
                        $this->components->warn('npm install failed: '.$e->getMessage());
                        $this->failures[] = 'npm_install_failed';

                        return $this->taskResult(false);
                    }
                });
            }

            $this->buildFrontend();
        }

        $this->newLine();
        if ($this->failures === []) {
            $this->components->info('🎉 LaraSlice installed and configured successfully!');
        } else {
            $this->components->error('LaraSlice install incomplete: '.implode(', ', $this->failures).'. Fix the failed step(s) above and re-run `php artisan slice:install`.');
        }
        $this->table(
            ['Resource', 'URL / Detail'],
            [
                ['Landing Page', url('/')],
                ['Login Portal', url('/login')],
                ['Slice Studio', $studioEnabled ? url('/laraslice/wizard') : 'disabled: set LARASLICE_WIZARD_ENABLED=true in .env (local development only)'],
                ['Super Admin Email', $email],
                ['Super Admin Password', $adminCreated ? $password : '(unchanged: account already existed)'],
            ]
        );

        if ($this->skippedFiles > 0) {
            $this->components->info("Kept {$this->skippedFiles} starter file(s) that already exist in your app. Use --force to overwrite them.");
        }

        if ($adminCreated && ! $passwordGiven) {
            $this->components->warn('This generated password is shown only once. Store it now and change it after signing in.');
        }

        $this->line('<fg=gray>Run <fg=yellow>php artisan serve</> and visit <fg=cyan>'.url('/login').'</> to begin!</>');
        $this->newLine();

        if ($this->wantsJson()) {
            // Never the password: JSON output is for agents/logs.
            return $this->emitJson(['success' => $this->failures === [], 'command' => 'slice:install',
                'failures' => $this->failures,
                'first_install' => $this->firstInstall, 'skipped_files' => $this->skippedFiles,
                'admin_email' => (string) $this->option('email'), 'admin_created' => $adminCreated], $this->installResult());
        }

        return $this->installResult();
    }

    /**
     * Make an already-published Sanctum create migration idempotent:
     * if the heal migration created the table first, the create must
     * no-op instead of crashing the install. Only the unguarded
     * `Schema::create('personal_access_tokens', ...)` shape is
     * patched; anything else is left untouched.
     */
    protected function guardTokenCreateMigration(string $path): void
    {
        $contents = (string) @file_get_contents($path);
        if ($contents === ''
            || str_contains($contents, "Schema::hasTable('personal_access_tokens')")
            || ! str_contains($contents, "Schema::create('personal_access_tokens'")) {
            return;
        }

        $patched = preg_replace(
            "/(function up\(\)[^{]*\{)/",
            "$1\n        if (Schema::hasTable('personal_access_tokens')) {\n            return;\n        }\n",
            $contents,
            1
        );

        if (is_string($patched) && $patched !== $contents) {
            File::put($path, $patched);
        }
    }

    /** Exit code honesty: any failed step fails the command. */
    protected function installResult(): int
    {
        return $this->failures === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Studio default-off enforcement: only an explicit opt-in on a local
     * install may enable it, and never when it is already enabled (the
     * existing .env/config decision stands).
     */
    protected static function studioEnableDecision(bool $optedIn, bool $alreadyEnabled, bool $isLocal): bool
    {
        return $optedIn && ! $alreadyEnabled && $isLocal;
    }

    /**
     * Copy a starter file into the app. On a re-run an existing file is kept (it may be customised) unless --force.
     */
    protected function publishFile(string $source, string $destination): void
    {
        if (File::exists($destination) && ! $this->option('force') && ! $this->firstInstall) {
            $this->skippedFiles++;

            return;
        }

        File::ensureDirectoryExists(dirname($destination));
        File::copy($source, $destination);
    }

    protected function publishDirectory(string $source, string $destination): void
    {
        foreach (File::allFiles($source) as $file) {
            $this->publishFile($file->getPathname(), $destination.DIRECTORY_SEPARATOR.$file->getRelativePathname());
        }
    }

    /**
     * Add LARASLICE_WIZARD_ENABLED=true to .env unless the key is already set (to anything).
     */
    protected function enableStudioInEnv(): bool
    {
        $envFile = app()->environmentFilePath();
        if (! File::exists($envFile) || preg_match('/^LARASLICE_WIZARD_ENABLED=/m', File::get($envFile))) {
            return false;
        }

        File::append($envFile, PHP_EOL.'# Slice Studio writes code and runs migrations: keep it off outside local development'.PHP_EOL.'LARASLICE_WIZARD_ENABLED=true'.PHP_EOL);
        config(['laraslice.wizard.enabled' => true]);
        $this->components->info('Enabled Slice Studio for local development (LARASLICE_WIZARD_ENABLED=true in .env).');

        return true;
    }

    /**
     * Build the starter assets so the app is usable without `npm run dev`. Without a build the
     * layout falls back to CDN Tailwind, where dropdowns and other BlatUI widgets are not positioned.
     */
    protected function buildFrontend(): bool
    {
        if (! File::exists(base_path('node_modules'))) {
            // Reached only when npm was not skipped and package.json
            // exists: no node_modules means the build cannot run, and
            // that is a failed install step, not a silent pass.
            $this->failures[] = 'frontend_build_not_run_no_node_modules';
            $this->components->warn('Front-end build not run: node_modules is missing. Run `npm install`, then `npm run build`.');

            return false;
        }

        $output = '';
        $built = false;
        $this->components->task('Building front-end assets (npm run build)', function () use (&$output, &$built) {
            try {
                $process = Process::fromShellCommandline('npm run build', base_path());
                $process->setTimeout(600);
                $process->run();
                $output = $process->getOutput().$process->getErrorOutput();

                return $this->taskResult($built = $process->isSuccessful());
            } catch (\Throwable $e) {
                $output = $e->getMessage();

                return $this->taskResult(false);
            }
        });

        if ($built) {
            return true;
        }

        $this->failures[] = 'frontend_build_failed';
        $this->components->warn('The front-end build failed, so pages use a CDN fallback without the BlatUI dropdown positioning.');
        if (str_contains($output, 'Cannot find native binding') || str_contains($output, "Cannot find module '@rollup/") || str_contains($output, "Cannot find module '@rolldown/")) {
            $this->components->bulletList([
                'npm skipped a platform-specific package (a known npm bug: https://github.com/npm/cli/issues/4828).',
                'Fix: delete node_modules and run `npm ci` (or delete package-lock.json too and run `npm install`), then `npm run build`.',
            ]);
        }
        $this->line('<fg=gray>'.implode(PHP_EOL, array_slice(preg_split('/\R/', trim($output)) ?: [], -8)).'</>');

        return false;
    }

    /**
     * A task callback result that shows FAIL on every supported Laravel version: Laravel 13 only
     * treats TaskResult::Failure as a failure, while older versions treat false as one.
     */
    protected function taskResult(bool $ok): mixed
    {
        if (enum_exists(TaskResult::class)) {
            return $ok ? TaskResult::Success->value : TaskResult::Failure->value;
        }

        return $ok;
    }
}

<?php

namespace LaraSlice\Tests;

use BladeUI\Icons\BladeIconsServiceProvider;
use Illuminate\Filesystem\Filesystem;
use LaraSlice\LaraSliceServiceProvider;
use LaraSlice\Slices\Roles\Models\Permission;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Users\Models\User;
use Laravel\Sanctum\SanctumServiceProvider;
use MallardDuck\LucideIcons\BladeLucideIconsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Boots a Laravel application with LaraSlice and its core slices installed,
 * backed by an in-memory SQLite database.
 */
abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            BladeIconsServiceProvider::class,
            BladeLucideIconsServiceProvider::class,
            SanctumServiceProvider::class,
            LaraSliceServiceProvider::class,
        ];
    }

    /**
     * Mirror a host app after `slice:install`: the starter layout and BlatUI components are published.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Clear any slices a previous test in this class generated
        // (not every test cleans up after itself), so generation in
        // this test starts empty. The path itself is per-class (see
        // defineEnvironment), so this cannot touch another class.
        $slicesPath = config('laraslice.slices_path');
        if (is_string($slicesPath) && $slicesPath !== '' && is_dir($slicesPath)) {
            (new Filesystem)->deleteDirectory($slicesPath);
        }

        // The discovery caches live in the skeleton's bootstrap
        // cache (or the temp dir fallback) and are keyed by
        // manifest path with mtime+size freshness: drop them so a
        // cache written by an earlier class/run can never serve
        // stale parsed manifests into this test.
        foreach (['laraslice_slices.php', 'laraslice_manifest_data.php'] as $cacheFile) {
            foreach ([$this->app->bootstrapPath('cache/'.$cacheFile), sys_get_temp_dir().'/'.$cacheFile] as $candidate) {
                if (is_file($candidate)) {
                    @unlink($candidate);
                }
            }
        }

        $this->app['view']->addLocation(dirname(__DIR__).'/resources/stubs/starter/views');
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        // Fix-pass hygiene (Phase 0 stability note): the slices
        // path is unique per test CLASS and per PROCESS. The old
        // single shared temp dir let one class's generated slices
        // (and the path-keyed, mtime/size-freshened manifest data
        // cache) leak into another class or a later run, making
        // full-suite results order/state-sensitive. setUp() still
        // empties the class's own dir before every test, so the
        // per-test semantics are unchanged — classes are simply
        // isolated from each other now.
        $app['config']->set('laraslice.slices_path', self::isolatedSlicesPath());
        $app['config']->set('laraslice.wizard.enabled', true);
        $app['config']->set('laraslice.ai.mcp_server.enabled', true);
    }

    /**
     * The per-class, per-process slices directory for this test
     * run. Deterministic within a class so every test in the
     * class shares one root; unique across classes and runs.
     */
    protected static function isolatedSlicesPath(): string
    {
        return sys_get_temp_dir().'/laraslice-test-slices/'
            .substr(md5(static::class), 0, 10).'-'.getmypid();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // Remove this class's generated slices so repeated runs
        // never inherit a previous run's leftovers.
        $slicesPath = self::isolatedSlicesPath();
        if (is_dir($slicesPath)) {
            (new Filesystem)->deleteDirectory($slicesPath);
        }
    }

    /**
     * Run the host application's migrations first (as in a real install), then the package's.
     * The in-memory database is rebuilt for every test.
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(dirname(__DIR__).'/vendor/laravel/sanctum/database/migrations');
        $this->artisan('migrate')->run();
    }

    protected function makeUser(array $attributes = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge([
            'name' => "Test User {$sequence}",
            'email' => "user{$sequence}@example.test",
            'password' => 'correct-horse-battery',
            'status' => 'active',
        ], $attributes));
    }

    /**
     * Create a user holding a role that grants exactly the given permission slugs.
     */
    protected function makeUserWithPermissions(array $slugs): User
    {
        $user = $this->makeUser();
        $role = Role::create(['name' => 'Role '.$user->id, 'slug' => 'role-'.$user->id]);

        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $role->permissions()->attach($permission->id);
        }

        $user->roles()->attach($role->id);

        return $user->fresh();
    }

    protected function makeSuperAdmin(): User
    {
        $user = $this->makeUser();
        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $user->roles()->attach($role->id);

        return $user->fresh();
    }
}

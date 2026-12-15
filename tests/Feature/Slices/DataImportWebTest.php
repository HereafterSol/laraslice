<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Tests\TestCase;

/**
 * Data Import — HubSpot-pattern web surface (UI rebuild S6):
 * stepper, mapping viewer, template download, dry-run report
 * with error table/download, commit without re-upload.
 */
class DataImportWebTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.dataimport.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function csvFile(): UploadedFile
    {
        $hash = password_hash('imported-secret', PASSWORD_BCRYPT, ['cost' => 12]);
        $content = "Name,Email,Password,Status\nWeb One,web1@example.test,{$hash},active\n,noname@example.test,{$hash},active\n";

        return UploadedFile::fake()->createWithContent('import.csv', $content);
    }

    public function test_index_shows_stepper_mapping_and_template_link(): void
    {
        $viewer = $this->makeUserWithPermissions(['dataimport.view']);
        $this->actingAs($viewer)->get('/dataimport')->assertOk()
            ->assertSee('Choose & upload')
            ->assertSee('File column')
            ->assertSee('Download template (.csv)');
    }

    public function test_template_downloads_mapping_headers(): void
    {
        $viewer = $this->makeUserWithPermissions(['dataimport.view']);
        $response = $this->actingAs($viewer)->get('/dataimport/template/users_import');
        $response->assertOk();
        $this->assertStringContainsString('Name,Email,Password,Status', $response->getContent());
        $response->assertHeader('Content-Disposition', 'attachment; filename="users_import-template.csv"');
    }

    public function test_stepper_dry_run_then_commit_without_reupload(): void
    {
        $editor = $this->makeUserWithPermissions(['dataimport.view', 'dataimport.edit']);
        $before = User::count();

        $dry = $this->actingAs($editor)->post('/dataimport/dry-run', [
            'definition' => 'users_import', 'file' => $this->csvFile(),
        ]);
        $dry->assertRedirect('/dataimport');
        $token = session('import_token');
        $this->assertNotEmpty($token);
        $this->assertSame($before, User::count());

        $page = $this->actingAs($editor)->get('/dataimport');
        $page->assertOk()->assertSee('Dry-run report')->assertSee('Row errors');
        $csv = $this->actingAs($editor)->get('/dataimport/report/errors');
        $csv->assertOk();
        $this->assertStringContainsString('line,field,code', $csv->getContent());

        $this->actingAs($editor)->post('/dataimport/commit', [
            'definition' => 'users_import', 'import_token' => $token,
        ])->assertRedirect('/dataimport');
        $this->assertSame($before + 1, User::count());
        $this->assertNotNull(User::where('email', 'web1@example.test')->first());
        $this->assertNull(session('import_token'));
    }

    public function test_history_renders_with_legacy_string_errors_row(): void
    {
        // Found in the fresh-install lab: a legacy seeded run
        // whose errors payload decodes to a plain string must
        // not 500 the history (count() on a string).
        DB::table('import_runs')->insert([
            'definition' => 'users_import', 'mode' => 'commit',
            'total' => 1, 'written' => 1, 'skipped' => 0, 'updated' => 0,
            'errors' => json_encode('legacy payload'), 'created_by' => 'principal:1',
            'updated_by' => 'principal:1',
            'revision' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $viewer = $this->makeUserWithPermissions(['dataimport.view']);
        $this->actingAs($viewer)->get('/dataimport')->assertOk()->assertSee('Import history');
    }

    public function test_commit_with_wrong_token_is_rejected(): void
    {
        $editor = $this->makeUserWithPermissions(['dataimport.view', 'dataimport.edit']);
        $this->actingAs($editor)->post('/dataimport/dry-run', [
            'definition' => 'users_import', 'file' => $this->csvFile(),
        ]);
        $before = User::count();
        $this->actingAs($editor)->post('/dataimport/commit', [
            'definition' => 'users_import', 'import_token' => 'forged',
        ])->assertStatus(422);
        $this->assertSame($before, User::count());
    }
}

<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\DataImport\Exceptions\DataImportException;
use LaraSlice\Slices\DataImport\Models\ImportRun;
use LaraSlice\Slices\DataImport\Services\DataImportService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Support\XlsxWriter;
use LaraSlice\Tests\TestCase;

/**
 * Framework Data Import slice (SliceContract declaration
 * 0.1.0), gate ON.
 */
class DataImportSliceTest extends TestCase
{
    private static ?string $bcrypt12 = null;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.dataimport.enabled', true);
    }

    private function hash12(): string
    {
        return self::$bcrypt12 ??= password_hash('imported-secret', PASSWORD_BCRYPT, ['cost' => 12]);
    }

    private function service(): DataImportService
    {
        return app(DataImportService::class);
    }

    private function csv(string $content, string $name = 'import.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function usersCsv(array $rows): string
    {
        $out = "Name,Email,Password,Status\n";
        foreach ($rows as $row) {
            $out .= implode(',', $row)."\n";
        }

        return $out;
    }

    private function tokenFor($user): string
    {
        return $user->createToken('t')->plainTextToken;
    }

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('dataimport.index'));
        $this->assertTrue(Route::has('dataimport.dry-run'));
        $this->assertTrue(Route::has('dataimport.commit'));
        $this->assertTrue(Route::has('api.dataimport.definitions'));
        $this->assertTrue(Route::has('api.dataimport.commit'));
        $this->assertTrue(Route::has('api.dataimport.history'));
    }

    public function test_dry_run_reports_and_writes_nothing_to_the_target(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.view']);
        $usersBefore = User::count();
        $file = $this->csv($this->usersCsv([
            ['Dry One', 'dry1@example.test', $this->hash12(), 'active'],
            ['Dry Two', 'dry2@example.test', $this->hash12(), 'invited'],
        ]));
        $rows = $this->service()->parseFile($file);
        $report = $this->service()->dryRun('users_import', $rows, $actor);

        $this->assertSame(2, $report['total']);
        $this->assertSame(2, $report['valid']);
        $this->assertSame(0, $report['written']);
        $this->assertSame($usersBefore, User::count());
        $this->assertSame(0, User::whereIn('email', ['dry1@example.test', 'dry2@example.test'])->count());
        // History + audit distinguish the dry run.
        $run = ImportRun::find($report['run_id']);
        $this->assertSame('dry_run', $run->mode);
        $this->assertSame('principal:'.$actor->id, $run->created_by);
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'dataimport.dry_run')->where('actor_id', $actor->id)->exists());
        $this->assertFalse(DB::table('laraslice_audit_logs')->where('action', 'dataimport.completed')->exists());
    }

    public function test_commit_writes_valid_rows_skips_invalid_and_reports_counts_with_audit(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $file = $this->csv($this->usersCsv([
            ['Written One', 'written@example.test', $this->hash12(), 'active'],
            ['', 'noname@example.test', $this->hash12(), 'active'],
        ]));
        $rows = $this->service()->parseFile($file);
        $report = $this->service()->commit('users_import', $rows, $actor);

        $this->assertSame(2, $report['total']);
        $this->assertSame(1, $report['valid']);
        $this->assertSame(1, $report['written']);
        $this->assertSame([['line' => 3, 'field' => 'name', 'code' => 'dataimport.invalid_row']], $report['errors']);
        $user = User::where('email', 'written@example.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('Written One', $user->name);
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'dataimport.started')->where('actor_id', $actor->id)->exists());
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'dataimport.completed')->where('actor_id', $actor->id)->exists());
        $run = ImportRun::find($report['run_id']);
        $this->assertSame('commit', $run->mode);
        $this->assertSame(1, $run->written);
        $this->assertSame($report['errors'], $run->errors);
    }

    public function test_formula_cells_are_neutralised_in_stored_data(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $file = $this->csv($this->usersCsv([
            ['=2+5+cmd', 'formula@example.test', $this->hash12(), 'active'],
        ]));
        $report = $this->service()->commit('users_import', $this->service()->parseFile($file), $actor);
        $this->assertSame(1, $report['written']);
        $this->assertSame("'=2+5+cmd", User::where('email', 'formula@example.test')->value('name'));
    }

    public function test_reimport_of_the_same_file_writes_zero_new_rows_in_skip_mode(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $content = $this->usersCsv([
            ['First', 'first@example.test', $this->hash12(), 'active'],
            ['Second', 'second@example.test', $this->hash12(), 'active'],
        ]);
        $first = $this->service()->commit('users_import', $this->service()->parseFile($this->csv($content)), $actor);
        $countAfterFirst = User::count();
        $second = $this->service()->commit('users_import', $this->service()->parseFile($this->csv($content)), $actor);

        $this->assertSame(2, $first['written']);
        $this->assertSame(0, $second['written']);
        $this->assertSame(2, $second['skipped']);
        $this->assertSame($countAfterFirst, User::count());
    }

    public function test_update_mode_reimport_updates_the_existing_record(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $one = $this->usersCsv([['Original Name', 'upd@example.test', $this->hash12(), 'active']]);
        $two = $this->usersCsv([['Renamed', 'upd@example.test', $this->hash12(), 'invited']]);
        $this->service()->commit('users_update_import', $this->service()->parseFile($this->csv($one)), $actor);
        $report = $this->service()->commit('users_update_import', $this->service()->parseFile($this->csv($two)), $actor);

        $this->assertSame(0, $report['written']);
        $this->assertSame(1, $report['updated']);
        $user = User::where('email', 'upd@example.test')->first();
        $this->assertSame('Renamed', $user->name);
        $this->assertSame('invited', $user->status);
    }

    public function test_below_floor_verifiers_are_quarantined_and_never_imported(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $weak = password_hash('weak-secret', PASSWORD_BCRYPT, ['cost' => 4]);
        $file = $this->csv($this->usersCsv([
            ['Weak', 'weak@example.test', $weak, 'active'],
            ['MdFive', 'md5@example.test', md5('password'), 'active'],
            ['Strong', 'strong@example.test', $this->hash12(), 'active'],
        ]));
        $report = $this->service()->commit('users_import', $this->service()->parseFile($file), $actor);

        $this->assertSame(1, $report['written']);
        $this->assertSame([
            ['line' => 2, 'field' => 'password', 'code' => 'dataimport.verifier_quarantined'],
            ['line' => 3, 'field' => 'password', 'code' => 'dataimport.verifier_quarantined'],
        ], $report['errors']);
        $this->assertNull(User::where('email', 'weak@example.test')->first());
        $this->assertNull(User::where('email', 'md5@example.test')->first());
        $strong = User::where('email', 'strong@example.test')->first();
        $this->assertNotNull($strong);
        $this->assertTrue(password_verify('imported-secret', $strong->password));
        // No secret material in the report.
        $this->assertStringNotContainsString($weak, json_encode($report));
        $this->assertStringNotContainsString(md5('password'), json_encode($report['errors']));
    }

    public function test_oversize_file_is_rejected_before_parsing(): void
    {
        config()->set('laraslice.dataimport.max_file_bytes', 10);
        try {
            $this->service()->parseFile($this->csv($this->usersCsv([['A', 'a@example.test', $this->hash12(), 'active']])));
            $this->fail('expected file_too_large');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.file_too_large', $e->errorCode);
        }
    }

    public function test_xlsx_import_round_trips_through_the_existing_xlsx_stack(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.edit']);
        $bytes = XlsxWriter::build(['Name', 'Email', 'Password', 'Status'], [
            ['Sheet User', 'sheet@example.test', $this->hash12(), 'active'],
        ]);
        $tmp = tempnam(sys_get_temp_dir(), 'di').'.xlsx';
        file_put_contents($tmp, $bytes);
        $file = new UploadedFile($tmp, 'import.xlsx', null, null, true);
        $rows = $this->service()->parseFile($file);
        $this->assertSame(2, $rows[0]['line']);
        $report = $this->service()->commit('users_import', $rows, $actor);
        $this->assertSame(1, $report['written']);
        $this->assertSame('Sheet User', User::where('email', 'sheet@example.test')->value('name'));
    }

    public function test_view_only_user_gets_403_on_commit_with_db_unchanged(): void
    {
        $viewer = $this->makeUserWithPermissions(['dataimport.view']);
        $usersBefore = User::count();
        $runsBefore = ImportRun::count();
        try {
            $this->service()->commit('users_import', $this->service()->parseFile($this->csv($this->usersCsv([
                ['Nope', 'nope@example.test', $this->hash12(), 'active'],
            ]))), $viewer);
            $this->fail('expected forbidden');
        } catch (DataImportException $e) {
            $this->assertSame('dataimport.forbidden', $e->errorCode);
            $this->assertSame(403, $e->httpStatus());
        }
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($runsBefore, ImportRun::count());
    }

    public function test_api_round_trip_definitions_dry_run_commit_and_history(): void
    {
        $editor = $this->makeUserWithPermissions(['dataimport.edit']);
        $token = $this->tokenFor($editor);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/dataimport/definitions')->assertOk()
            ->assertJsonPath('data.0.name', 'users_import');

        $content = $this->usersCsv([['Api User', 'api@example.test', $this->hash12(), 'active']]);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/dataimport/dry-run', ['definition' => 'users_import', 'file' => $this->csv($content)])
            ->assertOk()->assertJsonPath('data.written', 0);
        $this->assertNull(User::where('email', 'api@example.test')->first());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/dataimport/commit', ['definition' => 'users_import', 'file' => $this->csv($content)])
            ->assertOk()->assertJsonPath('data.written', 1);
        $this->assertNotNull(User::where('email', 'api@example.test')->first());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/dataimport/history')->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_view_only_user_gets_403_on_api_and_web_commit_with_db_unchanged(): void
    {
        $viewer = $this->makeUserWithPermissions(['dataimport.view']);
        $token = $this->tokenFor($viewer);
        $usersBefore = User::count();
        $content = $this->usersCsv([['Blocked', 'blocked@example.test', $this->hash12(), 'active']]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/dataimport/commit', ['definition' => 'users_import', 'file' => $this->csv($content)])
            ->assertForbidden()->assertJsonPath('error.code', 'dataimport.forbidden');
        $this->actingAs($viewer)
            ->post('/dataimport/commit', ['definition' => 'users_import', 'file' => $this->csv($content)])
            ->assertForbidden();
        $this->assertSame($usersBefore, User::count());
        $this->assertSame(0, ImportRun::where('mode', 'commit')->count());
    }

    public function test_editor_admin_ui_lists_definitions_history_and_shows_dry_run_report(): void
    {
        $editor = $this->makeUserWithPermissions(['dataimport.edit']);
        $content = $this->usersCsv([
            ['Ui User', 'ui@example.test', $this->hash12(), 'active'],
            ['', 'bad@example.test', $this->hash12(), 'active'],
        ]);
        $this->actingAs($editor)->get('/dataimport')->assertOk()
            ->assertSee('users_import')->assertSee('Import history');
        $this->actingAs($editor)
            ->post('/dataimport/dry-run', ['definition' => 'users_import', 'file' => $this->csv($content)])
            ->assertRedirect(route('dataimport.index'));
        $this->actingAs($editor)->get('/dataimport')->assertOk()
            ->assertSee('Dry-run report')->assertSee('Line 3')->assertSee('dataimport.invalid_row');
        $this->assertNull(User::where('email', 'ui@example.test')->first());
    }

    public function test_row_errors_carry_line_numbers_for_late_rows(): void
    {
        $actor = $this->makeUserWithPermissions(['dataimport.view']);
        $rows = [['line' => 2, 'values' => ['Name' => 'Ok', 'Email' => 'ok@example.test', 'Password' => $this->hash12(), 'Status' => 'active']],
                 ['line' => 7, 'values' => ['Name' => '', 'Email' => 'late@example.test', 'Password' => $this->hash12(), 'Status' => 'active']]];
        $report = $this->service()->dryRun('users_import', $rows, $actor);
        $this->assertSame([['line' => 7, 'field' => 'name', 'code' => 'dataimport.invalid_row']], $report['errors']);
    }
}

<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use LaraSlice\Tests\TestCase;

/**
 * Framework File/Media slice (SliceContract declaration
 * 0.1.0), gate ON. All storage is Storage::fake — no real
 * disk is touched.
 */
class FileMediaSliceTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laraslice.media.enabled', true);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function service(): MediaService
    {
        return app(MediaService::class);
    }

    private function txt(string $name = 'notes.txt', string $content = 'hello media'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function tokenFor($user): string
    {
        return $user->createToken('t')->plainTextToken;
    }

    public function test_gate_on_registers_the_slice_routes(): void
    {
        $this->assertTrue(Route::has('media.index'));
        $this->assertTrue(Route::has('media.show'));
        $this->assertTrue(Route::has('media.download'));
        $this->assertTrue(Route::has('api.media.store'));
        $this->assertTrue(Route::has('api.media.download'));
    }

    public function test_upload_records_metadata_checksum_and_generated_path_on_non_public_disk(): void
    {
        $user = $this->makeUser();
        $record = $this->service()->upload($user, $this->txt(), 'record:hearts:7');

        $this->assertSame('notes.txt', $record->original_filename);
        $this->assertSame("media/{$user->id}/{$record->id}.txt", $record->stored_path);
        $this->assertSame('local', $record->disk);
        $this->assertSame('text/plain', $record->mime_type);
        $this->assertSame('txt', $record->extension);
        $this->assertSame(11, $record->size_bytes);
        $this->assertSame(hash('sha256', 'hello media'), $record->checksum);
        $this->assertSame('record:hearts:7', $record->context_ref);
        $this->assertSame('principal:'.$user->id, $record->created_by);
        Storage::disk('local')->assertExists($record->stored_path);
        Storage::disk('public')->assertMissing($record->stored_path);
        $this->assertTrue(DB::table('laraslice_audit_logs')
            ->where('action', 'media.uploaded')->where('actor_id', $user->id)->exists());
    }

    public function test_disallowed_extension_and_mime_mismatch_are_rejected_with_nothing_stored(): void
    {
        $user = $this->makeUser();
        $exe = UploadedFile::fake()->createWithContent('evil.exe', 'MZ');
        try {
            $this->service()->upload($user, $exe);
            $this->fail('expected disallowed_type');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.disallowed_type', $e->errorCode);
        }
        // Extension says txt, sniffed MIME is png → mismatch rejected.
        // (A real temp file: fake uploads guess MIME from the extension.)
        $tmp = tempnam(sys_get_temp_dir(), 'fm');
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='));
        $fake = new UploadedFile($tmp, 'sneaky.txt', null, null, true);
        $this->assertSame('image/png', $fake->getMimeType());
        try {
            $this->service()->upload($user, $fake);
            $this->fail('expected disallowed_type for mismatch');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.disallowed_type', $e->errorCode);
        }
        $this->assertSame(0, MediaRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles('media'));
    }

    public function test_size_cap_rejection_stores_nothing(): void
    {
        config()->set('laraslice.media.max_file_bytes', 4);
        $user = $this->makeUser();
        try {
            $this->service()->upload($user, $this->txt());
            $this->fail('expected file_too_large');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.file_too_large', $e->errorCode);
        }
        $this->assertSame(0, MediaRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles('media'));
    }

    public function test_quota_exceeded_rejection_stores_nothing(): void
    {
        $user = $this->makeUser();
        $this->service()->upload($user, $this->txt());
        config()->set('laraslice.media.quota_files', 1);
        try {
            $this->service()->upload($user, $this->txt('second.txt'));
            $this->fail('expected quota_exceeded');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.quota_exceeded', $e->errorCode);
            $this->assertSame(409, $e->httpStatus());
        }
        config()->set('laraslice.media.quota_files', 0);
        config()->set('laraslice.media.quota_bytes', 15);
        try {
            $this->service()->upload($user, $this->txt('third.txt'));
            $this->fail('expected quota_exceeded (bytes)');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.quota_exceeded', $e->errorCode);
        }
        $this->assertSame(1, MediaRecord::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('media'));
    }

    public function test_scan_required_with_no_scanner_bound_is_fail_closed(): void
    {
        config()->set('laraslice.media.require_scan', true);
        $user = $this->makeUser();
        try {
            $this->service()->upload($user, $this->txt());
            $this->fail('expected scan_required');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.scan_required', $e->errorCode);
        }
        $this->assertSame(0, MediaRecord::count());
        $this->assertSame([], Storage::disk('local')->allFiles('media'));
    }

    public function test_scan_required_with_a_real_scanner_bound_proceeds_and_rejection_is_honoured(): void
    {
        config()->set('laraslice.media.require_scan', true);
        $user = $this->makeUser();
        $allow = new class implements \LaraSlice\Slices\FileMedia\Contracts\VirusScanner
        {
            public function scan(UploadedFile $file): bool
            {
                return true;
            }
        };
        $svc = new MediaService($allow, app(\LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator::class));
        $record = $svc->upload($user, $this->txt());
        $this->assertSame(1, MediaRecord::count());
        Storage::disk('local')->assertExists($record->stored_path);

        $deny = new class implements \LaraSlice\Slices\FileMedia\Contracts\VirusScanner
        {
            public function scan(UploadedFile $file): bool
            {
                return false;
            }
        };
        $svc2 = new MediaService($deny, app(\LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator::class));
        try {
            $svc2->upload($user, $this->txt('bad.txt'));
            $this->fail('expected scan_failed');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.scan_failed', $e->errorCode);
        }
        $this->assertSame(1, MediaRecord::count());
    }

    public function test_variant_creates_a_child_record(): void
    {
        $user = $this->makeUser();
        $parent = $this->service()->upload($user, $this->txt());
        $png = UploadedFile::fake()->image('thumb.png', 4, 4);
        $child = $this->service()->createVariant($parent, 'thumb', $png, $user);

        $this->assertSame($parent->id, $child->parent_id);
        $this->assertSame('thumb', $child->kind);
        $this->assertSame($user->id, $child->owner_id);
        $this->assertSame(2, MediaRecord::count());
        Storage::disk('local')->assertExists($child->stored_path);
    }

    public function test_download_authorisation_owner_view_permission_and_stranger(): void
    {
        $owner = $this->makeUser();
        $viewer = $this->makeUserWithPermissions(['media.view']);
        $stranger = $this->makeUser();
        $record = $this->service()->upload($owner, $this->txt());

        $this->actingAs($owner)->get(route('media.download', $record->id))->assertOk();
        $this->actingAs($viewer)->get(route('media.download', $record->id))->assertOk();
        $response = $this->actingAs($stranger)->get(route('media.download', $record->id));
        $response->assertForbidden();
        $this->assertStringNotContainsString('hello media', (string) $response->getContent());
    }

    public function test_delete_removes_file_and_record_and_is_audited(): void
    {
        $user = $this->makeUser();
        $record = $this->service()->upload($user, $this->txt());
        $path = $record->stored_path;
        $this->service()->delete($record, $user);

        $this->assertSame(0, MediaRecord::count());
        Storage::disk('local')->assertMissing($path);
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'media.deleted')->exists());
    }

    public function test_orphan_detection_and_prune_command_dry_run_then_real(): void
    {
        $user = $this->makeUser();
        $record = $this->service()->upload($user, $this->txt());
        Storage::disk('local')->put('media/stray.txt', 'stray');
        Storage::disk('local')->delete($record->stored_path); // record's file vanished

        $report = $this->service()->detectOrphans();
        $this->assertSame(['media/stray.txt'], $report['orphan_files']);
        $this->assertSame([$record->id], $report['missing_media_ids']);

        $this->artisan('media:prune-orphans', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists('media/stray.txt');
        $this->assertSame(1, MediaRecord::count());

        $this->artisan('media:prune-orphans')->assertSuccessful();
        Storage::disk('local')->assertMissing('media/stray.txt');
        $this->assertSame(0, MediaRecord::count());
        $this->assertTrue(DB::table('laraslice_audit_logs')->where('action', 'media.orphans_pruned')->exists());
    }

    public function test_admin_ui_list_owner_filter_detail_and_editor_upload(): void
    {
        $editor = $this->makeUserWithPermissions(['media.view', 'media.edit']);
        $other = $this->makeUser();
        $mine = $this->service()->upload($editor, $this->txt(), null, $editor);
        $this->service()->upload($other, $this->txt('other.txt'), null, $other);

        $this->actingAs($editor)->get('/media')->assertOk()
            ->assertSee('notes.txt')->assertSee('other.txt');
        $this->actingAs($editor)->get('/media?owner='.$editor->id)->assertOk()
            ->assertSee('notes.txt')->assertDontSee('other.txt');
        $this->actingAs($editor)->get('/media/'.$mine->id)->assertOk()
            ->assertSee(hash('sha256', 'hello media'));
        $this->actingAs($editor)->post('/media', ['file' => $this->txt('web.txt')])
            ->assertRedirect(route('media.index'));
        $this->assertSame(3, MediaRecord::count());
    }

    public function test_view_only_user_gets_403_on_upload_and_delete_with_state_unchanged(): void
    {
        $viewer = $this->makeUserWithPermissions(['media.view']);
        $owner = $this->makeUser();
        $record = $this->service()->upload($owner, $this->txt());
        $filesBefore = Storage::disk('local')->allFiles('media');

        $token = $this->tokenFor($viewer);
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/media', ['file' => $this->txt('nope.txt')])->assertForbidden();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/media/'.$record->id)->assertForbidden();
        $this->actingAs($viewer)->post('/media', ['file' => $this->txt('nope2.txt')])->assertForbidden();
        $this->actingAs($viewer)->delete('/media/'.$record->id)->assertForbidden();

        $this->assertSame(1, MediaRecord::count());
        $this->assertSame($filesBefore, Storage::disk('local')->allFiles('media'));
    }

    public function test_api_upload_show_download_delete_round_trip(): void
    {
        $editor = $this->makeUserWithPermissions(['media.view', 'media.edit']);
        $token = $this->tokenFor($editor);

        $created = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/media', ['file' => $this->txt(), 'context_ref' => 'ctx:1'])
            ->assertCreated()->assertJsonPath('data.original_filename', 'notes.txt')
            ->assertJsonPath('data.checksum', hash('sha256', 'hello media'));
        $id = $created->json('data.id');
        $this->assertArrayNotHasKey('stored_path', $created->json('data'));

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/media/'.$id)->assertOk()->assertJsonPath('data.context_ref', 'ctx:1');
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/media/'.$id.'/download')->assertOk();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->deleteJson('/api/media/'.$id)->assertOk();
        $this->assertSame(0, MediaRecord::count());
    }

    public function test_variants_do_not_consume_quota_0_2_0(): void
    {
        $user = $this->makeUser();
        $parent = $this->service()->upload($user, $this->txt());
        config()->set('laraslice.media.quota_files', 1); // already full with the original
        // Variant creation is quota-exempt and succeeds anyway.
        $child = $this->service()->createVariant($parent, 'thumb', UploadedFile::fake()->image('thumb.png', 4, 4), $user);
        $this->assertSame(2, MediaRecord::count());
        $this->assertNotNull($child->parent_id);
        // A second ORIGINAL is still rejected by the same quota.
        try {
            $this->service()->upload($user, $this->txt('second.txt'));
            $this->fail('expected quota_exceeded');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.quota_exceeded', $e->errorCode);
        }
    }

    public function test_image_upload_records_dimensions_and_generates_a_real_thumbnail(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $user = $this->makeUser();
        $record = $this->service()->upload($user, UploadedFile::fake()->image('photo.jpg', 800, 600));
        $this->assertSame(800, $record->width);
        $this->assertSame(600, $record->height);
        \Illuminate\Support\Facades\Queue::assertPushed(\LaraSlice\Slices\FileMedia\Jobs\GenerateMediaVariant::class);

        (new \LaraSlice\Slices\FileMedia\Jobs\GenerateMediaVariant($record->id))->handle($this->service());
        $thumb = MediaRecord::where('parent_id', $record->id)->where('kind', 'thumb')->first();
        $this->assertNotNull($thumb);
        $this->assertSame(320, $thumb->width);
        $this->assertSame(240, $thumb->height);
        Storage::disk('local')->assertExists($thumb->stored_path);
        // The stored thumbnail is a REAL smaller image, not a copy.
        $info = getimagesizefromstring(Storage::disk('local')->get($thumb->stored_path));
        $this->assertSame(320, $info[0]);
    }

    public function test_preview_route_posture_owner_stranger_and_unsupported(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $img = $this->service()->upload($owner, UploadedFile::fake()->image('pic.png', 40, 30));
        $pdf = $this->service()->upload($owner, $this->txt('doc.txt'));

        $ok = $this->actingAs($owner)->get(route('media.preview', $img->id));
        $ok->assertOk();
        $ok->assertHeader('X-Content-Type-Options', 'nosniff');
        $ok->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringContainsString('inline', (string) $ok->headers->get('Content-Disposition'));

        $this->actingAs($stranger)->get(route('media.preview', $img->id))->assertForbidden();
        $this->actingAs($owner)->get(route('media.preview', $pdf->id))->assertStatus(422);
    }

    public function test_api_non_owner_download_is_403_and_upload_for_inactive_owner_rejected(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUserWithPermissions(['media.edit']); // edit but uploads are for self; download needs view/owner
        $record = $this->service()->upload($owner, $this->txt());

        $plain = $this->makeUser();
        $token = $this->tokenFor($plain);
        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/media/'.$record->id.'/download');
        $response->assertForbidden();
        $this->assertStringNotContainsString('hello media', (string) $response->getContent());

        $inactive = $this->makeUser(['status' => 'suspended']);
        try {
            $this->service()->upload($inactive, $this->txt());
            $this->fail('expected principal_not_active');
        } catch (MediaException $e) {
            $this->assertSame('filemedia.principal_not_active', $e->errorCode);
        }
    }
}

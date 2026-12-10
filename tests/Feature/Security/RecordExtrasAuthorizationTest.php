<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Tests\TestCase;

/**
 * Audit V1/V2 (B1/B2): record-extras mutations (notes,
 * attachments, tags, shares, assignment) must enforce
 * the OWNING slice's edit permission — existence of the
 * record never authorises a write — and attachments
 * must be type-allowlisted and stored non-publicly.
 */
class RecordExtrasAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        DB::table('projects')->insert(['name' => 'Alpha', 'created_at' => now(), 'updated_at' => now()]);

        $sliceDir = config('laraslice.slices_path').'/Projects';
        if (! is_dir($sliceDir)) {
            mkdir($sliceDir, 0777, true);
        }
        file_put_contents($sliceDir.'/slice.yaml', <<<'YAML'
name: Projects
version: 1.0.0
active: true
tables:
  - projects
permissions:
  - projects.view
  - projects.create
  - projects.edit
  - projects.delete
YAML);
        app(SliceManager::class)->discover(true);
    }

    private function storeUrl(string $kind): string
    {
        return route('laraslice.records.'.$kind.'.store', ['Projects', 1]);
    }

    public function test_view_only_user_gets_403_on_every_mutation(): void
    {
        $viewer = $this->makeUserWithPermissions(['projects.view']);
        $noteId = DB::table('laraslice_record_notes')->insertGetId([
            'slice' => 'Projects', 'record_id' => 1, 'user_id' => $viewer->id,
            'body' => 'existing', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tagId = DB::table('laraslice_record_tags')->insertGetId([
            'slice' => 'Projects', 'record_id' => 1, 'tag' => 'keep', 'user_id' => $viewer->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $shareId = DB::table('laraslice_record_shares')->insertGetId([
            'slice' => 'Projects', 'record_id' => 1, 'user_id' => $viewer->id, 'shared_by' => $viewer->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $attachmentId = DB::table('laraslice_record_attachments')->insertGetId([
            'slice' => 'Projects', 'record_id' => 1, 'user_id' => $viewer->id, 'disk' => 'local',
            'path' => 'laraslice/attachments/Projects/1/x.txt', 'name' => 'x.txt', 'size' => 1,
            'mime' => 'text/plain', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($viewer)->post($this->storeUrl('notes'), ['body' => 'intrusion'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('laraslice.records.notes.destroy', ['Projects', 1, $noteId]))->assertForbidden();
        $this->actingAs($viewer)->post($this->storeUrl('tags'), ['tag' => 'intrusion'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('laraslice.records.tags.destroy', ['Projects', 1, $tagId]))->assertForbidden();
        $this->actingAs($viewer)->post($this->storeUrl('shares'), ['user_id' => $viewer->id])->assertForbidden();
        $this->actingAs($viewer)->delete(route('laraslice.records.shares.destroy', ['Projects', 1, $shareId]))->assertForbidden();
        $this->actingAs($viewer)->post($this->storeUrl('attachments'), [
            'file' => UploadedFile::fake()->createWithContent('ok.txt', 'hello'),
        ])->assertForbidden();
        $this->actingAs($viewer)->delete(route('laraslice.records.attachments.destroy', ['Projects', 1, $attachmentId]))->assertForbidden();
        $this->actingAs($viewer)->post(route('laraslice.records.assign', ['Projects', 1]), [
            'field' => '__workplace', 'user_id' => $viewer->id,
        ])->assertForbidden();

        // Nothing was written or removed.
        $this->assertDatabaseMissing('laraslice_record_notes', ['body' => 'intrusion']);
        $this->assertDatabaseHas('laraslice_record_notes', ['id' => $noteId]);
        $this->assertDatabaseHas('laraslice_record_tags', ['id' => $tagId]);
        $this->assertDatabaseHas('laraslice_record_shares', ['id' => $shareId]);
        $this->assertDatabaseHas('laraslice_record_attachments', ['id' => $attachmentId]);
        $this->assertSame(0, DB::table('laraslice_record_assignments')->count());
    }

    public function test_user_with_no_permissions_at_all_gets_403(): void
    {
        $nobody = $this->makeUser();
        $this->actingAs($nobody)->post($this->storeUrl('notes'), ['body' => 'intrusion'])->assertForbidden();
        $this->assertDatabaseMissing('laraslice_record_notes', ['body' => 'intrusion']);
    }

    public function test_editor_can_mutate_extras(): void
    {
        $editor = $this->makeUserWithPermissions(['projects.edit']);
        $other = $this->makeUser();

        $this->actingAs($editor)->post($this->storeUrl('notes'), ['body' => 'hello note'])->assertRedirect();
        $this->assertDatabaseHas('laraslice_record_notes', ['slice' => 'Projects', 'record_id' => 1, 'body' => 'hello note']);

        $this->actingAs($editor)->post($this->storeUrl('tags'), ['tag' => 'urgent'])->assertRedirect();
        $this->assertDatabaseHas('laraslice_record_tags', ['slice' => 'Projects', 'tag' => 'urgent']);

        $this->actingAs($editor)->post($this->storeUrl('shares'), ['user_id' => $other->id])->assertRedirect();
        $this->assertDatabaseHas('laraslice_record_shares', ['slice' => 'Projects', 'user_id' => $other->id]);

        $this->actingAs($editor)->post(route('laraslice.records.assign', ['Projects', 1]), [
            'field' => '__workplace', 'user_id' => $other->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('laraslice_record_assignments', ['slice' => 'Projects', 'record_id' => 1, 'user_id' => $other->id]);
    }

    public function test_disallowed_file_type_is_rejected(): void
    {
        Storage::fake('local');
        $editor = $this->makeUserWithPermissions(['projects.edit']);

        $this->actingAs($editor)->post($this->storeUrl('attachments'), [
            'file' => UploadedFile::fake()->createWithContent('shell.php', '<?php phpinfo();'),
        ])->assertSessionHasErrors('file');

        $this->assertSame(0, DB::table('laraslice_record_attachments')->count());
    }

    public function test_allowed_file_is_stored_on_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $editor = $this->makeUserWithPermissions(['projects.edit']);

        $this->actingAs($editor)->post($this->storeUrl('attachments'), [
            'file' => UploadedFile::fake()->createWithContent('notes.txt', 'plain text contents'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $row = DB::table('laraslice_record_attachments')->first();
        $this->assertNotNull($row);
        $this->assertSame('local', $row->disk, 'attachments must not land on the public disk');
        Storage::disk('local')->assertExists($row->path);
        Storage::disk('public')->assertMissing($row->path);
    }

    public function test_attachment_download_requires_view_permission(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('laraslice/attachments/Projects/1/notes.txt', 'secret contents');
        $attachmentId = DB::table('laraslice_record_attachments')->insertGetId([
            'slice' => 'Projects', 'record_id' => 1, 'user_id' => 1, 'disk' => 'local',
            'path' => 'laraslice/attachments/Projects/1/notes.txt', 'name' => 'notes.txt',
            'size' => 15, 'mime' => 'text/plain', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $url = route('laraslice.records.attachments.download', ['Projects', 1, $attachmentId]);

        $viewer = $this->makeUserWithPermissions(['projects.view']);
        $this->actingAs($viewer)->get($url)->assertOk();

        $nobody = $this->makeUser();
        $this->actingAs($nobody)->get($url)->assertForbidden();
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Discovery\SliceManifest;
use LaraSlice\Core\Security\Access;
use LaraSlice\Support\RecordWorkplace;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seat 2 (record workplace) write endpoints: notes,
 * attachments, tags, shares and owner assignment for
 * ANY slice's records — one controller behind the
 * record page's rail and Notes tab, so the workplace
 * behaves identically on every slice. All mutations
 * land in the generic laraslice_record_* stores (or,
 * for assignment, the record's own owner column).
 *
 * Authorisation (audit V1/B1): every mutation requires
 * the OWNING slice's edit permission — the same
 * deny-by-default candidate set the slice controllers
 * use ({base}.edit / {plural}.edit / {base}.* /
 * {plural}.*). Record existence alone never authorises
 * a write.
 */
class RecordExtrasController extends Controller
{
    /** Resolve slice + record and authorise the write, or abort. Returns [SliceManifest, table]. */
    private function target(Request $request, string $slice, string $id): array
    {
        [$manifest, $table] = $this->resolveTarget($slice, $id);
        $this->authorizeExtras($request, $manifest, 'edit');

        return [$manifest, $table];
    }

    /** Resolve slice + record, or abort 404. No authorisation. Returns [SliceManifest, table]. */
    private function resolveTarget(string $slice, string $id): array
    {
        $manifest = app(SliceManager::class)->getSlice($slice);
        $table = $manifest?->primaryTable();
        if ($manifest === null || $table === null || ! Schema::hasTable($table)
            || ! DB::table($table)->where('id', $id)->exists()) {
            abort(404);
        }

        return [$manifest, $table];
    }

    /**
     * The caller must hold the owning slice's permission
     * for the given action ('edit' for mutations, 'view'
     * for the attachment download). The permission base
     * comes from the slice's first declared permission
     * slug (the Heart wins, as in
     * BaseSliceWebController::getPermissionBase), falling
     * back to the slice name for slices that declare no
     * permissions — deny-by-default either way.
     */
    private function authorizeExtras(Request $request, SliceManifest $manifest, string $action): void
    {
        $user = $request->user();
        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }
        $base = null;
        foreach ($manifest->permissions as $perm) {
            $slug = is_string($perm) ? $perm : ($perm['slug'] ?? null);
            if (is_string($slug) && str_contains($slug, '.')) {
                $base = substr($slug, 0, (int) strpos($slug, '.'));
                break;
            }
        }
        $base ??= Str::snake(Str::singular($manifest->name));
        $plural = Str::plural($base);
        $candidates = ["{$base}.{$action}", "{$plural}.{$action}", "{$base}.*", "{$plural}.*"];
        if ($action === 'view') {
            $candidates[] = "{$base}.view-own";
            $candidates[] = "{$plural}.view-own";
        }
        if (! Access::allows($user, $candidates)) {
            abort(403, "Access Denied: You do not have the required permission [{$candidates[1]}] to access records in this slice.");
        }
    }

    public function noteStore(Request $request, string $slice, string $id): RedirectResponse
    {
        $this->target($request, $slice, $id);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        DB::table('laraslice_record_notes')->insert([
            'slice' => $slice, 'record_id' => $id,
            'user_id' => $request->user()?->id, 'body' => $data['body'],
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Note added.');
    }

    public function noteDestroy(Request $request, string $slice, string $id, string $note): RedirectResponse
    {
        $this->target($request, $slice, $id);
        DB::table('laraslice_record_notes')
            ->where('slice', $slice)->where('record_id', $id)->where('id', $note)->delete();

        return back()->with('success', 'Note removed.');
    }

    public function attachmentStore(Request $request, string $slice, string $id): RedirectResponse
    {
        $this->target($request, $slice, $id);
        // Upload hardening (audit V2/B2): the file's
        // sniffed MIME must map to an allowlisted
        // extension (mimes: rule) AND the client-supplied
        // extension must be allowlisted too — either check
        // alone can be spoofed, together they reject
        // executables and disguised payloads. Files land
        // on a NON-public disk and are served only through
        // the authorised download endpoint below.
        $allowed = array_map(
            static fn ($e) => strtolower((string) $e),
            (array) config('laraslice.uploads.allowed_extensions', [])
        );
        $maxKb = (int) config('laraslice.uploads.max_kilobytes', 10240);
        $data = $request->validate([
            'file' => [
                'required', 'file', "max:{$maxKb}", 'mimes:'.implode(',', $allowed),
                function (string $attribute, mixed $value, \Closure $fail) use ($allowed) {
                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    if (! in_array($ext, $allowed, true)) {
                        $fail('The file extension is not allowed.');
                    }
                },
            ],
        ]);
        $file = $data['file'];
        $disk = (string) config('laraslice.uploads.disk', 'local');
        $path = $file->store("laraslice/attachments/{$slice}/{$id}", $disk);
        DB::table('laraslice_record_attachments')->insert([
            'slice' => $slice, 'record_id' => $id,
            'user_id' => $request->user()?->id, 'disk' => $disk,
            'path' => $path, 'name' => $file->getClientOriginalName(),
            'size' => $file->getSize() ?: 0, 'mime' => $file->getMimeType(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Attachment added.');
    }

    /**
     * Serve one attachment through an authorised route
     * (audit V2/B2): attachments live on a non-public
     * disk, so this endpoint — gated on the owning
     * slice's VIEW permission — is the only read path.
     * Legacy rows recorded on the public disk are served
     * through here too, so no attachment stays publicly
     * reachable by URL alone.
     */
    public function attachmentDownload(Request $request, string $slice, string $id, string $attachment): StreamedResponse
    {
        [$manifest] = $this->resolveTarget($slice, $id);
        $this->authorizeExtras($request, $manifest, 'view');
        $row = DB::table('laraslice_record_attachments')
            ->where('slice', $slice)->where('record_id', $id)->where('id', $attachment)->first();
        if ($row === null) {
            abort(404);
        }
        $disk = Storage::disk($row->disk ?: 'local');
        if (! $disk->exists($row->path)) {
            abort(404);
        }

        return $disk->download($row->path, $row->name);
    }

    public function attachmentDestroy(Request $request, string $slice, string $id, string $attachment): RedirectResponse
    {
        $this->target($request, $slice, $id);
        $row = DB::table('laraslice_record_attachments')
            ->where('slice', $slice)->where('record_id', $id)->where('id', $attachment)->first();
        if ($row !== null) {
            Storage::disk($row->disk ?: 'public')->delete($row->path);
            DB::table('laraslice_record_attachments')->where('id', $row->id)->delete();
        }

        return back()->with('success', 'Attachment removed.');
    }

    public function tagStore(Request $request, string $slice, string $id): RedirectResponse
    {
        $this->target($request, $slice, $id);
        $data = $request->validate(['tag' => ['required', 'string', 'max:80']]);
        DB::table('laraslice_record_tags')->insertOrIgnore([
            'slice' => $slice, 'record_id' => $id, 'tag' => trim($data['tag']),
            'user_id' => $request->user()?->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Tag added.');
    }

    public function tagDestroy(Request $request, string $slice, string $id, string $tag): RedirectResponse
    {
        $this->target($request, $slice, $id);
        DB::table('laraslice_record_tags')
            ->where('slice', $slice)->where('record_id', $id)->where('id', $tag)->delete();

        return back()->with('success', 'Tag removed.');
    }

    public function shareStore(Request $request, string $slice, string $id): RedirectResponse
    {
        $this->target($request, $slice, $id);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        if (! Schema::hasTable('users') || ! DB::table('users')->where('id', $data['user_id'])->exists()) {
            return back()->with('error', 'That user does not exist.');
        }
        DB::table('laraslice_record_shares')->insertOrIgnore([
            'slice' => $slice, 'record_id' => $id, 'user_id' => $data['user_id'],
            'shared_by' => $request->user()?->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Record shared.');
    }

    public function shareDestroy(Request $request, string $slice, string $id, string $share): RedirectResponse
    {
        $this->target($request, $slice, $id);
        DB::table('laraslice_record_shares')
            ->where('slice', $slice)->where('record_id', $id)->where('id', $share)->delete();

        return back()->with('success', 'Share removed.');
    }

    public function assign(Request $request, string $slice, string $id): RedirectResponse
    {
        [$manifest, $table] = $this->target($request, $slice, $id);
        $data = $request->validate([
            'field' => ['required', 'string'],
            'user_id' => ['nullable', 'integer'],
        ]);
        $field = $data['field'];
        // The generic seat: slices with no resolved
        // assignment field assign into the workplace store
        // instead of a record column. It exists only when
        // no field seat does — the two never compete.
        if ($field === RecordWorkplace::GENERIC_ASSIGNMENT_FIELD) {
            if (RecordWorkplace::assignmentField($manifest->raw) !== null
                || ! Schema::hasTable('laraslice_record_assignments')) {
                abort(422, 'That field is not assignable.');
            }
            $userId = $data['user_id'] ?? null;
            if ($userId === null) {
                DB::table('laraslice_record_assignments')
                    ->where('slice', $slice)->where('record_id', $id)->delete();
            } else {
                DB::table('laraslice_record_assignments')->updateOrInsert(
                    ['slice' => $slice, 'record_id' => $id],
                    ['user_id' => $userId, 'updated_at' => now(), 'created_at' => now()],
                );
            }

            return back()->with('success', 'Assignment updated.');
        }
        // Only the slice's resolved assignment seat is
        // assignable — the declared workplace field or its
        // owner-shaped column; never an arbitrary write.
        // ($manifest->raw is the parsed Heart; toArray() is
        // a summary shape without ui/fields.)
        if ($field !== RecordWorkplace::assignmentField($manifest->raw)
            || ! Schema::hasColumn($table, $field)) {
            abort(422, 'That field is not assignable.');
        }
        DB::table($table)->where('id', $id)->update([$field => $data['user_id'] ?? null]);

        return back()->with('success', 'Assignment updated.');
    }
}

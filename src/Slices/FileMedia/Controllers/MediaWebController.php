<?php

namespace LaraSlice\Slices\FileMedia\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File/Media slice — admin web UI (/media, gate on). The list
 * and detail require media.view; upload/delete require
 * media.edit (delete also allowed for the record's owner via
 * the service). Download is the gated FM-R5 route — the only
 * read path for stored files.
 */
class MediaWebController extends Controller
{
    public function __construct(protected MediaService $media) {}

    private function requireView(Request $request): void
    {
        abort_unless(MediaService::isPrivileged($request->user(), 'view') || MediaService::isPrivileged($request->user(), 'edit'), 403);
    }

    public function index(Request $request): View
    {
        $this->requireView($request);
        // The library lists ORIGINALS only (fidelity pass D2):
        // variants are derivatives — they live on the record's
        // detail page, never as library items (WP/Drive pattern).
        $query = MediaRecord::query()->whereNull('parent_id')->orderByDesc('id');
        if ($request->filled('owner')) {
            $query->where('owner_id', (int) $request->input('owner'));
        }

        $records = $query->paginate(25)->withQueryString();
        // S0: resolve owner names for the list (no raw ids).
        $ownerLabels = \LaraSlice\Slices\Users\Models\User::whereIn('id', $records->getCollection()->pluck('owner_id')->unique())
            ->get()->mapWithKeys(fn ($u) => [$u->id => $u->name])->all();
        // Fidelity pass D1: grid cells serve the thumb VARIANT's
        // preview (320 px, ~6x fewer bytes than the original) —
        // originals stay on the detail page. Falls back to the
        // record's own preview when no thumb exists yet.
        $thumbIds = MediaRecord::query()
            ->whereIn('parent_id', $records->getCollection()->pluck('id'))
            ->where('kind', 'thumb')
            ->pluck('id', 'parent_id')->all();

        return view('file_media::index', [
            'records' => $records,
            'ownerFilter' => $request->input('owner'),
            'ownerLabels' => $ownerLabels,
            'thumbIds' => $thumbIds,
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $record = MediaRecord::find($id);
        abort_if($record === null, 404);
        abort_unless($this->media->mayDownload($record, $request->user()), 403);

        // S0 leak-kill: resolve owner/uploader to names — raw ids
        // and C1 stamps (principal:1) never reach the surface.
        $owner = \LaraSlice\Slices\Users\Models\User::find($record->owner_id);
        $uploaderLabel = (string) $record->created_by;
        if (preg_match('/^principal:(\d+)$/', $uploaderLabel, $m)) {
            $uploader = \LaraSlice\Slices\Users\Models\User::find((int) $m[1]);
            $uploaderLabel = $uploader ? $uploader->name.' ('.$uploader->email.')' : 'a team member';
        } elseif ($uploaderLabel === '' || $uploaderLabel === 'system') {
            $uploaderLabel = 'the system';
        }

        return view('file_media::show', [
            'record' => $record,
            'ownerLabel' => $owner ? $owner->name.' ('.$owner->email.')' : 'Unknown owner',
            'uploaderLabel' => $uploaderLabel,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(MediaService::isPrivileged($request->user(), 'edit'), 403);
        $request->validate(['file' => ['required', 'file'], 'context_ref' => ['sometimes', 'nullable', 'string', 'max:255']]);
        try {
            $this->media->upload($request->user(), $request->file('file'), $request->input('context_ref'), $request->user());
        } catch (MediaException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        return redirect()->route('media.index')->with('success', 'Media uploaded.');
    }

    public function download(Request $request, int $id): StreamedResponse
    {
        $record = MediaRecord::find($id);
        abort_if($record === null, 404);
        abort_unless($this->media->mayDownload($record, $request->user()), 403);
        $disk = Storage::disk($record->disk);
        abort_unless($disk->exists($record->stored_path), 404);

        return $disk->download($record->stored_path, $record->original_filename);
    }

    /**
     * FM-R10 inline preview — SESSION-GATED (the platform's
     * existing posture), raster images only, served from the
     * non-public disk with nosniff + a sandboxing CSP. This is
     * the only inline read path; it never creates a public URL.
     */
    public function preview(Request $request, int $id): StreamedResponse
    {
        $record = MediaRecord::find($id);
        abort_if($record === null, 404);
        abort_unless($this->media->mayDownload($record, $request->user()), 403);
        abort_unless($record->isPreviewable(), 422);
        $disk = Storage::disk($record->disk);
        abort_unless($disk->exists($record->stored_path), 404);

        return $disk->response($record->stored_path, $record->original_filename, [
            'Content-Type' => $record->mime_type,
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $record->original_filename).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /** Bulk delete (S2 bulk-action-bar pilot). Per-record rules apply. */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']]);
        $deleted = 0;
        foreach ($request->input('ids') as $id) {
            $record = MediaRecord::find((int) $id);
            if ($record === null) {
                continue;
            }
            try {
                $this->media->delete($record, $request->user());
                $deleted++;
            } catch (MediaException) {
                // Skip records the actor may not delete.
            }
        }

        return redirect()->route('media.index')->with('success', $deleted.' media deleted.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $record = MediaRecord::find($id);
        abort_if($record === null, 404);
        try {
            $this->media->delete($record, $request->user());
        } catch (MediaException $e) {
            abort($e->httpStatus());
        }

        return redirect()->route('media.index')->with('success', 'Media deleted.');
    }
}

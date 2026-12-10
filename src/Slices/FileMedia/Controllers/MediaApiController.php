<?php

namespace LaraSlice\Slices\FileMedia\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File/Media slice — JSON surface (/api/media, gate on,
 * Sanctum). Upload/delete require media.edit (or ownership of
 * the record for delete); metadata + download require the
 * owner or media.view/media.edit (FM-R5). A view-only actor's
 * upload/delete is 403 with DB + disk unchanged. Errors render
 * as C2 envelopes. No public URLs are ever returned.
 */
class MediaApiController extends Controller
{
    public function __construct(protected MediaService $media) {}

    /** @return array<string, mixed> */
    public static function present(MediaRecord $r): array
    {
        return [
            'id' => (int) $r->id,
            'owner_id' => (int) $r->owner_id,
            'context_ref' => $r->context_ref,
            'parent_id' => $r->parent_id !== null ? (int) $r->parent_id : null,
            'kind' => $r->kind,
            'original_filename' => $r->original_filename,
            'disk' => $r->disk,
            'mime_type' => $r->mime_type,
            'extension' => $r->extension,
            'size_bytes' => (int) $r->size_bytes,
            'width' => $r->width !== null ? (int) $r->width : null,
            'height' => $r->height !== null ? (int) $r->height : null,
            'checksum' => $r->checksum,
            'status' => $r->status,
            'revision' => (int) $r->revision,
            'created_by' => $r->created_by,
            'updated_by' => $r->updated_by,
            'download_url' => route('api.media.download', $r->id),
        ];
    }

    public function store(Request $request): JsonResponse
    {
        if (! MediaService::isPrivileged($request->user(), 'edit')) {
            return $this->deny();
        }
        $request->validate(['file' => ['required', 'file'], 'context_ref' => ['sometimes', 'nullable', 'string', 'max:255']]);
        try {
            $record = $this->media->upload($request->user(), $request->file('file'), $request->input('context_ref'), $request->user());

            return response()->json(['success' => true, 'data' => self::present($record)], 201);
        } catch (MediaException $e) {
            return $this->envelope($e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $record = MediaRecord::find($id);
        if ($record === null) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media record does not exist.'));
        }
        if (! $this->media->mayDownload($record, $request->user())) {
            return $this->deny();
        }

        return response()->json(['success' => true, 'data' => self::present($record)]);
    }

    public function download(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $record = MediaRecord::find($id);
        if ($record === null) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media record does not exist.'));
        }
        if (! $this->media->mayDownload($record, $request->user())) {
            return $this->deny(); // 403 — no file content leaks.
        }
        $disk = Storage::disk($record->disk);
        if (! $disk->exists($record->stored_path)) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media file does not exist.'));
        }

        return $disk->download($record->stored_path, $record->original_filename);
    }

    /** FM-R10 inline preview (token-gated twin of the web route). */
    public function preview(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $record = MediaRecord::find($id);
        if ($record === null) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media record does not exist.'));
        }
        if (! $this->media->mayDownload($record, $request->user())) {
            return $this->deny();
        }
        if (! $record->isPreviewable()) {
            return $this->envelope(MediaException::validation('filemedia.preview_unsupported', 'That media cannot be previewed inline.'));
        }
        $disk = Storage::disk($record->disk);
        if (! $disk->exists($record->stored_path)) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media file does not exist.'));
        }

        return $disk->response($record->stored_path, $record->original_filename, [
            'Content-Type' => $record->mime_type,
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $record->original_filename).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $record = MediaRecord::find($id);
        if ($record === null) {
            return $this->envelope(MediaException::notFound('filemedia.not_found', 'That media record does not exist.'));
        }
        try {
            $this->media->delete($record, $request->user());

            return response()->json(['success' => true, 'data' => ['deleted' => true, 'id' => $id]]);
        } catch (MediaException $e) {
            return $this->envelope($e);
        }
    }

    private function deny(): JsonResponse
    {
        return $this->envelope(MediaException::forbidden('filemedia.forbidden', 'That actor may not perform this operation.'));
    }

    private function envelope(MediaException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $e->errorCode, 'category' => $e->category, 'message' => $e->getMessage()],
        ], $e->httpStatus());
    }
}

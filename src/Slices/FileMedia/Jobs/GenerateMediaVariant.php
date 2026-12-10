<?php

namespace LaraSlice\Slices\FileMedia\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;
use LaraSlice\Slices\FileMedia\Services\MediaService;

/**
 * Queued variant generation (FM-R7, 0.2.0): uploads dispatch
 * this job for raster images so thumbnail work never blocks
 * the upload request. The variant is a child record created
 * through the same service path as a manual createVariant —
 * quota-exempt (FM-R4). Idempotent: a record that already has
 * a variant of this kind is skipped.
 */
class GenerateMediaVariant implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 3;

    public function __construct(
        public int $mediaId,
        public string $kind = 'thumb',
    ) {
        $this->onQueue('media');
    }

    public function handle(MediaService $media): void
    {
        $record = MediaRecord::find($this->mediaId);
        if ($record === null || $record->parent_id !== null || ! $record->isPreviewable()) {
            return;
        }
        if ($record->variants()->where('kind', $this->kind)->exists()) {
            return;
        }
        $owner = $record->owner;
        if ($owner === null) {
            return;
        }
        $disk = Storage::disk($record->disk);
        if (! $disk->exists($record->stored_path)) {
            return;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fmsrc');
        file_put_contents($tmp, $disk->get($record->stored_path));
        $source = new UploadedFile($tmp, $record->original_filename, $record->mime_type, null, true);
        $media->createVariant($record, $this->kind, $source, $owner);
        @unlink($tmp);
    }
}

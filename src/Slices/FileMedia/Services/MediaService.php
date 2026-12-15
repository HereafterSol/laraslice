<?php

namespace LaraSlice\Slices\FileMedia\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Contracts\VirusScanner;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Jobs\GenerateMediaVariant;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;

/**
 * File/Media core service (FM-R1..FM-R9).
 *
 * SEAM (spec §8): the framework's record attachments already
 * enforce the B2 posture on the generic record store. This
 * service is the media-RECORD layer built on the same posture
 * and the same configuration family — it does not create a
 * second divergent upload path: allowlist validation, the
 * non-public disk and the authorised download route are the
 * B2 rules, applied here to owned media records with quotas,
 * variants, the scan port and orphan lifecycle.
 *
 * Every rejection happens BEFORE any file is stored, so a
 * rejected upload leaves DB + disk unchanged (FM-I2).
 */
class MediaService
{
    public function __construct(
        protected VirusScanner $scanner,
        protected ImageVariantGenerator $variants,
    ) {}

    public static function actorStamp(Authenticatable $actor): string
    {
        return 'principal:'.$actor->id;
    }

    public static function isPrivileged(?Authenticatable $actor, string $action = 'edit'): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'media.'.$action)
            || Access::allows($actor, 'media.*');
    }

    /** The storage disk: NEVER public. A public config falls back to local. */
    public function disk(): string
    {
        $disk = (string) config('laraslice.media.disk', config('laraslice.uploads.disk', 'local'));

        return $disk === 'public' ? 'local' : $disk;
    }

    /** @return array<string, string> extension => expected sniffed MIME */
    public function allowedMap(): array
    {
        $map = (array) config('laraslice.media.mime_map', []);
        // Admin may NARROW the declared map (Settings workspace),
        // never widen it: intersection with the declared keys only.
        $narrow = MediaSettings::value('allowed_extensions', null);
        if (is_string($narrow) && trim($narrow) !== '') {
            $keep = array_filter(array_map(fn ($e) => strtolower(trim($e)), explode(',', $narrow)));
            $map = array_intersect_key($map, array_flip($keep));
        }

        return $map;
    }

    /**
     * Store one uploaded file as a media record for $owner.
     *
     * @throws MediaException on any FM rejection (nothing stored)
     */
    public function upload(Authenticatable $owner, UploadedFile $file, ?string $contextRef = null, ?Authenticatable $actor = null, ?MediaRecord $parent = null, ?string $kind = null): MediaRecord
    {
        $actor ??= $owner;
        if (($owner->status ?? null) !== 'active') {
            throw MediaException::conflict('filemedia.principal_not_active', 'Media can be uploaded only for an active principal.');
        }
        if ((int) $actor->id !== (int) $owner->id && ! self::isPrivileged($actor, 'edit')) {
            throw MediaException::forbidden('filemedia.forbidden', 'That actor may not upload for another principal.');
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        $map = $this->allowedMap();
        $mime = (string) $file->getMimeType();
        if (! isset($map[$ext]) || $map[$ext] !== $mime) {
            throw MediaException::validation('filemedia.disallowed_type', 'That file type is not allowed.');
        }
        $size = (int) ($file->getSize() ?: 0);
        $maxBytes = MediaSettings::int('max_file_bytes', (int) config('laraslice.media.max_file_bytes', (int) config('laraslice.uploads.max_kilobytes', 10240) * 1024));
        if ($size > $maxBytes) {
            throw MediaException::validation('filemedia.file_too_large', 'That file exceeds the maximum size.');
        }

        // FM-R6 scan port, fail-closed when required + unbound (no-op).
        if (MediaSettings::bool('require_scan', (bool) config('laraslice.media.require_scan', false)) && $this->scanner instanceof NoOpVirusScanner) {
            throw MediaException::conflict('filemedia.scan_required', 'A virus scan is required but no scanner is bound.');
        }
        if (! $this->scanner->scan($file)) {
            throw MediaException::validation('filemedia.scan_failed', 'That file failed the virus scan.');
        }

        // FM-R4 quotas (0.2.0: ORIGINALS only — variants are
        // system-generated and never consume the owner's
        // quota), before storing anything. Variant creation
        // ($parent set) is quota-exempt entirely.
        if ($parent === null) {
            $maxFiles = MediaSettings::int('quota_files', (int) config('laraslice.media.quota_files', 0));
            $maxTotal = MediaSettings::int('quota_bytes', (int) config('laraslice.media.quota_bytes', 0));
            $existing = MediaRecord::query()->where('owner_id', $owner->id)->whereNull('parent_id');
            if (($maxFiles > 0 && $existing->count() >= $maxFiles)
                || ($maxTotal > 0 && (int) $existing->sum('size_bytes') + $size > $maxTotal)) {
                throw MediaException::conflict('filemedia.quota_exceeded', "That upload would exceed the owner's media quota.");
            }
        }

        $checksum = hash_file('sha256', (string) $file->getRealPath()) ?: null;
        $stamp = self::actorStamp($actor);
        $disk = $this->disk();

        // FM-R11: measured pixel dimensions for raster images
        // (header read only — decode guards live in the
        // variant generator).
        $width = $height = null;
        if (str_starts_with($mime, 'image/')) {
            $info = @getimagesize((string) $file->getRealPath());
            if ($info !== false) {
                [$width, $height] = $info;
            }
        }

        $record = MediaRecord::create([
            'owner_id' => $owner->id,
            'context_ref' => $contextRef,
            'parent_id' => $parent?->id,
            'kind' => $kind,
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => 'pending',
            'disk' => $disk,
            'mime_type' => $mime,
            'extension' => $ext,
            'size_bytes' => $size,
            'width' => $width,
            'height' => $height,
            'checksum' => $checksum,
            'status' => 'ready',
            'revision' => 1,
            'created_by' => $stamp,
            'updated_by' => $stamp,
        ]);
        $path = "media/{$owner->id}/{$record->id}.{$ext}";
        $stored = $file->storeAs("media/{$owner->id}", "{$record->id}.{$ext}", $disk);
        if ($stored === false) {
            $record->delete();
            throw MediaException::conflict('filemedia.storage_failed', 'The file could not be stored.');
        }
        $record->forceFill(['stored_path' => $path])->save();

        AuditLogger::record([
            'slice' => 'filemedia',
            'action' => 'media.uploaded',
            'actor_id' => $actor->id,
            'entity_type' => 'media_record',
            'entity_id' => $record->id,
            'metadata' => ['owner_id' => (int) $owner->id, 'parent_id' => $parent?->id, 'kind' => $kind, 'size_bytes' => $size, 'checksum' => $checksum],
        ]);

        // FM-R7 (0.2.0): auto-generate the thumbnail variant
        // for original raster images — queued, never blocking
        // the upload. Only when a REAL generator is bound.
        if ($parent === null && $record->isPreviewable()
            && MediaSettings::bool('auto_variant', (bool) config('laraslice.media.auto_variant', true))
            && ! $this->variants instanceof NullImageVariantGenerator) {
            GenerateMediaVariant::dispatch($record->id, 'thumb');
        }

        return $record;
    }

    /** Create a variant child record through the generator port (FM-R7). */
    public function createVariant(MediaRecord $parent, string $kind, UploadedFile $file, ?Authenticatable $actor = null): MediaRecord
    {
        $owner = $parent->owner;
        if ($owner === null) {
            throw MediaException::notFound('filemedia.principal_not_found', 'That principal does not exist.');
        }
        $generated = $this->variants->generate($parent, $kind, $file);

        return $this->upload($owner, $generated, $parent->context_ref, $actor, $parent, $kind);
    }

    /** Download authorisation (FM-R5): owner, or holder of media.view/media.edit. */
    public function mayDownload(MediaRecord $record, ?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        return (int) $user->id === (int) $record->owner_id
            || self::isPrivileged($user, 'view')
            || self::isPrivileged($user, 'edit');
    }

    /** Delete a record and its stored file (children first); audited (FM-R8). */
    public function delete(MediaRecord $record, Authenticatable $actor): void
    {
        if ((int) $actor->id !== (int) $record->owner_id && ! self::isPrivileged($actor, 'edit')) {
            throw MediaException::forbidden('filemedia.forbidden', 'That actor may not delete this media.');
        }
        foreach ($record->variants()->get() as $child) {
            $this->delete($child, $actor);
        }
        Storage::disk($record->disk)->delete($record->stored_path);
        $id = $record->id;
        $record->delete();

        AuditLogger::record([
            'slice' => 'filemedia',
            'action' => 'media.deleted',
            'actor_id' => $actor->id,
            'entity_type' => 'media_record',
            'entity_id' => $id,
            'metadata' => ['owner_id' => (int) $record->owner_id],
        ]);
    }

    /**
     * Orphan report (FM-R9): stored files with no record, and
     * records whose file vanished. Pure — writes nothing.
     *
     * @return array{orphan_files: string[], missing_media_ids: int[]}
     */
    public function detectOrphans(): array
    {
        $disk = Storage::disk($this->disk());
        $stored = $disk->allFiles('media');
        $paths = MediaRecord::query()->pluck('stored_path')->all();
        $orphans = array_values(array_diff($stored, $paths));
        sort($orphans);
        $missing = MediaRecord::query()->get()
            ->filter(fn (MediaRecord $r) => ! $disk->exists($r->stored_path))
            ->map(fn (MediaRecord $r) => (int) $r->id)->values()->all();
        sort($missing);

        return ['orphan_files' => $orphans, 'missing_media_ids' => $missing];
    }

    /**
     * Prune orphans: delete orphan files; delete records whose
     * files vanished. Dry-run reports without touching anything.
     * Audited as one run entry.
     *
     * @return array{orphan_files: string[], missing_media_ids: int[], pruned_files: int, pruned_records: int}
     */
    public function pruneOrphans(bool $dryRun, ?Authenticatable $actor = null): array
    {
        $report = $this->detectOrphans();
        $prunedFiles = 0;
        $prunedRecords = 0;
        if (! $dryRun) {
            $disk = Storage::disk($this->disk());
            foreach ($report['orphan_files'] as $path) {
                $disk->delete($path);
                $prunedFiles++;
            }
            foreach ($report['missing_media_ids'] as $id) {
                MediaRecord::query()->where('id', $id)->delete();
                $prunedRecords++;
            }
            AuditLogger::record([
                'slice' => 'filemedia',
                'action' => 'media.orphans_pruned',
                'actor_id' => $actor?->id,
                'entity_type' => 'media_record',
                'entity_id' => null,
                'metadata' => ['pruned_files' => $prunedFiles, 'pruned_records' => $prunedRecords],
            ]);
        }

        return $report + ['pruned_files' => $prunedFiles, 'pruned_records' => $prunedRecords];
    }
}

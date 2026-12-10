<?php

namespace LaraSlice\Slices\FileMedia\Services;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Contracts\VirusScanner;

/**
 * Shipped default VirusScanner (FM-R6): a NO-OP ALLOW
 * implementation — it performs NO scanning whatsoever and
 * exists only so the port has a default binding. It is
 * clearly marked as a no-op here and in config/docs. When
 * laraslice.media.require_scan is true, MediaService refuses
 * to rely on this class and rejects uploads fail-closed.
 */
class NoOpVirusScanner implements VirusScanner
{
    public function scan(UploadedFile $file): bool
    {
        return true; // NO-OP: no scanning is performed.
    }
}

<?php

namespace LaraSlice\Slices\FileMedia\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * Virus-scan hook port (FM-R6). No scanner is bundled: the
 * shipped default is NoOpVirusScanner, which is clearly marked
 * as a NO-OP allow implementation. When config
 * laraslice.media.require_scan is true and no real scanner is
 * bound, uploads are REJECTED (fail-closed) rather than passed
 * to the no-op. Return false to reject a file as infected.
 */
interface VirusScanner
{
    public function scan(UploadedFile $file): bool;
}

<?php

namespace LaraSlice\Slices\FileMedia\Contracts;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;

/**
 * Image-variant adapter port (FM-R7). An implementation turns
 * an uploaded source file into the file to store for a named
 * variant (e.g. "thumb"). The shipped default is
 * NullImageVariantGenerator — no image library is bundled.
 * Rebinding this interface plugs a real generator in without
 * changing any File/Media call site.
 */
interface ImageVariantGenerator
{
    public function generate(MediaRecord $parent, string $kind, UploadedFile $source): UploadedFile;
}

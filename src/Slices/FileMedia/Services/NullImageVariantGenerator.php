<?php

namespace LaraSlice\Slices\FileMedia\Services;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;

/**
 * Fallback ImageVariantGenerator (FM-R7): bound only when
 * the GD extension is unavailable (the shipped default is
 * GdImageVariantGenerator). A no-op — the variant record is
 * created from the source file as supplied. Kept so the port
 * always resolves; bind a real generator for true resizing.
 */
class NullImageVariantGenerator implements ImageVariantGenerator
{
    public function generate(MediaRecord $parent, string $kind, UploadedFile $source): UploadedFile
    {
        return $source;
    }
}

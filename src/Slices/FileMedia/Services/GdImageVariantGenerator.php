<?php

namespace LaraSlice\Slices\FileMedia\Services;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;

/**
 * Real GD image-variant generator (FM-R7, declaration 0.2.0).
 *
 * Safety posture:
 *  - decode-bomb guards: pixel count and per-dimension caps
 *    are checked from the header BEFORE a full decode;
 *  - output is always RE-ENCODED from decoded pixels, which
 *    strips EXIF and destroys polyglot payloads;
 *  - EXIF orientation is applied to JPEGs before re-encode.
 *
 * Variant kinds are data: config laraslice.media.variant_kinds
 * maps kind => max edge length in pixels (default thumb=320).
 * An unprocessable source fails loudly (MediaException) —
 * it never silently stores a byte-identical "thumbnail".
 */
class GdImageVariantGenerator implements ImageVariantGenerator
{
    public function generate(MediaRecord $parent, string $kind, UploadedFile $source): UploadedFile
    {
        $path = (string) $source->getRealPath();
        $info = @getimagesize($path);
        if ($info === false) {
            throw MediaException::validation('filemedia.variant_unprocessable', 'That image could not be processed.');
        }
        [$width, $height] = $info;
        $maxPixels = (int) config('laraslice.media.variant_max_pixels', 40000000);
        $maxDimension = (int) config('laraslice.media.variant_max_dimension', 12000);
        if ($width > $maxDimension || $height > $maxDimension || ($width * $height) > $maxPixels) {
            throw MediaException::validation('filemedia.variant_unprocessable', 'That image exceeds the processing limits.');
        }

        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if ($image === false) {
            throw MediaException::validation('filemedia.variant_unprocessable', 'That image could not be decoded.');
        }

        if ($info[2] === IMAGETYPE_JPEG) {
            $image = $this->applyOrientation($image, $path);
            $width = imagesx($image);
            $height = imagesy($image);
        }

        $kinds = (array) config('laraslice.media.variant_kinds', ['thumb' => 320]);
        $maxEdge = $kind === 'thumb' ? MediaSettings::int('thumb_px', (int) ($kinds[$kind] ?? 320)) : (int) ($kinds[$kind] ?? 320);
        $scale = min(1.0, $maxEdge / max($width, $height));
        $newW = max(1, (int) round($width * $scale));
        $newH = max(1, (int) round($height * $scale));
        $out = imagecreatetruecolor($newW, $newH);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);
        imagedestroy($image);

        $ext = match ($info[2]) {
            IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp',
            default => 'bin',
        };
        $tmp = tempnam(sys_get_temp_dir(), 'fmvar').'.'.$ext;
        $ok = match ($info[2]) {
            IMAGETYPE_JPEG => imagejpeg($out, $tmp, 85),
            IMAGETYPE_PNG => imagepng($out, $tmp, 6),
            IMAGETYPE_GIF => imagegif($out, $tmp),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($out, $tmp, 85) : false,
            default => false,
        };
        imagedestroy($out);
        if (! $ok) {
            throw MediaException::validation('filemedia.variant_unprocessable', 'That image could not be re-encoded.');
        }

        return new UploadedFile($tmp, $kind.'.'.$ext, $info['mime'], null, true);
    }

    /** Apply EXIF orientation (JPEG) so thumbnails are never sideways. */
    private function applyOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated ?: $image;
    }
}

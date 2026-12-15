<?php

namespace LaraSlice\Tests\Unit\FileMedia;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Contracts\ImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Contracts\VirusScanner;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Models\MediaRecord;
use LaraSlice\Slices\FileMedia\Services\GdImageVariantGenerator;
use LaraSlice\Slices\FileMedia\Services\MediaGate;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use LaraSlice\Slices\FileMedia\Services\NoOpVirusScanner;
use LaraSlice\Slices\FileMedia\Services\NullImageVariantGenerator;
use LaraSlice\Tests\TestCase;

/**
 * File/Media shipped posture (FM-R2/R3/R6/R7): gate default,
 * non-public disk enforcement, allowlist map, no-op scanner
 * marking, null variant generator, error http mapping.
 */
class MediaPostureTest extends TestCase
{
    private function service(): MediaService
    {
        return app(MediaService::class);
    }

    public function test_gate_is_off_by_default(): void
    {
        config()->set('laraslice.media.enabled', null);
        $this->assertFalse(MediaGate::enabled());
        config()->set('laraslice.media.enabled', true);
        $this->assertTrue(MediaGate::enabled());
    }

    public function test_disk_is_never_public(): void
    {
        config()->set('laraslice.media.disk', 'public');
        $this->assertSame('local', $this->service()->disk());
        config()->set('laraslice.media.disk', 'local');
        $this->assertSame('local', $this->service()->disk());
    }

    public function test_mime_map_covers_the_corpus_types(): void
    {
        $map = $this->service()->allowedMap();
        $this->assertSame('application/pdf', $map['pdf']);
        $this->assertSame('image/png', $map['png']);
        $this->assertSame('image/jpeg', $map['jpg']);
        $this->assertSame('text/plain', $map['txt']);
        $this->assertArrayNotHasKey('exe', $map);
        $this->assertArrayNotHasKey('php', $map);
    }

    public function test_noop_scanner_allows_and_is_the_marked_default(): void
    {
        $scanner = app(VirusScanner::class);
        $this->assertInstanceOf(NoOpVirusScanner::class, $scanner);
        $file = UploadedFile::fake()->createWithContent('a.txt', 'hello');
        $this->assertTrue($scanner->scan($file));
    }

    public function test_gd_variant_generator_is_the_default_and_null_is_the_fallback(): void
    {
        // 0.2.0: with GD loaded the container binds the REAL
        // generator; the null generator is the no-GD fallback.
        $generator = app(ImageVariantGenerator::class);
        $this->assertInstanceOf(GdImageVariantGenerator::class, $generator);

        $null = new NullImageVariantGenerator;
        $parent = new MediaRecord(['original_filename' => 'p.png']);
        $file = UploadedFile::fake()->createWithContent('t.png', 'x');
        $this->assertSame($file, $null->generate($parent, 'thumb', $file));
    }

    public function test_exception_http_status_mapping(): void
    {
        $this->assertSame(422, MediaException::validation('filemedia.disallowed_type', 'x')->httpStatus());
        $this->assertSame(404, MediaException::notFound('filemedia.not_found', 'x')->httpStatus());
        $this->assertSame(409, MediaException::conflict('filemedia.quota_exceeded', 'x')->httpStatus());
        $this->assertSame(403, MediaException::forbidden('filemedia.forbidden', 'x')->httpStatus());
    }
}

<?php

namespace LaraSlice\Tests\Feature\Slices;

use Illuminate\Http\UploadedFile;
use LaraSlice\Slices\FileMedia\Exceptions\MediaException;
use LaraSlice\Slices\FileMedia\Services\MediaService;
use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Tests\TestCase;

/**
 * Media operational settings (UI rebuild S3): super-admin
 * overrides in the Settings store beat config, without env edits.
 */
class MediaSettingsTest extends TestCase
{
    public function test_admin_max_size_override_is_enforced(): void
    {
        $user = $this->makeUser();
        $service = app(MediaService::class);
        $big = UploadedFile::fake()->createWithContent('notes.txt', str_repeat('a', 2048));
        Setting::set('media.max_file_bytes', '512', 'FileMedia');
        $this->expectException(MediaException::class);
        $service->upload($user, $big);
    }

    public function test_admin_can_narrow_but_not_widen_allowed_types(): void
    {
        $service = app(MediaService::class);
        Setting::set('media.allowed_extensions', 'pdf', 'FileMedia');
        $this->assertSame(['pdf'], array_keys($service->allowedMap()));
        Setting::set('media.allowed_extensions', 'exe', 'FileMedia');
        $this->assertSame([], array_keys($service->allowedMap()), 'exe is outside the declared ceiling and must not become allowed');
    }

    public function test_admin_quota_override_is_enforced(): void
    {
        $user = $this->makeUser();
        $service = app(MediaService::class);
        $service->upload($user, UploadedFile::fake()->createWithContent('a.txt', 'hello'));
        Setting::set('media.quota_files', '1', 'FileMedia');
        $this->expectException(MediaException::class);
        $service->upload($user, UploadedFile::fake()->createWithContent('b.txt', 'world'));
    }
}

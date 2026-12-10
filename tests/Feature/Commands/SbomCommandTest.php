<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Commands;

use LaraSlice\Tests\TestCase;

/** Phase 1 item 9: CycloneDX SBOM from composer.lock. */
final class SbomCommandTest extends TestCase
{
    public function test_sbom_from_framework_lock_is_valid_cyclonedx(): void
    {
        $out = sys_get_temp_dir().DIRECTORY_SEPARATOR.'laraslice-sbom-'.bin2hex(random_bytes(4)).'.json';
        $lock = dirname(__DIR__, 3).'/composer.lock';
        $this->artisan('slice:sbom', ['--path' => $lock, '--out' => $out])->assertSuccessful();
        $this->assertFileExists($out);
        $sbom = json_decode((string) file_get_contents($out), true);
        unlink($out);
        $this->assertSame('CycloneDX', $sbom['bomFormat']);
        $this->assertSame('1.5', $sbom['specVersion']);
        $this->assertGreaterThan(10, count($sbom['components']));
        $names = array_column($sbom['components'], 'name');
        $this->assertContains('laravel/framework', $names);
        foreach ($sbom['components'] as $component) {
            $this->assertStringStartsWith('pkg:composer/', $component['purl']);
        }
    }

    public function test_sbom_missing_lock_fails_cleanly(): void
    {
        $this->artisan('slice:sbom', ['--path' => '/nonexistent/composer.lock'])->assertFailed();
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Tests\Feature\Core;

use LaraSlice\Commands\SliceInstallCommand;
use LaraSlice\Tests\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * R31 generated-app honesty: the installer must not report success
 * after a failed front-end step, and Slice Studio (default off)
 * must not be silently enabled by a local install.
 */
final class InstallHonestyTest extends TestCase
{
    public function test_any_failed_step_fails_the_command(): void
    {
        $command = new SliceInstallCommand;
        $result = new ReflectionMethod($command, 'installResult');
        $result->setAccessible(true);

        $this->assertSame(SliceInstallCommand::SUCCESS, $result->invoke($command));

        $failures = new ReflectionProperty($command, 'failures');
        $failures->setAccessible(true);
        $failures->setValue($command, ['frontend_build_failed']);

        $this->assertSame(SliceInstallCommand::FAILURE, $result->invoke($command));
    }

    public function test_studio_enable_decision_is_opt_in_local_only(): void
    {
        $decision = new ReflectionMethod(SliceInstallCommand::class, 'studioEnableDecision');
        $decision->setAccessible(true);

        // Default-off enforcement: no flag, no enable — even locally.
        $this->assertFalse($decision->invoke(null, false, false, true));
        $this->assertFalse($decision->invoke(null, false, false, false));
        // Explicit opt-in enables only locally and only when off.
        $this->assertTrue($decision->invoke(null, true, false, true));
        $this->assertFalse($decision->invoke(null, true, false, false));
        $this->assertFalse($decision->invoke(null, true, true, true));
    }

    public function test_installer_source_has_no_silent_success_or_studio_paths(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/src/Commands/SliceInstallCommand.php');

        // The old silent auto-enable on local installs is gone.
        $this->assertStringNotContainsString('if (! $studioEnabled && app()->isLocal())', $source);
        $this->assertStringContainsString('{--enable-studio', $source);
        // Every front-end failure is recorded and reaches the verdict.
        foreach (['npm_install_failed', 'frontend_build_failed',
            'frontend_build_not_run_no_node_modules',
            'vite_tailwind_plugin_not_registered'] as $failure) {
            $this->assertStringContainsString($failure, $source);
        }
        $this->assertStringContainsString("'success' => \$this->failures === []", $source);
        $this->assertStringContainsString('install incomplete', $source);
        // The 🎉 banner is conditional on zero failures.
        $banner = strpos($source, '🎉 LaraSlice installed');
        $guard = strpos($source, 'if ($this->failures === [])');
        $this->assertNotFalse($banner);
        $this->assertNotFalse($guard);
        $this->assertLessThan($banner, $guard);
    }

    public function test_sanctum_publish_skipped_when_heal_migration_shipped(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/src/Commands/SliceInstallCommand.php');

        // Heal shipped => publish skip (duplicate create crash, R31 P0).
        $this->assertStringContainsString('2026_12_12_000011_create_personal_access_tokens_if_missing.php', $source);
        $this->assertStringContainsString('if ($healShipped)', $source);
        $this->assertStringContainsString('guardTokenCreateMigration', $source);
        // The heal migration itself must exist in the shipped tree.
        $this->assertFileExists(dirname(__DIR__, 3).'/src/Slices/ApiTokens/Migrations/2026_12_12_000011_create_personal_access_tokens_if_missing.php');
    }

    public function test_wizard_config_default_is_off(): void
    {
        $config = (string) file_get_contents(dirname(__DIR__, 3).'/config/laraslice.php');
        $this->assertStringContainsString(
            "'enabled' => (bool) env('LARASLICE_WIZARD_ENABLED', false)",
            $config
        );
    }
}

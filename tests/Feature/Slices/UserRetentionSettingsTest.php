<?php

namespace LaraSlice\Tests\Feature\Slices;

use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Services\UserLifecycleService;
use LaraSlice\Slices\Users\Services\UserRetentionSettings;
use LaraSlice\Tests\TestCase;

/**
 * Purge retention as an operational setting (census G6):
 * published config (fail-closed default preserved) + a
 * Settings-workspace day count that a declared Closure
 * always outranks.
 */
class UserRetentionSettingsTest extends TestCase
{
    public function test_default_remains_fail_closed(): void
    {
        $this->assertNull(UserRetentionSettings::minAnonymisedDays());
        $this->assertFalse(UserLifecycleService::retentionDeclared());
    }

    public function test_settings_override_enables_purge_after_the_day_count(): void
    {
        Setting::set('users.purge_min_anonymised_days', '30', 'Users');
        $this->assertSame(30, UserRetentionSettings::minAnonymisedDays());
        $this->assertTrue(UserLifecycleService::retentionDeclared());

        $old = $this->makeUser(['email' => 'old@example.test']);
        $old->forceFill(['anonymised_at' => now()->subDays(31)])->save();
        $this->assertTrue(UserLifecycleService::retentionConditionMet($old));

        $fresh = $this->makeUser(['email' => 'fresh@example.test']);
        $fresh->forceFill(['anonymised_at' => now()->subDays(10)])->save();
        $this->assertFalse(UserLifecycleService::retentionConditionMet($fresh));
    }

    public function test_settings_override_is_clamped_to_the_ceiling(): void
    {
        Setting::set('users.purge_min_anonymised_days', '999999', 'Users');
        $this->assertSame(UserRetentionSettings::MAX_DAYS, UserRetentionSettings::minAnonymisedDays());
    }

    public function test_declared_closure_outranks_the_settings_override(): void
    {
        Setting::set('users.purge_min_anonymised_days', '0', 'Users');
        config()->set('laraslice.users.purge_retention', fn (User $u) => false);
        $user = $this->makeUser(['email' => 'closure@example.test']);
        $user->forceFill(['anonymised_at' => now()->subDays(90)])->save();
        // Settings say 0 days (purge now); the Closure says no — Closure wins.
        $this->assertFalse(UserLifecycleService::retentionConditionMet($user));

        config()->set('laraslice.users.purge_retention', fn (User $u) => true);
        Setting::set('users.purge_min_anonymised_days', '3000', 'Users');
        $this->assertTrue(UserLifecycleService::retentionConditionMet($user));
    }
}

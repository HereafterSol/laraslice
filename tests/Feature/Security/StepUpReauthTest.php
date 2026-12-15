<?php

namespace LaraSlice\Tests\Feature\Security;

use LaraSlice\Core\Security\Access;
use LaraSlice\Tests\TestCase;

/** P0 Left: self-service security actions need step-up re-auth. */
class StepUpReauthTest extends TestCase
{
    public function test_session_alone_cannot_regenerate_recovery_codes_or_issue_device_code(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/admin/users/settings/2fa/regenerate-recovery-codes')
            ->assertSessionHasErrors('current_password');
        $this->actingAs($user)->post('/admin/users/settings/issue-device-code')
            ->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('user_connect', 0);
    }

    public function test_current_password_satisfies_step_up_and_marks_session(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/admin/users/settings/issue-device-code',
            ['current_password' => 'correct-horse-battery'])
            ->assertSessionHas('generated_device_code');
        $this->assertTrue(Access::stepUpFresh());
        // Fresh marker: next sensitive action needs no password again.
        $this->actingAs($user)->post('/admin/users/settings/2fa/regenerate-recovery-codes')
            ->assertSessionHas('recovery_codes');
    }

    public function test_wrong_password_refused_and_email_change_needs_step_up(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/admin/users/settings/issue-device-code',
            ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->post('/admin/users/settings/profile',
            ['name' => $user->name, 'email' => 'new@example.test'])
            ->assertSessionHasErrors('current_password');
        $this->assertNotSame('new@example.test', $user->fresh()->email);

        $this->actingAs($user)->post('/admin/users/settings/profile',
            ['name' => $user->name, 'email' => 'new@example.test',
                'current_password' => 'correct-horse-battery'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $user->fresh()->email);
    }

    public function test_disable_totp_needs_step_up(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['mfa_channel' => 'totp', 'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_confirmed_at' => now()])->save();
        $this->actingAs($user)->post('/admin/users/settings/2fa/toggle')
            ->assertSessionHasErrors('current_password');
        $this->assertTrue($user->fresh()->hasTotp());
        $this->actingAs($user)->post('/admin/users/settings/2fa/toggle',
            ['current_password' => 'correct-horse-battery'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTotp());
    }
}

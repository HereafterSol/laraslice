<?php

namespace LaraSlice\Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use LaraSlice\Slices\Auth\Middleware\EnsurePrivilegedMfaVerified;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Services\SecurityPolicyService;
use LaraSlice\Slices\Users\Services\TotpService;
use LaraSlice\Tests\TestCase;

/**
 * PA-R3 (Platform Admin profile): MFA is a precondition of the admin
 * surface for a role-privileged principal — not a policy option.
 *
 * Covers the mandate floor in SecurityPolicyService::requiresMfa()
 * (the enforcement policy can widen the mandate, never narrow it for
 * a privileged principal) and the EnsurePrivilegedMfaVerified guard
 * (an authenticated privileged session that never passed the MFA
 * branch — e.g. one silently recreated by the remember-me recaller —
 * is parked back into the pending MFA flow).
 */
class PlatformAdminMfaMandateTest extends TestCase
{
    private function enrolTotp(User $user): string
    {
        $secret = TotpService::generateSecret();
        $user->mfa_secret = $secret;
        $user->mfa_channel = 'totp';
        $user->mfa_confirmed_at = now();
        $user->save();

        return $secret;
    }

    private function currentCode(string $secret): string
    {
        return app(TotpService::class)->code($secret, intdiv(time(), TotpService::PERIOD));
    }

    private function registerProbeRoute(): void
    {
        Route::middleware(['web', EnsurePrivilegedMfaVerified::class])
            ->get('/__pa-admin-probe', fn () => 'admin-surface-ok');
    }

    public function test_admin_without_mfa_is_forced_to_enrol_even_when_policy_is_off(): void
    {
        SecurityPolicyService::set('security.mfa_enforcement', SecurityPolicyService::MFA_OFF);
        $admin = $this->makeSuperAdmin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect(route('login.mfa.enroll'));

        // Parked in the pending state — never a full session.
        $this->assertGuest();
        $this->get('/login/mfa-enroll')->assertOk();
    }

    public function test_admin_without_mfa_is_forced_to_enrol_even_when_policy_is_optional(): void
    {
        SecurityPolicyService::set('security.mfa_enforcement', SecurityPolicyService::MFA_OPTIONAL);
        $admin = $this->makeSuperAdmin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect(route('login.mfa.enroll'));

        $this->assertGuest();
    }

    public function test_admin_with_enrolled_mfa_gets_challenge_then_verified_session(): void
    {
        // Even with the policy switched off, the mandate floor holds:
        // the enrolled admin is challenged, not waved through.
        SecurityPolicyService::set('security.mfa_enforcement', SecurityPolicyService::MFA_OFF);
        $admin = $this->makeSuperAdmin();
        $secret = $this->enrolTotp($admin);

        $this->post('/login', ['email' => $admin->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect(route('login.mfa.challenge'));
        $this->assertGuest();

        $this->post('/login/mfa-challenge', ['auth_mode' => 'totp', 'code' => $this->currentCode($secret)])
            ->assertRedirect()
            ->assertSessionHas('mfa_verified_at');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_enrolment_completion_issues_a_verified_session(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect(route('login.mfa.enroll'));
        $this->assertGuest();

        // The enrol page provisions the pending secret; confirm with its code.
        $this->get('/login/mfa-enroll')->assertOk();
        $secret = $admin->fresh()->mfa_secret;
        $this->assertNotEmpty($secret);

        $this->post('/login/mfa-enroll', ['code' => $this->currentCode($secret)])
            ->assertSessionHas('mfa_verified_at')
            ->assertSessionHas('recovery_codes');

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull($admin->fresh()->mfa_confirmed_at);
    }

    public function test_non_privileged_user_is_unaffected_when_policy_is_off(): void
    {
        SecurityPolicyService::set('security.mfa_enforcement', SecurityPolicyService::MFA_OFF);
        $user = $this->makeUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'correct-horse-battery'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_guard_parks_unverified_privileged_session_at_the_challenge(): void
    {
        $this->registerProbeRoute();
        $admin = $this->makeSuperAdmin();
        $this->enrolTotp($admin);

        // Simulates a session that exists without the MFA branch ever
        // running (remember-me recaller): authenticated, no marker.
        $this->actingAs($admin);
        $this->get('/__pa-admin-probe')->assertRedirect(route('login.mfa.challenge'));
        $this->assertGuest();
    }

    public function test_guard_parks_unenrolled_privileged_session_at_enrolment(): void
    {
        $this->registerProbeRoute();
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin);
        $this->get('/__pa-admin-probe')->assertRedirect(route('login.mfa.enroll'));
        $this->assertGuest();
    }

    public function test_guard_passes_a_verified_privileged_session(): void
    {
        $this->registerProbeRoute();
        $admin = $this->makeSuperAdmin();
        $this->enrolTotp($admin);

        $this->actingAs($admin);
        $this->withSession(['mfa_verified_at' => now()->timestamp]);
        $this->get('/__pa-admin-probe')->assertOk()->assertSee('admin-surface-ok');
    }

    public function test_guard_ignores_non_privileged_users(): void
    {
        $this->registerProbeRoute();
        $user = $this->makeUser();

        $this->actingAs($user);
        $this->get('/__pa-admin-probe')->assertOk()->assertSee('admin-surface-ok');
    }
}

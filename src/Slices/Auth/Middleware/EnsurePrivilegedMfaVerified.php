<?php

namespace LaraSlice\Slices\Auth\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LaraSlice\Slices\Users\Models\UserDevice;
use LaraSlice\Slices\Users\Services\SecurityPolicyService;
use Symfony\Component\HttpFoundation\Response;

/**
 * PA-R3 admin-surface guard (Platform Admin profile).
 *
 * The login flow parks a privileged principal in a pending-MFA state
 * and only issues a full session after the second factor verifies,
 * stamping the session with `mfa_verified_at`. But a session can also
 * come into existence without ever passing that branch — most notably
 * via Laravel's remember-me recaller, which silently re-authenticates
 * the user when the session cookie has expired. This guard closes
 * that hole at the admin surface: an authenticated session held by a
 * role-privileged principal (SecurityPolicyService::isRolePrivileged)
 * that carries no verification marker is torn down and parked back
 * into the very same pending state login() uses — enrolment when no
 * factor is enrolled, the challenge otherwise. It never issues,
 * promotes or extends a session.
 *
 * Host applications attach it to their admin route groups, after
 * `auth`:
 *
 *     Route::middleware(['web', 'auth', EnsurePrivilegedMfaVerified::class])
 *
 * Non-privileged users and guests pass through untouched.
 */
class EnsurePrivilegedMfaVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! SecurityPolicyService::isRolePrivileged($user)) {
            return $next($request);
        }

        if (! SecurityPolicyService::requiresMfa($user)) {
            // Only reachable when the global MFA kill-switch is off
            // (dev/test escape); the mandate floor in requiresMfa()
            // otherwise always covers a role-privileged principal.
            return $next($request);
        }

        if ($request->session()->has('mfa_verified_at')) {
            return $next($request);
        }

        // Unverified privileged session: tear it down and park the
        // principal in the pending-MFA state, exactly as login() does.
        $enrolled = $this->hasEnrolledFactor($user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $clientDetails = UserDevice::parseClientDetails($request);
        $request->session()->put([
            'mfa_pending_user_id' => $user->getAuthIdentifier(),
            'mfa_remember' => false,
            'mfa_pending_at' => now()->timestamp,
            'mfa_new_device_detected' => true,
            'mfa_device_summary' => $clientDetails['deviceName'],
        ]);

        return redirect()->route($enrolled ? 'login.mfa.challenge' : 'login.mfa.enroll');
    }

    /**
     * Mirror of AuthWebController::hasEnrolledFactor() — an active
     * passkey, or a confirmed TOTP factor.
     */
    protected function hasEnrolledFactor(mixed $user): bool
    {
        $hasPasskeys = method_exists($user, 'passkeys')
            && $user->passkeys()->whereNull('revoked_at')->exists();

        $hasTotp = in_array($user->mfa_channel ?? null, ['totp', 'both'], true)
            && ! empty($user->mfa_confirmed_at)
            && ! empty($user->mfa_secret);

        return $hasPasskeys || $hasTotp;
    }
}

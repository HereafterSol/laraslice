<?php

namespace LaraSlice\Slices\Auth\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\HashFloor;
use LaraSlice\Core\Security\QuarantinedVerifier;
use LaraSlice\Slices\Audit\AuditEvents;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Models\UserAttempt;
use LaraSlice\Slices\Users\Models\UserSecurityLog;
use LaraSlice\Slices\Users\Services\SecurityPolicyService;

/**
 * Password verification shared by web and API sign-in.
 *
 * Unknown accounts and wrong passwords get the same message and take the same
 * time, and lockout thresholds come from the security policy settings.
 */
class LoginAttemptService
{
    public const GENERIC_ERROR = 'The provided credentials do not match our records.';

    /** Hash checked for unknown accounts so they take as long as real ones. */
    private static ?string $dummyHash = null;

    /**
     * Return the user when the password is correct and the account may sign in.
     *
     * @throws ValidationException on any failure, keyed by $field
     */
    public function verify(string $identifier, string $password, Request $request, string $field = 'email'): User
    {
        $identifier = trim($identifier);
        $user = $this->findUser($identifier);

        if (! $user) {
            Hash::check($password, self::$dummyHash ??= Hash::make('laraslice-timing-equaliser'));
            $this->record($request, null, $identifier, 'unknown_account');
            $this->auditLogin(AuditEvents::LOGIN_FAILED, null, $identifier, 'unknown_account');

            throw ValidationException::withMessages([$field => self::GENERIC_ERROR]);
        }

        if ($user->locked_until && $user->locked_until->isFuture()) {
            $this->record($request, $user, $user->email, 'login_locked_attempt');
            $this->auditLogin(AuditEvents::LOGIN_FAILED, $user, $user->email, 'login_locked_attempt');

            throw ValidationException::withMessages([$field => 'Too many failed sign-in attempts. Please try again later.']);
        }

        // Hash::check throws when the stored verifier's format does not
        // match the configured driver (e.g. an imported argon2id hash
        // under a bcrypt config). That is a failed verification, not a
        // server error — and it must stay indistinguishable.
        try {
            $passwordMatches = Hash::check($password, $user->password);
        } catch (\Throwable) {
            $passwordMatches = false;
        }

        if (! $passwordMatches) {
            // P-BROWNFIELD B9/B10: a principal whose credential is held
            // in quarantine has no usable users.password. The quarantine
            // path is the only way in, and it upgrades the credential
            // at the current floor before login proceeds.
            if (! $this->verifyQuarantined($user, $password, $request)) {
                $this->registerFailure($user, $request);

                throw ValidationException::withMessages([$field => self::GENERIC_ERROR]);
            }
        }

        if ($user->status !== 'active') {
            $this->record($request, $user, $user->email, 'login_inactive_account');
            $this->auditLogin(AuditEvents::LOGIN_FAILED, $user, $user->email, 'login_inactive_account');

            // A pending (registered, not yet email-verified) account
            // gets the generic credential error (audit V7/B10):
            // revealing that the account exists but is unverified
            // would enumerate registered addresses. Other inactive
            // states (e.g. suspended by an administrator) keep the
            // explicit message.
            throw ValidationException::withMessages([
                $field => $user->status === 'pending'
                    ? self::GENERIC_ERROR
                    : 'Your account is currently inactive or suspended.',
            ]);
        }

        $user->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();

        $this->auditLogin(AuditEvents::LOGIN, $user, $user->email, null);

        return $user;
    }

    /**
     * Central audit-trail entry for a credential verification
     * (B7 security-event matrix: auth.login / auth.login_failed).
     */
    protected function auditLogin(string $action, ?User $user, string $identifier, ?string $reason): void
    {
        AuditLogger::record([
            'slice' => 'auth',
            'action' => $action,
            'actor_id' => $user?->id,
            'entity_type' => 'user',
            'entity_id' => $user?->id,
            'metadata' => array_filter([
                'identifier' => $identifier,
                'reason' => $reason,
            ]),
        ]);
    }

    /**
     * P-BROWNFIELD B9/B10 quarantine path.
     *
     * Returns true only when the presented password verifies against a
     * quarantined verifier AND the credential was re-derived at the
     * current floor into users.password (the quarantine row is then
     * deleted) — all before any session or token is issued by the
     * caller. Past the source's sunset instant a quarantined verifier
     * must not verify at all; failure here is indistinguishable from a
     * wrong password. If re-derivation fails, verification fails and
     * the quarantine row is left untouched.
     */
    protected function verifyQuarantined(User $user, string $password, Request $request): bool
    {
        if (! Schema::hasTable('laraslice_quarantined_verifiers')) {
            return false;
        }

        $rows = QuarantinedVerifier::where('user_id', $user->id)->get();

        foreach ($rows as $row) {
            if ($row->sunsetPassed()) {
                continue; // B10: dead — path back is account recovery only.
            }

            if (! HashFloor::verifyLegacy($password, $row->verifier, $row->algorithm)) {
                continue;
            }

            // B9: re-derive at the current floor BEFORE proceeding.
            $rehash = HashFloor::rehashAtFloor($password);
            if ($rehash === null) {
                return false;
            }

            // Written via the query builder: the User model's 'hashed'
            // cast rejects pre-hashed values whose parameters differ
            // from the app's configured hasher (Hash::verifyConfiguration),
            // which would defeat an upgrade to a stricter floor.
            DB::table('users')->where('id', $user->id)->update(['password' => $rehash]);
            $user->refresh();
            $row->delete();
            $this->record($request, $user, $user->email, 'quarantined_verifier_upgraded', "Credential upgraded from quarantined {$row->algorithm} verifier (source: {$row->source}) at login.");

            return true;
        }

        return false;
    }

    /**
     * Whether a user who has already proven their identity (e.g. with a passkey) may sign in.
     */
    public function canSignIn(User $user): bool
    {
        return $user->status === 'active' && ! ($user->locked_until && $user->locked_until->isFuture());
    }

    public function findUser(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        return User::where('email', $identifier)
            ->orWhereHas('detail', fn ($q) => $q->where('cnic', $identifier))
            ->first();
    }

    protected function registerFailure(User $user, Request $request): void
    {
        $this->auditLogin(AuditEvents::LOGIN_FAILED, $user, $user->email, 'invalid_password');
        $maxAttempts = max(1, (int) SecurityPolicyService::get('security.max_failed_attempts', 5));
        $lockoutMinutes = max(1, (int) SecurityPolicyService::get('security.lockout_minutes', 15));

        $user->failed_attempts = ($user->failed_attempts ?? 0) + 1;

        if ($user->failed_attempts >= $maxAttempts) {
            $user->locked_until = now()->addMinutes($lockoutMinutes);
            $user->save();
            $this->record($request, $user, $user->email, 'account_locked_out_max_attempts', "Account locked for {$lockoutMinutes} minutes after {$maxAttempts} failed attempts.");

            return;
        }

        $user->save();
        $this->record($request, $user, $user->email, "invalid_password ({$user->failed_attempts}/{$maxAttempts})");
    }

    protected function record(Request $request, ?User $user, string $identifier, string $reason, ?string $description = null): void
    {
        try {
            UserAttempt::record(identifier: $identifier, request: $request, reason: $reason, userId: $user?->id);

            UserSecurityLog::create([
                'user_id' => $user?->id,
                'identifier_attempted' => $identifier,
                'event_type' => str_starts_with($reason, 'invalid_password') ? 'login_failed' : $reason,
                'ip_address' => $request->ip() ?: '127.0.0.1',
                'user_agent' => $request->userAgent(),
                'payload' => $description ? ['description' => $description] : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}

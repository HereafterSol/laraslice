<?php

namespace LaraSlice\Slices\Users\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Users\Models\User;

class SecurityPolicyService
{
    public const MFA_OFF = 'off';

    public const MFA_OPTIONAL = 'optional';

    public const MFA_PRIVILEGED = 'privileged_only';

    public const MFA_ALL = 'all';

    public static function get(string $key, mixed $default = null): mixed
    {
        try {
            return Cache::remember('sec_pol_'.$key, 120, function () use ($key, $default) {
                $row = DB::table('settings')->where('key', $key)->first();

                return $row ? $row->value : $default;
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function set(string $key, mixed $value, string $description = ''): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => $key],
            [
                'value' => (string) $value,
                'group' => 'security',
                'description' => $description,
                'updated_at' => now(),
            ]
        );
        Cache::forget('sec_pol_'.$key);
    }

    public static function getPrivilegedRoles(): array
    {
        $raw = self::get('security.mfa_privileged_roles', '["super-admin","admin","it-security","manager"]');
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        $roles = is_array($decoded) ? $decoded : ['super-admin', 'admin', 'it-security', 'manager'];
        // Host-declared privileged roles (config) always count; the DB
        // policy may widen, never narrow away a host declaration.
        $configured = (array) config('laraslice.auth.mfa_privileged_roles', []);

        return array_values(array_unique([...$roles, ...$configured]));
    }

    public static function getAll(): array
    {
        return [
            'privileged_roles' => self::getPrivilegedRoles(),
            'mfa_enforcement' => self::get('security.mfa_enforcement', self::MFA_PRIVILEGED),
            'allow_passkeys' => filter_var(self::get('security.allow_passkeys', 'true'), FILTER_VALIDATE_BOOLEAN),
            'allow_totp' => filter_var(self::get('security.allow_totp', 'true'), FILTER_VALIDATE_BOOLEAN),
            'allow_device_code' => filter_var(self::get('security.allow_device_code', 'true'), FILTER_VALIDATE_BOOLEAN),
            'allow_recovery_codes' => filter_var(self::get('security.allow_recovery_codes', 'true'), FILTER_VALIDATE_BOOLEAN),
            'max_failed_attempts' => (int) self::get('security.max_failed_attempts', 5),
            'lockout_minutes' => (int) self::get('security.lockout_minutes', 15),
            'lockout_duration_minutes' => (int) self::get('security.lockout_minutes', 15),
            'idle_lock_minutes' => (int) self::get('security.idle_lock_minutes', 15),
            'remember_device_days' => (int) self::get('security.remember_device_days', 30),
        ];
    }

    /**
     * Determine if a user is required to complete Multi-Factor Authentication.
     */
    public static function requiresMfa(User|Authenticatable $user): bool
    {
        // Global kill-switch for local development / automated testing only.
        // env() fallback: published config/laraslice.php may predate the mfa_enabled key.
        $mfaEnabled = config('laraslice.auth.mfa_enabled');
        if ($mfaEnabled === null) {
            $mfaEnabled = filter_var(env('LARASLICE_MFA_ENABLED', true), FILTER_VALIDATE_BOOLEAN);
        }
        if (! (bool) $mfaEnabled) {
            return false;
        }

        // PA-R3 floor (Platform Admin profile): a principal holding a
        // privileged role must always complete a second factor. The
        // enforcement policy may widen the mandate (optional / all),
        // but it can never narrow it away for a privileged principal —
        // setting the policy to "off" or "optional" does not exempt them.
        if (self::isRolePrivileged($user)) {
            return true;
        }

        $policy = self::get('security.mfa_enforcement', self::MFA_PRIVILEGED);

        return match ($policy) {
            self::MFA_OFF => false,
            self::MFA_ALL => true,
            self::MFA_PRIVILEGED => self::isPrivilegedUser($user),
            self::MFA_OPTIONAL => self::hasMfa($user),
            default => false,
        };
    }

    /**
     * Resolve the mandated/recommended MFA method (Enterprise mfa_method_for parity).
     * Privileged/official roles mandate or recommend Passkeys (WebAuthn).
     * Staff/general users default to Authenticator App (TOTP).
     */
    public static function preferredMethodFor(User|Authenticatable $user): string
    {
        if (self::isPrivilegedUser($user)) {
            return 'webauthn';
        }

        return 'totp';
    }

    /**
     * Check if a principal holds a privileged role: the super-admin
     * role or any role configured as privileged. Unlike
     * isPrivilegedUser(), merely having MFA enrolled does NOT make a
     * principal role-privileged — this is the test the PA-R3 mandate
     * floor and the admin-surface guard key on.
     */
    public static function isRolePrivileged(User|Authenticatable $user): bool
    {
        // 1. Super personas are always MFA-mandated.
        if (Access::isSuperAdmin($user) || Access::isSuperDev($user)) {
            return true;
        }

        // 2. Check roles pivot against dynamic configured privileged roles
        $configuredRoles = self::getPrivilegedRoles();
        try {
            if (DB::table('role_user')
                ->join('roles', 'role_user.role_id', '=', 'roles.id')
                ->where('role_user.user_id', $user->getAuthIdentifier())
                ->whereIn('roles.slug', $configuredRoles)
                ->exists()) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        // 3. Check model method if exists
        if (method_exists($user, 'hasRole')) {
            foreach ($configuredRoles as $slug) {
                if ($user->hasRole($slug)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if user is an administrator, security officer, or holds a privileged role.
     */
    public static function isPrivilegedUser(User|Authenticatable $user): bool
    {
        if (self::isRolePrivileged($user)) {
            return true;
        }

        // 4. If user explicitly enabled TOTP / passkeys on their account
        return self::hasMfa($user);
    }

    /**
     * Host user models may not implement hasMfa(); such users have no LaraSlice MFA enrolled.
     */
    protected static function hasMfa(Authenticatable $user): bool
    {
        return method_exists($user, 'hasMfa') && $user->hasMfa();
    }
}

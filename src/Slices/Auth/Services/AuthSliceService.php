<?php

namespace LaraSlice\Slices\Auth\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use LaraSlice\Slices\ApiTokens\Exceptions\ApiTokenException;
use LaraSlice\Slices\ApiTokens\Services\ApiTokenService;
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Slices\Users\Models\UserCheck;
use LaraSlice\Slices\Users\Services\RecoveryCodeService;
use LaraSlice\Slices\Users\Services\SecurityPolicyService;
use LaraSlice\Slices\Users\Services\TotpService;

class AuthSliceService
{
    public function __construct(
        protected LoginAttemptService $attempts,
        protected TotpService $totp,
        protected RecoveryCodeService $recoveryCodes,
    ) {}

    /**
     * Mobile/Flutter API token issuance (Laravel Sanctum).
     *
     * Applies the same lockout policy as web sign-in. When the security policy
     * requires MFA for this user, an authenticator or recovery code must be sent
     * as `mfa_code`.
     */
    public function issueApiToken(Request $request, string $email, string $password, string $deviceName = 'Flutter Client', ?string $mfaCode = null, ?array $abilities = null, ?int $expiryMinutes = null): array
    {
        $user = $this->attempts->verify($email, $password, $request);

        if (SecurityPolicyService::requiresMfa($user)) {
            $code = trim((string) $mfaCode);
            $verified = $code !== '' && (
                $this->totp->verify($user->mfa_secret, $code, $user->id)
                || $this->recoveryCodes->consume($user, $code)
            );

            if (! $verified) {
                throw ValidationException::withMessages([
                    'mfa_code' => ['A valid authenticator or recovery code is required for this account.'],
                ]);
            }
        }

        // Token hygiene (audit V4/B4), formalised by the API
        // Tokens slice (B13): issuance delegates to
        // ApiTokenService — the ONE token-issuance path — so
        // login-issued and UI-issued tokens share the store and
        // the rules (scoped + expiring by default, wildcard only
        // for a privileged actor). The slice's domain rejections
        // are translated back to this endpoint's historical
        // validation-error shape.
        try {
            $issued = app(ApiTokenService::class)
                ->issue($user, $deviceName, $abilities, $expiryMinutes, $user);
        } catch (ApiTokenException $e) {
            $field = match ($e->errorCode) {
                'apitokens.wildcard_forbidden' => 'abilities',
                'apitokens.scopes_required' => 'abilities',
                default => 'token',
            };
            $message = $e->errorCode === 'apitokens.wildcard_forbidden'
                ? 'Wildcard tokens can only be issued to platform administrator accounts.'
                : $e->getMessage();

            throw ValidationException::withMessages([$field => [$message]]);
        }

        return [
            'token' => $issued['plainTextToken'],
            'token_type' => 'Bearer',
            'abilities' => $issued['abilities'],
            'expires_at' => $issued['expires_at'],
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'roles' => $user->roles->pluck('name')->toArray(),
            ],
        ];
    }

    /** Purpose tag for email-verification challenges in user_checks. */
    public const EMAIL_VERIFICATION_PURPOSE = 'email_verification';

    /** Generic verification failure: never reveals whether the address exists. */
    public const VERIFICATION_ERROR = 'The verification code is invalid or has expired.';

    /**
     * Register a new user account (audit V7/B10).
     *
     * The account starts in the shipped `pending` status with no
     * verified email: it cannot sign in (LoginAttemptService treats
     * pending accounts like bad credentials) until the verification
     * code issued by issueEmailVerificationCode() is redeemed via
     * verifyEmail().
     */
    public function registerUser(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'status' => 'pending',
        ]);

        return $user;
    }

    /**
     * Issue (or replace) the single-use email-verification code for
     * a pending account, using the existing user_checks ephemeral
     * challenge machinery. Only the SHA-256 hash is stored; the
     * plain 6-digit code is returned once, for delivery.
     */
    public function issueEmailVerificationCode(User $user): string
    {
        UserCheck::where('user_id', $user->id)
            ->where('purpose', self::EMAIL_VERIFICATION_PURPOSE)
            ->whereNull('consumed_at')
            ->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttlMinutes = max(1, (int) config('laraslice.auth.email_verification_ttl_minutes', 60));

        UserCheck::create([
            'user_id' => $user->id,
            'purpose' => self::EMAIL_VERIFICATION_PURPOSE,
            'token_hash' => hash('sha256', $code),
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        return $code;
    }

    /**
     * Redeem an email-verification code: consumes the challenge and
     * activates the account. Every failure — unknown address, wrong
     * code, expired or already-consumed code, account not pending —
     * throws the same generic validation error (no enumeration).
     */
    public function verifyEmail(string $email, string $code): User
    {
        $fail = static fn () => throw ValidationException::withMessages([
            'code' => self::VERIFICATION_ERROR,
        ]);

        $user = User::where('email', trim($email))->first();
        if (! $user || $user->status !== 'pending') {
            $fail();
        }

        $check = UserCheck::where('user_id', $user->id)
            ->where('purpose', self::EMAIL_VERIFICATION_PURPOSE)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $check
            || ($check->expires_at && $check->expires_at->isPast())
            || ! hash_equals($check->token_hash, hash('sha256', trim($code)))) {
            $fail();
        }

        $check->forceFill(['consumed_at' => now()])->save();

        $user->forceFill([
            'status' => 'active',
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    /**
     * Logout web session.
     */
    public function logoutWeb(): void
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }
}

<?php

namespace LaraSlice\Slices\ApiTokens\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\ApiTokens\Exceptions\ApiTokenException;
use LaraSlice\Slices\Audit\AuditEvents;
use LaraSlice\Slices\ApiTokens\Models\ApiPersonalAccessToken;

/**
 * The API Tokens slice service (SliceContract declaration 0.1.0):
 * issue / list / revoke over Sanctum's personal_access_tokens,
 * extended with the declared revocation state.
 *
 * This is the ONE token-issuance path in the package:
 * AuthSliceService::issueApiToken() (login-issued tokens) and the
 * slice's own HTTP surface (UI/API-issued tokens) both create
 * tokens here, so the store and the rules are never forked.
 *
 * Declared-model mapping (AT-R1, Sanctum storage shape kept):
 * user_id = tokenable morph (a Users principal), token_hash =
 * the `token` column (SHA-256 of the bearer value), label =
 * `name`, scopes = `abilities` (declared space-separated in the
 * standard; Sanctum stores the same names as a JSON list).
 *
 * The service is deliberately NOT gated by ApiTokensGate: login
 * issuance predates the slice and must keep working while the
 * slice's management surface is off. The gate guards routes.
 */
class ApiTokenService
{
    /** The declared revoked_reason vocabulary (AT-R1/AT-R5). */
    public const REVOKE_REASONS = ['explicit', 'credential_change', 'principal_state', 'administrative'];

    /**
     * The principal (user) model class, resolved through the
     * host's auth configuration — the same mechanism Core uses
     * (SliceInstallCommand, AuditableSlice) — so this slice never
     * imports the Users slice's internal model (slice boundary).
     */
    private static function principalClass(): string
    {
        return (string) config('auth.providers.users.model', 'LaraSlice\\Slices\\Users\\Models\\User');
    }

    /**
     * An actor is privileged for token management when it holds
     * the slice's manage permission or is a platform account.
     */
    public static function isPrivileged(?Authenticatable $actor): bool
    {
        if ($actor === null) {
            return false;
        }

        return Access::isSuperAdmin($actor)
            || Access::isSuperDev($actor)
            || Access::allows($actor, 'apitokens.manage');
    }

    /**
     * Issue a token to a principal (AT-R2..AT-R4).
     *
     * The plaintext is returned exactly once, in the result; the
     * stored row holds only its hash (AT-R3). Defaults formalise
     * the P0-B4 hygiene: abilities default to the configured
     * scoped set (config `laraslice.auth.api_token_abilities`,
     * default ['api.access']) and expiry to the configured
     * lifetime (config `laraslice.auth.api_token_expiry_minutes`,
     * default 43200 = 30 days) — never Sanctum's wildcard /
     * never-expires defaults.
     *
     * @param  string[]|null  $scopes  null → configured default set
     * @return array{token: ApiPersonalAccessToken, plainTextToken: string, abilities: string[], expires_at: ?string}
     */
    public function issue(Authenticatable $principal, string $label, ?array $scopes = null, ?int $expiryMinutes = null, ?Authenticatable $actor = null): array
    {
        $actor ??= $principal;

        // AT-R2: the principal must stand in the active state.
        if (($principal->status ?? null) !== 'active') {
            throw ApiTokenException::conflict('apitokens.principal_not_active', 'Tokens can be issued only to an active principal.');
        }

        // AT-R2/AT-R10: a non-privileged actor issues only for itself.
        if ($actor->id !== $principal->id && ! self::isPrivileged($actor)) {
            throw ApiTokenException::forbidden('apitokens.forbidden', 'That actor may not issue tokens for another principal.');
        }

        $label = trim($label);
        if ($label === '') {
            throw ApiTokenException::validation('apitokens.invalid_input', 'That input is not valid for this operation.');
        }

        // AT-R4: scopes are non-empty; the wildcard is privileged.
        $scopes ??= (array) config('laraslice.auth.api_token_abilities', ['api.access']);
        $scopes = array_values(array_map(static fn ($s) => (string) $s, $scopes));
        if ($scopes === []) {
            throw ApiTokenException::validation('apitokens.scopes_required', 'At least one scope is required.');
        }
        if (in_array('*', $scopes, true) && ! self::isPrivileged($actor)) {
            throw ApiTokenException::forbidden('apitokens.wildcard_forbidden', 'The wildcard scope requires a privileged actor.');
        }

        $expiryMinutes ??= (int) config('laraslice.auth.api_token_expiry_minutes', 43200);
        $expiresAt = $expiryMinutes > 0 ? now()->addMinutes($expiryMinutes) : null;

        $newToken = $principal->createToken($label, $scopes, $expiresAt);
        $token = $newToken->accessToken;
        if (! $token instanceof ApiPersonalAccessToken && $token !== null) {
            $token = ApiPersonalAccessToken::find($token->id) ?? $token;
        }

        // Webhooks slice hook (WH-R5): a real dispatch source.
        // WebhookDispatcher is never-break — no endpoints (or the
        // webhooks gate/tables being absent) makes this a no-op.
        \LaraSlice\Slices\Webhooks\Services\WebhookDispatcher::dispatchEvent(
            'apitokens.token_issued',
            ['token_id' => $token->id ?? null, 'principal_id' => $principal->id, 'label' => $label, 'scopes' => $scopes],
            $actor,
            'apitokens.token_issued:'.($token->id ?? $label),
        );

        AuditLogger::record([
            'slice' => 'apitokens',
            'action' => AuditEvents::TOKEN_ISSUED,
            'actor_id' => $actor->id,
            'entity_type' => 'personal_access_token',
            'entity_id' => $token->id ?? null,
            'metadata' => ['label' => $label, 'scopes' => $scopes, 'principal_id' => $principal->id],
        ]);

        return [
            'token' => $token,
            'plainTextToken' => $newToken->plainTextToken,
            'abilities' => $scopes,
            'expires_at' => $expiresAt?->toIso8601String(),
        ];
    }

    /**
     * List the tokens visible to an actor (AT-R8): a
     * non-privileged actor sees exactly its own tokens; a
     * privileged actor sees every principal's tokens and may
     * narrow by the declared filters (user_id, label). Revoked
     * and expired tokens remain listed.
     *
     * @return Collection<int, ApiPersonalAccessToken>
     */
    public function listFor(Authenticatable $actor, ?int $userId = null, ?string $label = null): Collection
    {
        $query = ApiPersonalAccessToken::query()
            ->where('tokenable_type', self::principalClass())
            ->orderBy('created_at')
            ->orderBy('id');

        if (self::isPrivileged($actor)) {
            if ($userId !== null) {
                $query->where('tokenable_id', $userId);
            }
            if ($label !== null && $label !== '') {
                $query->where('name', $label);
            }
        } else {
            $query->where('tokenable_id', $actor->id);
        }

        return $query->get();
    }

    /**
     * Revoke a token (AT-R5): stamps revoked_at + exactly one
     * declared revoked_reason in the same write; the row is NOT
     * deleted. Permitted to the owning principal and to a
     * privileged actor (AT-R10). An already-revoked token is a
     * conflict and is left byte-identical.
     */
    public function revoke(ApiPersonalAccessToken $token, Authenticatable $actor, ?string $reason = null): ApiPersonalAccessToken
    {
        $isOwner = $token->tokenable_type === self::principalClass()
            && (int) $token->tokenable_id === (int) $actor->id;

        if (! $isOwner && ! self::isPrivileged($actor)) {
            throw ApiTokenException::forbidden('apitokens.forbidden', 'That actor may not revoke this token.');
        }

        if ($token->revoked_at !== null) {
            throw ApiTokenException::conflict('apitokens.already_revoked', 'That token is already revoked.');
        }

        $reason ??= $isOwner ? 'explicit' : 'administrative';
        if (! in_array($reason, self::REVOKE_REASONS, true)) {
            throw ApiTokenException::validation('apitokens.invalid_input', 'That revocation reason is not declared.');
        }

        $token->forceFill([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ])->save();

        \LaraSlice\Slices\Webhooks\Services\WebhookDispatcher::dispatchEvent(
            'apitokens.token_revoked',
            ['token_id' => $token->id, 'revoked_reason' => $reason],
            $actor,
            'apitokens.token_revoked:'.$token->id,
        );

        AuditLogger::record([
            'slice' => 'apitokens',
            'action' => AuditEvents::TOKEN_REVOKED,
            'actor_id' => $actor->id,
            'entity_type' => 'personal_access_token',
            'entity_id' => $token->id,
            'metadata' => ['revoked_reason' => $reason],
        ]);

        return $token;
    }

    /** Find a token by id for the management surface. */
    public function find(int $id): ApiPersonalAccessToken
    {
        $token = ApiPersonalAccessToken::find($id);
        if ($token === null) {
            throw ApiTokenException::notFound('apitokens.not_found', 'That token does not exist.');
        }

        return $token;
    }

    /**
     * The metadata view of a token: identifiers, label, scopes,
     * stamps and computed state. Never contains the plaintext or
     * the stored hash (AT-R3/AT-I1).
     *
     * @return array<string, mixed>
     */
    public static function present(ApiPersonalAccessToken $token): array
    {
        return [
            'id' => $token->id,
            'user_id' => (int) $token->tokenable_id,
            'label' => $token->name,
            'scopes' => array_values((array) $token->abilities),
            'state' => $token->state(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'revoked_at' => $token->revoked_at?->toIso8601String(),
            'revoked_reason' => $token->revoked_reason,
            'created_at' => $token->created_at?->toIso8601String(),
        ];
    }
}

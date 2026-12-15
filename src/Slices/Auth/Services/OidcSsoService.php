<?php

declare(strict_types=1);

namespace LaraSlice\Slices\Auth\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Governance\StudioRbac;
use LaraSlice\Slices\Roles\Models\Role;
use LaraSlice\Slices\Users\Models\User;
use RuntimeException;

/**
 * Team-Mode OIDC SSO Authenticator (Phase 2 Item 7).
 *
 * Supports both remote enterprise IdPs and on-prem / air-gapped IdPs using
 * locally provisioned discovery documents and static JWKS / HMAC keys without
 * outbound network requirements.
 */
final class OidcSsoService
{
    /** @return array<string, mixed> */
    public static function providerConfig(string $provider): array
    {
        $providers = config('laraslice.auth.oidc.providers', []);
        if (! is_array($providers) || ! isset($providers[$provider])) {
            // Social providers (Google etc.) live under auth.social and
            // require both the master and per-provider toggles.
            $social = config('laraslice.auth.social.providers', []);
            if (config('laraslice.auth.social.enabled') && is_array($social) && isset($social[$provider])) {
                $providers = $social;
            }
        }
        if (! is_array($providers) || ! isset($providers[$provider]) || ! is_array($providers[$provider])) {
            throw new RuntimeException("OIDC provider '{$provider}' is not configured.");
        }

        $cfg = $providers[$provider];
        if (! ($cfg['enabled'] ?? true)) {
            throw new RuntimeException("OIDC provider '{$provider}' is disabled.");
        }

        return self::hydrateDiscovery($cfg);
    }

    /** Load offline/air-gapped OIDC discovery document if provided via file or inline array. */
    public static function hydrateDiscovery(array $cfg): array
    {
        $doc = $cfg['discovery_document'] ?? null;
        if (is_string($cfg['metadata_path'] ?? null) && is_file($cfg['metadata_path'])) {
            $loaded = json_decode((string) file_get_contents($cfg['metadata_path']), true);
            if (is_array($loaded)) {
                $doc = array_merge($loaded, is_array($doc) ? $doc : []);
            }
        }

        if (is_array($doc)) {
            foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $key) {
                if (empty($cfg[$key]) && ! empty($doc[$key])) {
                    $cfg[$key] = $doc[$key];
                }
            }
            if (empty($cfg['jwks']) && ! empty($doc['jwks']) && is_array($doc['jwks'])) {
                $cfg['jwks'] = $doc['jwks'];
            }
        }

        return $cfg;
    }

    /** Build authorization redirect URL plus state & nonce for CSRF/replay defense. */
    public static function buildAuthorizationRequest(string $provider, ?string $redirectUri = null): array
    {
        $cfg = self::providerConfig($provider);
        $endpoint = trim((string) ($cfg['authorization_endpoint'] ?? ''));
        $clientId = trim((string) ($cfg['client_id'] ?? ''));
        if ($endpoint === '' || $clientId === '') {
            throw new RuntimeException("OIDC provider '{$provider}' is missing authorization_endpoint or client_id.");
        }

        $state = Str::random(40);
        $nonce = Str::random(32);
        $callback = $redirectUri ?? (string) ($cfg['redirect_uri'] ?? url("/auth/oidc/{$provider}/callback"));
        $scopes = (string) ($cfg['scopes'] ?? 'openid profile email');

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $callback,
            'scope' => $scopes,
            'state' => $state,
            'nonce' => $nonce,
        ]);

        return [
            'url' => $endpoint.(str_contains($endpoint, '?') ? '&' : '?').$query,
            'state' => $state,
            'nonce' => $nonce,
        ];
    }

    /**
     * Validate a JWT ID Token offline against static/cached JWKS (RS256) or HMAC secret (HS256),
     * checking iss, aud, exp, optional nonce, and replay cache.
     *
     * @return array<string, mixed> Verified claims
     */
    public static function verifyIdToken(string $provider, string $jwt, ?string $expectedNonce = null, ?int $now = null): array
    {
        $cfg = self::providerConfig($provider);
        $now ??= time();

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('Malformed OIDC ID token.');
        }
        [$headB64, $bodyB64, $sigB64] = $parts;

        $header = json_decode(self::b64UrlDecode($headB64), true);
        $claims = json_decode(self::b64UrlDecode($bodyB64), true);
        $sig = self::b64UrlDecode($sigB64);

        if (! is_array($header) || ! is_array($claims)) {
            throw new RuntimeException('Unreadable OIDC JWT header or claims.');
        }

        $alg = (string) ($header['alg'] ?? '');
        $signingInput = $headB64.'.'.$bodyB64;

        if ($alg === 'HS256') {
            $secret = (string) ($cfg['client_secret'] ?? '');
            if ($secret === '') {
                throw new RuntimeException('OIDC HS256 verification requires client_secret.');
            }
            $expectedSig = hash_hmac('sha256', $signingInput, $secret, true);
            if (! hash_equals($expectedSig, $sig)) {
                throw new RuntimeException('Invalid OIDC ID token signature.');
            }
        } elseif ($alg === 'RS256') {
            $kid = isset($header['kid']) ? (string) $header['kid'] : null;
            $pem = self::resolveRsaPublicKey($cfg, $kid);
            $verified = openssl_verify($signingInput, $sig, $pem, OPENSSL_ALGO_SHA256);
            if ($verified !== 1) {
                throw new RuntimeException('Invalid OIDC RS256 ID token signature.');
            }
        } else {
            throw new RuntimeException("Unsupported OIDC JWT signing algorithm '{$alg}'.");
        }

        $issuer = (string) ($cfg['issuer'] ?? '');
        if ($issuer !== '' && ((string) ($claims['iss'] ?? '')) !== $issuer) {
            throw new RuntimeException('OIDC ID token issuer mismatch.');
        }

        $clientId = (string) ($cfg['client_id'] ?? '');
        $aud = $claims['aud'] ?? null;
        $audMatch = is_array($aud) ? in_array($clientId, $aud, true) : ((string) $aud === $clientId);
        if ($clientId !== '' && ! $audMatch) {
            throw new RuntimeException('OIDC ID token audience mismatch.');
        }

        $exp = (int) ($claims['exp'] ?? 0);
        if ($exp <= $now) {
            throw new RuntimeException('OIDC ID token has expired.');
        }

        if ($expectedNonce !== null && $expectedNonce !== '' && ! hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('OIDC ID token nonce mismatch.');
        }

        $jti = (string) ($claims['jti'] ?? '');
        if ($jti !== '') {
            $replayKey = 'oidc:jti:'.sha1($provider.':'.$jti);
            if (! Cache::add($replayKey, 1, max(60, $exp - $now))) {
                throw new RuntimeException('OIDC ID token replay detected.');
            }
        }

        if (empty($claims['email']) && empty($claims['sub'])) {
            throw new RuntimeException('OIDC ID token missing both sub and email.');
        }

        return $claims;
    }

    /**
     * Resolve / provision a local LaraSlice user and sync mapped team roles.
     *
     * @param  array<string, mixed>  $claims
     */
    public static function provisionOrFindUser(string $provider, array $claims): User
    {
        // Identity hardening (§7.19): an unverified federated email is
        // never stored, linked, or trusted as an identity key.
        if (! empty($claims['email']) && array_key_exists('email_verified', $claims)
            && ! filter_var($claims['email_verified'], FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('Provider email is not verified; sign-in refused and email not stored.');
        }

        $cfg = self::providerConfig($provider);
        $email = strtolower(trim((string) ($claims['email'] ?? (($claims['sub'] ?? 'oidc').'@oidc.local'))));
        $name = trim((string) ($claims['name'] ?? $claims['preferred_username'] ?? $email));

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(40),
                'status' => 'active',
                'activated_at' => now(),
            ]);
        } elseif ($user->status === 'pending') {
            $user->forceFill(['status' => 'active', 'activated_at' => now()])->save();
        }

        $claimKey = (string) ($cfg['role_claim'] ?? 'roles');
        $rawRoles = (array) ($claims[$claimKey] ?? $claims['groups'] ?? []);
        $roleMap = is_array($cfg['role_map'] ?? null) ? $cfg['role_map'] : [];
        $defaultRole = StudioRbac::normalizeRole((string) ($cfg['default_role'] ?? StudioRbac::ROLE_VIEWER));

        $resolvedSlugs = [];
        foreach ($rawRoles as $r) {
            $key = (string) $r;
            $mapped = $roleMap[$key] ?? $key;
            $resolvedSlugs[] = StudioRbac::normalizeRole((string) $mapped);
        }
        if ($resolvedSlugs === []) {
            $resolvedSlugs[] = $defaultRole;
        }
        $resolvedSlugs = array_values(array_unique($resolvedSlugs));

        $roleIds = [];
        foreach ($resolvedSlugs as $slug) {
            $role = Role::firstOrCreate(
                ['slug' => $slug],
                ['name' => Str::headline($slug), 'description' => 'OIDC synchronized role']
            );
            $roleIds[] = $role->id;
        }
        if ($roleIds !== []) {
            $user->roles()->syncWithoutDetaching($roleIds);
        }

        AuditLogger::record([
            'slice' => 'Auth',
            'action' => 'oidc.login',
            'actor_id' => $user->id,
            'actor_email' => $user->email,
            'entity_type' => User::class,
            'entity_id' => (string) $user->id,
            'metadata' => [
                'provider' => $provider,
                'air_gap' => (bool) ($cfg['air_gap'] ?? false),
                'roles' => $resolvedSlugs,
            ],
        ]);

        return $user->fresh('roles');
    }

    private static function resolveRsaPublicKey(array $cfg, ?string $kid): string
    {
        if (! empty($cfg['public_key_pem']) && is_string($cfg['public_key_pem'])) {
            return $cfg['public_key_pem'];
        }

        $keys = (array) ($cfg['jwks']['keys'] ?? []);
        $candidate = null;
        foreach ($keys as $jwk) {
            if (! is_array($jwk) || ($jwk['kty'] ?? '') !== 'RSA') {
                continue;
            }
            if ($kid === null || ($jwk['kid'] ?? null) === $kid) {
                $candidate = $jwk;
                break;
            }
        }
        if (! is_array($candidate)) {
            throw new RuntimeException('No matching RSA JWK available for OIDC signature verification.');
        }

        if (! empty($candidate['pem']) && is_string($candidate['pem'])) {
            return $candidate['pem'];
        }

        if (! empty($candidate['n']) && ! empty($candidate['e'])) {
            return self::rsaJwkToPem((string) $candidate['n'], (string) $candidate['e']);
        }

        throw new RuntimeException('Selected JWK lacks RSA modulus/exponent or PEM.');
    }

    /** Convert RSA JWK (n, e) base64url components into PEM public key cleanly. */
    public static function rsaJwkToPem(string $nB64, string $eB64): string
    {
        $modulus = self::b64UrlDecode($nB64);
        $exponent = self::b64UrlDecode($eB64);

        $modulus = ltrim($modulus, "\x00");
        if (ord($modulus[0]) > 0x7F) {
            $modulus = "\x00".$modulus;
        }
        if (ord($exponent[0]) > 0x7F) {
            $exponent = "\x00".$exponent;
        }

        $rsaPub = self::asn1Seq(
            self::asn1Int($modulus).self::asn1Int($exponent)
        );
        $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03".self::asn1Len(strlen($rsaPub) + 1)."\x00".$rsaPub;
        $spki = self::asn1Seq($algId.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function asn1Len(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = ltrim(pack('N', $len), "\x00");

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    private static function asn1Seq(string $body): string
    {
        return "\x30".self::asn1Len(strlen($body)).$body;
    }

    private static function asn1Int(string $bytes): string
    {
        return "\x02".self::asn1Len(strlen($bytes)).$bytes;
    }

    private static function b64UrlDecode(string $input): string
    {
        $pad = (4 - (strlen($input) % 4)) % 4;
        $decoded = base64_decode(strtr($input, '-_', '+/').str_repeat('=', $pad), true);
        if ($decoded === false) {
            throw new RuntimeException('Invalid base64url segment in JWT.');
        }

        return $decoded;
    }
}

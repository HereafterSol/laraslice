<?php

namespace LaraSlice\Core\Security;

use Illuminate\Support\Facades\Hash;

/**
 * Hash-floor evaluator — trilogy STANDARD §7.5 against the hash-floor
 * registry v1.0.0 (OWASP Password Storage Cheat Sheet snapshot 2026-11-27).
 *
 * A verifier MEETS THE FLOOR iff its algorithm is in the registry's
 * accepted set AND its recorded parameters satisfy that version's
 * minimums. Where a runtime declares a stricter floor, the higher of
 * the two governs (§7.5 higher-of-two rule): the reference Auth claim
 * declares bcrypt cost 12, above the registry's bcrypt minimum of 10,
 * so 12 is the bcrypt floor here.
 *
 * Accepted set (registry 1.0.0): argon2id, bcrypt, pbkdf2, scrypt.
 * Everything else (argon2i, md5, sha1, sha256 digests, *-crypt,
 * plain, unknown) is outside the accepted set.
 */
class HashFloor
{
    /** Registry version this evaluator implements. */
    public const REGISTRY_VERSION = '1.0.0';

    /** The Auth slice's declared bcrypt floor (registry note: reference Auth claim declares 12). */
    public const AUTH_DECLARED_BCRYPT_COST = 12;

    /** Registry 1.0.0 bcrypt minimum, before the higher-of-two rule. */
    public const REGISTRY_BCRYPT_COST = 10;

    /**
     * Stored in users.password when a credential was quarantined or
     * refused. It is a bcrypt verifier for a random, unrecorded
     * plaintext: shaped like a real verifier (so Hash::check returns
     * false instead of throwing on a malformed hash) while no
     * presented password can ever match it.
     */
    public const UNUSABLE_PASSWORD = '$2y$12$0pc8y18.xNFCUEEEpIoj2e.yTRJmlI5lzcpV2mM.koS9WG5KT3BwO';

    /** @var array<int, array{memory_kib:int, iterations:int, parallelism:int}> OWASP equal-defence trade-offs. */
    private const ARGON2ID_MINIMUMS = [
        ['memory_kib' => 47104, 'iterations' => 1, 'parallelism' => 1],
        ['memory_kib' => 19456, 'iterations' => 2, 'parallelism' => 1],
        ['memory_kib' => 12288, 'iterations' => 3, 'parallelism' => 1],
        ['memory_kib' => 9216, 'iterations' => 4, 'parallelism' => 1],
        ['memory_kib' => 7168, 'iterations' => 5, 'parallelism' => 1],
    ];

    /** @var array<string, int> PBKDF2 minimum iterations per internal hash (hmac-sha1 is legacy-only in the registry). */
    private const PBKDF2_MINIMUMS = [
        'sha1' => 1400000,
        'sha256' => 600000,
        'sha512' => 220000,
    ];

    /** @var array<int, array{n:int, r:int, p:int}> */
    private const SCRYPT_MINIMUMS = [
        ['n' => 131072, 'r' => 8, 'p' => 1],
        ['n' => 65536, 'r' => 8, 'p' => 2],
        ['n' => 32768, 'r' => 8, 'p' => 3],
        ['n' => 16384, 'r' => 8, 'p' => 5],
        ['n' => 8192, 'r' => 8, 'p' => 10],
    ];

    /** @return string[] algorithm ids in the registry 1.0.0 accepted set */
    public static function acceptedAlgorithms(): array
    {
        return ['argon2id', 'bcrypt', 'pbkdf2', 'scrypt'];
    }

    /**
     * Identify a verifier's algorithm and recorded parameters.
     *
     * @return array{algorithm: string, params: array<string, int|string>}
     */
    public static function identify(string $verifier): array
    {
        $v = trim($verifier);

        // PHC Argon2: $argon2id$v=19$m=65536,t=4,p=1$salt$hash (argon2i likewise)
        if (preg_match('/^\$(argon2id|argon2i)\$v=\d+\$m=(\d+),t=(\d+),p=(\d+)\$/', $v, $m)) {
            return ['algorithm' => $m[1], 'params' => [
                'memory_kib' => (int) $m[2], 'iterations' => (int) $m[3], 'parallelism' => (int) $m[4],
            ]];
        }
        if (preg_match('/^\$(argon2id|argon2i)\$/', $v, $m)) {
            return ['algorithm' => $m[1], 'params' => []];
        }

        // bcrypt: $2a$/$2b$/$2y$ + two-digit cost
        if (preg_match('/^\$2[aby]\$(\d{2})\$/', $v, $m)) {
            return ['algorithm' => 'bcrypt', 'params' => ['cost' => (int) $m[1]]];
        }

        // PHC scrypt: $scrypt$ln=17,r=8,p=1$salt$hash (ln is log2 of n)
        if (preg_match('/^\$scrypt\$ln=(\d+),r=(\d+),p=(\d+)\$/', $v, $m)) {
            return ['algorithm' => 'scrypt', 'params' => [
                'n' => 1 << (int) $m[1], 'r' => (int) $m[2], 'p' => (int) $m[3],
            ]];
        }
        if (str_starts_with($v, '$7$') || str_starts_with($v, '$scrypt$')) {
            return ['algorithm' => 'scrypt', 'params' => []];
        }

        // PHC PBKDF2: $pbkdf2-sha256$i=600000$salt$hash (bare $pbkdf2$ implies hmac-sha1)
        if (preg_match('/^\$pbkdf2(?:-(sha1|sha256|sha512))?\$i=(\d+)\$/', $v, $m)) {
            return ['algorithm' => 'pbkdf2', 'params' => [
                'hash' => ($m[1] ?? '') !== '' ? $m[1] : 'sha1', 'iterations' => (int) $m[2],
            ]];
        }
        // Django-style: pbkdf2_sha256$600000$salt$hash
        if (preg_match('/^pbkdf2_(sha1|sha256|sha512)\$(\d+)\$/', $v, $m)) {
            return ['algorithm' => 'pbkdf2', 'params' => ['hash' => $m[1], 'iterations' => (int) $m[2]]];
        }

        // Unix crypt family
        if (str_starts_with($v, '$1$')) {
            return ['algorithm' => 'md5', 'params' => ['variant' => 'md5-crypt']];
        }
        if (str_starts_with($v, '$5$')) {
            return ['algorithm' => 'sha256-crypt', 'params' => []];
        }
        if (str_starts_with($v, '$6$')) {
            return ['algorithm' => 'sha512-crypt', 'params' => []];
        }

        // Bare hex digests
        if (preg_match('/^[a-f0-9]{32}$/i', $v)) {
            return ['algorithm' => 'md5', 'params' => []];
        }
        if (preg_match('/^[a-f0-9]{40}$/i', $v)) {
            return ['algorithm' => 'sha1', 'params' => []];
        }
        if (preg_match('/^[a-f0-9]{64}$/i', $v)) {
            return ['algorithm' => 'sha256', 'params' => []];
        }

        // Any other $-prefixed structured string is a verifier format we do not know.
        if (str_starts_with($v, '$')) {
            return ['algorithm' => 'unknown', 'params' => []];
        }

        return ['algorithm' => 'plain', 'params' => []];
    }

    /**
     * Judge a verifier against registry 1.0.0 plus the Auth-declared floor.
     *
     * @return array{algorithm: string, params: array<string, int|string>, accepted: bool, meets_floor: bool}
     */
    public static function judge(string $verifier, ?int $declaredBcryptCost = null): array
    {
        $id = self::identify($verifier);
        $algorithm = $id['algorithm'];
        $params = $id['params'];
        $accepted = in_array($algorithm, self::acceptedAlgorithms(), true);
        $meets = false;

        if ($accepted) {
            $meets = match ($algorithm) {
                'argon2id' => self::dominates($params, self::ARGON2ID_MINIMUMS, ['memory_kib', 'iterations', 'parallelism']),
                'bcrypt' => isset($params['cost'])
                    && (int) $params['cost'] >= max(self::REGISTRY_BCRYPT_COST, $declaredBcryptCost ?? self::AUTH_DECLARED_BCRYPT_COST),
                'pbkdf2' => isset($params['hash'], $params['iterations'])
                    && isset(self::PBKDF2_MINIMUMS[(string) $params['hash']])
                    && (int) $params['iterations'] >= self::PBKDF2_MINIMUMS[(string) $params['hash']],
                'scrypt' => self::dominates($params, self::SCRYPT_MINIMUMS, ['n', 'r', 'p']),
                default => false,
            };
        }

        return ['algorithm' => $algorithm, 'params' => $params, 'accepted' => $accepted, 'meets_floor' => $meets];
    }

    /**
     * Component-wise dominance: recorded params meet at least one minimum configuration.
     *
     * @param  array<string, int|string>  $params
     * @param  array<int, array<string, int>>  $minimums
     * @param  string[]  $keys
     */
    private static function dominates(array $params, array $minimums, array $keys): bool
    {
        foreach ($keys as $key) {
            if (! isset($params[$key])) {
                return false;
            }
        }
        foreach ($minimums as $minimum) {
            $ok = true;
            foreach ($keys as $key) {
                if ((int) $params[$key] < $minimum[$key]) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify a presented password against a (typically quarantined) legacy
     * verifier using its own algorithm. Constant-time comparison wherever
     * the format allows. Returns false for formats this runtime cannot
     * verify (fail closed).
     */
    public static function verifyLegacy(string $password, string $verifier, ?string $algorithm = null): bool
    {
        $algorithm ??= self::identify($verifier)['algorithm'];
        $v = trim($verifier);

        switch ($algorithm) {
            case 'bcrypt':
            case 'argon2id':
            case 'argon2i':
                return password_verify($password, $v);
            case 'md5':
                if (str_starts_with($v, '$1$')) {
                    return hash_equals($v, crypt($password, $v));
                }

                return hash_equals(strtolower($v), md5($password));
            case 'sha1':
                return hash_equals(strtolower($v), sha1($password));
            case 'sha256':
                return hash_equals(strtolower($v), hash('sha256', $password));
            case 'sha256-crypt':
            case 'sha512-crypt':
                return hash_equals($v, crypt($password, $v));
            case 'plain':
                return hash_equals($v, $password);
            case 'pbkdf2':
                return self::verifyPbkdf2($password, $v);
            default:
                // scrypt has no verifier in core PHP; unknown formats fail closed.
                return false;
        }
    }

    private static function verifyPbkdf2(string $password, string $v): bool
    {
        // PHC: $pbkdf2-sha256$i=600000$salt$hash (salt/hash in PHC base64)
        if (preg_match('/^\$pbkdf2(?:-(sha1|sha256|sha512))?\$i=(\d+)\$([^$]+)\$([^$]+)$/', $v, $m)) {
            $hash = ($m[1] ?? '') !== '' ? $m[1] : 'sha1';
            $salt = base64_decode(strtr($m[3], './', '+/'), true);
            $expected = base64_decode(strtr($m[4], './', '+/'), true);
            if ($salt === false || $expected === false || $expected === '') {
                return false;
            }
            $derived = hash_pbkdf2($hash, $password, $salt, (int) $m[2], strlen($expected), true);

            return hash_equals($expected, $derived);
        }
        // Django: pbkdf2_sha256$600000$salt$base64hash (salt is a plain string)
        if (preg_match('/^pbkdf2_(sha1|sha256|sha512)\$(\d+)\$([^$]+)\$([^$]+)$/', $v, $m)) {
            $expected = base64_decode($m[4], true);
            if ($expected === false || $expected === '') {
                return false;
            }
            $derived = hash_pbkdf2($m[1], $password, $m[3], (int) $m[2], strlen($expected), true);

            return hash_equals($expected, $derived);
        }

        return false;
    }

    /**
     * Re-derive a verifier at the current floor using the framework hasher.
     * Returns the new verifier, or null when the result would not meet
     * the floor (BF-B9: re-derivation failure fails the verification).
     */
    public static function rehashAtFloor(string $password): ?string
    {
        try {
            $hash = Hash::make($password);
            if (self::judge($hash)['meets_floor']) {
                return $hash;
            }
        } catch (\Throwable) {
            // Fall through to the explicit floor derivation.
        }

        // The configured hasher produces below-floor verifiers (e.g. a
        // host app with bcrypt rounds under the declared floor): derive
        // explicitly at the floor rather than fail the upgrade.
        $hash = password_hash($password, PASSWORD_BCRYPT, [
            'cost' => max(self::REGISTRY_BCRYPT_COST, self::AUTH_DECLARED_BCRYPT_COST),
        ]);

        return $hash !== false && self::judge($hash)['meets_floor'] ? $hash : null;
    }
}

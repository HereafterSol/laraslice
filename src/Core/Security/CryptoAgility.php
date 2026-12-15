<?php

namespace LaraSlice\Core\Security;

/**
 * Crypto-agility declaration + findings (SliceContract §7.17
 * experimental profile, owner rule 11 Dec 2026).
 *
 * Algorithms are declared in config, never hard-coded in
 * application code, so migration — including to NIST
 * post-quantum suites — is a config change with evidence.
 * This class reports what the deployment declares and what it
 * has failed to declare; undeclared is a finding, not silence.
 */
final class CryptoAgility
{
    /** The deployment's declared cryptographic suite. */
    public static function declaredSuite(): array
    {
        $crypto = (array) config('laraslice.auth.crypto', []);

        return [
            // Host config governs these two; core never hard-codes them.
            'password_hash_driver' => config('hashing.driver'),
            'symmetric_cipher' => config('app.cipher'),
            'integrity_hash' => $crypto['integrity_hash'] ?? 'sha256',
            'pqc_successors' => $crypto['pqc_successors'] ?? [],
            'harvest_sensitive_classes' => $crypto['harvest_sensitive_classes'] ?? [],
            'key_rotation_days' => $crypto['key_rotation_days'] ?? null,
            'tls_pqc_ready' => $crypto['tls_pqc_ready'] ?? null,
        ];
    }

    /**
     * Open crypto-agility findings. Empty array = fully declared.
     * Each finding names the missing declaration; none is waived
     * silently (§7.17: no silent downgrade, absence is named).
     */
    public static function findings(): array
    {
        $suite = self::declaredSuite();
        $findings = [];

        if (empty($suite['password_hash_driver'])) {
            $findings[] = 'password hash driver undeclared (hashing.driver)';
        }
        if (empty($suite['symmetric_cipher'])) {
            $findings[] = 'symmetric cipher undeclared (app.cipher)';
        }
        foreach ($suite['harvest_sensitive_classes'] as $class) {
            if (empty($suite['pqc_successors'][$class])) {
                $findings[] = "harvest-sensitive class '{$class}' has no declared NIST PQC successor";
            }
        }
        if (empty($suite['pqc_successors'])) {
            $findings[] = 'no PQC migration path declared (laraslice.auth.crypto.pqc_successors)';
        }
        if ($suite['key_rotation_days'] === null) {
            $findings[] = 'key rotation interval undeclared (laraslice.auth.crypto.key_rotation_days)';
        }
        if ($suite['tls_pqc_ready'] === null) {
            $findings[] = 'PQC-ready TLS hosting criterion unchecked (laraslice.auth.crypto.tls_pqc_ready)';
        } elseif ($suite['tls_pqc_ready'] === false) {
            $findings[] = 'hosting does not offer PQC-ready TLS — named blocker';
        }

        return $findings;
    }
}

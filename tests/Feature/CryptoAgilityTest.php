<?php

namespace LaraSlice\Tests\Feature;

use LaraSlice\Core\Security\CryptoAgility;
use LaraSlice\Tests\TestCase;

class CryptoAgilityTest extends TestCase
{
    public function test_declared_suite_reads_config_not_hardcoded_algorithms(): void
    {
        config([
            'hashing.driver' => 'argon2id',
            'app.cipher' => 'AES-256-GCM',
            'laraslice.auth.crypto.integrity_hash' => 'sha384',
        ]);

        $suite = CryptoAgility::declaredSuite();

        $this->assertSame('argon2id', $suite['password_hash_driver']);
        $this->assertSame('AES-256-GCM', $suite['symmetric_cipher']);
        $this->assertSame('sha384', $suite['integrity_hash']);
    }

    public function test_undeclared_crypto_posture_is_a_finding_not_silence(): void
    {
        config([
            'laraslice.auth.crypto.pqc_successors' => [],
            'laraslice.auth.crypto.key_rotation_days' => null,
            'laraslice.auth.crypto.tls_pqc_ready' => null,
        ]);

        $findings = implode("\n", CryptoAgility::findings());

        $this->assertStringContainsString('PQC migration path', $findings);
        $this->assertStringContainsString('key rotation', $findings);
        $this->assertStringContainsString('PQC-ready TLS', $findings);
    }

    public function test_fully_declared_posture_has_no_findings(): void
    {
        config([
            'hashing.driver' => 'argon2id',
            'app.cipher' => 'AES-256-GCM',
            'laraslice.auth.crypto.pqc_successors' => ['safeguarding' => 'ML-KEM-768 hybrid TLS'],
            'laraslice.auth.crypto.harvest_sensitive_classes' => ['safeguarding'],
            'laraslice.auth.crypto.key_rotation_days' => 90,
            'laraslice.auth.crypto.tls_pqc_ready' => true,
        ]);

        $this->assertSame([], CryptoAgility::findings());
    }

    public function test_harvest_sensitive_class_without_successor_is_named(): void
    {
        config([
            'laraslice.auth.crypto.pqc_successors' => ['other' => 'ML-KEM-768'],
            'laraslice.auth.crypto.harvest_sensitive_classes' => ['safeguarding'],
            'laraslice.auth.crypto.key_rotation_days' => 90,
            'laraslice.auth.crypto.tls_pqc_ready' => true,
        ]);

        $this->assertStringContainsString(
            "harvest-sensitive class 'safeguarding'",
            implode("\n", CryptoAgility::findings())
        );
    }
}

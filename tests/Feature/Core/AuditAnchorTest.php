<?php

namespace LaraSlice\Tests\Feature\Core;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Audit\AuditAnchor;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Support\SchemaCache;
use LaraSlice\Tests\TestCase;

/** P0 Left: external anchor detects tail truncation; require_chain fails closed. */
class AuditAnchorTest extends TestCase
{
    private function keypair(): array
    {
        $kp = sodium_crypto_sign_seed_keypair(str_repeat("\x07", 32));

        return [sodium_crypto_sign_secretkey($kp), sodium_crypto_sign_publickey($kp)];
    }

    public function test_anchor_verifies_and_detects_tail_truncation(): void
    {
        AuditLogger::record(['slice' => 'x', 'action' => 'one']);
        AuditLogger::record(['slice' => 'x', 'action' => 'two']);
        AuditLogger::record(['slice' => 'x', 'action' => 'three']);
        [$secret, $public] = $this->keypair();
        $anchor = AuditAnchor::sign(AuditAnchor::checkpoint(), $secret);

        $ok = AuditAnchor::verify($anchor, $public);
        $this->assertTrue($ok['ok'], $ok['reason']);
        $this->assertSame(3, $anchor['count']);

        // Attacker deletes the newest entry: chain alone still verifies...
        DB::table('laraslice_audit_logs')->where('id', $anchor['last_id'])->delete();
        $this->assertTrue(AuditChain::verify()['ok'], 'shorter chain is internally valid');
        // ...but the external anchor catches it.
        $bad = AuditAnchor::verify($anchor, $public);
        $this->assertFalse($bad['ok']);
        $this->assertStringContainsString('truncation', $bad['reason']);
    }

    public function test_anchor_rejects_untrusted_key_and_forged_count(): void
    {
        AuditLogger::record(['slice' => 'x', 'action' => 'one']);
        [$secret, $public] = $this->keypair();
        $anchor = AuditAnchor::sign(AuditAnchor::checkpoint(), $secret);

        $otherKp = sodium_crypto_sign_seed_keypair(str_repeat("\x09", 32));
        $this->assertFalse(AuditAnchor::verify($anchor, sodium_crypto_sign_publickey($otherKp))['ok']);

        $forged = $anchor;
        $forged['count'] = 999;
        $this->assertFalse(AuditAnchor::verify($forged, $public)['ok']);
    }

    public function test_require_chain_fails_closed_when_table_absent(): void
    {
        Schema::dropIfExists('laraslice_audit_logs');
        SchemaCache::flush();
        config(['laraslice.audit.require_chain' => false]);
        $this->assertTrue(AuditChain::verify()['ok'], 'pre-install default');
        config(['laraslice.audit.require_chain' => true]);
        $this->assertFalse(AuditChain::verify()['ok'], 'installed host: dropped table != clean');
    }
}

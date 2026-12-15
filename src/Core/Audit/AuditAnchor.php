<?php

namespace LaraSlice\Core\Audit;

use Illuminate\Support\Facades\DB;
use LaraSlice\Support\SchemaCache;
use RuntimeException;

/**
 * External anchor for the audit hash chain (P0 Left).
 *
 * The chain alone cannot detect TAIL TRUNCATION: deleting the newest
 * entries leaves a shorter, still-valid chain. An anchor is a signed
 * checkpoint {count, last_id, head_hash, created_at} kept OUTSIDE the
 * database (offsite backup, second host, printed QR in a safe). Verify
 * later: if the live chain has fewer entries than the anchor, or the
 * entry at the anchor's last_id no longer hashes to head_hash, the
 * tail was truncated or rewritten.
 *
 * Signing: Ed25519 via ext-sodium. The secret key never lives in the
 * DB; hosts pass it from env/file (config laraslice.audit.anchor_key,
 * base64 64-byte sodium secret key or 32-byte seed). Verification needs
 * only the public key, so an external checker can hold it.
 */
class AuditAnchor
{
    public const FORMAT = 'laraslice-audit-anchor/1';

    /** Current chain checkpoint (unsigned). */
    public static function checkpoint(): array
    {
        if (! SchemaCache::hasTable(AuditLogger::TABLE_NAME)
            || ! SchemaCache::hasColumn(AuditLogger::TABLE_NAME, 'entry_hash')) {
            throw new RuntimeException('audit table/chain column absent: cannot anchor (fail closed)');
        }
        $row = DB::table(AuditLogger::TABLE_NAME)
            ->where('origin', 'local')->whereNotNull('entry_hash')
            ->orderByDesc('id')->first(['id', 'entry_hash']);
        $count = DB::table(AuditLogger::TABLE_NAME)
            ->where('origin', 'local')->whereNotNull('entry_hash')->count();

        return [
            'format' => self::FORMAT,
            'count' => $count,
            'last_id' => $row ? (int) $row->id : 0,
            'head_hash' => $row ? (string) $row->entry_hash : null,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /** Sign a checkpoint. $secretKey: raw sodium secret key (64B) or seed (32B). */
    public static function sign(array $checkpoint, string $secretKey): array
    {
        self::requireSodium();
        if (strlen($secretKey) === SODIUM_CRYPTO_SIGN_SEEDBYTES) {
            $secretKey = sodium_crypto_sign_seed_keypair($secretKey);
            $secretKey = sodium_crypto_sign_secretkey($secretKey);
        }
        $public = sodium_crypto_sign_publickey_from_secretkey($secretKey);
        $payload = self::canonical($checkpoint);
        $checkpoint['signer_fingerprint'] = hash('sha256', $public);
        $checkpoint['signature'] = base64_encode(
            sodium_crypto_sign_detached(self::FORMAT."\n".$payload, $secretKey));

        return $checkpoint;
    }

    /**
     * Verify an anchor against the live chain + signer public key.
     *
     * @return array{ok: bool, reason: string, checked: int}
     */
    public static function verify(array $anchor, string $publicKey): array
    {
        self::requireSodium();
        if (($anchor['format'] ?? null) !== self::FORMAT) {
            return ['ok' => false, 'reason' => 'unknown anchor format', 'checked' => 0];
        }
        if (($anchor['signer_fingerprint'] ?? null) !== hash('sha256', $publicKey)) {
            return ['ok' => false, 'reason' => 'signer fingerprint mismatch (untrusted key)', 'checked' => 0];
        }
        $unsigned = $anchor;
        unset($unsigned['signature'], $unsigned['signer_fingerprint']);
        $sig = base64_decode((string) ($anchor['signature'] ?? ''), true);
        if ($sig === false || ! sodium_crypto_sign_verify_detached(
            $sig, self::FORMAT."\n".self::canonical($unsigned), $publicKey)) {
            return ['ok' => false, 'reason' => 'anchor signature invalid', 'checked' => 0];
        }
        if (! SchemaCache::hasTable(AuditLogger::TABLE_NAME)
            || ! SchemaCache::hasColumn(AuditLogger::TABLE_NAME, 'entry_hash')) {
            return ['ok' => false, 'reason' => 'audit table absent (fail closed, not ok)', 'checked' => 0];
        }
        $chain = AuditChain::verify();
        if (! $chain['ok']) {
            return ['ok' => false, 'reason' => 'chain broken at entry '.$chain['broken_entry_id'],
                'checked' => $chain['checked']];
        }
        $liveCount = DB::table(AuditLogger::TABLE_NAME)
            ->where('origin', 'local')->whereNotNull('entry_hash')->count();
        if ($liveCount < (int) $anchor['count']) {
            return ['ok' => false,
                'reason' => "tail truncation: live count $liveCount < anchored {$anchor['count']}",
                'checked' => $chain['checked']];
        }
        if ((int) $anchor['last_id'] > 0) {
            $head = DB::table(AuditLogger::TABLE_NAME)->where('id', (int) $anchor['last_id'])
                ->value('entry_hash');
            if ($head === null || ! hash_equals((string) $anchor['head_hash'], (string) $head)) {
                return ['ok' => false, 'reason' => 'anchored head entry missing/rewritten',
                    'checked' => $chain['checked']];
            }
        }

        return ['ok' => true, 'reason' => 'anchor matches live chain', 'checked' => $chain['checked']];
    }

    protected static function canonical(array $checkpoint): string
    {
        ksort($checkpoint);

        return json_encode($checkpoint, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected static function requireSodium(): void
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('ext-sodium required for audit anchors');
        }
    }
}

<?php

declare(strict_types=1);

namespace LaraSlice\Core\Governance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Core\Ai\PlanCanonicalizer;
use LaraSlice\Core\Audit\AuditChain;
use LaraSlice\Support\SystemMind;

/**
 * Studio State Restore Drill Service (Phase 2 Item 10 + D17).
 *
 * Exports and restores Studio governance state (policy, blueprint drafts,
 * approvals / SystemMind, and tamper-evident audit logs) into a clean
 * environment, verifying audit hash-chain continuity and handling both verified
 * keys and explicit key-loss recovery safely without trusting tampered payloads.
 */
final class RestoreDrillService
{
    public const BUNDLE_FORMAT = 'laraslice/studio-state-bundle/v1';

    /**
     * Snapshot Studio state into a portable bundle structure.
     *
     * @param  array{key_id?: string, signing_secret?: string}  $signing
     * @return array<string, mixed>
     */
    public static function exportState(array $signing = []): array
    {
        $policyPath = PolicyAsCode::defaultPolicyPath();
        $policyContent = is_file($policyPath) ? (string) file_get_contents($policyPath) : '';

        $mindFile = SystemMind::path();
        $mindContent = ($mindFile !== null && is_file($mindFile)) ? (string) file_get_contents($mindFile) : '';

        $drafts = [];
        $draftDir = self::draftsDir();
        if (is_dir($draftDir)) {
            foreach (glob($draftDir.'/*') ?: [] as $file) {
                if (is_file($file)) {
                    $drafts[basename($file)] = (string) file_get_contents($file);
                }
            }
            ksort($drafts, SORT_STRING);
        }

        $auditRows = Schema::hasTable('laraslice_audit_logs')
            ? DB::table('laraslice_audit_logs')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all()
            : [];

        $approvals = self::collectApprovals();

        $payload = [
            'policy_yaml' => $policyContent,
            'mind_yaml' => $mindContent,
            'drafts' => $drafts,
            'approvals' => $approvals,
            'audit_logs' => $auditRows,
        ];

        $digest = hash('sha256', PlanCanonicalizer::canonicalJson($payload));
        $keyId = (string) ($signing['key_id'] ?? '');
        $secret = (string) ($signing['signing_secret'] ?? '');

        $signatureBlock = null;
        if ($keyId !== '' && $secret !== '') {
            $signatureBlock = [
                'key_id' => $keyId,
                'algorithm' => 'hmac-sha256',
                'signature' => hash_hmac('sha256', $digest, $secret),
                'signed_at' => gmdate('c'),
            ];
        }

        return [
            'format' => self::BUNDLE_FORMAT,
            'exported_at' => gmdate('c'),
            'subject' => [
                'name' => 'studio-state',
                'digest_sha256' => $digest,
            ],
            'signature' => $signatureBlock,
            'payload' => $payload,
        ];
    }

    /**
     * Restore Studio state into a target environment and run full verification:
     *  - Payload SHA-256 tamper check (always fail-closed)
     *  - Revocation & signing key check (supports documented key-loss recovery path)
     *  - Audit hash-chain integrity via AuditChain::verify()
     *
     * @param  array<string, mixed>  $bundle
     * @param  array{
     *   trusted_keys?: array<string, string>,
     *   revoked_key_ids?: list<string>,
     *   allow_key_loss_recovery?: bool,
     *   target_policy_path?: string,
     *   target_mind_path?: string,
     *   target_drafts_dir?: string,
     *   target_approvals_path?: string
     * }  $options
     * @return array<string, mixed>
     */
    public static function restoreAndVerify(array $bundle, array $options = []): array
    {
        $payload = is_array($bundle['payload'] ?? null) ? $bundle['payload'] : null;
        $declaredDigest = (string) ($bundle['subject']['digest_sha256'] ?? '');
        if ($payload === null || $declaredDigest === '') {
            return [
                'restored' => false,
                'integrity_ok' => false,
                'audit_chain_ok' => false,
                'signature_status' => 'invalid_bundle',
                'error' => 'Bundle payload or subject.digest_sha256 is missing.',
            ];
        }

        // 1. Fail-closed content digest verification — tampered data never restores.
        $actualDigest = hash('sha256', PlanCanonicalizer::canonicalJson($payload));
        if (! hash_equals($declaredDigest, $actualDigest)) {
            return [
                'restored' => false,
                'integrity_ok' => false,
                'tamper_detected' => true,
                'audit_chain_ok' => false,
                'signature_status' => 'tampered',
                'error' => 'Payload digest mismatch — bundle payload was tampered with.',
            ];
        }

        // 2. Signature + Key-Loss Verification Path
        $sig = is_array($bundle['signature'] ?? null) ? $bundle['signature'] : null;
        $trustedKeys = $options['trusted_keys'] ?? [];
        $revokedKeys = array_map('strval', (array) ($options['revoked_key_ids'] ?? []));
        $allowKeyLoss = (bool) ($options['allow_key_loss_recovery'] ?? true);

        $signatureStatus = 'unsigned';
        $trustedSignature = false;
        if ($sig !== null) {
            $keyId = (string) ($sig['key_id'] ?? '');
            $sigVal = (string) ($sig['signature'] ?? '');
            if ($keyId !== '' && in_array($keyId, $revokedKeys, true)) {
                return [
                    'restored' => false,
                    'integrity_ok' => true,
                    'audit_chain_ok' => false,
                    'signature_status' => 'revoked',
                    'trusted_signature' => false,
                    'error' => "Signing key '{$keyId}' has been revoked.",
                ];
            }
            if ($keyId !== '' && isset($trustedKeys[$keyId])) {
                $expected = hash_hmac('sha256', $declaredDigest, $trustedKeys[$keyId]);
                if (! hash_equals($expected, $sigVal)) {
                    return [
                        'restored' => false,
                        'integrity_ok' => true,
                        'tamper_detected' => true,
                        'audit_chain_ok' => false,
                        'signature_status' => 'signature_mismatch',
                        'trusted_signature' => false,
                        'error' => 'Cryptographic signature verification failed.',
                    ];
                }
                $signatureStatus = 'verified';
                $trustedSignature = true;
            } else {
                $signatureStatus = 'key_missing';
                if (! $allowKeyLoss) {
                    return [
                        'restored' => false,
                        'integrity_ok' => true,
                        'audit_chain_ok' => false,
                        'signature_status' => 'key_missing',
                        'trusted_signature' => false,
                        'error' => "Signing key '{$keyId}' not found and key-loss recovery is disabled.",
                    ];
                }
            }
        }

        // 3. Apply state to clean environment paths / DB tables
        if (! empty($payload['policy_yaml'])) {
            $pTarget = (string) ($options['target_policy_path'] ?? storage_path('app/laraslice/restored-policy.yaml'));
            self::writeFile($pTarget, (string) $payload['policy_yaml']);
        }
        if (array_key_exists('mind_yaml', $payload) && (string) $payload['mind_yaml'] !== '') {
            $mTarget = (string) ($options['target_mind_path'] ?? base_path('porting/system.yaml'));
            self::writeFile($mTarget, (string) $payload['mind_yaml']);
        }
        $dTarget = (string) ($options['target_drafts_dir'] ?? self::draftsDir());
        if (! empty($payload['drafts']) && is_array($payload['drafts'])) {
            foreach ($payload['drafts'] as $name => $content) {
                self::writeFile(rtrim($dTarget, '/\\').'/'.basename((string) $name), (string) $content);
            }
        }
        if (array_key_exists('approvals', $payload) && is_array($payload['approvals']) && $payload['approvals'] !== []) {
            $aTarget = (string) ($options['target_approvals_path'] ?? storage_path('app/laraslice/plan-approvals.json'));
            self::writeFile($aTarget, (string) json_encode($payload['approvals'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $restoredAuditCount = 0;
        if (! empty($payload['audit_logs']) && is_array($payload['audit_logs']) && Schema::hasTable('laraslice_audit_logs')) {
            DB::table('laraslice_audit_logs')->delete();
            foreach ($payload['audit_logs'] as $row) {
                $insert = is_array($row) ? $row : (array) $row;
                DB::table('laraslice_audit_logs')->insert($insert);
                $restoredAuditCount++;
            }
        }

        // 4. Verify Audit Chain AFTER restore — tampered chain fails closed!
        $chain = AuditChain::verify();
        $auditOk = (bool) ($chain['ok'] ?? false);

        return [
            'restored' => $auditOk,
            'integrity_ok' => true,
            'tamper_detected' => ! $auditOk,
            'audit_chain_ok' => $auditOk,
            'audit_chain' => $chain,
            'restored_audit_count' => $restoredAuditCount,
            'signature_status' => $signatureStatus,
            'trusted_signature' => $trustedSignature,
            'degraded_trust' => $signatureStatus === 'key_missing' || $signatureStatus === 'unsigned',
        ];
    }

    private static function draftsDir(): string
    {
        return function_exists('storage_path')
            ? storage_path('app/laraslice/blueprint-drafts')
            : sys_get_temp_dir().'/laraslice-drafts';
    }

    /** @return array<int, mixed> */
    private static function collectApprovals(): array
    {
        $path = function_exists('storage_path')
            ? storage_path('app/laraslice/plan-approvals.json')
            : null;
        if ($path !== null && is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true);

            return is_array($data) ? $data : [];
        }

        return [];
    }

    private static function writeFile(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($path, $contents);
    }
}

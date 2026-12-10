<?php

declare(strict_types=1);

namespace LaraSlice\Core\Governance;

/**
 * Marketplace Pre-Opening Gate Evaluator (Decision D18 — Marketplace stays CLOSED).
 *
 * Evaluates a candidate third-party slice directory against mandatory security,
 * provenance, capability-declaration, static-analysis, revocation, and dry-run
 * sandboxed install checks. Never opens or exposes a remote marketplace.
 */
final class MarketplaceGate
{
    public const MARKETPLACE_STATUS = 'closed';

    /** @var array<string, string> */
    private const STATIC_PATTERNS = [
        'dangerous_exec' => '/\b(eval|exec|shell_exec|system|passthru|proc_open|popen)\s*\(/i',
        'unsafe_unserialize' => '/\bunserialize\s*\(/i',
        'network' => '/(\bHttp::|curl_exec\s*\(|new\s+\\\\?GuzzleHttp\\\\Client|\bfsockopen\s*\()/i',
        'raw_sql' => '/(\bDB::(?:raw|statement|unprepared|select)\s*\(|->(?:whereRaw|orderByRaw|selectRaw)\s*\()/i',
        'migrations' => '/\bSchema::(?:create|table|drop|dropIfExists)\s*\(/i',
        'file_writes' => '/(\bfile_put_contents\s*\(|\bFile::(?:put|append|delete)\s*\(|\bStorage::disk\([^)]+\)->(?:put|delete)\s*\()/i',
    ];

    /**
     * Evaluate a local candidate bundle directory without installing it.
     *
     * @param  array{
     *   trusted_keys?: array<string, string>,
     *   revocation_list?: array{revoked_key_ids?: list<string>, revoked_packages?: list<string>},
     *   installed_slices?: list<string>,
     *   installed_routes?: list<string>,
     *   require_signature?: bool
     * }  $context
     * @return array<string, mixed>
     */
    public static function evaluate(string $bundleDir, array $context = []): array
    {
        $issues = [];
        $gates = [
            'marketplace_closed' => true,
            'signing' => false,
            'revocation' => false,
            'capability_manifest' => false,
            'static_analysis' => false,
            'sandbox_preview' => false,
        ];

        $metaPath = rtrim($bundleDir, '/\\').'/marketplace-bundle.json';
        $manifest = is_file($metaPath) ? json_decode((string) file_get_contents($metaPath), true) : null;
        if (! is_array($manifest)) {
            return [
                'marketplace_status' => self::MARKETPLACE_STATUS,
                'allowed' => false,
                'gates' => $gates,
                'issues' => [['gate' => 'capability_manifest', 'code' => 'gate.manifest_missing', 'message' => 'Missing or invalid marketplace-bundle.json.']],
                'preview' => [],
            ];
        }

        $name = (string) ($manifest['name'] ?? basename($bundleDir));
        $version = (string) ($manifest['version'] ?? '0.0.0');
        $packageRef = $name.'@'.$version;

        // Gate 1: Cryptographic Signing & Digest Integrity
        $sig = is_array($manifest['signature'] ?? null) ? $manifest['signature'] : [];
        $keyId = (string) ($sig['key_id'] ?? '');
        $algo = (string) ($sig['algorithm'] ?? 'hmac-sha256');
        $sigVal = (string) ($sig['signature'] ?? '');
        $payloadDigest = self::computeDirectoryDigest($bundleDir, ['marketplace-bundle.json']);
        $declaredDigest = (string) ($manifest['digest_sha256'] ?? '');
        $trustedKeys = $context['trusted_keys'] ?? [];

        if ($declaredDigest === '' || ! hash_equals($payloadDigest, $declaredDigest)) {
            $issues[] = ['gate' => 'signing', 'code' => 'gate.digest_mismatch', 'message' => 'Bundle payload SHA-256 digest does not match declared digest_sha256.'];
        } elseif ($keyId === '' || $sigVal === '') {
            $issues[] = ['gate' => 'signing', 'code' => 'gate.unsigned', 'message' => 'Bundle signature (key_id + signature) is required.'];
        } elseif ($algo !== 'hmac-sha256') {
            $issues[] = ['gate' => 'signing', 'code' => 'gate.unsupported_algorithm', 'message' => "Unsupported signature algorithm '{$algo}'."];
        } elseif (! isset($trustedKeys[$keyId])) {
            $issues[] = ['gate' => 'signing', 'code' => 'gate.untrusted_key', 'message' => "Signer key '{$keyId}' is not in the trusted keyring."];
        } else {
            $expectedSig = hash_hmac('sha256', $packageRef.'|'.$payloadDigest, $trustedKeys[$keyId]);
            if (! hash_equals($expectedSig, $sigVal)) {
                $issues[] = ['gate' => 'signing', 'code' => 'gate.invalid_signature', 'message' => 'Detached cryptographic signature verification failed.'];
            } else {
                $gates['signing'] = true;
            }
        }

        // Gate 2: Revocation List
        $revocations = $context['revocation_list'] ?? self::loadDefaultRevocations();
        $revokedKeys = array_map('strval', (array) ($revocations['revoked_key_ids'] ?? []));
        $revokedPackages = array_map('strval', (array) ($revocations['revoked_packages'] ?? []));
        if (in_array($keyId, $revokedKeys, true) || in_array($packageRef, $revokedPackages, true)) {
            $issues[] = ['gate' => 'revocation', 'code' => 'gate.revoked', 'message' => "Package '{$packageRef}' or signer '{$keyId}' is revoked."];
        } else {
            $gates['revocation'] = true;
        }

        // Gate 3: Capability Manifest Completeness
        $caps = $manifest['capabilities'] ?? null;
        $requiredCaps = ['network', 'raw_sql', 'migrations', 'file_writes'];
        $capsValid = is_array($caps);
        if ($capsValid) {
            foreach ($requiredCaps as $capKey) {
                if (! array_key_exists($capKey, $caps) || ! is_bool($caps[$capKey])) {
                    $capsValid = false;
                    $issues[] = ['gate' => 'capability_manifest', 'code' => 'gate.missing_capability', 'message' => "Capability declaration '{$capKey}' must be explicitly declared as boolean."];
                }
            }
        } else {
            $issues[] = ['gate' => 'capability_manifest', 'code' => 'gate.missing_capabilities', 'message' => 'Missing required capabilities object.'];
        }
        $gates['capability_manifest'] = $capsValid;

        // Gate 4: Static Analysis vs Declared Capabilities
        $detected = [];
        $files = self::listSourceFiles($bundleDir);
        foreach ($files as $file) {
            $content = (string) file_get_contents($file);
            foreach (self::STATIC_PATTERNS as $kind => $regex) {
                if (preg_match($regex, $content)) {
                    $detected[$kind][] = str_replace(rtrim($bundleDir, '/\\').DIRECTORY_SEPARATOR, '', $file);
                }
            }
        }

        $staticOk = true;
        if (! empty($detected['dangerous_exec']) || ! empty($detected['unsafe_unserialize'])) {
            $staticOk = false;
            $issues[] = ['gate' => 'static_analysis', 'code' => 'gate.forbidden_runtime_api', 'message' => 'Forbidden dangerous execution or unserialize() detected during static scan.'];
        }
        foreach (['network', 'raw_sql', 'migrations', 'file_writes'] as $cap) {
            if (! empty($detected[$cap]) && (($caps[$cap] ?? false) !== true)) {
                $staticOk = false;
                $issues[] = ['gate' => 'static_analysis', 'code' => 'gate.undeclared_capability', 'message' => "Static analysis detected '{$cap}' usage not declared in capabilities manifest."];
            }
        }
        $gates['static_analysis'] = $staticOk;

        // Gate 5: Sandboxed Install Preview (Dry-Run Collision Check)
        $installedSlices = array_map('strtolower', (array) ($context['installed_slices'] ?? []));
        $installedRoutes = (array) ($context['installed_routes'] ?? []);
        $declaredRoutes = array_map('strval', (array) ($manifest['routes'] ?? []));
        $routeCollisions = array_values(array_intersect($declaredRoutes, $installedRoutes));
        $sliceCollision = in_array(strtolower($name), $installedSlices, true);
        $coreTouch = array_values(array_filter(
            array_map(fn ($f) => str_replace(rtrim($bundleDir, '/\\').DIRECTORY_SEPARATOR, '', $f), $files),
            fn ($rel) => str_starts_with(str_replace('\\', '/', $rel), 'src/Slices/')
        ));

        $preview = [
            'dry_run' => true,
            'package' => $packageRef,
            'files' => array_map(fn ($f) => str_replace(rtrim($bundleDir, '/\\').DIRECTORY_SEPARATOR, '', $f), $files),
            'detected_capabilities' => $detected,
            'route_collisions' => $routeCollisions,
            'slice_collision' => $sliceCollision,
            'core_path_touches' => $coreTouch,
        ];

        if ($sliceCollision || $routeCollisions !== [] || $coreTouch !== []) {
            $issues[] = ['gate' => 'sandbox_preview', 'code' => 'gate.sandbox_collision', 'message' => 'Sandboxed dry-run detected slice, route, or core-slice overwrite collision.'];
        } else {
            $gates['sandbox_preview'] = true;
        }

        return [
            'marketplace_status' => self::MARKETPLACE_STATUS,
            'allowed' => $issues === [],
            'gates' => $gates,
            'issues' => $issues,
            'preview' => $preview,
        ];
    }

    public static function computeDirectoryDigest(string $dir, array $exclude = []): string
    {
        $entries = [];
        foreach (self::listAllFiles($dir) as $path) {
            $rel = str_replace('\\', '/', str_replace(rtrim($dir, '/\\').DIRECTORY_SEPARATOR, '', $path));
            if (in_array($rel, $exclude, true)) {
                continue;
            }
            $entries[$rel] = hash_file('sha256', $path);
        }
        ksort($entries, SORT_STRING);

        return hash('sha256', (string) json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    public static function loadDefaultRevocations(): array
    {
        $path = dirname(__DIR__, 3).'/conformance/governance/revoked.json';
        if (! is_file($path)) {
            return ['revoked_key_ids' => [], 'revoked_packages' => []];
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : ['revoked_key_ids' => [], 'revoked_packages' => []];
    }

    /** @return list<string> */
    private static function listSourceFiles(string $dir): array
    {
        return array_values(array_filter(
            self::listAllFiles($dir),
            fn (string $p): bool => str_ends_with($p, '.php') || str_ends_with($p, '.blade.php')
        ));
    }

    /** @return list<string> */
    private static function listAllFiles(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $out[] = $file->getPathname();
            }
        }
        sort($out, SORT_STRING);

        return $out;
    }
}

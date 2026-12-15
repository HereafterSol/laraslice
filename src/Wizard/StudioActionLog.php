<?php

declare(strict_types=1);

namespace LaraSlice\Wizard;

/**
 * Studio action log — append-only, hash-chained (Phase 1 item 4).
 *
 * One JSON object per line in storage/app/laraslice/studio-actions.jsonl:
 * actor, action, target, before/after content hashes of the target
 * slice's manifest, timestamp. Append-only by construction
 * (FILE_APPEND + LOCK_EX); nothing in the Studio rewrites it.
 *
 * Hash chain (fix pass): every entry carries `prev_hash` — the
 * SHA-256 of the previous raw line ('GENESIS' for the first line) —
 * and `hash` — SHA-256 over prev_hash + the canonical entry core.
 * Editing, reordering or deleting any line breaks verification of
 * every later entry, so the log is tamper-evident end to end.
 * Lines written before the chain existed (no `hash` field) are
 * reported as legacy by verifyChain(): they are not failures, but
 * they still anchor the next entry through the raw-line prev_hash.
 *
 * Export for SIEM consumption: `slice:audit-export` streams the
 * log as ECS-flavoured JSON lines (see docs/AUDIT-EXPORT.md for
 * the off-box forwarding pattern).
 */
final class StudioActionLog
{
    public static function path(): string
    {
        return storage_path('app/laraslice/studio-actions.jsonl');
    }

    public static function record(string $action, ?string $target, ?string $beforeHash, ?string $afterHash, ?int $actorId = null): void
    {
        $dir = dirname(self::path());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $core = [
            'at' => gmdate('Y-m-d\TH:i:s\Z'),
            'actor' => $actorId,
            'action' => $action,
            'target' => $target,
            'before_hash' => $beforeHash,
            'after_hash' => $afterHash,
        ];
        $prevHash = self::lastLineHash();
        $entry = $core + [
            'prev_hash' => $prevHash,
            'hash' => self::entryHash($prevHash, $core),
        ];
        file_put_contents(self::path(), json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * The chain anchor for the next entry: SHA-256 of the current
     * last raw line, or 'GENESIS' when the log is empty.
     */
    private static function lastLineHash(): string
    {
        $path = self::path();
        if (! is_file($path)) {
            return 'GENESIS';
        }
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return 'GENESIS';
        }
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return 'GENESIS';
        }
        $chunk = min($size, 65536);
        fseek($fh, $size - $chunk);
        $tail = (string) stream_get_contents($fh);
        fclose($fh);
        $lines = array_values(array_filter(explode("\n", $tail), static fn (string $l): bool => trim($l) !== ''));
        if ($lines === []) {
            return 'GENESIS';
        }

        // When the file is larger than the tail window the first
        // fragment is a partial line — it is never the last line,
        // so taking the final element is always correct.
        return hash('sha256', (string) end($lines));
    }

    /** @param array<string, mixed> $core */
    private static function entryHash(string $prevHash, array $core): string
    {
        return hash('sha256', $prevHash.'|'.json_encode($core, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * All parsed entries, oldest first. Unparseable lines are
     * skipped here (verifyChain reports them).
     *
     * @return list<array<string, mixed>>
     */
    public static function entries(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }
        $out = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $out[] = $decoded;
            }
        }

        return $out;
    }

    /**
     * Recompute the chain over the raw file.
     *
     * @return array{valid: bool, entries: int, chained: int, legacy: int, broken_at: ?int, problem: ?string}
     */
    public static function verifyChain(): array
    {
        $path = self::path();
        $result = ['valid' => true, 'entries' => 0, 'chained' => 0, 'legacy' => 0, 'broken_at' => null, 'problem' => null];
        if (! is_file($path)) {
            return $result;
        }
        $lines = array_values(array_filter(
            explode("\n", (string) file_get_contents($path)),
            static fn (string $l): bool => trim($l) !== ''
        ));
        $prevRawHash = 'GENESIS';
        foreach ($lines as $i => $line) {
            $result['entries']++;
            $decoded = json_decode($line, true);
            if (! is_array($decoded)) {
                $result['valid'] = false;
                $result['broken_at'] = $i + 1;
                $result['problem'] = 'Line is not valid JSON.';
                break;
            }
            if (! isset($decoded['hash'], $decoded['prev_hash'])) {
                $result['legacy']++;
                $prevRawHash = hash('sha256', $line);

                continue;
            }
            $result['chained']++;
            $core = [
                'at' => $decoded['at'] ?? null,
                'actor' => $decoded['actor'] ?? null,
                'action' => $decoded['action'] ?? null,
                'target' => $decoded['target'] ?? null,
                'before_hash' => $decoded['before_hash'] ?? null,
                'after_hash' => $decoded['after_hash'] ?? null,
            ];
            if ($decoded['prev_hash'] !== $prevRawHash) {
                $result['valid'] = false;
                $result['broken_at'] = $i + 1;
                $result['problem'] = 'prev_hash does not match the previous line (a line was edited, reordered or removed).';
                break;
            }
            if (! hash_equals(self::entryHash((string) $decoded['prev_hash'], $core), (string) $decoded['hash'])) {
                $result['valid'] = false;
                $result['broken_at'] = $i + 1;
                $result['problem'] = 'Entry hash does not recompute (the entry content was modified).';
                break;
            }
            $prevRawHash = hash('sha256', $line);
        }

        return $result;
    }

    public static function manifestHash(?string $sliceDir): ?string
    {
        if ($sliceDir === null) {
            return null;
        }
        $file = rtrim($sliceDir, '/').'/slice.yaml';

        return is_file($file) ? (string) hash_file('sha256', $file) : null;
    }
}

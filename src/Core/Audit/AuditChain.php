<?php

namespace LaraSlice\Core\Audit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Support\SchemaCache;

/**
 * Tamper-evidence for the audit trail (B7) — a RUNTIME /
 * compliance-layer concern, explicitly NOT standard behaviour
 * (audit spec §6 non-goals; R7: append-only is not tamper-proof).
 *
 * Hash chain over LOCALLY written entries only:
 *   entry_hash = sha256(canonical(prev_hash, actor, action,
 *               entity_type, entity_id, old_values, new_values,
 *               scope, created_at))
 *   prev_hash  = entry_hash of the previous LOCAL entry
 * Imported entries (origin = import) carry NULL chain fields and
 * are never folded into the chain (BF-B14): they are evidence
 * about another system's trail, not this one.
 */
class AuditChain
{
    /**
     * Canonical hash for one entry. $fields keys: prev_hash, actor,
     * action, entity_type, entity_id, old_values, new_values,
     * scope, created_at. old/new values are arrays (or null).
     */
    public static function computeHash(array $fields): string
    {
        // v2 canonical form also binds slice, actor_id and metadata —
        // tampering with any of them breaks the chain. verify() still
        // accepts the legacy v1 form for entries written before v2.
        $canonical = [
            'v' => 2,
            'slice' => $fields['slice'] ?? null,
            'actor_id' => isset($fields['actor_id']) ? (string) $fields['actor_id'] : null,
            'metadata' => self::normalise($fields['metadata'] ?? null),
            'prev_hash' => $fields['prev_hash'] ?? null,
            'actor' => $fields['actor'] ?? null,
            'action' => $fields['action'] ?? null,
            'entity_type' => $fields['entity_type'] ?? null,
            'entity_id' => isset($fields['entity_id']) ? (string) $fields['entity_id'] : null,
            'old_values' => self::normalise($fields['old_values'] ?? null),
            'new_values' => self::normalise($fields['new_values'] ?? null),
            'scope' => $fields['scope'] ?? null,
            'created_at' => isset($fields['created_at']) ? (string) $fields['created_at'] : null,
        ];

        return hash((string) config('laraslice.auth.crypto.integrity_hash', 'sha256'), json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** Legacy v1 hash (pre-12-Dec-2026 entries), verify-only. */
    public static function computeLegacyHash(array $fields): string
    {
        $canonical = [
            'prev_hash' => $fields['prev_hash'] ?? null,
            'actor' => $fields['actor'] ?? null,
            'action' => $fields['action'] ?? null,
            'entity_type' => $fields['entity_type'] ?? null,
            'entity_id' => isset($fields['entity_id']) ? (string) $fields['entity_id'] : null,
            'old_values' => self::normalise($fields['old_values'] ?? null),
            'new_values' => self::normalise($fields['new_values'] ?? null),
            'scope' => $fields['scope'] ?? null,
            'created_at' => isset($fields['created_at']) ? (string) $fields['created_at'] : null,
        ];

        return hash((string) config('laraslice.auth.crypto.integrity_hash', 'sha256'), json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** Recursively key-sort associative arrays for a stable serialisation. */
    protected static function normalise(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as $k => $v) {
            $value[$k] = self::normalise($v);
        }

        return $value;
    }

    /** entry_hash of the most recent chained local entry, if any. */
    public static function lastLocalHash(): ?string
    {
        if (! SchemaCache::hasTable(AuditLogger::TABLE_NAME)
            || ! SchemaCache::hasColumn(AuditLogger::TABLE_NAME, 'entry_hash')) {
            return null;
        }

        $hash = DB::table(AuditLogger::TABLE_NAME)
            ->where('origin', 'local')
            ->whereNotNull('entry_hash')
            ->orderByDesc('id')
            ->value('entry_hash');

        return $hash !== null ? (string) $hash : null;
    }

    /**
     * Walk local entries in id order and check the chain.
     *
     * @return array{ok: bool, broken_entry_id: int|null, checked: int}
     */
    public static function verify(): array
    {
        if (! SchemaCache::hasTable(AuditLogger::TABLE_NAME)
            || ! SchemaCache::hasColumn(AuditLogger::TABLE_NAME, 'entry_hash')) {
            // Pre-install hosts verify "ok" (nothing to check yet), but a
            // host that declares laraslice.audit.require_chain fails closed:
            // a dropped table must never read as a clean trail.
            $required = (bool) config('laraslice.audit.require_chain', false);

            return ['ok' => ! $required, 'broken_entry_id' => null, 'checked' => 0];
        }

        // Local rows with a NULL entry_hash are tampering (or a broken
        // writer), never silently skipped.
        $rows = DB::table(AuditLogger::TABLE_NAME)
            ->where('origin', 'local')
            ->orderBy('id')
            ->get();

        $expectedPrev = null;
        $checked = 0;
        foreach ($rows as $row) {
            $checked++;
            if (($row->prev_hash ?? null) !== $expectedPrev) {
                return ['ok' => false, 'broken_entry_id' => (int) $row->id, 'checked' => $checked];
            }
            if (empty($row->entry_hash)) {
                return ['ok' => false, 'broken_entry_id' => (int) $row->id, 'checked' => $checked];
            }
            $hashFields = [
                'slice' => $row->slice ?? null,
                'actor_id' => $row->actor_id ?? null,
                'metadata' => isset($row->metadata) && is_string($row->metadata) ? json_decode($row->metadata, true) : ($row->metadata ?? null),
                'prev_hash' => $row->prev_hash ?? null,
                'actor' => $row->actor ?? null,
                'action' => $row->action ?? null,
                'entity_type' => $row->entity_type ?? null,
                'entity_id' => $row->entity_id ?? null,
                'old_values' => isset($row->old_values) && is_string($row->old_values) ? json_decode($row->old_values, true) : ($row->old_values ?? null),
                'new_values' => isset($row->new_values) && is_string($row->new_values) ? json_decode($row->new_values, true) : ($row->new_values ?? null),
                'scope' => $row->scope ?? null,
                'created_at' => isset($row->created_at) ? (string) $row->created_at : null,
            ];
            $recomputed = self::computeHash($hashFields);
            if (! hash_equals($recomputed, (string) $row->entry_hash)
                && ! hash_equals(self::computeLegacyHash($hashFields), (string) $row->entry_hash)) {
                return ['ok' => false, 'broken_entry_id' => (int) $row->id, 'checked' => $checked];
            }
            $expectedPrev = (string) $row->entry_hash;
        }

        return ['ok' => true, 'broken_entry_id' => null, 'checked' => $checked];
    }

    public static function isValid(): bool
    {
        return self::verify()['ok'];
    }
}

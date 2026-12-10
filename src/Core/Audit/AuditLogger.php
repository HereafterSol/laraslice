<?php

namespace LaraSlice\Core\Audit;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use LaraSlice\Support\SchemaCache;
use Throwable;

/**
 * Enterprise Audit Logger for Regulatory & Government Compliance.
 *
 * Captures immutable audit entries for all transactional slice actions.
 */
class AuditLogger
{
    public const TABLE_NAME = 'laraslice_audit_logs';

    /**
     * Check if a Laravel Application / Facade container is booted.
     */
    protected static function hasApp(): bool
    {
        try {
            return function_exists('app') && Facade::getFacadeApplication() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Safely check if the audit logs database table exists.
     */
    protected static function hasAuditTable(): bool
    {
        if (! self::hasApp()) {
            return false;
        }

        try {
            return class_exists(Schema::class) && SchemaCache::hasTable(self::TABLE_NAME);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Safely log an event without crashing if logger facade is not configured.
     */
    protected static function safeLog(string $level, string $message, array $context = []): void
    {
        if (! self::hasApp()) {
            return;
        }

        try {
            Log::$level($message, $context);
        } catch (Throwable) {
            // Ignore if log driver fails
        }
    }

    /**
     * Safely resolve the current authenticated user without throwing container exceptions.
     */
    protected static function resolveAuthUser(): mixed
    {
        try {
            if (function_exists('auth') && self::hasApp()) {
                // auth() returns the AuthManager, which has no
                // check() of its own — go through the guard.
                $guard = auth()->guard();
                if ($guard && method_exists($guard, 'check') && $guard->check()) {
                    return $guard->user();
                }
                // API requests authenticate on a non-default guard
                // (sanctum); the request's user resolver knows it.
                $request = self::resolveRequest();
                if ($request && method_exists($request, 'user')) {
                    $user = $request->user();
                    if ($user) {
                        return $user;
                    }
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Safely resolve the current HTTP request without throwing container exceptions.
     */
    protected static function resolveRequest(): mixed
    {
        try {
            if (function_exists('request') && self::hasApp()) {
                return request();
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Resolve the C1 canonical actor stamp for an entry (B7).
     *
     * Precedence: an explicit actor in $data (principal:<id>,
     * system:<name>, anonymous, legacy:<source>:<raw>) wins; then
     * metadata.actor (Party activation passes its actor there);
     * then an explicit actor_id becomes principal:<id>; then the
     * authenticated user becomes principal:<id>; then a named
     * system sub-actor (system_actor / system name in $data);
     * console context is system:console; a web request with no
     * resolvable actor is anonymous. Locally written entries
     * therefore never carry a NULL actor where any user/system
     * context exists (spec R2).
     */
    protected static function resolveActor(array $data, mixed $user): string
    {
        if (! empty($data['actor']) && is_string($data['actor'])) {
            return $data['actor'];
        }
        if (! empty($data['metadata']['actor']) && is_string($data['metadata']['actor'])) {
            return $data['metadata']['actor'];
        }
        if (isset($data['actor_id']) && $data['actor_id'] !== null && $data['actor_id'] !== '') {
            return 'principal:'.$data['actor_id'];
        }
        if ($user) {
            $id = $user->id ?? (method_exists($user, 'getKey') ? $user->getKey() : null);
            if ($id !== null) {
                return 'principal:'.$id;
            }
        }
        $systemName = $data['system_actor'] ?? $data['system'] ?? null;
        if (is_string($systemName) && $systemName !== '') {
            return str_starts_with($systemName, 'system:') ? $systemName : 'system:'.$systemName;
        }
        try {
            if (self::hasApp() && app()->runningInConsole()) {
                return 'system:console';
            }
        } catch (Throwable) {
            // fall through
        }
        if (self::resolveRequest() !== null) {
            return 'anonymous';
        }

        return 'system:console';
    }

    /** The C7 scope the action occurred in, where tenancy is active. */
    protected static function resolveScope(array $data): ?string
    {
        if (array_key_exists('scope', $data)) {
            return $data['scope'] !== null ? (string) $data['scope'] : null;
        }
        try {
            if (class_exists(\LaraSlice\Core\Tenancy\TenantManager::class)
                && \LaraSlice\Core\Tenancy\TenantManager::isEnabled()) {
                $tenantId = \LaraSlice\Core\Tenancy\TenantManager::getCurrentTenantId();

                return $tenantId !== null ? (string) $tenantId : null;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Record an audit trail entry.
     *
     * ATOMICITY (B7, spec R4 — replaces the old fail-safe): when
     * the audit table exists, a failed insert throws
     * AuditWriteException so the caller's transaction rolls back;
     * history has no silent gaps. When the table does not exist
     * (pre-install / CLI before install), the entry falls back to
     * the application log as before. Call sites documented as
     * never-break (TenantScope, IdentifyTenant, Access) wrap this
     * call in their own try/catch.
     *
     * @param array{
     *     slice: string,
     *     action: string,
     *     actor?: string|null,
     *     actor_id?: int|string|null,
     *     actor_type?: string|null,
     *     actor_email?: string|null,
     *     entity_type?: string|null,
     *     entity_id?: int|string|null,
     *     old_values?: array|null,
     *     new_values?: array|null,
     *     ip_address?: string|null,
     *     user_agent?: string|null,
     *     metadata?: array|null,
     *     scope?: string|null,
     *     origin?: string|null,
     *     source?: string|null,
     *     system_actor?: string|null
     * } $data
     */
    public static function record(array $data): void
    {
        // Callable before the container is booted (CLI scripts, unit tests): default to enabled
        if (self::hasApp() && app()->bound('config') && ! config('laraslice.audit.enabled', true)) {
            return;
        }

        $user = self::resolveAuthUser();
        $request = self::resolveRequest();

        $actorId = $data['actor_id'] ?? ($user ? ($user->id ?? (method_exists($user, 'getKey') ? $user->getKey() : null)) : null);
        $actorType = $data['actor_type'] ?? ($user ? get_class($user) : null);
        $actorEmail = $data['actor_email'] ?? ($user && isset($user->email) ? $user->email : null);

        $createdAt = function_exists('now') ? now() : date('Y-m-d H:i:s');
        $createdAtString = is_object($createdAt) && method_exists($createdAt, 'format')
            ? $createdAt->format('Y-m-d H:i:s')
            : (string) $createdAt;

        $payload = [
            'slice' => $data['slice'] ?? 'global',
            'action' => $data['action'] ?? 'unknown',
            'actor_id' => $actorId,
            'actor_type' => $actorType,
            'actor_email' => $actorEmail,
            'entity_type' => $data['entity_type'] ?? null,
            'entity_id' => isset($data['entity_id']) ? (string) $data['entity_id'] : null,
            'old_values' => isset($data['old_values']) ? json_encode($data['old_values']) : null,
            'new_values' => isset($data['new_values']) ? json_encode($data['new_values']) : null,
            'ip_address' => $data['ip_address'] ?? ($request && method_exists($request, 'ip') ? $request->ip() : null),
            'user_agent' => $data['user_agent'] ?? ($request && method_exists($request, 'userAgent') ? substr((string) $request->userAgent(), 0, 255) : null),
            'metadata' => isset($data['metadata']) ? json_encode($data['metadata']) : null,
            'created_at' => $createdAt,
        ];

        if (! self::hasAuditTable()) {
            self::safeLog('info', "[LaraSlice Audit] {$payload['slice']}.{$payload['action']}", $payload);

            return;
        }

        // B7 additive columns — included only where the schema has
        // them, so a host that has not run the new migration yet
        // keeps writing the legacy shape instead of erroring.
        $table = self::TABLE_NAME;
        if (SchemaCache::hasColumn($table, 'actor')) {
            $payload['actor'] = self::resolveActor($data, $user);
        }
        if (SchemaCache::hasColumn($table, 'scope')) {
            $payload['scope'] = self::resolveScope($data);
        }
        $origin = $data['origin'] ?? 'local';
        if (SchemaCache::hasColumn($table, 'origin')) {
            $payload['origin'] = $origin;
        }
        if (SchemaCache::hasColumn($table, 'source')) {
            $payload['source'] = $data['source'] ?? null;
        }
        $insertWithChain = function () use (&$payload, $data, $user, $origin, $table, $createdAtString): void {
            // Hash chain (runtime layer): local entries only; imported
            // entries carry NULL chain fields and are never folded in.
            if ($origin === 'local' && SchemaCache::hasColumn($table, 'entry_hash')) {
                $prevHash = AuditChain::lastLocalHash();
                $payload['prev_hash'] = $prevHash;
                $payload['entry_hash'] = AuditChain::computeHash([
                    'prev_hash' => $prevHash,
                    'actor' => $payload['actor'] ?? self::resolveActor($data, $user),
                    'action' => $payload['action'],
                    'entity_type' => $payload['entity_type'],
                    'entity_id' => $payload['entity_id'],
                    'old_values' => $data['old_values'] ?? null,
                    'new_values' => $data['new_values'] ?? null,
                    'scope' => $payload['scope'] ?? null,
                    'created_at' => $createdAtString,
                ]);
            }

            DB::table(self::TABLE_NAME)->insert($payload);
        };

        try {
            // D19 Multi-Node Concurrency Guard: serialize local hash-chain appends across
            // stateless web/worker nodes via shared Cache lock + DB transaction.
            $locked = false;
            if ($origin === 'local' && self::hasApp() && app()->bound('cache')) {
                try {
                    Cache::lock('laraslice:audit:chain', 10)->block(5, function () use ($insertWithChain): void {
                        DB::transaction($insertWithChain);
                    });
                    $locked = true;
                } catch (Throwable $lockErr) {
                    if ($lockErr instanceof AuditWriteException) {
                        throw $lockErr;
                    }
                    // If lock backend itself is unavailable/throws query error, only fall through when not a write failure
                    if (! str_contains(strtolower($lockErr->getMessage()), 'lock')) {
                        throw $lockErr;
                    }
                }
            }
            if (! $locked) {
                if (self::hasApp() && app()->bound('db')) {
                    DB::transaction($insertWithChain);
                } else {
                    $insertWithChain();
                }
            }
        } catch (Throwable $e) {
            // R4: no silent gap — the failure surfaces and the
            // caller's transaction rolls back with the action.
            self::safeLog('warning', '[LaraSlice Audit Failure] '.$e->getMessage(), ['payload' => $payload]);
            throw AuditWriteException::fromThrowable($e, $payload);
        }
    }

    /**
     * Query audit entries for a specific slice.
     */
    public static function forSlice(string $slice, int $limit = 50): Collection
    {
        if (! self::hasAuditTable()) {
            return collect();
        }

        try {
            return DB::table(self::TABLE_NAME)
                ->where('slice', $slice)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(fn ($row) => self::formatRow($row));
        } catch (Throwable $e) {
            self::safeLog('warning', '[LaraSlice Audit Query Failure] '.$e->getMessage());

            return collect();
        }
    }

    /**
     * Query audit entries for a specific entity.
     */
    public static function forEntity(string $entityType, int|string $entityId, int $limit = 50): Collection
    {
        if (! self::hasAuditTable()) {
            return collect();
        }

        try {
            return DB::table(self::TABLE_NAME)
                ->where('entity_type', $entityType)
                ->where('entity_id', (string) $entityId)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(fn ($row) => self::formatRow($row));
        } catch (Throwable $e) {
            self::safeLog('warning', '[LaraSlice Audit Query Failure] '.$e->getMessage());

            return collect();
        }
    }

    /**
     * Query recent system-wide audit entries.
     */
    public static function recent(int $limit = 50): Collection
    {
        if (! self::hasAuditTable()) {
            return collect();
        }

        try {
            return DB::table(self::TABLE_NAME)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->map(fn ($row) => self::formatRow($row));
        } catch (Throwable $e) {
            self::safeLog('warning', '[LaraSlice Audit Query Failure] '.$e->getMessage());

            return collect();
        }
    }

    /**
     * Decode json columns into arrays for easy consumption.
     */
    protected static function formatRow(object $row): object
    {
        $cloned = clone $row;
        if (isset($cloned->old_values) && is_string($cloned->old_values)) {
            $cloned->old_values = json_decode($cloned->old_values, true);
        }
        if (isset($cloned->new_values) && is_string($cloned->new_values)) {
            $cloned->new_values = json_decode($cloned->new_values, true);
        }
        if (isset($cloned->metadata) && is_string($cloned->metadata)) {
            $cloned->metadata = json_decode($cloned->metadata, true);
        }

        return $cloned;
    }
}

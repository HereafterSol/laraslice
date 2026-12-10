<?php

namespace LaraSlice\Slices\Party\Services;

use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Slices\Party\Models\PartyPrincipal;
// KNOWN-DEFERRED boundary coupling (owner hybrid decision,
// 10 Dec 2026): Party→Users imports stay until the identity
// decision at INSANIFI start. See SliceBoundaryTest deferrals.
use LaraSlice\Slices\Users\Models\User;
use LaraSlice\Support\SettingsStore;

/**
 * Activation protocol (spec §6): additive inert ship → DECLARED,
 * audited activation → idempotent, resumable backfill by the
 * system actor. Deactivation never deletes party data — rows stay,
 * the gate closes, Users behaviour returns to Mode A.
 */
class PartyActivationService
{
    public const SYSTEM_ACTOR = 'system:activation';

    public const CURSOR_KEY = 'party.backfill.last_user_id';

    /**
     * Declare activation: flip the gate, audit it, then backfill.
     * Safe to re-run — backfill resumes from its cursor.
     *
     * @return array{backfilled:int, cursor:int}
     */
    public static function activate(string $actor = self::SYSTEM_ACTOR, int $chunk = 200): array
    {
        PartyGate::setEnabled(true);
        AuditLogger::record([
            'slice' => 'party',
            'action' => 'party.activated',
            'entity_type' => 'party',
            'metadata' => ['actor' => $actor],
        ]);

        return self::backfill($chunk);
    }

    /** Close the gate. Data is never deleted by deactivation. */
    public static function deactivate(string $actor = self::SYSTEM_ACTOR): void
    {
        PartyGate::setEnabled(false);
        AuditLogger::record([
            'slice' => 'party',
            'action' => 'party.deactivated',
            'entity_type' => 'party',
            'metadata' => ['actor' => $actor],
        ]);
    }

    /**
     * Create a Person party + link for every principal that lacks
     * one. Idempotent (existing links are skipped) and resumable
     * (progress cursor persisted in settings after each chunk).
     *
     * @return array{backfilled:int, cursor:int}
     */
    public static function backfill(int $chunk = 200): array
    {
        $cursor = (int) (SettingsStore::get(self::CURSOR_KEY, 0) ?? 0);
        $created = 0;

        while (true) {
            $users = User::where('id', '>', $cursor)->orderBy('id')->limit($chunk)->get();
            if ($users->isEmpty()) {
                break;
            }
            foreach ($users as $user) {
                if (! PartyPrincipal::where('principal_id', $user->id)->exists()) {
                    PartyService::createParty([
                        'type' => 'person',
                        'name' => $user->name,
                        'principalId' => $user->id,
                    ], self::SYSTEM_ACTOR);
                    $created++;
                }
                $cursor = (int) $user->id;
            }
            SettingsStore::set(self::CURSOR_KEY, (string) $cursor, 'party', false, 'Party backfill resume cursor');
        }

        return ['backfilled' => $created, 'cursor' => $cursor];
    }
}

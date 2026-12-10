<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

/**
 * Explicit Plan / Apply state machine (C11 / P-AI-CONSUMER v0.1 DRAFT).
 *
 * Enforces legal transitions from planning through two-step hash-bound confirmation
 * into execution, blocking illegal jumps and expired or mismatched confirmations.
 */
final class PlanStateMachine
{
    public const STATE_DRAFT = 'draft';

    public const STATE_PLANNED = 'planned';

    public const STATE_PENDING_CONFIRMATION = 'pending_confirmation';

    public const STATE_CONFIRMED = 'confirmed';

    public const STATE_APPLYING = 'applying';

    public const STATE_APPLIED = 'applied';

    public const STATE_FAILED = 'failed';

    public const STATE_EXPIRED = 'expired';

    public const STATE_REJECTED = 'rejected';

    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        self::STATE_DRAFT => [self::STATE_PLANNED],
        self::STATE_PLANNED => [self::STATE_PENDING_CONFIRMATION, self::STATE_REJECTED],
        self::STATE_PENDING_CONFIRMATION => [self::STATE_CONFIRMED, self::STATE_EXPIRED, self::STATE_REJECTED],
        self::STATE_CONFIRMED => [self::STATE_APPLYING, self::STATE_EXPIRED, self::STATE_REJECTED],
        self::STATE_APPLYING => [self::STATE_APPLIED, self::STATE_FAILED],
        self::STATE_APPLIED => [],
        self::STATE_FAILED => [],
        self::STATE_EXPIRED => [],
        self::STATE_REJECTED => [],
    ];

    /** @var list<string> */
    public const TERMINAL_STATES = [
        self::STATE_APPLIED,
        self::STATE_FAILED,
        self::STATE_EXPIRED,
        self::STATE_REJECTED,
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Advance a proposal record safely, validating TTL and plan_hash binding when confirming or applying.
     *
     * @param  array<string, mixed>  $record
     * @return array{ok: bool, state?: string, error?: array<string, mixed>, record?: array<string, mixed>}
     */
    public static function transition(array $record, string $targetState, ?string $suppliedPlanHash = null, ?int $now = null): array
    {
        $now ??= time();
        $current = (string) ($record['state'] ?? self::STATE_DRAFT);

        if (isset($record['expires_at']) && (int) $record['expires_at'] < $now && in_array($current, [self::STATE_PENDING_CONFIRMATION, self::STATE_CONFIRMED], true)) {
            return [
                'ok' => false,
                'state' => self::STATE_EXPIRED,
                'error' => CanonicalErrors::payload('E_CONFIRMATION_EXPIRED'),
            ];
        }

        if (! self::canTransition($current, $targetState)) {
            return [
                'ok' => false,
                'error' => CanonicalErrors::payload('E_VALIDATION_FAILED', "Illegal plan/apply transition from '{$current}' to '{$targetState}'."),
            ];
        }

        if (in_array($targetState, [self::STATE_CONFIRMED, self::STATE_APPLYING], true)) {
            $recordedHash = (string) ($record['plan_hash'] ?? '');
            if ($recordedHash === '' || $suppliedPlanHash === null || ! hash_equals($recordedHash, $suppliedPlanHash)) {
                return [
                    'ok' => false,
                    'error' => CanonicalErrors::payload('E_CONFIRMATION_MISMATCH'),
                ];
            }
        }

        $next = $record;
        $next['state'] = $targetState;
        $next['updated_at'] = $now;

        return [
            'ok' => true,
            'state' => $targetState,
            'record' => $next,
        ];
    }

    /** Export state-machine definition for agent-surface.json. */
    public static function specification(): array
    {
        $transitions = [];
        foreach (self::TRANSITIONS as $from => $targets) {
            foreach ($targets as $to) {
                $transitions[] = [
                    'from' => $from,
                    'to' => $to,
                    'trigger' => match ($from.'->'.$to) {
                        'draft->planned' => 'plan',
                        'planned->pending_confirmation' => 'propose',
                        'pending_confirmation->confirmed', 'confirmed->applying' => 'confirm_with_plan_hash',
                        'applying->applied' => 'complete',
                        'applying->failed' => 'fail',
                        default => $to,
                    },
                ];
            }
        }

        return [
            'initial_state' => self::STATE_DRAFT,
            'states' => array_keys(self::TRANSITIONS),
            'transitions' => $transitions,
        ];
    }
}

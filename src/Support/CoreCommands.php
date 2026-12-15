<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * The core CLI surface (WS3, Phase 2): the ~12 commands an
 * agent or operator needs for the whole declaration loop —
 * init → validate → draft → diff → plan → apply → emit →
 * sync → verify → eject-check → rollback → index.
 *
 * Every other command stays available (nothing is removed or
 * renamed — existing installs keep working), but these twelve
 * are the supported core: each one accepts `--json` (alias of
 * `--format=json` where that already existed) and emits exactly
 * one JSON object on stdout in JSON mode.
 *
 * Honest gaps: `slice:deploy` exists since Round 2 WS4 but
 * is local-target only (preflight/snapshot/switch/drill/
 * rollback; server rollout is host work, Left), so it is not
 * promoted into the core twelve yet. There is still no true
 * `eject` command (`slice:portability` audits whether
 * declarations could eject cleanly; the eject itself is
 * Left, tracked in the programme debt register).
 *
 * --json census (Round 2 WS4): core 12 native + Tier-A
 * non-core native payloads + Tier-B envelope commands; the
 * named exceptions are laraslice:mcp (stdio protocol),
 * slice:wizard + slice:port (interactive), and
 * slice:audit-export (JSON-lines SIEM stream). The live
 * denominator is asserted in CliJsonExpansionTest.
 */
final class CoreCommands
{
    /** @var array<string, array{command: string, purpose: string}> role => command */
    public const CORE = [
        'init' => ['command' => 'slice:install', 'purpose' => 'Install LaraSlice into a host app (config, starter, migrations, super admin).'],
        'validate' => ['command' => 'slice:blueprint:validate', 'purpose' => 'Validate a slice blueprint declaration (whole or a sub-part).'],
        'draft' => ['command' => 'slice:plan:draft', 'purpose' => 'Draft Mind/Body declarations from discovered slices (never overwrites).'],
        'diff' => ['command' => 'slice:diff', 'purpose' => 'Unified declaration diff for one slice. Writes nothing.'],
        'plan' => ['command' => 'slice:blueprint:plan', 'purpose' => 'Deterministic file + schema plan with a SHA-256 plan_hash. Read-only.'],
        'apply' => ['command' => 'slice:blueprint:apply', 'purpose' => 'Apply a reviewed plan; requires the exact --plan-hash from plan.'],
        'emit' => ['command' => 'slice:make', 'purpose' => 'Emit/scaffold slice code from a name + fields.'],
        'sync' => ['command' => 'slice:sync', 'purpose' => 'Synchronize slice schemas, history and migrations (CI/GitOps step).'],
        'verify' => ['command' => 'slice:verify', 'purpose' => 'Standard verification gate: manifests, drift, routes, audit chain, policy.'],
        'eject-check' => ['command' => 'slice:portability', 'purpose' => 'Audit declarations for runtime leakage that would break eject/porting. (Eject itself: not yet a command.)'],
        'rollback' => ['command' => 'slice:rollback', 'purpose' => 'Undo the last journalled blueprint apply (files only; migrated applies refuse).'],
        'index' => ['command' => 'slice:index', 'purpose' => 'Machine-readable index of every command (agents discover, never guess).'],
    ];

    /** @return list<string> */
    public static function names(): array
    {
        return array_values(array_map(static fn (array $row): string => $row['command'], self::CORE));
    }
}

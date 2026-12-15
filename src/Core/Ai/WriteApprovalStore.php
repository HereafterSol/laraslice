<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

use Illuminate\Support\Str;

/**
 * Out-of-band write approvals (Decision 13 closure, Phase 1 item 8).
 *
 * The MCP two-phase flow used to hand the proposing agent a signed
 * token and let the same agent present it back — on the user-less
 * stdio channel that made the flow self-confirmable (Phase 0 §F1f).
 * This store replaces the token with a server-side proposal record:
 *
 *   PROPOSE   the agent's call creates a proposal (tool + exact
 *             args + args hash + proposer principal) and receives
 *             only its ID. No token, nothing approvable, ever
 *             enters the agent's context.
 *   APPROVE   a DIFFERENT principal approves out of band: a human
 *             in the Studio (Operate → Approvals, `studio.approve`)
 *             or a human at a terminal (`slice:approve <id>`).
 *             Approver principals are `user:<id>` or `cli:<os-user>`;
 *             `agent:*` principals can never approve, and nobody
 *             can approve their own proposal.
 *   EXECUTE   the agent repeats the call with the proposal ID.
 *             The server verifies the approval artifact, the exact
 *             args hash, the environment and the expiry, then
 *             claims the proposal atomically (status flip under an
 *             exclusive file lock) so it executes at most once.
 *             The execution outcome is recorded on the proposal;
 *             a retried confirm with the same ID returns the
 *             recorded outcome instead of executing twice
 *             (idempotency pairing — the Phase 0 item 17 remainder).
 *
 * Storage is a single JSON document at
 * storage/app/laraslice/write-proposals.json, mutated only under
 * flock — proposals are rare, human-paced events, so a file store
 * is the honest scale. Residual limits are documented in
 * docs/WRITE-APPROVALS.md.
 */
final class WriteApprovalStore
{
    public function path(): string
    {
        return storage_path('app/laraslice/write-proposals.json');
    }

    private function lockPath(): string
    {
        return $this->path().'.lock';
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed> the created proposal
     */
    public function create(string $tool, array $args, string $proposer, bool $destructive, int $ttlSeconds): array
    {
        $now = time();
        $proposal = [
            'id' => (string) Str::uuid(),
            'surface' => WriteConfirmer::SURFACE_MCP,
            'tool' => $tool,
            'arguments' => $args,
            'args_hash' => WriteConfirmer::argsHash($args),
            'destructive' => $destructive,
            'proposer' => $proposer,
            'env' => app()->environment(),
            'status' => 'pending',
            'created_at' => $now,
            'expires_at' => $now + max(0, $ttlSeconds),
            'approver' => null,
            'approved_at' => null,
            'outcome' => null,
        ];
        $this->mutate(static function (array $store) use ($proposal): array {
            $store['proposals'][] = $proposal;

            return $store;
        });

        return $proposal;
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        foreach ($this->read()['proposals'] as $proposal) {
            if (($proposal['id'] ?? null) === $id) {
                return $proposal;
            }
        }

        return null;
    }

    /**
     * Pending (unexpired) proposals, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function pending(): array
    {
        $now = time();

        return array_values(array_filter(
            $this->read()['proposals'],
            static fn (array $p): bool => ($p['status'] ?? null) === 'pending' && (int) ($p['expires_at'] ?? 0) > $now
        ));
    }

    /**
     * Record an out-of-band decision. Refusals are returned as a
     * problem string; success returns null.
     */
    public function decide(string $id, string $approver, bool $approve): ?string
    {
        if (str_starts_with($approver, 'agent:')) {
            return 'Agent principals can never approve a write proposal.';
        }
        $problem = null;
        $this->mutate(function (array $store) use ($id, $approver, $approve, &$problem): array {
            foreach ($store['proposals'] as $i => $proposal) {
                if (($proposal['id'] ?? null) !== $id) {
                    continue;
                }
                if (($proposal['status'] ?? null) !== 'pending') {
                    $problem = 'This proposal is no longer pending (status: '.($proposal['status'] ?? 'unknown').').';

                    return $store;
                }
                if (time() >= (int) ($proposal['expires_at'] ?? 0)) {
                    $store['proposals'][$i]['status'] = 'expired';
                    $problem = 'This proposal has expired — approvals are always current decisions.';

                    return $store;
                }
                if (($proposal['proposer'] ?? null) === $approver) {
                    $problem = 'The proposer cannot approve their own proposal (separation of duties).';

                    return $store;
                }
                $store['proposals'][$i]['status'] = $approve ? 'approved' : 'rejected';
                $store['proposals'][$i]['approver'] = $approver;
                $store['proposals'][$i]['approved_at'] = time();

                return $store;
            }
            $problem = 'No proposal with that id exists.';

            return $store;
        });

        return $problem;
    }

    /**
     * Atomically claim an approved proposal for execution.
     * Returns the proposal when the caller may execute; otherwise
     * a problem string. A proposal already executed returns the
     * recorded outcome under the 'already' key instead.
     *
     * @param  array<string, mixed>  $args  the execute call's exact arguments
     * @return array{ok: bool, proposal?: array<string, mixed>, already?: array<string, mixed>, problem?: string}
     */
    public function claimForExecution(string $id, string $tool, array $args, string $proposer): array
    {
        $verdict = ['ok' => false];
        $this->mutate(function (array $store) use ($id, $tool, $args, $proposer, &$verdict): array {
            foreach ($store['proposals'] as $i => $proposal) {
                if (($proposal['id'] ?? null) !== $id) {
                    continue;
                }
                if (($proposal['tool'] ?? null) !== $tool) {
                    $verdict['problem'] = 'This proposal was created for a different tool.';

                    return $store;
                }
                if (($proposal['proposer'] ?? null) !== $proposer) {
                    $verdict['problem'] = 'This proposal belongs to a different proposer.';

                    return $store;
                }
                if (($proposal['env'] ?? null) !== app()->environment()) {
                    $verdict['problem'] = 'This proposal was created in a different environment.';

                    return $store;
                }
                if (! hash_equals((string) ($proposal['args_hash'] ?? ''), WriteConfirmer::argsHash($args))) {
                    $verdict['problem'] = 'The arguments differ from the approved proposal.';

                    return $store;
                }
                $status = (string) ($proposal['status'] ?? '');
                if ($status === 'executed' || $status === 'execution_failed') {
                    // Idempotent replay: report the recorded
                    // outcome, never execute a second time.
                    $verdict['already'] = $proposal;

                    return $store;
                }
                if ($status === 'pending') {
                    $verdict['problem'] = 'This proposal has not been approved yet. Approval happens out of band (Studio → Operate → Approvals, or `php artisan slice:approve '.$id.'`).';

                    return $store;
                }
                if ($status === 'rejected') {
                    $verdict['problem'] = 'This proposal was rejected by '.($proposal['approver'] ?? 'an approver').'.';

                    return $store;
                }
                if ($status !== 'approved') {
                    $verdict['problem'] = 'This proposal is not executable (status: '.$status.').';

                    return $store;
                }
                if (time() >= (int) ($proposal['expires_at'] ?? 0)) {
                    $store['proposals'][$i]['status'] = 'expired';
                    $verdict['problem'] = 'This proposal has expired.';

                    return $store;
                }
                $store['proposals'][$i]['status'] = 'executing';
                $verdict = ['ok' => true, 'proposal' => $store['proposals'][$i]];

                return $store;
            }
            $verdict['problem'] = 'No proposal with that id exists. It may have been proposed in a different project or environment.';

            return $store;
        });

        return $verdict;
    }

    /** Record the outcome of a claimed execution. */
    public function completeExecution(string $id, bool $success, ?string $note = null): void
    {
        $this->mutate(static function (array $store) use ($id, $success, $note): array {
            foreach ($store['proposals'] as $i => $proposal) {
                if (($proposal['id'] ?? null) === $id && ($proposal['status'] ?? null) === 'executing') {
                    $store['proposals'][$i]['status'] = $success ? 'executed' : 'execution_failed';
                    $store['proposals'][$i]['outcome'] = ['success' => $success, 'note' => $note, 'at' => time()];
                }
            }

            return $store;
        });
    }

    /** @return array{proposals: list<array<string, mixed>>} */
    private function read(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return ['proposals' => []];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || ! is_array($decoded['proposals'] ?? null)) {
            throw new \RuntimeException("Write-proposal store is corrupt: {$path} — repair or remove it; refusing to silently drop approval history.");
        }

        return ['proposals' => array_values($decoded['proposals'])];
    }

    /**
     * Run a mutation under an exclusive lock and persist it.
     *
     * @param  callable(array{proposals: list<array<string, mixed>>}): array{proposals: list<array<string, mixed>>}  $fn
     */
    private function mutate(callable $fn): void
    {
        $dir = dirname($this->path());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $lock = fopen($this->lockPath(), 'cb');
        if ($lock === false) {
            throw new \RuntimeException('Could not open the write-proposal lock file.');
        }
        try {
            flock($lock, LOCK_EX);
            $store = $fn($this->read());
            $tmp = $this->path().'.tmp';
            file_put_contents($tmp, json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            rename($tmp, $this->path());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

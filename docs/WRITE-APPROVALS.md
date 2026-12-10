# Agent write approvals (Decision 13)

AI-initiated writes through MCP are two-phase, and the approval
half happens **out of band**:

1. **Propose** — an agent calls a write tool without a
   `proposal_id`. The server records a proposal
   (`WriteApprovalStore`: tool, exact arguments + args hash,
   proposer principal, environment, expiry) and returns only the
   proposal ID and a renderable spec. Nothing executes, and
   nothing in the response can be used to approve anything.
2. **Approve** — a *different* principal approves:
   - Studio → **Operate → Approvals** (requires `studio.approve`), or
   - `php artisan slice:approvals` to list, `php artisan slice:approve <id>`
     (add `--reject` to reject) at a terminal.
   Approver principals are `user:<id>` or `cli:<os-user>`.
   `agent:*` principals can never approve, and the store refuses
   self-approval, so proposer ≠ approver is enforced server-side
   (Decision 16), with step-up handled by the Studio's existing
   privileged-session/MFA stack.
3. **Execute** — the agent repeats the call with the same
   arguments plus `proposal_id`. The server verifies the approval
   artifact, the exact args hash, the environment and the expiry,
   then claims the proposal atomically (status flip under an
   exclusive file lock) so it executes at most once. The outcome
   is recorded on the proposal; a retried confirm returns the
   recorded outcome (`status: "already_executed"`) instead of
   executing twice.

Proposals expire after `laraslice.ai.confirmation.ttl_seconds`
(default 300 s) — an approval is always a current decision.
Project freeze (`StudioPermissions::frozen()`) and the production
gate still refuse writes before the approval gate is consulted.

## Residual limits (honest)

- The store is a JSON file mutated under `flock`. That is the
  right scale for human-paced approvals on a single host; a
  multi-host Studio deployment would need the store behind a
  shared database — the interface (`WriteApprovalStore`) is the
  seam.
- A shell-capable agent on the same OS account as the developer
  could in principle run `slice:approve` itself. The boundary
  here is principal separation inside the tool's own channels
  (the agent's MCP context holds nothing approvable); defending
  against a same-account shell process is an OS/IdP concern,
  documented in the Studio Security Baseline.
- The Explorer seat (a signed-in human's own browser) keeps its
  signed-token confirmation: proposer and approver there are the
  same human in the same session by design, and no agent is
  involved.

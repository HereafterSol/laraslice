<?php

declare(strict_types=1);

namespace LaraSlice\Core\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use LaraSlice\Core\Metadata\MetadataIssues;

/**
 * Two-phase confirmation for initiated writes — two different
 * mechanisms for two different seats:
 *
 * MCP (agents) — Decision 13, closed in the fix pass:
 *   PROPOSE   the agent's call records a server-side proposal
 *             (WriteApprovalStore) and returns only its ID —
 *             no token ever enters the agent's context.
 *   APPROVE   a different principal approves OUT OF BAND
 *             (Studio UI or `slice:approve` CLI); agents can
 *             never approve, and nobody approves their own
 *             proposal (Decision 16).
 *   EXECUTE   the agent repeats the call with the proposal ID;
 *             the store verifies approval + exact args + env +
 *             expiry and claims the proposal atomically, so it
 *             executes at most once; the outcome is recorded
 *             and replayed idempotently on a retried confirm.
 *
 * Explorer (a signed-in human's own browser) — unchanged:
 *   The token is a compact HMAC-SHA256-signed claim set
 *   (header.payload.signature, base64url): it binds the
 *   surface, the operation, a SHA-256 hash of the canonicalised
 *   exact arguments, and the proposing user. TTL is server-side
 *   configuration (`laraslice.ai.confirmation.ttl_seconds`,
 *   default 300), never a model choice. A verified token's jti
 *   is consumed into the cache (atomic add) immediately before
 *   execution, so a token executes at most once.
 *
 * Every rejection is the ladder's per-issue envelope
 * (MetadataIssues): which field, what the problem is, what
 * was expected — the caller can correct and retry.
 */
final class WriteConfirmer
{
    public const SURFACE_MCP = 'mcp';

    public const SURFACE_EXPLORER = 'explorer';

    public function ttlSeconds(): int
    {
        $ttl = config('laraslice.ai.confirmation.ttl_seconds');

        // Existing installs: a published config predating
        // Phase C has no confirmation section (Laravel merges
        // config shallowly) — fall back to the shipped default
        // rather than to no expiry.
        return is_numeric($ttl) ? max(0, (int) $ttl) : 300;
    }

    /**
     * Phase 1 for an MCP write tool: record a server-side
     * proposal (nothing executed, NOTHING approvable returned).
     * The payload carries the proposal ID, a human-readable
     * summary, the ApprovalSpec for rendering the confirmation,
     * and the instruction that teaches the protocol.
     *
     * @param  array<string, mixed>  $args  the tool arguments, WITHOUT any proposal_id
     * @return array<string, mixed>
     */
    public function proposeMcp(string $tool, array $args, string $proposer, bool $destructive): array
    {
        $ttl = $this->ttlSeconds();
        $expiresAt = time() + $ttl;

        $spec = ApprovalSpec::forMcpTool($tool, $args, $destructive, $expiresAt, $ttl);
        $specIssues = ApprovalSpec::validate($spec);
        if ($specIssues !== []) {
            // Fail closed: never record a proposal behind a spec
            // no renderer could present faithfully.
            return ['success' => false, 'issues' => $specIssues];
        }

        $proposal = $this->approvals()->create($tool, $args, $proposer, $destructive, $ttl);

        $pairs = [];
        foreach ($args as $name => $value) {
            $pairs[] = $name.'='.ApprovalSpec::displayValue($value);
        }
        $summary = $tool.'('.implode(', ', $pairs).')';

        return [
            'success' => false,
            'status' => 'requires_confirmation',
            'message' => 'Not executed: this write requires out-of-band approval by a different principal first.',
            'summary' => $summary,
            'instruction' => 'Show this proposal (the spec) to the user. A human approver — never you, '
                .'and never the proposer — must approve it OUT OF BAND: in the Studio under '
                .'Operate → Approvals, or with `php artisan slice:approve '.$proposal['id'].'`. '
                .'Only after that approval, call '.$tool.' again with exactly the same arguments plus '
                .'"proposal_id" set to "'.$proposal['id'].'". The proposal expires in '.$ttl.' seconds, '
                .'is bound to these exact arguments and this environment, and executes at most once. '
                .'There is no confirmation token and no way for you to approve it yourself.',
            'proposal' => [
                'id' => $proposal['id'],
                'tool' => $tool,
                'arguments' => $args,
                'proposer' => $proposer,
                'expires_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $proposal['expires_at']),
                'ttl_seconds' => $ttl,
            ],
            'spec' => $spec,
        ];
    }

    /**
     * Phase 3 for MCP: verify a proposal_id presented by the
     * proposing agent. Returns ok=true with the claimed proposal
     * when execution may proceed; ok=false + 'already' when the
     * proposal already executed (the caller replays the recorded
     * outcome); otherwise a per-issue rejection.
     *
     * @param  array<string, mixed>  $args  the tool arguments, WITHOUT any proposal_id
     * @return array{ok: bool, proposal?: array<string, mixed>, already?: array<string, mixed>, result?: array<string, mixed>}
     */
    public function verifyMcpProposal(string $proposalId, string $tool, array $args, string $proposer): array
    {
        $verdict = $this->approvals()->claimForExecution($proposalId, $tool, $args, $proposer);
        if (($verdict['ok'] ?? false) === true) {
            return ['ok' => true, 'proposal' => $verdict['proposal']];
        }
        if (isset($verdict['already'])) {
            return ['ok' => false, 'already' => $verdict['already']];
        }

        return $this->fail('proposal_id', (string) ($verdict['problem'] ?? 'The proposal cannot be executed.'), 'A proposal approved out of band by a different principal, repeated with exactly the proposed arguments.');
    }

    /** Record the outcome of an MCP execution claimed above. */
    public function completeMcpExecution(string $proposalId, bool $success, ?string $note = null): void
    {
        $this->approvals()->completeExecution($proposalId, $success, $note);
    }

    public function approvals(): WriteApprovalStore
    {
        return app(WriteApprovalStore::class);
    }

    /**
     * Phase 1 for an Explorer write operation: issue the token
     * binding the presented operation + arguments. The
     * controller builds (and validates) the ApprovalSpec.
     *
     * @param  array{slice: string, operation: string, method: string, uri: string, kind: string}  $operation
     * @param  array<string, mixed>  $args
     * @return array{token: string, expires_at: int, ttl_seconds: int}
     */
    public function issueExplorerToken(array $operation, array $args, ?int $userId): array
    {
        $ttl = $this->ttlSeconds();
        $expiresAt = time() + $ttl;

        $token = $this->issue([
            'surface' => self::SURFACE_EXPLORER,
            'slice' => $operation['slice'],
            'operation' => $operation['operation'],
            'method' => $operation['method'],
            'uri' => $operation['uri'],
            'kind' => $operation['kind'],
            'args_hash' => self::argsHash($args),
        ], $userId, $expiresAt);

        return ['token' => $token, 'expires_at' => $expiresAt, 'ttl_seconds' => $ttl];
    }

    /**
     * Phase 3 for the Explorer: verify a presented token
     * against the operation + arguments + user of THIS call.
     * Method/kind are re-derived from the slice's schema by
     * the controller (application-side facts, never taken from
     * the request), and are compared against the claims too.
     *
     * @param  array{slice: string, operation: string, uri: string}  $presented
     * @param  array{method: string, kind: string}  $derived
     * @param  array<string, mixed>  $args
     * @return array{ok: bool, result?: array<string, mixed>}
     */
    public function verifyExplorer(string $token, array $presented, array $derived, array $args, ?int $userId): array
    {
        $claims = $this->authenticatedClaims($token);
        if (($claims['ok'] ?? true) === false) {
            return $claims;
        }

        if (($claims['surface'] ?? null) !== self::SURFACE_EXPLORER) {
            return $this->fail('confirmation_token', 'This confirmation token was not issued for the Explorer surface.', 'A token from an Explorer write proposal on this page.');
        }
        foreach (['slice' => 'slice', 'operation' => 'operation', 'uri' => 'uri'] as $claim => $field) {
            if (($claims[$claim] ?? null) !== ($presented[$claim] ?? null)) {
                return $this->fail($field, "This confirmation token was issued for a different {$claim} ('".(string) ($claims[$claim] ?? '')."').", 'Approve the proposal exactly as presented, or start a new proposal for this operation.');
            }
        }
        if (($claims['method'] ?? null) !== $derived['method'] || ($claims['kind'] ?? null) !== $derived['kind']) {
            return $this->fail('operation', 'The operation behind this token no longer matches the slice schema.', 'Start a new proposal — the schema changed since this token was issued.');
        }

        return $this->verifyBinding($claims, $args, $userId);
    }

    /**
     * The checks both surfaces share once the token is
     * authenticated and the operation binding holds: user,
     * expiry, exact arguments, single-use consumption (in
     * that order — a token is consumed only when everything
     * else passed, immediately before execution).
     *
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $args
     * @return array{ok: bool, result?: array<string, mixed>}
     */
    private function verifyBinding(array $claims, array $args, ?int $userId): array
    {
        if (($claims['env'] ?? null) !== app()->environment()) {
            return $this->fail('confirmation_token', 'This confirmation token was issued in a different environment.', 'A fresh proposal in this environment — approvals never cross environments.');
        }

        if (($claims['sub'] ?? null) !== $userId) {
            return $this->fail('user', 'This confirmation token was issued to a different user.', 'The user who received the proposal must be the user who executes it.');
        }

        if (time() >= (int) ($claims['exp'] ?? 0)) {
            return $this->fail('confirmation_token', 'This confirmation token has expired.', 'A fresh proposal — tokens live '.$this->ttlSeconds().' seconds so an approval is always a current decision.');
        }

        if (! hash_equals((string) ($claims['args_hash'] ?? ''), self::argsHash($args))) {
            return $this->fail('arguments', 'The arguments differ from the approved proposal.', 'Repeat the call with exactly the proposed arguments, or start a new proposal for the changed arguments.');
        }

        $consumed = Cache::add('laraslice:write-confirmation:used:'.(string) ($claims['jti'] ?? ''), true, max(1, (int) $claims['exp'] - time()));
        if (! $consumed) {
            return $this->fail('confirmation_token', 'This confirmation token has already been used.', 'A fresh proposal — tokens are single-use, so a completed or attempted execution cannot be replayed.');
        }

        return ['ok' => true];
    }

    /**
     * Parse + authenticate a token. Returns the claims array,
     * or a failure verdict when the token is malformed or its
     * signature does not verify (a tampered token and a
     * garbage token are the same answer on purpose).
     *
     * @return array<string, mixed>
     */
    private function authenticatedClaims(string $token): array
    {
        $invalid = $this->fail('confirmation_token', 'This confirmation token is malformed or its signature does not verify.', 'The exact token issued with the proposal, unmodified.');

        if ($this->key() === '') {
            // Fail closed: with no APP_KEY there is no secret
            // to verify against — an empty-key HMAC would be
            // forgeable by anyone, so nothing authenticates.
            return $invalid;
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return $invalid;
        }
        [$head64, $body64, $sig64] = $parts;

        $header = json_decode((string) self::b64d($head64), true);
        $claims = json_decode((string) self::b64d($body64), true);
        $signature = self::b64d($sig64);
        if (! is_array($header) || ($header['alg'] ?? null) !== 'HS256'
            || ! is_array($claims) || ($claims['v'] ?? null) !== 1
            || ! is_string($claims['jti'] ?? null) || $signature === null) {
            return $invalid;
        }

        $expected = hash_hmac('sha256', $head64.'.'.$body64, $this->key(), true);
        if (! hash_equals($expected, $signature)) {
            return $invalid;
        }

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $binding
     */
    private function issue(array $binding, ?int $userId, int $expiresAt): string
    {
        if ($this->key() === '') {
            // Fail closed (see authenticatedClaims): never
            // mint a token whose signature anyone can forge.
            throw new \RuntimeException('Cannot issue a write-confirmation token: the application has no APP_KEY configured.');
        }

        $claims = array_merge($binding, [
            'v' => 1,
            'jti' => (string) Str::uuid(),
            'sub' => $userId,
            // Phase 0 (Decision 13 binding): an approval is bound
            // to the environment it was granted in — a token
            // minted in dev never verifies in staging/production.
            'env' => app()->environment(),
            'iat' => time(),
            'exp' => $expiresAt,
        ]);

        $head64 = self::b64e((string) json_encode(['alg' => 'HS256', 'typ' => 'LSCT']));
        $body64 = self::b64e((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $sig64 = self::b64e(hash_hmac('sha256', $head64.'.'.$body64, $this->key(), true));

        return $head64.'.'.$body64.'.'.$sig64;
    }

    /**
     * The token's signing key is DERIVED from the application's
     * key, never the key itself (Phase 0, R3 security gap:
     * APP_KEY previously doubled as the confirmation-token
     * signing key and the provider-key encryption key). HKDF
     * with a purpose-bound info string gives the confirmer its
     * own key: rotating or leaking one purpose's key material
     * no longer compromises the other. Tokens minted before
     * this change fail verification (TTL is 300s, so the blast
     * radius is one proposal round).
     */
    private function key(): string
    {
        $key = (string) config('app.key', '');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if (is_string($decoded) && $decoded !== '') {
                $key = $decoded;
            }
        }
        if ($key === '') {
            return '';
        }

        return hash_hkdf('sha256', $key, 32, 'laraslice:write-confirmation:v1');
    }

    /**
     * The canonical form two calls must agree on for the
     * args-hash to match: associative arrays are key-sorted
     * recursively (JSON object key order is not meaningful),
     * lists keep their order, scalars pass through. JSON
     * decoding produces the same PHP shapes at propose and at
     * execute, so identical arguments hash identically — and
     * any change (value, type, added or removed key) changes
     * the hash.
     */
    public static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(static fn (mixed $v): mixed => self::canonicalize($v), $value);
        }

        $out = [];
        foreach ($value as $k => $v) {
            $out[(string) $k] = self::canonicalize($v);
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** @param array<string, mixed> $args */
    public static function argsHash(array $args): string
    {
        return hash('sha256', (string) json_encode(self::canonicalize($args), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @return array{ok: false, result: array<string, mixed>} */
    private function fail(string $field, string $problem, string $expected): array
    {
        return ['ok' => false, 'result' => MetadataIssues::confirmation($field, $problem, $expected)];
    }

    private static function b64e(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function b64d(string $text): ?string
    {
        $b64 = strtr($text, '-_', '+/');
        $remainder = strlen($b64) % 4;
        if ($remainder > 0) {
            $b64 .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode($b64, true);

        return $decoded === false ? null : $decoded;
    }
}

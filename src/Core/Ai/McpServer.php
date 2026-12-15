<?php

namespace LaraSlice\Core\Ai;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use LaraSlice\Core\Discovery\SliceManager;
use LaraSlice\Core\Metadata\LadderTier;
use LaraSlice\Core\Metadata\MetadataIssues;
use LaraSlice\Core\Metadata\MetadataProjector;
use LaraSlice\Generator\FlutterSliceGenerator;
use LaraSlice\Generator\SliceGenerator;
use LaraSlice\LaraSliceServiceProvider;
use LaraSlice\Support\CommandIndex;
use LaraSlice\Support\DeclarationHistory;
use LaraSlice\Wizard\StudioPermissions;

class McpServer
{
    protected AiEngine $aiEngine;

    protected SliceManager $sliceManager;

    protected MetadataProjector $projector;

    public function __construct(AiEngine $aiEngine, SliceManager $sliceManager, ?MetadataProjector $projector = null)
    {
        $this->aiEngine = $aiEngine;
        $this->sliceManager = $sliceManager;
        // The discovery ladder (Proposals #1–#3): MCP reads the
        // same runtime projection the Studio endpoints serve —
        // one path, one payload, no parallel registry walk.
        $this->projector = $projector ?? new MetadataProjector($sliceManager);
    }

    /**
     * Handle HTTP MCP requests (JSON-RPC 2.0 or REST).
     */
    public function handle(Request $request): JsonResponse
    {
        // JSON-RPC bodies only: never build a call from query strings or form fields,
        // which a plain link or cross-site form could supply.
        $payload = $request->isJson() ? $request->json()->all() : [];
        if (empty($payload) || ! is_string($payload['method'] ?? null)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32700, 'message' => 'Expected a JSON-RPC 2.0 request body.'],
            ], 400);
        }

        // 2026-era clients carry the protocol version in the
        // MCP-Protocol-Version header instead of an initialize
        // handshake; fold it into _meta so negotiation sees it.
        $headerVersion = $request->header('MCP-Protocol-Version');
        if (is_string($headerVersion) && $headerVersion !== '') {
            $payload['params'] = is_array($payload['params'] ?? null) ? $payload['params'] : [];
            $meta = is_array($payload['params']['_meta'] ?? null) ? $payload['params']['_meta'] : [];
            $payload['params']['_meta'] = array_merge($meta, ['protocolVersion' => $headerVersion]);
        }

        $response = $this->handleRpc($payload);

        // Notifications get no JSON-RPC response. All responses
        // keep unicode unescaped (Phase 0, R2 defect #21).
        $json = $response === null ? response()->json(null, 202) : response()->json($response);
        $json->setEncodingOptions(JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json;
    }

    /**
     * Protocol versions this server implements, newest first.
     * Dual-era (R&D P1): the 2026-07-28 stateless shape is
     * accepted alongside the 2025-06-18 handshake era — every
     * request is self-contained either way, so one handler
     * serves both.
     */
    public const PROTOCOL_VERSIONS = ['2026-07-28', '2025-06-18', '2025-03-26', '2024-11-05'];

    /**
     * Process a JSON-RPC 2.0 message. Returns null for notifications, which get no response.
     */
    public function handleRpc(array $payload): ?array
    {
        $isNotification = ! array_key_exists('id', $payload);
        $id = $payload['id'] ?? null;
        $method = is_string($payload['method'] ?? null) ? $payload['method'] : '';
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        if ($isNotification) {
            // notifications/initialized, notifications/cancelled, ...: acknowledge silently
            return null;
        }

        try {
            $result = match ($method) {
                'initialize' => $this->initializeResult($params),
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->toolDefinitions()],
                'tools/call' => $this->toolCallResult($params),
                'resources/list' => ['resources' => $this->resourceDefinitions()],
                'resources/read' => $this->resourceReadResult($params),
                'resources/templates/list' => ['resourceTemplates' => []],
                'prompts/list' => ['prompts' => []],
                default => null,
            };
        } catch (\Throwable $e) {
            report($e);

            return $this->error($id, -32603, 'Internal error while handling '.$method);
        }

        if (is_array($result) && isset($result['__error'])) {
            return $this->error($id, $result['__error']['code'], $result['__error']['message']);
        }

        if ($result === null) {
            return $this->error($id, -32601, "Method not found: {$method}");
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    protected function initializeResult(array $params): array
    {
        $requested = $params['protocolVersion']
            ?? (is_array($params['_meta'] ?? null) ? ($params['_meta']['protocolVersion'] ?? null) : null);

        return [
            'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true) ? $requested : self::PROTOCOL_VERSIONS[0],
            'serverInfo' => [
                'name' => 'laraslice-mcp-server',
                'version' => LaraSliceServiceProvider::VERSION,
            ],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['listChanged' => false, 'subscribe' => false],
            ],
            // The server teaches the confirmation protocol up
            // front (the reference design's move): a client that
            // follows it never has to discover the flow from a
            // refusal.
            'instructions' => 'Declaration loop: declaration_validate / declaration_draft / declaration_diff / '
                .'declaration_plan are read-only; declaration_apply requires the exact plan_hash from '
                .'declaration_plan (hash-pinned) and declaration_undo reverses the last journalled apply. '
                .'Write tools (toggle_slice, seed_slice, scaffold_slice, wipe_slice_data, '
                .'destroy_slice, prune_audit_logs, declaration_apply, declaration_undo) are TWO-PHASE with OUT-OF-BAND approval (Decision 13). '
                .'A call without a proposal_id does not execute: it records a server-side proposal and '
                .'returns status "requires_confirmation" with the proposal (spec) and its id. Show the '
                .'proposal to the user. A human approver — a different principal, never you — must '
                .'approve it out of band (Studio → Operate → Approvals, or `php artisan slice:approve '
                .'<id>`). Only then repeat the call with exactly the same arguments plus "proposal_id". '
                .'Proposals expire (see ttl_seconds), are bound to the exact arguments and this '
                .'environment, and execute at most once; a repeated confirm returns the recorded '
                .'outcome instead of executing again. There is no confirmation token and no way to '
                .'approve your own proposal. Read tools (list_slices, get_slice_schema, '
                .'query_database_metrics, get_page_context, declaration_validate, declaration_draft, '
                .'declaration_diff, declaration_plan) execute immediately.',
        ];
    }

    /**
     * MCP resources (R&D P1): the always-useful indexes an
     * agent needs before touching tools — skills, gates,
     * docs, slices and commands — served read-only.
     *
     * @return list<array{uri: string, name: string, description: string, mimeType: string}>
     */
    protected function resourceDefinitions(): array
    {
        return [
            ['uri' => 'laraslice://skills/index', 'name' => 'Skill index', 'description' => 'The LaraSlice skill family: names and one-line purposes.', 'mimeType' => 'text/markdown'],
            ['uri' => 'laraslice://gates/definitions', 'name' => 'Gate definitions', 'description' => 'The five verification gates (S/D/F/T/V) plus the drift and conformance gates, with their JSON output contract.', 'mimeType' => 'application/json'],
            ['uri' => 'laraslice://docs/index', 'name' => 'Docs index', 'description' => 'Package documentation files and their titles.', 'mimeType' => 'text/markdown'],
            ['uri' => 'laraslice://slices/index', 'name' => 'Slice index', 'description' => 'The slices discovered in this application.', 'mimeType' => 'application/json'],
            ['uri' => 'laraslice://commands/index', 'name' => 'Command index', 'description' => 'Every slice:/laraslice:/workflow: command with its synopsis (the slice:index data).', 'mimeType' => 'application/json'],
        ];
    }

    protected function resourceReadResult(array $params): array
    {
        $uri = is_string($params['uri'] ?? null) ? $params['uri'] : '';
        $known = array_column($this->resourceDefinitions(), 'mimeType', 'uri');
        if (! isset($known[$uri])) {
            return ['__error' => ['code' => -32602, 'message' => "Unknown resource: {$uri}"]];
        }
        $text = match ($uri) {
            'laraslice://skills/index' => $this->skillsIndexText(),
            'laraslice://gates/definitions' => $this->gatesDefinitionsJson(),
            'laraslice://docs/index' => $this->docsIndexText(),
            'laraslice://slices/index' => $this->slicesIndexJson(),
            'laraslice://commands/index' => (string) json_encode(CommandIndex::collect(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => '',
        };

        return ['contents' => [['uri' => $uri, 'mimeType' => $known[$uri], 'text' => $text]]];
    }

    protected function skillsIndexText(): string
    {
        $root = dirname(__DIR__, 3).'/skills';
        $lines = ['# LaraSlice skills', ''];
        if (is_dir($root)) {
            foreach (glob($root.'/*/SKILL.md') ?: [] as $file) {
                $head = (string) file_get_contents($file);
                $name = basename(dirname($file));
                $description = '';
                if (preg_match('/^description:\s*(.+)$/m', $head, $m)) {
                    $description = trim($m[1]);
                } elseif (preg_match('/^#\s+(.+)$/m', $head, $m)) {
                    $description = trim($m[1]);
                }
                $lines[] = "- **{$name}** — {$description}";
            }
        }
        if (count($lines) === 2) {
            $lines[] = '(no skills directory ships with this install)';
        }

        return implode("\n", $lines)."\n";
    }

    protected function gatesDefinitionsJson(): string
    {
        return (string) json_encode([
            'gates' => [
                ['id' => 'S', 'name' => 'Structure', 'question' => 'Does the page carry the same sections and fields as the source?', 'example' => 'The Employees hub has the same four cards and the same table columns.'],
                ['id' => 'D', 'name' => 'Data', 'question' => 'Do the numbers and values match the source data?', 'example' => 'Total employees 12, and the PKR totals agree to the paisa.'],
                ['id' => 'F', 'name' => 'Furniture', 'question' => 'Do the filters, menus and row actions work like the source?', 'example' => 'The Paid filter narrows 19 invoices to 14, like the source.'],
                ['id' => 'T', 'name' => 'Tasks', 'question' => 'Can the user finish the real job end to end?', 'example' => 'Create an invoice, send it, and see the payment recorded.'],
                ['id' => 'V', 'name' => 'Visual', 'question' => 'Does it look like the source (for a replica) or like the design system (for a fresh build)?', 'example' => 'Same layout, spacing and colours under the declared kit.'],
            ],
            'command_gates' => [
                ['command' => 'slice:drift', 'json' => 'slice:drift --format=json', 'shape' => '{errors, warnings, findings: [{kind, severity, message, fix}]}'],
                ['command' => 'slice:conformance', 'json' => 'slice:conformance --format=json', 'shape' => '{pages, conforming, percent, per_page, unrecorded: [{entry, fix}], open: [{entry, fix}], approved, stale, lint_findings}'],
            ],
            'rule' => 'A gate is only as high as its evidence: status equals the lowest UNVERIFIED gate. Findings are fixed at the declaration layer (Mind/Body/Heart), never in generated output.',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function docsIndexText(): string
    {
        $root = dirname(__DIR__, 3).'/docs';
        $lines = ['# LaraSlice docs', ''];
        if (is_dir($root)) {
            foreach (glob($root.'/*.md') ?: [] as $file) {
                $title = basename($file);
                if (preg_match('/^#\s+(.+)$/m', (string) file_get_contents($file), $m)) {
                    $title .= ' — '.trim($m[1]);
                }
                $lines[] = '- '.$title;
            }
        }
        if (count($lines) === 2) {
            $lines[] = '(no docs directory ships with this install)';
        }

        return implode("\n", $lines)."\n";
    }

    protected function slicesIndexJson(): string
    {
        // The projector's index, identical in facts to the
        // list_slices tool and the HTTP endpoint (one ladder).
        return (string) json_encode($this->projector->index(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Tool definitions in MCP form: the JSON schema goes under "inputSchema".
     */
    protected function toolDefinitions(): array
    {
        return array_map(function (array $tool): array {
            $definition = [
                'name' => $tool['name'],
                'description' => $tool['description'] ?? '',
                'inputSchema' => $tool['inputSchema'] ?? $tool['parameters'] ?? ['type' => 'object', 'properties' => (object) []],
            ];
            if (! empty($tool['annotations'])) {
                $definition['annotations'] = $tool['annotations'];
            }

            return $definition;
        }, $this->aiEngine->getAvailableTools());
    }

    protected function toolCallResult(array $params): array
    {
        $name = is_string($params['name'] ?? null) ? $params['name'] : '';
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $callResult = $this->callTool($name, $arguments);
        } catch (\Throwable $e) {
            report($e);
            $callResult = ['success' => false, 'error' => "The {$name} tool failed: ".$e->getMessage()];
        }

        return [
            'content' => [[
                'type' => 'text',
                // Phase 0 fix (R2 defect #21): never unicode-escape
                // tool output — escaped Urdu/Arabic costs ~3x the
                // tokens for local-model consumers.
                'text' => is_string($callResult) ? $callResult : json_encode($callResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]],
            'isError' => is_array($callResult) && (isset($callResult['error']) || ($callResult['success'] ?? true) === false),
        ];
    }

    protected function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /**
     * Tools that change code or data: the permissions they need over HTTP, and
     * whether they are destructive (stated on the confirmation proposal).
     *
     * This registry is also the confirmation gate's coverage
     * list (Proposal #4): every tool named here is two-phase —
     * a call without a valid confirmation token returns a
     * proposal instead of executing. The list is explicit in
     * code, NOT derived from the metadata projection's
     * operations (which are not a census — see Phase A).
     */
    private const WRITE_TOOLS = [
        'toggle_slice' => ['abilities' => ['system.slices.toggle', 'slice.toggle'], 'destructive' => false],
        'seed_slice' => ['abilities' => ['system.slices.seed', 'slice.seed'], 'destructive' => false],
        'scaffold_slice' => ['abilities' => ['studio.create'], 'destructive' => false],
        'wipe_slice_data' => ['abilities' => ['system.slices.wipe', 'slice.wipe'], 'destructive' => true],
        'destroy_slice' => ['abilities' => ['system.slices.delete', 'slice.delete'], 'destructive' => true],
        'prune_audit_logs' => ['abilities' => ['studio.wipe'], 'destructive' => true],
        // Declaration loop (WS3): apply/undo are write tools
        // behind the same two-phase approval; apply additionally
        // requires the exact plan_hash from declaration_plan.
        'declaration_apply' => ['abilities' => ['studio.create'], 'destructive' => false],
        'declaration_undo' => ['abilities' => ['studio.create', 'system.slices.delete'], 'destructive' => true],
    ];

    /**
     * Refusal message for a write tool, or null when the call may proceed.
     */
    protected function guardWriteTool(string $name, array $args): ?string
    {
        $rule = self::WRITE_TOOLS[$name] ?? null;
        if ($rule === null) {
            return null;
        }

        if (app()->environment('production') && ! config('laraslice.wizard.allow_in_production', false)) {
            return "The {$name} tool is disabled in production.";
        }

        // Project freeze (Phase 0 kill-switch): no agent writes
        // on any transport while frozen.
        if (StudioPermissions::frozen()) {
            return "The {$name} tool is refused: this project is frozen.";
        }

        // Over HTTP the caller is a signed-in user; the local stdio server has none
        $user = auth()->user();
        if ($user) {
            $allowed = false;
            foreach ($rule['abilities'] as $ability) {
                if (StudioPermissions::allows($user, $ability)) {
                    $allowed = true;
                    break;
                }
            }
            if (! $allowed) {
                return "You do not have permission to use the {$name} tool.";
            }
        }

        return null;
    }

    /**
     * The principal proposing an MCP write: the signed-in user
     * over HTTP (`user:<id>`), or the configured agent principal
     * on the user-less stdio channel (`agent:*` — such principals
     * can propose but can NEVER approve, see WriteApprovalStore).
     */
    protected function proposerPrincipal(): string
    {
        return auth()->id() !== null
            ? 'user:'.(int) auth()->id()
            : (string) config('laraslice.ai.agent_principal', 'agent:mcp-stdio');
    }

    /** The proposal claimed by the current callTool, if any. */
    protected ?string $claimedProposalId = null;

    /**
     * The two-phase gate for a write tool (Decision 13).
     * Returns null when the call may execute (proposal approved
     * out of band and claimed); otherwise the response the
     * caller gets instead: the proposal payload (no proposal_id
     * presented), the per-issue rejection (not approved / wrong
     * args / expired), or the recorded outcome of a proposal
     * that already executed (idempotent replay).
     */
    protected function confirmationGate(string $name, array $args): ?array
    {
        $confirmer = app(WriteConfirmer::class);
        $proposer = $this->proposerPrincipal();

        $proposalId = $args['proposal_id'] ?? null;
        $callArgs = $args;
        unset($callArgs['proposal_id'], $callArgs['confirmation_token']);

        if (! is_string($proposalId) || $proposalId === '') {
            return $confirmer->proposeMcp($name, $callArgs, $proposer, (bool) (self::WRITE_TOOLS[$name]['destructive'] ?? false));
        }

        $verdict = $confirmer->verifyMcpProposal($proposalId, $name, $callArgs, $proposer);
        if (($verdict['ok'] ?? false) === true) {
            $this->claimedProposalId = $proposalId;

            return null;
        }
        if (isset($verdict['already'])) {
            $outcome = $verdict['already']['outcome'] ?? ['success' => false, 'note' => null];

            return [
                'success' => (bool) ($outcome['success'] ?? false),
                'status' => 'already_executed',
                'proposal_id' => $proposalId,
                'message' => 'This proposal already executed; the recorded outcome is returned instead of executing again.',
            ];
        }

        return $verdict['result'];
    }

    /**
     * Public tool entry: runs the tool and, when the call
     * executed under a claimed write proposal, records the
     * outcome on the proposal (Decision 13 idempotency record).
     */
    public function callTool(string $name, array $args): mixed
    {
        $this->claimedProposalId = null;
        try {
            $result = $this->executeTool($name, $args);
        } catch (\Throwable $e) {
            if ($this->claimedProposalId !== null) {
                app(WriteConfirmer::class)->completeMcpExecution($this->claimedProposalId, false, $e->getMessage());
                $this->claimedProposalId = null;
            }
            throw $e;
        }
        if ($this->claimedProposalId !== null) {
            $success = ! (is_array($result) && (($result['success'] ?? true) === false || isset($result['error'])));
            app(WriteConfirmer::class)->completeMcpExecution($this->claimedProposalId, $success);
            $this->claimedProposalId = null;
        }

        return $result;
    }

    protected function executeTool(string $name, array $args): mixed
    {
        if ($refusal = $this->guardWriteTool($name, $args)) {
            return ['success' => false, 'error' => $refusal];
        }

        // Decision 13: write tools are two-phase with out-of-band
        // approval. The ability and production guards above run
        // in BOTH phases; the gate below decides whether this
        // call proposes or — with an approved, claimed proposal —
        // executes.
        if (isset(self::WRITE_TOOLS[$name])) {
            $gate = $this->confirmationGate($name, $args);
            if ($gate !== null) {
                return $gate;
            }
        }

        switch ($name) {
            case 'search_slices':
                $query = mb_strtolower(trim((string) ($args['query'] ?? '')));
                $catalog = $this->projector->index(['per_page' => 1000]);
                $rows = $catalog['data'] ?? $catalog['slices'] ?? [];
                if ($query !== '') {
                    $rows = array_values(array_filter($rows, static function (array $row) use ($query): bool {
                        return str_contains(mb_strtolower(json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''), $query);
                    }));
                }

                return ['data' => array_slice($rows, 0, 50), 'total' => count($rows)];

            case 'get_slice_history':
                $needle = '/'.trim((string) ($args['slice'] ?? ''), '/').'/';
                $entries = [];
                foreach ((new DeclarationHistory)->entries() as $entry) {
                    $changes = array_values(array_filter($entry['changes'] ?? [], static fn (array $change): bool => str_contains('/'.($change['path'] ?? '').'/', $needle)));
                    if ($changes !== []) {
                        $entry['changes'] = $changes;
                        $entries[] = $entry;
                    }
                }

                return ['data' => $entries];

            case 'get_slice_diff':
                $id = (string) ($args['id'] ?? '');
                if ($id === '' || ! preg_match('/^[A-Za-z0-9-]{1,100}$/', $id)) {
                    return ['success' => false, 'error' => 'A valid history entry id is required.'];
                }
                $history = new DeclarationHistory;
                if (! collect($history->entries())->contains('id', $id)) {
                    return ['success' => false, 'error' => 'Declaration history entry not found.'];
                }

                return ['id' => $id, 'diffs' => $history->diff($id)];

            case 'list_slices':
                // Ladder rung 1: the projector's compact index —
                // the same payload the HTTP endpoint serves
                // (identity + declared counts, discovery totals),
                // paged at the configured tier's page size.
                return $this->projector->index([
                    'domain' => isset($args['domain']) && is_string($args['domain']) ? $args['domain'] : null,
                    'page' => isset($args['page']) ? (int) $args['page'] : 1,
                    'per_page' => (int) LadderTier::current()['per_page'],
                ]);

            case 'toggle_slice':
                $slice = $args['slice'] ?? null;
                $domain = $args['domain'] ?? null;
                $action = $args['action'] ?? 'toggle';

                $cmdArgs = [];
                if ($slice) {
                    $cmdArgs['slice'] = $slice;
                }
                if ($domain) {
                    $cmdArgs['--domain'] = $domain;
                }
                if ($action === 'enable') {
                    $cmdArgs['--enable'] = true;
                }
                if ($action === 'disable') {
                    $cmdArgs['--disable'] = true;
                }

                $exitCode = Artisan::call('slice:toggle', $cmdArgs);

                return [
                    'success' => $exitCode === 0,
                    'output' => Artisan::output(),
                ];

            case 'wipe_slice_data':
                $slice = $args['slice'] ?? null;
                $domain = $args['domain'] ?? null;

                $cmdArgs = ['--force' => true];
                if ($slice) {
                    $cmdArgs['slice'] = $slice;
                }
                if ($domain) {
                    $cmdArgs['--domain'] = $domain;
                }

                $exitCode = Artisan::call('slice:wipe', $cmdArgs);

                return [
                    'success' => $exitCode === 0,
                    'output' => Artisan::output(),
                ];

            case 'seed_slice':
                $slice = $args['slice'] ?? null;
                $domain = $args['domain'] ?? null;
                $count = (int) ($args['count'] ?? 10);

                $cmdArgs = ['--count' => $count];
                if ($slice) {
                    $cmdArgs['slice'] = $slice;
                }
                if ($domain) {
                    $cmdArgs['--domain'] = $domain;
                }

                $exitCode = Artisan::call('slice:seed', $cmdArgs);

                return [
                    'success' => $exitCode === 0,
                    'output' => Artisan::output(),
                ];

            case 'destroy_slice':
                $slice = $args['slice'] ?? null;
                $domain = $args['domain'] ?? null;
                $mode = $args['mode'] ?? 'complete';

                $cmdArgs = [
                    '--mode' => $mode,
                    '--force' => true,
                ];
                if ($slice) {
                    $cmdArgs['slice'] = $slice;
                }
                if ($domain) {
                    $cmdArgs['--domain'] = $domain;
                }

                $exitCode = Artisan::call('slice:destroy', $cmdArgs);

                return [
                    'success' => $exitCode === 0,
                    'output' => Artisan::output(),
                ];

            case 'get_slice_schema':
                // Ladder rung 2: the per-slice schema contract
                // (Proposal #2) — the projector's describe core,
                // versioned. NOT a database introspection: the
                // Heart is the truth, the schema is its
                // projection. Rejections are per-issue and
                // readable so the caller can correct and retry.
                $slice = isset($args['slice']) && is_string($args['slice']) ? trim($args['slice']) : '';
                if ($slice === '') {
                    return MetadataIssues::missingArgument('slice', 'A slice id, name or handle listed by the metadata index (see list_slices).');
                }
                $schema = $this->projector->schema($slice, ! empty($args['ui']));
                if ($schema === null) {
                    return MetadataIssues::unknownSlice($slice);
                }

                return $schema;

            case 'scaffold_slice':
                $name = $args['name'] ?? 'Feature';
                $workflow = (bool) ($args['workflow'] ?? false);
                $flutter = (bool) ($args['flutter'] ?? false);
                $domain = isset($args['domain']) && is_string($args['domain']) && trim($args['domain']) !== ''
                    ? trim($args['domain']) : null;

                // Phase 0 fix (R2 defect #20): the advertised
                // `domain` / `fields` / `flutter` parameters were
                // silently dropped — generate() always received an
                // empty field list and no domain. Honour them, in
                // the same shapes slice:make accepts (fields as a
                // comma-separated "name:type" string or a list of
                // {name, type} maps).
                $fields = [];
                if (isset($args['fields']) && is_string($args['fields'])) {
                    foreach (explode(',', $args['fields']) as $definition) {
                        $definition = trim($definition);
                        if ($definition === '') {
                            continue;
                        }
                        [$fieldName, $fieldType] = array_pad(explode(':', $definition, 2), 2, 'string');
                        $fields[] = ['name' => trim($fieldName), 'type' => trim($fieldType)];
                    }
                } elseif (isset($args['fields']) && is_array($args['fields'])) {
                    foreach ($args['fields'] as $field) {
                        if (is_array($field) && isset($field['name'])) {
                            $fields[] = ['name' => (string) $field['name'], 'type' => (string) ($field['type'] ?? 'string')];
                        }
                    }
                }

                $generator = new SliceGenerator;
                $dir = $generator->generate($name, $fields, $workflow, [
                    'domain' => $domain,
                ]);

                $flutterDir = null;
                $flutterError = null;
                if ($flutter) {
                    try {
                        $flutterDir = (new FlutterSliceGenerator)->generate($name, [
                            'fields' => $fields,
                        ]);
                    } catch (\RuntimeException|\InvalidArgumentException $e) {
                        $flutterError = $e->getMessage();
                    }
                }

                return [
                    'success' => true,
                    'slice' => $name,
                    'directory' => $dir,
                    'domain' => $domain,
                    'fields' => array_column($fields, 'name'),
                    'workflow' => $workflow,
                    'flutterPath' => $flutterDir,
                    'flutterError' => $flutterError,
                ];

            case 'query_database_metrics':
                return $this->aiEngine->getSystemContext()['database_metrics'];

            case 'prune_audit_logs':
                $days = (int) ($args['days'] ?? 90);
                $cmdArgs = ['--days' => $days, '--force' => true];
                if (! empty($args['slice'])) {
                    $cmdArgs['--slice'] = $args['slice'];
                }
                $exitCode = Artisan::call('laraslice:audit:prune', $cmdArgs);

                return [
                    'success' => $exitCode === 0,
                    'output' => Artisan::output(),
                ];

            case 'declaration_validate':
                return app(DeclarationTools::class)->validate($args);

            case 'declaration_draft':
                return app(DeclarationTools::class)->draft($args);

            case 'declaration_diff':
                return app(DeclarationTools::class)->diff($args);

            case 'declaration_plan':
                return app(DeclarationTools::class)->plan($args);

            case 'declaration_apply':
                // Reached only after the two-phase gate claimed an
                // approved proposal; plan_hash is verified inside.
                return app(DeclarationTools::class)->apply($args, $this->proposerPrincipal(), $this->claimedProposalId);

            case 'declaration_undo':
                return app(DeclarationTools::class)->undo($args, $this->proposerPrincipal(), $this->claimedProposalId);

            case 'get_page_context':
                $path = $args['path'] ?? '/';

                return $this->aiEngine->getSystemContext($path);

            default:
                return [
                    'error' => "Unknown tool: {$name}",
                ];
        }
    }
}

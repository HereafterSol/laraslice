<div x-data="operateStudio()" class="bg-background">
    <div class="max-w-3xl pb-4">
        <h2 class="text-base font-bold text-foreground">Operate — caring for the running system</h2>
        <p class="mt-1 text-xs text-muted-foreground">Health, backups, audit trail, read-only release readiness, environment drift, and contract-derived projections. Operate reports reality against declared contracts — Studio never promotes or deploys.</p>
    </div>

    {{-- Agent write approvals (Decision 13): pending proposals an
         agent made via MCP/CLI. Approving here is the out-of-band,
         different-principal decision the agent cannot make itself;
         requires the studio.approve ability on the decide route. --}}
    @if (! empty($pendingApprovals))
        <div class="rounded-xl border border-amber-500/40 bg-amber-500/5 p-4 mb-6">
            <h3 class="text-xs font-bold uppercase tracking-wide text-foreground">Pending agent write approvals</h3>
            <p class="mt-0.5 text-[11px] text-muted-foreground">An agent proposed these writes and is waiting. Review the exact arguments — approving lets the agent execute exactly this, once. You cannot approve a proposal you made yourself.</p>
            <div class="mt-3 space-y-2">
                @foreach ($pendingApprovals as $proposal)
                    <div id="approval-{{ $proposal['id'] }}" class="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-mono text-xs font-bold text-foreground">{{ $proposal['tool'] }}@if (! empty($proposal['destructive'])) <span class="text-destructive">· destructive</span>@endif</p>
                            <p class="truncate font-mono text-[11px] text-muted-foreground">{{ json_encode($proposal['arguments'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</p>
                            <p class="text-[11px] text-muted-foreground">proposer: {{ $proposal['proposer'] }} · expires {{ gmdate('H:i:s', (int) $proposal['expires_at']) }} UTC</p>
                        </div>
                        <button type="button" @click="decideApproval('{{ $proposal['id'] }}', 'approve')" :disabled="busy" class="rounded-lg bg-primary px-3 py-1.5 text-[11px] font-bold text-primary-foreground hover:opacity-90 cursor-pointer">Approve</button>
                        <button type="button" @click="decideApproval('{{ $proposal['id'] }}', 'reject')" :disabled="busy" class="rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-1.5 text-[11px] font-bold text-destructive hover:bg-destructive/20 cursor-pointer">Reject</button>
                    </div>
                @endforeach
            </div>
            <p x-show="approvalStatus" x-cloak class="mt-2 text-[11px] text-muted-foreground" x-text="approvalStatus"></p>
        </div>
    @endif

    {{-- Release & Promotion Readiness (D15 Read-Only) --}}
    <div class="rounded-xl border border-border bg-card p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Release readiness &amp; CI pipeline (read-only · Git + CI promote only)</h3>
                <p class="mt-0.5 text-[11px] text-muted-foreground">Studio displays reviewed PR approvals, required CI checks, and pipeline status without any promote or deploy actions (D15).</p>
            </div>
            <button type="button" @click="refreshReleaseStatus()" :disabled="busy"
                class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-3 py-1.5 text-[11px] font-bold text-foreground hover:bg-muted cursor-pointer">
                Refresh CI status
            </button>
        </div>

        <div class="mt-3 grid gap-4 sm:grid-cols-3">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">PR approvals</p>
                <template x-if="releaseStatus && releaseStatus.pr">
                    <div class="mt-1 text-xs">
                        <p class="font-semibold text-foreground" x-text="'#' + (releaseStatus.pr.number ?? '—') + ' ' + (releaseStatus.pr.title || '')"></p>
                        <p :class="releaseStatus.pr.approvals_met ? 'text-success font-semibold' : 'text-warning font-semibold'"
                           x-text="(releaseStatus.pr.approvals ?? 0) + ' / ' + (releaseStatus.pr.required_approvals ?? 1) + ' required approvals (' + (releaseStatus.pr.base_branch || 'main') + ')'"></p>
                    </div>
                </template>
                <p x-show="!releaseStatus || !releaseStatus.pr" class="mt-1 text-xs text-muted-foreground">No active PR snapshot configured (min floor: <span class="font-mono" x-text="releaseStatus?.policy_floor?.min_pr_approvals ?? 1"></span>).</p>
            </div>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">Required CI checks</p>
                <ul class="mt-1 space-y-1 text-xs" x-show="releaseStatus && (releaseStatus.checks || []).length > 0">
                    <template x-for="chk in (releaseStatus.checks || [])" :key="chk.name">
                        <li class="flex items-center justify-between gap-2">
                            <span class="truncate text-foreground" x-text="chk.name"></span>
                            <span class="font-mono text-[11px]"
                                  :class="['passed','success','neutral','skipped'].includes((chk.status || chk.conclusion || '').toLowerCase()) ? 'text-success' : 'text-destructive'"
                                  x-text="chk.status || chk.conclusion || 'pending'"></span>
                        </li>
                    </template>
                </ul>
                <p x-show="!releaseStatus || !(releaseStatus.checks || []).length" class="mt-1 text-xs text-muted-foreground">No CI checks reported yet.</p>
            </div>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">Pipeline verdict</p>
                <p class="mt-1 text-sm font-semibold"
                   :class="releaseStatus?.ready_for_ci_merge ? 'text-success' : 'text-warning'"
                   x-text="releaseStatus?.ready_for_ci_merge ? 'Ready for Git + CI merge' : (releaseStatus?.pipeline?.status || 'Awaiting CI gates')"></p>
                <p class="mt-0.5 text-[11px] text-muted-foreground" x-text="releaseStatus?.pipeline?.summary || 'Deployment runs exclusively via Git + CI pipelines.'"></p>
            </div>
        </div>
    </div>

    {{-- Environment-to-Environment Drift (Read-Only) --}}
    <div class="rounded-xl border border-border bg-card p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Environment-to-Environment Declaration Drift (read-only)</h3>
                <p class="mt-0.5 text-[11px] text-muted-foreground">Compare current environment declarations (<span x-text="(envDrift?.current_slices ?? 0) + ' active slices'"></span>) against a target snapshot JSON or directory.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" x-model="driftTargetPath" placeholder="Snapshot JSON or slices dir path" aria-label="Target environment snapshot path"
                    class="min-w-60 rounded-lg border border-input bg-background px-2.5 py-1.5 font-mono text-xs text-foreground" />
                <button type="button" @click="compareEnvDrift()" :disabled="busy"
                    class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-3 py-1.5 text-[11px] font-bold text-foreground hover:bg-muted cursor-pointer">
                    Compare read-only
                </button>
            </div>
        </div>
        <p x-show="driftError" x-text="driftError" class="mt-2 text-xs font-semibold text-destructive"></p>
        <div x-show="envDrift && envDrift.configured && envDrift.report" class="mt-3 space-y-2 text-xs">
            <div class="flex flex-wrap gap-3 text-[11px]">
                <span>Matched: <strong x-text="envDrift?.report?.summary?.matched ?? 0"></strong></span>
                <span>Modified: <strong x-text="envDrift?.report?.summary?.modified ?? 0"></strong></span>
                <span>Added in current: <strong x-text="envDrift?.report?.summary?.added_in_source ?? 0"></strong></span>
                <span>Missing in current: <strong class="text-warning" x-text="envDrift?.report?.summary?.missing_in_source ?? 0"></strong></span>
                <span>Breaking: <strong class="text-destructive" x-text="envDrift?.report?.summary?.breaking ?? 0"></strong></span>
            </div>
            <ul class="space-y-1">
                <template x-for="d in (envDrift?.report?.slices || [])" :key="d.handle">
                    <li class="rounded-md border border-border bg-background px-2.5 py-1.5">
                        <span class="font-semibold text-foreground" x-text="d.slice"></span>
                        <span class="ms-1 font-mono text-[10px] uppercase" :class="d.breaking ? 'text-destructive' : 'text-warning'" x-text="d.status"></span>
                        <span class="ms-2 text-muted-foreground" x-text="(d.changes || []).join(' · ')"></span>
                    </li>
                </template>
            </ul>
        </div>
    </div>

    {{-- Contract-Derived Operate Projections (Jobs, Logs, Analytics) --}}
    <div class="rounded-xl border border-border bg-card p-4 mb-6">
        <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Contract-derived projections — Jobs, Logs &amp; Analytics</h3>
        <p class="mt-0.5 text-[11px] text-muted-foreground">Projected strictly from SliceContracts, QueuesJobs registry, AuditChain, and dashboard manifests (<span class="font-mono">{{ $operateProjections['spec'] ?? 'v1' }}</span>).</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-3 text-xs">
            <div class="rounded-lg border border-border bg-background p-3">
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">Jobs &amp; Outbox</p>
                @php($jobsProj = $operateProjections['jobs'] ?? [])
                <p class="mt-1 font-semibold text-foreground">{{ $jobsProj['declared_registry_count'] ?? 0 }} registered job(s)</p>
                <p class="text-muted-foreground">Pending: {{ $jobsProj['counts']['pending_jobs'] ?? 0 }} · Leased active: {{ $jobsProj['counts']['leased_active'] ?? 0 }} · Outbox pending: {{ $jobsProj['counts']['outbox_pending'] ?? 0 }}</p>
                @if(!empty($jobsProj['draining']))
                    <p class="mt-1 font-semibold text-warning">Cluster drain mode active</p>
                @endif
            </div>
            <div class="rounded-lg border border-border bg-background p-3">
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">Logs &amp; Audit Chain</p>
                @php($logsProj = $operateProjections['logs'] ?? [])
                <p class="mt-1 font-semibold {{ !empty($logsProj['audit_chain_ok']) ? 'text-success' : 'text-destructive' }}">
                    Hash chain: {{ !empty($logsProj['audit_chain_ok']) ? 'Verified' : 'Check required' }}
                </p>
                <p class="text-muted-foreground">{{ $logsProj['total_entries'] ?? 0 }} total audit entries across {{ $logsProj['declared_slice_count'] ?? 0 }} slices</p>
            </div>
            <div class="rounded-lg border border-border bg-background p-3">
                <p class="text-[11px] font-bold uppercase tracking-wide text-muted-foreground">Contract Analytics</p>
                @php($anaProj = $operateProjections['analytics'] ?? [])
                <p class="mt-1 font-semibold text-foreground">{{ $anaProj['active_slices'] ?? 0 }} active slices · {{ $anaProj['total_primary_records'] ?? 0 }} records</p>
                <p class="text-muted-foreground">Workflows: {{ $anaProj['workflow_enabled_slices'] ?? 0 }} · Multitenant: {{ $anaProj['multitenant_slices'] ?? 0 }} · Widgets: {{ count($anaProj['declared_widgets'] ?? []) }}</p>
                @if(!empty($anaProj['declared_widgets']))
                    <ul class="mt-1.5 flex flex-wrap gap-1.5">
                        @foreach(array_slice($anaProj['declared_widgets'], 0, 6) as $widget)
                            <li class="rounded border border-border bg-card px-2 py-0.5 text-[10px] text-foreground">{{ $widget['label'] ?? $widget['slice'] }}: {{ $widget['value'] ?? 0 }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 pb-6">
        <div class="rounded-xl border border-border bg-card p-4">
            <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Health</h3>
            <ul class="mt-2 space-y-1.5">
                @foreach($health as $check)
                    <li class="flex items-center justify-between gap-2 text-sm">
                        <span class="font-semibold text-foreground">{{ $check['name'] }}</span>
                        <span class="text-xs {{ $check['ok'] ? 'text-success' : 'text-destructive' }}">{{ $check['detail'] }}</span>
                    </li>
                @endforeach
            </ul>
            <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-muted-foreground">Sync (declared)</h3>
            <p class="mt-1 text-xs text-muted-foreground">{{ $sync ? json_encode($sync) : 'Not declared in the Mind.' }}</p>
        </div>

        <div class="rounded-xl border border-border bg-card p-4">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Backups</h3>
                <button type="button" @click="runBackup()" :disabled="busy" class="min-h-6 min-w-6 rounded-lg bg-primary px-3 py-1.5 text-[11px] font-bold text-primary-foreground hover:opacity-90 disabled:opacity-50 cursor-pointer">Run backup now</button>
            </div>
            <p class="mt-1 text-xs text-muted-foreground">Policy from the Mind: {{ $backupPolicy ? json_encode($backupPolicy) : 'not declared' }}</p>
            <p x-show="created" class="mt-1 text-xs font-semibold text-success" x-text="'Created: ' + created"></p>
            <p x-show="error" class="mt-2 rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-semibold text-destructive" x-text="error"></p>
            <p x-show="drillStatus" class="mt-2 text-xs text-muted-foreground" x-text="drillStatus"></p>
            <pre x-show="streamOutput.length" class="mt-2 max-h-32 overflow-auto rounded-lg border border-border bg-muted/40 p-2 font-mono text-[10px]" x-text="streamOutput.join('\n')"></pre>
            <ul class="mt-2 space-y-1">
                <template x-for="b in backups" :key="b.name">
                    <li class="flex items-center justify-between text-sm"><span class="font-mono text-xs" x-text="b.name"></span><span class="text-xs text-muted-foreground" x-text="b.size + ' · ' + b.at"></span></li>
                </template>
                @foreach($backups as $b)
                    <li class="flex items-center justify-between text-sm" x-show="backups.length === 0"><span class="font-mono text-xs">{{ $b['name'] }}</span><span class="text-xs text-muted-foreground">{{ $b['size'] }} · {{ $b['at'] }}</span></li>
                @endforeach
                @if($backups === [])
                    <li class="text-xs text-muted-foreground" x-show="backups.length === 0">No backups yet.</li>
                @endif
            </ul>
            <h3 class="mt-5 text-xs font-bold uppercase tracking-wide text-muted-foreground">Manual</h3>
            <p class="mt-1 text-xs text-muted-foreground">Generate the operator manual from the Mind + slice inventory.</p>
            <button type="button" @click="generateManual()" :disabled="busy" class="min-h-6 min-w-6 mt-2 rounded-lg border border-border bg-card px-3 py-1.5 text-[11px] font-bold text-foreground hover:bg-muted disabled:opacity-50 cursor-pointer">Generate manual (.md)</button>
            <button type="button" @click="runBackupDrill()" :disabled="busy" class="min-h-6 min-w-6 mt-2 ms-2 rounded-lg border border-border bg-card px-3 py-1.5 text-[11px] font-bold text-foreground hover:bg-muted disabled:opacity-50 cursor-pointer">Run backup/restore drill</button>
        </div>
    </div>

    <div class="rounded-xl border border-border bg-card p-4 mb-6">
        <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Quality — the trust layer</h3>
        <p class="mt-1 text-xs text-muted-foreground">The same facts the CLI gates report (<span class="font-mono">slice:conformance</span>, <span class="font-mono">slice:drift</span>, <span class="font-mono">slice:history</span>) — declarations measured, not asserted.</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Conformance evidence</p>
                @if(($quality['evidence']['available'] ?? false) && $quality['evidence']['checks'] > 0)
                    <p class="mt-1 text-sm font-semibold {{ $quality['evidence']['failed'] === [] ? 'text-success' : 'text-destructive' }}">{{ $quality['evidence']['passed'] }}/{{ $quality['evidence']['checks'] }} checks passed ({{ $quality['evidence']['percent'] }}%)</p>
                    <p class="text-xs text-muted-foreground">{{ $quality['evidence']['suites'] }} suite(s) · latest {{ $quality['evidence']['latest_at'] }}</p>
                    @if($quality['evidence']['failed'] !== [])
                        <p class="text-xs font-semibold text-destructive">Failing: {{ implode(', ', $quality['evidence']['failed']) }}</p>
                    @endif
                @elseif($quality['evidence']['available'] ?? false)
                    <p class="mt-1 text-sm text-muted-foreground">No evidence recorded yet — run a journey gate (it writes <span class="font-mono">porting/evidence/</span>).</p>
                @else
                    <p class="mt-1 text-sm text-muted-foreground">Not available.</p>
                @endif
                @foreach($quality['evidence']['errors'] ?? [] as $err)
                    <p class="text-xs font-semibold text-destructive">{{ $err }}</p>
                @endforeach
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Declaration drift</p>
                @if($quality['drift']['available'] ?? false)
                    <p class="mt-1 text-sm font-semibold {{ $quality['drift']['errors'] === 0 ? 'text-success' : 'text-destructive' }}">{{ $quality['drift']['errors'] }} error(s) · {{ $quality['drift']['warnings'] }} warning(s)</p>
                    <p class="text-xs text-muted-foreground">Mind vs roles, registry and Bodies — details: <span class="font-mono">php artisan slice:drift</span></p>
                @else
                    <p class="mt-1 text-sm text-muted-foreground">No Mind recorded — drift is not measurable.</p>
                @endif
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Declaration history</p>
                @if($quality['history']['available'] ?? false)
                    <p class="mt-1 text-sm font-semibold text-foreground">{{ $quality['history']['entries'] }} entr(ies) · {{ $quality['history']['tracked'] }} declaration files tracked</p>
                    @foreach($quality['history']['latest'] as $h)
                        <p class="text-xs text-muted-foreground">{{ $h['recorded_at'] }} · {{ $h['actor'] }}{{ !empty($h['by']) ? ' (by '.$h['by'].')' : '' }} · {{ $h['changes'] }} change(s)</p>
                    @endforeach
                    <p class="text-xs text-muted-foreground">Diffs: <span class="font-mono">php artisan slice:history --diff=&lt;id&gt;</span></p>
                @else
                    <p class="mt-1 text-sm text-muted-foreground">Not available.</p>
                @endif
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Runtime portability</p>
                @if($quality['portability']['available'] ?? false)
                    @if($quality['portability']['clean'])
                        <p class="mt-1 text-sm font-semibold text-success">Runtime-neutral — {{ $quality['portability']['files_scanned'] }} declaration file(s) scanned, no framework leakage.</p>
                    @else
                        <p class="mt-1 text-sm font-semibold text-destructive">{{ $quality['portability']['findings'] }} finding(s) of framework leakage in the declarations.</p>
                        <p class="text-xs text-muted-foreground">Details: <span class="font-mono">php artisan slice:portability</span></p>
                    @endif
                    @if(($quality['portability']['bindings'] ?? 0) > 0)
                        <p class="text-xs text-muted-foreground">{{ $quality['portability']['bindings'] }} runtime binding(s) in Hearts (namespace lines) — expected.</p>
                    @endif
                @else
                    <p class="mt-1 text-sm text-muted-foreground">Not available.</p>
                @endif
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-border bg-card p-4 mb-6">
        <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Version control — declarations</h3>
        @if(($git['available'] ?? false))
            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-full bg-muted px-2 py-0.5 font-mono text-[10px]">branch: {{ $git['branch'] !== '' ? $git['branch'] : '(unknown)' }}</span>
                @if(($git['dirty_count'] ?? 0) === 0)
                    <span class="font-semibold text-success">All declaration files are committed — the Mind, Bodies and Hearts in Git match the files on disk.</span>
                @else
                    <span class="font-semibold text-warning">{{ $git['dirty_count'] }} declaration file(s) carry uncommitted changes:</span>
                @endif
            </div>
            @if(($git['dirty_count'] ?? 0) > 0)
                <ul class="mt-2 space-y-1">
                    @foreach(array_slice($git['dirty'], 0, 8) as $d)
                        <li class="font-mono text-[11px] text-muted-foreground"><span class="text-foreground/70">{{ $d['status'] === '??' ? 'untracked' : $d['status'] }}</span> {{ $d['path'] }}</li>
                    @endforeach
                    @if($git['dirty_count'] > 8)
                        <li class="text-[11px] text-muted-foreground">… and {{ $git['dirty_count'] - 8 }} more.</li>
                    @endif
                </ul>
            @endif
            @if(!empty($git['last_commit']))
                <p class="mt-2 text-xs text-muted-foreground">Last declaration commit: <span class="font-mono">{{ $git['last_commit']['hash'] }}</span> {{ $git['last_commit']['subject'] }} ({{ $git['last_commit']['when'] }})</p>
            @endif
        @else
            <p class="mt-1 text-xs leading-relaxed text-muted-foreground">{{ $git['reason'] ?? 'Git state is not available.' }}</p>
        @endif
    </div>

    <div class="grid gap-4 lg:grid-cols-2 pb-6">
        <div class="min-w-0 rounded-xl border border-border bg-card p-4">
            <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Recent audit activity</h3>
            <p class="mt-1 text-xs text-muted-foreground">
                Summary: {{ $audit_summary['entries'] }} recent entries
                @foreach(array_slice($audit_summary['actions'], 0, 4, true) as $action => $count)
                    · {{ $action }} ({{ $count }})
                @endforeach
            </p>
            <ul class="mt-2 space-y-1.5">
                @forelse($audit as $entry)
                    <li class="text-xs"><span class="font-semibold text-foreground">{{ $entry['action'] ?? '' }}</span>
                        <span class="break-all text-muted-foreground">{{ $entry['slice'] ?? '' }} {{ $entry['entity_type'] ?? '' }}#{{ $entry['entity_id'] ?? '' }} · {{ $entry['actor_email'] ?? 'system' }} · {{ $entry['created_at'] ?? '' }}</span></li>
                @empty
                    <li class="text-xs text-muted-foreground">No audit entries.</li>
                @endforelse
            </ul>
        </div>

        <div class="min-w-0 rounded-xl border border-border bg-card p-4">
            <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Access review</h3>
            <ul class="mt-2 space-y-2">
                @foreach($access as $entry)
                    <li class="text-sm">
                        <span class="font-semibold text-foreground">{{ $entry['user'] }}</span>
                        <span class="text-xs text-muted-foreground">{{ $entry['email'] }}</span>
                        <p class="text-xs text-muted-foreground">Roles: {{ $entry['roles'] === [] ? '—' : implode(', ', $entry['roles']) }}</p>
                        @foreach($entry['flags'] as $flag)
                            <p class="text-xs font-semibold text-warning"><x-ui.icon name="icon:warning" /> {{ $flag }}</p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>

<script>
function operateStudio() {
    return {
        busy: false,
        created: '',
        error: '',
        drillStatus: '',
        backups: [],
        releaseStatus: @js($releaseStatus ?? null),
        envDrift: @js($envDrift ?? null),
        driftTargetPath: '',
        driftError: '',
        streamOutput: [],
        async post(url) {
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                body: '{}',
            });
            return res.json();
        },
        approvalStatus: '',
        async decideApproval(id, decision) {
            this.busy = true;
            try {
                const url = @js(route('laraslice.studio.approval_decide', ['id' => '__ID__'])).replace('__ID__', id);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                    body: JSON.stringify({ decision }),
                });
                const data = await res.json();
                if (data.success) {
                    this.approvalStatus = 'Proposal ' + decision + 'd. Reloading Operate…';
                    const card = document.getElementById('approval-' + id);
                    if (card) card.remove();
                } else {
                    this.approvalStatus = data.error || 'Decision failed.';
                }
            } finally { this.busy = false; }
        },
        async refreshReleaseStatus() {
            this.busy = true;
            try {
                const res = await fetch(@js(route('laraslice.studio.operate_release_status')));
                this.releaseStatus = await res.json();
            } finally { this.busy = false; }
        },
        async compareEnvDrift() {
            this.busy = true;
            this.driftError = '';
            try {
                const url = @js(route('laraslice.studio.operate_drift')) + '?target_path=' + encodeURIComponent(this.driftTargetPath || '');
                const res = await fetch(url);
                const data = await res.json();
                if (!res.ok && data.error) { this.driftError = data.error; return; }
                this.envDrift = data;
            } finally { this.busy = false; }
        },
        async runBackup() {
            this.busy = true;
            this.error = '';
            this.streamOutput = [];
            try {
                const res = await fetch(@js(route('laraslice.studio.operate_backup_stream')), {
                    method: 'POST',
                    headers: { 'Accept': 'text/event-stream', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                    body: '{}',
                });
                if (!res.ok) throw new Error('Backup request failed');
                const reader = res.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';
                while (true) {
                    const chunk = await reader.read();
                    if (chunk.done) break;
                    buffer += decoder.decode(chunk.value, { stream: true });
                    let boundary;
                    while ((boundary = buffer.indexOf('\n\n')) >= 0) {
                        const block = buffer.slice(0, boundary);
                        buffer = buffer.slice(boundary + 2);
                        const line = block.replace(/^data:\s*/, '');
                        if (!line) continue;
                        try {
                            const event = JSON.parse(line);
                            if (event.line) this.streamOutput.push(event.line);
                            if (event.error) this.error = event.line;
                            if (event.done) {
                                const refreshed = await this.post(@js(route('laraslice.studio.operate_backup')));
                                this.created = refreshed.created || '';
                                this.backups = refreshed.backups || [];
                            }
                        } catch (_) {}
                    }
                }
            } catch (e) {
                this.error = 'Backup failed before a response was received.';
            }
            this.busy = false;
        },
        async runBackupDrill() {
            this.busy = true;
            this.error = '';
            this.drillStatus = 'Running verify-only backup/restore drill…';
            try {
                const data = await this.post(@js(route('laraslice.studio.operate_backup_drill')));
                if (!data.success) this.error = data.error || 'Backup/restore drill failed.';
                const drill = data.drill;
                this.drillStatus = drill ? 'Drill recorded: '+drill.created.length+' file(s) verified; '+drill.failed.length+' failed.' : '';
                this.backups = data.backups || [];
            } catch (e) {
                this.error = 'Backup/restore drill failed before a response was received.';
                this.drillStatus = '';
            }
            this.busy = false;
        },
        async generateManual() {
            this.busy = true;
            const data = await this.post(@js(route('laraslice.studio.operate_manual')));
            const blob = new Blob([data.markdown || ''], { type: 'text/markdown' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'operator-manual.md';
            a.click();
            URL.revokeObjectURL(a.href);
            this.busy = false;
        },
    };
}
</script>

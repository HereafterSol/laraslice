{{-- Phase 1 item 3 (Decision 9): History screen. Declaration
     changes from the git-lite ledger (DeclarationHistory):
     who/when/what per entry, unified diff on demand, and a
     revert path that shows its plan — including the
     down-migration consequences — before it runs. --}}
<div class="space-y-4" id="history-panel">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="text-base font-bold text-foreground">Declaration history</h2>
            <p class="text-xs text-muted-foreground">Every change to the declarations that define this system — slice manifests, the Mind, UI specs. Reverting restores declaration files only; it never runs migrations.</p>
        </div>
        <span class="rounded-full bg-muted px-2.5 py-1 text-[11px] font-semibold text-muted-foreground">{{ count($entries) }} entries</span>
    </div>

    @if ($entries === [])
        <div class="rounded-xl border border-border bg-card p-6 text-center">
            <p class="text-sm font-semibold text-foreground">No declaration changes recorded yet</p>
            <p class="mt-1 text-xs text-muted-foreground">History is recorded automatically when declarations change (slice sync, Studio saves, plan applies). Make a change and it will appear here.</p>
        </div>
    @endif

    <div class="space-y-3">
        @foreach ($entries as $entry)
            <article class="rounded-xl border border-border bg-card p-4 shadow-xs" data-history-entry="{{ $entry['id'] }}">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-mono text-xs font-bold text-foreground">{{ $entry['id'] }}</span>
                    <span class="text-[11px] text-muted-foreground">{{ $entry['recorded_at'] ?? '' }}</span>
                    <span class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">{{ $entry['actor'] ?? '' }}</span>
                    @if (! empty($entry['by']))
                        <span class="text-[11px] text-muted-foreground">by {{ $entry['by'] }}</span>
                    @endif
                    <span class="ms-auto flex flex-wrap gap-1.5">
                        <button type="button" class="history-diff-btn inline-flex min-h-8 items-center rounded-lg border border-border px-2.5 py-1 text-[11px] font-semibold hover:bg-muted cursor-pointer" data-entry="{{ $entry['id'] }}">View diff</button>
                        @if ($canRevert)
                            <button type="button" class="history-plan-btn inline-flex min-h-8 items-center rounded-lg border border-border px-2.5 py-1 text-[11px] font-semibold hover:bg-muted cursor-pointer" data-entry="{{ $entry['id'] }}">Revert plan</button>
                        @endif
                    </span>
                </div>
                <ul class="mt-2 space-y-0.5">
                    @foreach ($entry['changes'] ?? [] as $change)
                        <li class="flex items-center gap-2 text-[11px]">
                            <span class="rounded px-1.5 py-0.5 font-mono font-bold {{ $change['kind'] === 'added' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : ($change['kind'] === 'removed' ? 'bg-destructive/10 text-destructive' : 'bg-amber-500/10 text-amber-700 dark:text-amber-300') }}">{{ $change['kind'] }}</span>
                            <span class="font-mono break-all">{{ $change['path'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="history-detail mt-3 hidden">
                    <pre class="max-h-96 overflow-auto rounded-lg bg-muted/50 p-3 text-[11px] leading-relaxed whitespace-pre-wrap"></pre>
                    <div class="history-revert-actions mt-2 hidden flex-wrap items-center gap-2">
                        <button type="button" class="history-revert-btn inline-flex min-h-9 items-center rounded-lg bg-destructive px-3 py-1.5 text-[11px] font-bold text-white hover:opacity-90 cursor-pointer" data-entry="{{ $entry['id'] }}">Revert declarations to this entry</button>
                        <span class="text-[11px] text-muted-foreground">Files are restored; migrations are not run. The revert is itself recorded as a new entry.</span>
                    </div>
                    <p class="history-status mt-2 hidden text-[11px] font-semibold"></p>
                </div>
            </article>
        @endforeach
    </div>
</div>

<script>
(function () {
    const root = document.getElementById('history-panel');
    if (!root || root.dataset.bound) return;
    root.dataset.bound = '1';
    const csrf = document.querySelector('meta[name=csrf-token]')?.content ?? '';
    const diffUrl = @js(route('laraslice.wizard.declaration_history_diff'));
    const planUrl = @js(route('laraslice.wizard.declaration_history_revert_plan'));
    const revertUrl = @js(route('laraslice.wizard.declaration_history_revert'));

    function detail(article) { return article.querySelector('.history-detail'); }
    function show(article, text) {
        const d = detail(article);
        d.classList.remove('hidden');
        d.querySelector('pre').textContent = text;
        return d;
    }
    root.addEventListener('click', async (e) => {
        const diffBtn = e.target.closest('.history-diff-btn');
        const planBtn = e.target.closest('.history-plan-btn');
        const revertBtn = e.target.closest('.history-revert-btn');
        const btn = diffBtn || planBtn || revertBtn;
        if (!btn) return;
        const article = btn.closest('[data-history-entry]');
        const id = btn.dataset.entry;
        if (diffBtn) {
            show(article, 'Loading diff…');
            try {
                const res = await fetch(diffUrl + '?id=' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                const text = Object.entries(data.diffs || {}).map(([p, d]) => d).join('\n\n');
                show(article, text || '(no diff available)');
            } catch (err) { show(article, 'Could not load the diff.'); }
        }
        if (planBtn) {
            const d = show(article, 'Loading revert plan…');
            try {
                const res = await fetch(planUrl + '?id=' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                const lines = [];
                if ((data.actions || []).length === 0) lines.push('Already at this state — nothing to restore.');
                (data.actions || []).forEach(a => lines.push(a.action.toUpperCase() + '  ' + a.path));
                if ((data.down_migration_plan || []).length) {
                    lines.push('', 'Down-migration plan (NOT executed by revert):');
                    data.down_migration_plan.forEach(l => lines.push('  • ' + l));
                }
                show(article, lines.join('\n'));
                const actions = d.querySelector('.history-revert-actions');
                if ((data.actions || []).length > 0) { actions.classList.remove('hidden'); actions.classList.add('flex'); }
            } catch (err) { show(article, 'Could not load the revert plan.'); }
        }
        if (revertBtn) {
            if (!window.confirm('Revert declaration files to entry ' + id + '? Migrations are not run.')) return;
            const d = detail(article);
            const status = d.querySelector('.history-status');
            status.classList.remove('hidden');
            status.textContent = 'Reverting…';
            try {
                const res = await fetch(revertUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ id })
                });
                const data = await res.json();
                if (res.ok && data.reverted) {
                    status.textContent = 'Reverted. Reloading history…';
                    window.location.reload();
                } else {
                    status.textContent = data.message || 'Revert failed.';
                }
            } catch (err) { status.textContent = 'Revert failed (network error).'; }
        }
    });
})();
</script>

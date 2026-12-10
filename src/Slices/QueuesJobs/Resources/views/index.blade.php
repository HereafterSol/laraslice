@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground">Queues</h1>
            <p class="text-sm text-muted-foreground">Queue health first, then failed jobs and the declared job registry — governed over the database queue's own tables.</p>
        </div>
        <p class="text-xs text-muted-foreground">Updated {{ $updatedAt->format('H:i:s') }} · refreshes every 30s</p>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['pending_total'] }}</div><div class="text-sm text-muted-foreground">Pending jobs</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['failed_total'] }}</div><div class="text-sm text-muted-foreground">Failed jobs</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['oldest_pending_age_seconds'] ?? '—' }}@if ($health['oldest_pending_age_seconds'] !== null)s @endif</div><div class="text-sm text-muted-foreground">Oldest pending age</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-sm">@forelse ($health['queues'] as $queue => $count)<div>{{ $queue }}: <strong>{{ $count }}</strong></div>@empty <span class="text-muted-foreground">No pending jobs</span>@endforelse</div><div class="text-sm text-muted-foreground">Pending per queue</div></div>
    </div>

    <nav class="flex gap-1 border-b" aria-label="Queues sections">
        @foreach (['overview' => 'Overview', 'failed' => 'Failed'.($failedTotal ? " ({$failedTotal})" : ''), 'registry' => 'Registry'] as $key => $label)
            <a href="{{ route('queues.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif class="px-4 py-2 text-sm font-medium border-b-2 -mb-px {{ $tab === $key ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if ($tab === 'overview')
        <div class="rounded-xl border bg-card p-4 space-y-2">
            <h2 class="text-sm font-semibold">Recent failures</h2>
            @forelse (array_slice($failed, 0, 5) as $row)
                <div class="flex items-center justify-between gap-3 text-sm">
                    <span class="min-w-0"><span class="font-medium">{{ $row['name'] ?? $row['job'] }}</span><span class="block text-xs text-muted-foreground break-all">{{ $row['job'] }}</span></span>
                    <span class="text-muted-foreground shrink-0">{{ $row['queue'] }} · {{ $row['failed_at'] }} · <a href="{{ route('queues.index', ['tab' => 'failed']) }}" class="font-medium text-foreground underline underline-offset-4">Retry</a></span>
                </div>
            @empty
                <p class="text-sm text-muted-foreground">No failed jobs. Queue is healthy.</p>
            @endforelse
            @if ($failedTotal > 0)
                <a href="{{ route('queues.index', ['tab' => 'failed']) }}" class="inline-block text-sm font-medium underline underline-offset-4">Review all failed jobs</a>
            @endif
        </div>
    @endif

    @if ($tab === 'registry')
    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">Job</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Queue</th><th class="px-4 py-3">Attempts</th><th class="px-4 py-3">Timeout</th><th class="px-4 py-3">Backoff (s)</th></tr></thead>
            <tbody>
            @forelse ($registry as $entry)
                <tr class="border-b">
                    <td class="px-4 py-3">{{ $entry['job'] ?? '' }}</td>
                    <td class="px-4 py-3">{{ $entry['name'] ?? '' }}</td>
                    <td class="px-4 py-3">{{ $entry['queue'] ?? '' }}</td>
                    <td class="px-4 py-3">{{ $entry['attempts'] ?? '' }}</td>
                    <td class="px-4 py-3">{{ $entry['timeout'] ?? '' }}s</td>
                    <td class="px-4 py-3">{{ implode(', ', (array) ($entry['backoff'] ?? [])) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-3">No jobs registered.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif

    @if ($tab === 'failed')
    <x-ui.facet-bar :action="route('queues.index')" search-name="q" :search-value="$q" search-placeholder="Search failed jobs (job, queue or error)…" />

    <form method="POST" action="{{ route('queues.failed.bulk-retry') }}">
        @csrf
        <x-ui.bulk-action-bar>
            <button type="submit" class="text-sm font-medium" onclick="return confirm('Requeue the selected failed jobs?')">Retry selected</button>
        </x-ui.bulk-action-bar>
    </form>

    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3"><span class="sr-only">Select</span></th><th class="px-4 py-3">Failed job</th><th class="px-4 py-3">Queue</th><th class="px-4 py-3">Registered</th><th class="px-4 py-3">Exception</th><th class="px-4 py-3">Failed at</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @forelse ($failed as $row)
                <tr class="border-b">
                    <td class="px-4 py-3">@if ($canEdit)<x-ui.checkbox data-bulk-item value="{{ $row['id'] }}" aria-label="Select failed job {{ $row['job'] }}" />@endif</td>
                    <td class="px-4 py-3"><span class="font-medium">{{ $row['name'] ?? $row['job'] }}</span><span class="block text-xs text-muted-foreground break-all">{{ $row['job'] }}</span></td>
                    <td class="px-4 py-3">{{ $row['queue'] }}</td>
                    <td class="px-4 py-3">{{ $row['registered'] ? 'yes' : 'unregistered' }}</td>
                    <td class="px-4 py-3">{{ \Illuminate\Support\Str::limit($row['exception_excerpt'], 120) }}</td>
                    <td class="px-4 py-3">{{ $row['failed_at'] }}</td>
                    <td class="px-4 py-3">
                        @if ($canEdit)
                        <span class="inline-flex items-center gap-3">
                        <x-ui.inspection-drawer title="Failed job detail">
                            <x-slot name="trigger"><span class="text-sm font-medium underline underline-offset-4">Inspect</span></x-slot>
                            <dl class="space-y-3 text-sm">
                                <div><dt class="text-muted-foreground">Job</dt><dd class="font-medium">{{ $row['job'] }}</dd></div>
                                <div><dt class="text-muted-foreground">Connection / queue</dt><dd>{{ $row['connection'] ?? '—' }} / {{ $row['queue'] ?? '—' }}</dd></div>
                                <div><dt class="text-muted-foreground">Failed at</dt><dd>{{ $row['failed_at'] }}</dd></div>
                                <div><dt class="text-muted-foreground">Exception</dt><dd><pre class="whitespace-pre-wrap break-words text-xs bg-muted/50 rounded-lg p-3 max-h-64 overflow-y-auto">{{ $row['exception'] }}</pre></dd></div>
                                <div><dt class="text-muted-foreground">Payload</dt><dd><pre class="whitespace-pre-wrap break-words text-xs bg-muted/50 rounded-lg p-3 max-h-64 overflow-y-auto">{{ $row['payload'] }}</pre></dd></div>
                            </dl>
                        </x-ui.inspection-drawer>
                        <form method="POST" action="{{ route('queues.failed.retry', $row['id']) }}" class="inline">@csrf<button type="submit" class="text-sm font-medium">Retry</button></form>
                        <form method="POST" action="{{ route('queues.failed.forget', $row['id']) }}" class="inline" onsubmit="return confirm('Forget this failed job? It cannot be retried afterwards.')">@csrf<button type="submit" class="text-sm font-medium">Forget</button></form>
                        </span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-6 text-center text-muted-foreground">{{ $q !== '' ? 'No failed jobs match your search.' : 'No failed jobs.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif
</div>
<script>
    // Declared freshness (Horizon pattern, DB queue): soft reload
    // every 30s unless a drawer/dialog is open.
    setTimeout(() => { if (!document.querySelector('[data-state="open"]')) window.location.reload(); }, 30000);
</script>
@endsection

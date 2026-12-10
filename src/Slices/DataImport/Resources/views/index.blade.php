@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-foreground">Data Import</h1>
        <p class="text-sm text-muted-foreground">One guided flow: choose &amp; upload, review the dry-run, then commit. Dry-run writes nothing; commit writes valid rows and reports every skip.</p>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @error('file')<div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">{{ $message }}</div>@enderror

    <ol class="flex flex-wrap gap-2" aria-label="Import steps">
        @foreach ([1 => 'Choose & upload', 2 => 'Dry-run report', 3 => 'Commit'] as $n => $label)
            <li class="flex items-center gap-2 px-3 py-1.5 rounded-full text-sm font-medium {{ $step === $n ? 'bg-primary text-primary-foreground' : ($step > $n ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground') }}" @if ($step === $n) aria-current="step" @endif>
                <span class="flex items-center justify-center size-5 rounded-full bg-background/20 text-xs font-bold">{{ $n }}</span> {{ $label }}
            </li>
        @endforeach
    </ol>

    <div class="rounded-xl border bg-card divide-y">
        @forelse ($definitions as $name => $definition)
            <details class="px-4 py-3" @if ($loop->first) open @endif>
                <summary class="cursor-pointer">
                    <span class="text-sm font-medium">{{ $name }}</span>
                    <span class="block text-xs text-muted-foreground">Target {{ $definition['target'] }} · natural key {{ implode(', ', $definition['natural_key']) }} · duplicates: {{ $definition['mode'] === 'update' ? 'update existing' : 'skip existing' }}</span>
                </summary>
                <table class="w-full text-sm mt-3">
                    <thead><tr class="border-b text-left"><th class="py-2 pe-3">File column</th><th class="py-2 pe-3">Becomes</th><th class="py-2">Transform</th></tr></thead>
                    <tbody>
                    @foreach ($definition['mapping'] as $column => $spec)
                        <tr class="border-b last:border-0"><td class="py-1.5 pe-3 font-medium">{{ $column }}</td><td class="py-1.5 pe-3">{{ $spec['field'] }}</td><td class="py-1.5 text-muted-foreground">{{ $spec['transform'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <a href="{{ route('dataimport.template', $name) }}" class="inline-block mt-2 text-sm font-medium underline underline-offset-4">Download template (.csv)</a>
            </details>
        @empty
            <div class="px-4 py-3 text-sm text-muted-foreground">No definitions declared.</div>
        @endforelse
    </div>

    <form method="POST" action="{{ route('dataimport.dry-run') }}" enctype="multipart/form-data" class="p-4 rounded-xl border bg-card flex flex-wrap items-end gap-3">
        @csrf
        <label class="flex flex-col gap-1 text-sm"><span>Definition</span>
            <select name="definition" class="px-3 py-2 rounded-lg border bg-background text-sm">
                @foreach ($definitions as $name => $definition)<option value="{{ $name }}" @if ($importDefinition === $name) selected @endif>{{ $name }}</option>@endforeach
            </select>
        </label>
        <label class="flex flex-col gap-1 text-sm"><span>File (CSV or XLSX)</span><input type="file" name="file" required accept=".csv,.xlsx" class="text-sm"></label>
        <button type="submit" class="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium">Run dry run</button>
    </form>

    @if ($report)
        <div class="rounded-xl border bg-card p-4 space-y-4">
            <div class="text-sm font-semibold">{{ $reportMode === 'dry_run' ? 'Dry-run report — nothing was written' : 'Import report' }}</div>
            <div class="grid grid-cols-3 md:grid-cols-5 gap-3">
                @foreach (['total' => 'Total', 'valid' => 'Valid', 'written' => 'Written', 'skipped' => 'Skipped', 'updated' => 'Updated'] as $key => $label)
                    <div class="p-3 rounded-lg border"><div class="text-xl font-bold">{{ $report[$key] }}</div><div class="text-xs text-muted-foreground">{{ $label }}</div></div>
                @endforeach
            </div>
            @if (! empty($report['errors']))
                <div>
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-semibold">Row errors ({{ count($report['errors']) }})</h3>
                        <a href="{{ route('dataimport.report.errors') }}" class="text-sm font-medium underline underline-offset-4">Download error file (.csv)</a>
                    </div>
                    <div class="mt-2 max-h-64 overflow-y-auto rounded-lg border">
                        <table class="w-full text-sm">
                            <thead><tr class="border-b text-left"><th class="px-3 py-2">Line</th><th class="px-3 py-2">Field</th><th class="px-3 py-2">Problem</th></tr></thead>
                            <tbody>
                            @foreach ($report['errors'] as $error)
                                <tr class="border-b last:border-0"><td class="px-3 py-1.5">Line {{ $error['line'] }}</td><td class="px-3 py-1.5">{{ $error['field'] }}</td><td class="px-3 py-1.5 text-red-600">{{ $error['code'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
            @if ($reportMode === 'dry_run')
                <form method="POST" action="{{ route('dataimport.commit') }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="hidden" name="definition" value="{{ $importDefinition }}">
                    <input type="hidden" name="import_token" value="{{ $importToken }}">
                    <span class="text-sm text-muted-foreground">Committing <strong class="text-foreground">{{ $importFilename }}</strong> — valid rows are written, error rows are skipped.</span>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium" onclick="return confirm('Commit this import now?')">Commit import</button>
                </form>
            @endif
        </div>
    @endif

    <div class="rounded-xl border bg-card divide-y">
        <div class="px-4 py-3 text-sm font-semibold">Import history</div>
        @forelse ($runs as $run)
            <div class="px-4 py-3 flex items-center justify-between gap-4">
                <div>
                    <div class="text-sm font-medium">{{ $run->definition }}
                        <span class="ms-1 px-2 py-0.5 rounded-full text-xs font-semibold {{ $run->mode === 'commit' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground' }}">{{ $run->mode === 'commit' ? 'Committed' : 'Dry run' }}</span>
                    </div>
                    <div class="text-xs text-muted-foreground">
                        @php $actorName = null; if (preg_match('/^principal:(\d+)$/', (string) $run->created_by, $m)) { $actorName = \LaraSlice\Slices\Users\Models\User::find((int) $m[1])?->name; } @endphp
                        @php $errCount = is_array($run->errors) ? count($run->errors) : (is_string($run->errors) ? count(json_decode($run->errors, true) ?: []) : 0); @endphp
                        By {{ $actorName ?? $run->created_by }} · {{ $run->created_at?->toDateTimeString() }} · total {{ $run->total }} · written {{ $run->written }} · skipped {{ $run->skipped }} · updated {{ $run->updated }}@if ($errCount > 0) · {{ $errCount }} errors @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="px-4 py-3 text-sm text-muted-foreground">No imports yet.</div>
        @endforelse
    </div>
</div>
@endsection

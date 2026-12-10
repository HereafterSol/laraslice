@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-foreground">API Tokens</h1>
        <p class="text-sm text-muted-foreground">Scoped, expiring API tokens. A token's plaintext is shown exactly once, at issue; revocation is a state, never a delete.</p>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($plainToken)
        <div id="token-reveal" class="p-4 rounded-xl border-2 border-primary/40 bg-card space-y-3" role="alert">
            <p class="text-sm font-semibold">Your new token — copy it now, it will not be shown again:</p>
            <div class="flex flex-wrap items-center gap-2">
                <code id="plain-token-value" class="flex-1 min-w-64 break-all text-sm bg-muted/50 rounded-lg px-3 py-2">{{ $plainToken }}</code>
                <button type="button" id="copy-token" class="px-3 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium">Copy</button>
                <button type="button" id="dismiss-token" class="px-3 py-2 rounded-lg border text-sm font-medium">I have copied it</button>
            </div>
        </div>
        <script>
        (function () {
            var copy = document.getElementById('copy-token');
            copy && copy.addEventListener('click', function () {
                var text = document.getElementById('plain-token-value').textContent.trim();
                if (navigator.clipboard) { navigator.clipboard.writeText(text); copy.textContent = 'Copied'; }
            });
            var dismiss = document.getElementById('dismiss-token');
            dismiss && dismiss.addEventListener('click', function () {
                document.getElementById('token-reveal').remove();
            });
        })();
        </script>
    @endif

    <form method="POST" action="{{ route('apitokens.store') }}" class="p-4 rounded-xl border bg-card space-y-3">
        @csrf
        <div class="flex flex-wrap items-end gap-3">
            <label class="flex flex-col gap-1 text-sm">
                <span>Label</span>
                <input type="text" name="label" required maxlength="100" class="border rounded-lg px-3 py-2" placeholder="ci-runner">
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>Expiry</span>
                <select name="expiry_preset" class="border rounded-lg px-3 py-2 bg-background">
                    <option value="30d" selected>30 days</option>
                    <option value="7d">7 days</option>
                    <option value="90d">90 days</option>
                    <option value="never">No expiry</option>
                    <option value="custom">Custom (minutes below)</option>
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span>Custom expiry (minutes)</span>
                <input type="number" name="expiry_minutes" min="0" class="border rounded-lg px-3 py-2">
            </label>
            <button type="submit" class="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium">Issue token</button>
        </div>
        <fieldset>
            <legend class="text-sm font-medium mb-1">Scopes</legend>
            <div class="flex flex-wrap gap-x-4 gap-y-1">
                @foreach ($scopeOptions as $scope)
                    <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="scopes[]" value="{{ $scope }}" checked> {{ $scope }}</label>
                @endforeach
                @if ($isPrivileged)
                    <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" name="scopes[]" value="*"> * (all scopes, privileged)</label>
                @endif
                <label class="inline-flex items-center gap-1.5 text-sm">Additional: <input type="text" name="scopes_text" maxlength="500" class="border rounded-lg px-2 py-1 text-sm" placeholder="space-separated"></label>
            </div>
            <p class="text-xs text-muted-foreground mt-1">Nothing ticked and no additional scopes = the configured default set.</p>
        </fieldset>
    </form>

    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b text-left">
                    <th class="px-4 py-3">Label</th>
                    @if ($isPrivileged)<th class="px-4 py-3">Owner</th>@endif
                    <th class="px-4 py-3">Scopes</th>
                    <th class="px-4 py-3">State</th>
                    <th class="px-4 py-3">Created</th>
                    <th class="px-4 py-3">Expires</th>
                    <th class="px-4 py-3">Last used</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tokens as $token)
                    @php $state = $token->state(); @endphp
                    <tr class="border-b">
                        <td class="px-4 py-3 font-medium">{{ $token->name }}</td>
                        @if ($isPrivileged)<td class="px-4 py-3">{{ $token->tokenable?->name ?? '—' }}<span class="block text-xs text-muted-foreground">{{ $token->tokenable?->email ?? '' }}</span></td>@endif
                        <td class="px-4 py-3">
                            @foreach ((array) $token->abilities as $ability)<span class="inline-block px-1.5 py-0.5 me-1 rounded bg-muted text-xs font-medium">{{ $ability }}</span>@endforeach
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $state === 'active' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : ($state === 'revoked' ? 'bg-red-500/10 text-red-700 dark:text-red-400' : 'bg-muted text-muted-foreground') }}">{{ ucfirst($state) }}</span>
                            @if ($token->revoked_at)<span class="block text-xs text-muted-foreground">{{ $token->revoked_at->toDateTimeString() }}@if ($token->revoked_reason) — {{ $token->revoked_reason }}@endif</span>@endif
                        </td>
                        <td class="px-4 py-3">{{ $token->created_at?->toDateTimeString() ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $token->expires_at?->toDateTimeString() ?? 'Never' }}</td>
                        <td class="px-4 py-3">{{ $token->last_used_at?->toDateTimeString() ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($token->revoked_at === null)
                                <form method="POST" action="{{ route('apitokens.revoke', $token->id) }}" onsubmit="return confirm('Revoke this token? It will stop working immediately.')">
                                    @csrf
                                    <button type="submit" class="text-red-600 hover:underline text-sm font-medium">Revoke</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-muted-foreground">No tokens yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div class="flex items-center gap-2 text-sm text-muted-foreground">
        <a href="{{ route('webhooks.index') }}" class="hover:text-foreground underline underline-offset-4">Webhooks</a>
        <span>/</span><span class="text-foreground">Endpoint</span>
    </div>

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground break-all">{{ $endpoint->url }}</h1>
            <p class="text-sm text-muted-foreground">Created {{ $endpoint->created_at?->toDateTimeString() }} · Signing secret fingerprint <code class="text-xs">{{ substr((string) $endpoint->secret_hash, 0, 12) }}…</code> (plaintext never shown)</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $endpoint->status === 'active' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-muted text-muted-foreground' }}">{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($endpoint->status) }}</span>
            @if ($canEdit && $endpoint->status === 'active')
            <form method="POST" action="{{ route('webhooks.disable', $endpoint->id) }}" onsubmit="return confirm('Disable this endpoint? Deliveries stop immediately.')">@csrf<button type="submit" class="text-sm font-medium text-red-600">Disable</button></form>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['total'] }}</div><div class="text-sm text-muted-foreground">Deliveries shown</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['delivered'] }}</div><div class="text-sm text-muted-foreground">Delivered</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['failed'] }}</div><div class="text-sm text-muted-foreground">Failed / dead</div></div>
        <div class="p-4 rounded-xl border bg-card"><div class="text-2xl font-bold">{{ $health['success_rate'] !== null ? $health['success_rate'].'%' : '—' }}</div><div class="text-sm text-muted-foreground">Success rate</div></div>
    </div>

    <div>
        <h2 class="text-sm font-semibold mb-2">Subscribed events</h2>
        <div class="flex flex-wrap gap-1.5">
            @forelse ((array) $endpoint->events as $event)
                <span class="px-2 py-0.5 rounded-full bg-muted text-xs font-medium">{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($event) }}</span>
            @empty
                <span class="text-sm text-muted-foreground">No events.</span>
            @endforelse
        </div>
    </div>

    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">Event</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Attempts</th><th class="px-4 py-3">Response</th><th class="px-4 py-3">When</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @forelse ($deliveries as $delivery)
                <tr class="border-b">
                    <td class="px-4 py-3">{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($delivery->event) }}</td>
                    <td class="px-4 py-3">{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($delivery->status) }}</td>
                    <td class="px-4 py-3">{{ $delivery->attempts }}</td>
                    <td class="px-4 py-3">{{ $delivery->response_code ?? '—' }}</td>
                    <td class="px-4 py-3">{{ $delivery->created_at?->toDateTimeString() }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-3">
                        <x-ui.inspection-drawer title="Delivery detail">
                            <x-slot name="trigger"><span class="text-sm font-medium underline underline-offset-4">Inspect</span></x-slot>
                            <dl class="space-y-2 text-sm">
                                <div><dt class="font-medium">Event</dt><dd>{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($delivery->event) }}</dd></div>
                                <div><dt class="font-medium">Status</dt><dd>{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($delivery->status) }}</dd></div>
                                <div><dt class="font-medium">Attempts</dt><dd>{{ $delivery->attempts }}</dd></div>
                                <div><dt class="font-medium">Response code</dt><dd>{{ $delivery->response_code ?? '—' }}</dd></div>
                                <div><dt class="font-medium">Next attempt</dt><dd>{{ $delivery->next_attempt_at?->toDateTimeString() ?? '—' }}</dd></div>
                                <div><dt class="font-medium">Idempotency key</dt><dd class="break-all text-xs">{{ $delivery->idempotency_key }}</dd></div>
                                <div><dt class="font-medium">Payload</dt><dd><pre class="whitespace-pre-wrap break-words text-xs bg-muted/50 rounded-lg p-3 max-h-48 overflow-y-auto">{{ $delivery->payload }}</pre></dd></div>
                                <div><dt class="font-medium">Response</dt><dd><pre class="whitespace-pre-wrap break-words text-xs bg-muted/50 rounded-lg p-3 max-h-32 overflow-y-auto">{{ $delivery->response_excerpt ?? '—' }}</pre></dd></div>
                            </dl>
                        </x-ui.inspection-drawer>
                        @if ($canEdit && in_array($delivery->status, ['dead', 'failed'], true))
                        <form method="POST" action="{{ route('webhooks.redrive', $delivery->id) }}">@csrf<button type="submit" class="text-sm font-medium">Redrive</button></form>
                        @endif
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-muted-foreground">No deliveries to this endpoint yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

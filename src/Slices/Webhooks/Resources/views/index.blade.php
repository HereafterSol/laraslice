@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-foreground">Webhooks</h1>
        <p class="text-sm text-muted-foreground">Signed outbound event deliveries. Endpoints are SSRF-checked at registration and again at delivery.</p>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">{{ $errors->first() }}</div>
    @endif

    @if ($canEdit)
    {{-- Fidelity sweep: blessed primitives throughout (the form
        was the last raw-<input> surface in the admin). --}}
    <x-ui.card>
        <x-ui.card-content class="space-y-3 pt-6">
            <form method="POST" action="{{ route('webhooks.store') }}" class="space-y-3">
                @csrf
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-64 flex-1 space-y-1.5">
                        <x-ui.label for="wh-url">URL (https)</x-ui.label>
                        <x-ui.input id="wh-url" type="text" name="url" required maxlength="2000" placeholder="https://example.com/hook" class="w-full" />
                    </div>
                    <div class="space-y-1.5">
                        <x-ui.label for="wh-secret">Signing secret</x-ui.label>
                        <x-ui.input id="wh-secret" type="password" name="secret" required maxlength="500" />
                    </div>
                    <x-ui.button type="submit">Register endpoint</x-ui.button>
                </div>
                <fieldset>
                    <legend class="mb-1.5 text-sm font-medium">Events</legend>
                    <div class="flex flex-wrap gap-x-4 gap-y-1.5">
                        @foreach ($events as $event)
                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-sm">
                                <x-ui.checkbox native name="events[]" value="{{ $event }}" />
                                {{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($event) }} <span class="text-xs text-muted-foreground">{{ $event }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </form>
        </x-ui.card-content>
    </x-ui.card>
    @endif

    <h2 class="text-base font-semibold text-foreground">Endpoints</h2>
    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">URL</th><th class="px-4 py-3">Events</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @forelse ($endpoints as $endpoint)
                <tr class="border-b">
                    <td class="px-4 py-3"><a href="{{ route('webhooks.show', $endpoint->id) }}" class="font-medium underline underline-offset-4">{{ $endpoint->url }}</a></td>
                    <td class="px-4 py-3">{{ collect((array) $endpoint->events)->map(fn ($e) => \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($e))->implode(', ') }}</td>
                    <td class="px-4 py-3"><x-ui.status-pill :status="$endpoint->status" :label="\LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($endpoint->status)" :color="$endpoint->status === 'active' ? null : 'slate'" /></td>
                    <td class="px-4 py-3">
                        @if ($canEdit && $endpoint->status === 'active')
                        <form method="POST" action="{{ route('webhooks.disable', $endpoint->id) }}">@csrf<button type="submit" class="text-sm font-medium underline underline-offset-4">Disable</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-3">No endpoints registered.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="text-base font-semibold text-foreground">Recent deliveries</h2>
    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">Event</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Attempts</th><th class="px-4 py-3">Response</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @forelse ($deliveries as $delivery)
                <tr class="border-b">
                    <td class="px-4 py-3">{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($delivery->event) }}</td>
                    <td class="px-4 py-3"><x-ui.status-pill :status="$delivery->status" :label="\LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($delivery->status)" :color="match ($delivery->status) { 'delivered' => 'emerald', 'pending' => 'amber', 'dead', 'failed' => 'rose', default => null }" /></td>
                    <td class="px-4 py-3">{{ $delivery->attempts }}</td>
                    <td class="px-4 py-3">{{ $delivery->response_code }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-3">
                        <x-ui.inspection-drawer title="Delivery detail">
                            <x-slot name="trigger"><span class="text-sm font-medium underline underline-offset-4">Inspect</span></x-slot>
                            <dl class="space-y-2 text-sm">
                                <div><dt class="font-medium">Event</dt><dd>{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::eventLabel($delivery->event) }}</dd></div>
                                <div><dt class="font-medium">Status</dt><dd>{{ \LaraSlice\Slices\Webhooks\Services\WebhookService::statusLabel($delivery->status) }}</dd></div>
                                <div><dt class="font-medium">Attempts</dt><dd>{{ $delivery->attempts }}</dd></div>
                                <div><dt class="font-medium">Response code</dt><dd>{{ $delivery->response_code ?? '—' }}</dd></div>
                                <div><dt class="font-medium">Endpoint</dt><dd class="break-all">{{ $delivery->endpoint?->url ?? '—' }}</dd></div>
                                <div><dt class="font-medium">Next attempt</dt><dd>{{ $delivery->next_attempt_at?->toDateTimeString() ?? '—' }}</dd></div>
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
                <tr><td colspan="5" class="px-4 py-3">No deliveries yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

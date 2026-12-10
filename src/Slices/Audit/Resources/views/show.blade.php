@extends('layouts.app')

@section('content')
<div class="w-full max-w-5xl mx-auto space-y-6">
    <div>
        <a href="{{ route('audit.index') }}" class="text-sm underline underline-offset-4">Back to Audit Log</a>
        <h1 class="text-2xl font-bold tracking-tight text-foreground mt-2">{{ \LaraSlice\Slices\Audit\Controllers\AuditWebController::actionLabel($entry['action']) }}</h1>
        <p class="text-sm text-muted-foreground">
            {{ \LaraSlice\Slices\Audit\Controllers\AuditWebController::actorLabel($entry) }} · {{ $entry['at'] }}
            @if ($entry['entity_kind']) · {{ \Illuminate\Support\Str::headline($entry['entity_kind']) }}{{ $entry['entity_id'] ? ' #' . $entry['entity_id'] : '' }} @endif
        </p>
    </div>

    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title>What changed</x-ui.card-title>
            <x-ui.card-description>Field-by-field difference recorded with this entry.</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content>
            @if (! empty($entry['diffs']))
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-muted-foreground">
                            <th class="py-2 pe-4 font-medium text-start">Field</th>
                            <th class="py-2 pe-4 font-medium text-start">Before</th>
                            <th class="py-2 font-medium text-start">After</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entry['diffs'] as $field => $diff)
                            <tr class="border-b last:border-0">
                                <td class="py-2 pe-4 font-medium">{{ \Illuminate\Support\Str::headline($field) }}</td>
                                <td class="py-2 pe-4">{{ is_scalar($diff['from']) || $diff['from'] === null ? ($diff['from'] ?? '—') : json_encode($diff['from']) }}</td>
                                <td class="py-2">{{ is_scalar($diff['to']) || $diff['to'] === null ? ($diff['to'] ?? '—') : json_encode($diff['to']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p class="text-sm text-muted-foreground">This entry records an action without field changes.</p>
            @endif
        </x-ui.card-content>
    </x-ui.card>

    <x-ui.card>
        <x-ui.card-header>
            <x-ui.card-title>Integrity</x-ui.card-title>
            <x-ui.card-description>The trail is hash-chained: editing or deleting an entry breaks the chain.</x-ui.card-description>
        </x-ui.card-header>
        <x-ui.card-content class="space-y-2 text-sm">
            <p>Chain status: <strong>{{ $chainValid ? 'Verified — chain intact' : 'Broken — investigate immediately' }}</strong></p>
            @if ($entry['ip']) <p>IP address: {{ $entry['ip'] }}</p> @endif
            @if ($entry['slice']) <p>Recorded by: {{ \Illuminate\Support\Str::headline($entry['slice']) }}</p> @endif
        </x-ui.card-content>
    </x-ui.card>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground">Audit Log</h1>
            <p class="text-sm text-muted-foreground">Every significant action, recorded. Entries are append-only and hash-chained.</p>
        </div>
        <a href="{{ route('audit.export', $filters) }}" class="inline-flex items-center gap-2 text-sm font-medium underline underline-offset-4">Export CSV</a>
    </div>

    <x-ui.card>
        <x-ui.card-content class="pt-6 space-y-4">
            {{-- Fidelity sweep: explicit facet widths so Filter +
                Clear stay on the bar instead of Clear orphaning
                onto its own row. --}}
            <x-ui.facet-bar :action="route('audit.index')">
                <div class="min-w-40 flex-1 space-y-1.5">
                    <x-ui.label for="f-action">Action</x-ui.label>
                    <x-ui.input id="f-action" type="text" name="action" :value="$filters['action'] ?? ''" placeholder="e.g. login" class="w-full" />
                </div>
                <div class="min-w-40 flex-1 space-y-1.5">
                    <x-ui.label for="f-actor">Actor</x-ui.label>
                    <x-ui.input id="f-actor" type="text" name="actor" :value="$filters['actor'] ?? ''" placeholder="Name or email" class="w-full" />
                </div>
                <div class="w-40 space-y-1.5">
                    <x-ui.label for="f-kind">Target type</x-ui.label>
                    <x-ui.input id="f-kind" type="text" name="entity_kind" :value="$filters['entity_kind'] ?? ''" placeholder="e.g. party" class="w-full" />
                </div>
                <div class="w-40 space-y-1.5">
                    <x-ui.label for="f-from">From</x-ui.label>
                    <x-ui.input id="f-from" type="date" name="at_from" :value="$filters['at_from'] ?? ''" class="w-full" />
                </div>
                <div class="w-40 space-y-1.5">
                    <x-ui.label for="f-to">To</x-ui.label>
                    <x-ui.input id="f-to" type="date" name="at_to" :value="$filters['at_to'] ?? ''" class="w-full" />
                </div>
            </x-ui.facet-bar>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-muted-foreground">
                            <th class="py-2 pe-4 font-medium text-start">Time</th>
                            <th class="py-2 pe-4 font-medium text-start">Actor</th>
                            <th class="py-2 pe-4 font-medium text-start">Action</th>
                            <th class="py-2 pe-4 font-medium text-start">Target</th>
                            <th class="py-2 font-medium text-start">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b last:border-0">
                                <td class="py-2 pe-4 whitespace-nowrap">{{ $row['at'] }}</td>
                                <td class="py-2 pe-4">{{ \LaraSlice\Slices\Audit\Controllers\AuditWebController::actorLabel($row) }}</td>
                                <td class="py-2 pe-4">{{ \LaraSlice\Slices\Audit\Controllers\AuditWebController::actionLabel($row['action']) }}</td>
                                <td class="py-2 pe-4">{{ $row['entity_kind'] ? \Illuminate\Support\Str::headline($row['entity_kind']) . ($row['entity_id'] ? ' #' . $row['entity_id'] : '') : '—' }}</td>
                                <td class="py-2"><a href="{{ route('audit.show', $row['id']) }}" class="underline underline-offset-4 font-medium">View</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-muted-foreground">No events match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>{{ $rows->links() }}</div>
        </x-ui.card-content>
    </x-ui.card>
</div>
@endsection

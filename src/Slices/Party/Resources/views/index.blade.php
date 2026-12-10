@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground">Parties</h1>
            <p class="text-sm text-muted-foreground">People and organizations — the identity root. A party is who someone is; logins are linked to it.</p>
        </div>
        @if ($canManage)
            <x-ui.button href="{{ route('parties.create') }}">New party</x-ui.button>
        @endif
    </div>

    @if (session('success'))
        <div role="status" class="p-4 rounded-xl border border-success/30 bg-success/10 text-success text-sm font-medium">{{ session('success') }}</div>
    @endif

    {{-- Fidelity pass D6 (Stripe customers pattern): dense rows —
        avatar-initials, kind badge, status pill, members, created —
        and SELECT facets, never free-text plumbing inputs. --}}
    <form method="GET" action="{{ route('parties.index') }}" class="flex flex-wrap items-center gap-2">
        <x-ui.label for="f-q" class="sr-only">Search</x-ui.label>
        <x-ui.input id="f-q" type="text" name="q" :value="$filters['q'] ?? ''" placeholder="Search by name" class="w-56" />
        <x-ui.label for="f-type" class="sr-only">Kind</x-ui.label>
        <select id="f-type" name="type" class="h-9.5 rounded-lg border border-border bg-background px-2.5 text-sm text-foreground">
            <option value="">All kinds</option>
            <option value="person" @selected(($filters['type'] ?? '') === 'person')>Person</option>
            <option value="organization" @selected(($filters['type'] ?? '') === 'organization')>Organization</option>
        </select>
        <x-ui.label for="f-status" class="sr-only">Status</x-ui.label>
        <select id="f-status" name="status" class="h-9.5 rounded-lg border border-border bg-background px-2.5 text-sm text-foreground">
            <option value="">All statuses</option>
            @foreach (['active', 'suspended', 'deactivated', 'anonymised', 'purged'] as $status)
                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <x-ui.button type="submit" variant="outline" size="sm">Filter</x-ui.button>
        @if (! empty(array_filter($filters ?? [])))
            <a href="{{ route('parties.index') }}" class="text-sm font-medium underline underline-offset-4">Clear</a>
        @endif
    </form>

    @if ($parties->isNotEmpty())
        <div class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-muted-foreground">
                        <th class="px-4 py-2.5 font-medium text-start">Name</th>
                        <th class="px-4 py-2.5 font-medium text-start">Kind</th>
                        <th class="px-4 py-2.5 font-medium text-start">Status</th>
                        <th class="px-4 py-2.5 font-medium text-start">Members</th>
                        <th class="px-4 py-2.5 font-medium text-start">Created</th>
                        <th class="px-4 py-2.5 font-medium text-start"><span class="sr-only">Record</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($parties as $party)
                        <tr class="border-b last:border-0 hover:bg-muted/40">
                            <td class="px-4 py-2.5">
                                <span class="flex items-center gap-2.5">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary" aria-hidden="true">{{ strtoupper(substr($party->name, 0, 1)) }}{{ strtoupper(substr(strstr($party->name, ' ') ?: '', 1, 1)) }}</span>
                                    <a href="{{ route('parties.show', $party->id) }}" class="font-medium underline-offset-4 hover:underline">{{ $party->name }}</a>
                                    @if ($party->is_tenant)<x-ui.badge variant="secondary">Tenant</x-ui.badge>@endif
                                </span>
                            </td>
                            <td class="px-4 py-2.5"><x-ui.badge variant="outline">{{ ucfirst($party->type) }}{{ $party->subtype ? ' · ' . $party->subtype : '' }}</x-ui.badge></td>
                            <td class="px-4 py-2.5"><x-ui.status-pill :status="$party->status" :color="$party->status === 'suspended' ? 'amber' : ($party->status === 'active' ? null : 'slate')" /></td>
                            <td class="px-4 py-2.5 tabular-nums">{{ $party->memberships_count }}</td>
                            <td class="px-4 py-2.5 whitespace-nowrap text-muted-foreground">{{ $party->created_at?->format('d M Y') }}</td>
                            <td class="px-4 py-2.5"><a href="{{ route('parties.show', $party->id) }}" class="font-medium underline underline-offset-4">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div>{{ $parties->links() }}</div>
    @else
        <x-ui.empty class="border">
            <x-ui.empty-header>
                <x-ui.empty-title>No parties yet</x-ui.empty-title>
                <x-ui.empty-description>Parties are created automatically for new users — or add the first one manually.</x-ui.empty-description>
            </x-ui.empty-header>
            @if ($canManage)
                <x-ui.empty-content>
                    <x-ui.button href="{{ route('parties.create') }}">New party</x-ui.button>
                </x-ui.empty-content>
            @endif
        </x-ui.empty>
    @endif
</div>
@endsection

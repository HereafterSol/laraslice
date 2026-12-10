@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div>
        <a href="{{ route('parties.index') }}" class="text-sm underline underline-offset-4">Back to Parties</a>
        <h1 class="text-2xl font-bold tracking-tight text-foreground mt-2">{{ $party->name }}</h1>
        <p class="text-sm text-muted-foreground">{{ ucfirst($party->type) }}{{ $party->subtype ? ' · ' . $party->subtype : '' }} · Status: {{ ucfirst($party->status) }} · Since {{ $party->created_at }}</p>
    </div>

    @if (session('success'))
        <div role="status" class="p-4 rounded-xl border border-success/30 bg-success/10 text-success text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-xl border border-destructive/30 bg-destructive/10 text-destructive text-sm">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.card>
                <x-ui.card-header>
                    <x-ui.card-title>Memberships</x-ui.card-title>
                    <x-ui.card-description>Organizations this party belongs to, and members of this party. Memberships are typed and revocable.</x-ui.card-description>
                </x-ui.card-header>
                <x-ui.card-content class="space-y-4">
                    <div>
                        <p class="text-sm font-medium mb-2">Member of</p>
                        @forelse ($party->memberOf as $m)
                            <div class="flex items-center justify-between border-b last:border-0 py-2 text-sm">
                                <span>{{ $m->containerParty?->name }} — {{ \Illuminate\Support\Str::headline($m->relationship) }}{{ $m->role_in_context ? ' (' . $m->role_in_context . ')' : '' }} · {{ ucfirst($m->status) }}</span>
                                @if ($canManage && $m->status === 'active')
                                    <form method="POST" action="{{ route('parties.memberships.revoke', [$party->id, $m->id]) }}">@csrf<button type="submit" class="underline underline-offset-4 font-medium">Revoke</button></form>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-muted-foreground">Not a member of any party.</p>
                        @endforelse
                    </div>
                    <div>
                        <p class="text-sm font-medium mb-2">Members</p>
                        @forelse ($party->memberships as $m)
                            <div class="flex items-center justify-between border-b last:border-0 py-2 text-sm">
                                <span>{{ $m->memberParty?->name }} — {{ \Illuminate\Support\Str::headline($m->relationship) }}{{ $m->role_in_context ? ' (' . $m->role_in_context . ')' : '' }} · {{ ucfirst($m->status) }}</span>
                                @if ($canManage && $m->status === 'active')
                                    <form method="POST" action="{{ route('parties.memberships.revoke', [$party->id, $m->id]) }}">@csrf<button type="submit" class="underline underline-offset-4 font-medium">Revoke</button></form>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-muted-foreground">No members.</p>
                        @endforelse
                    </div>
                </x-ui.card-content>
            </x-ui.card>

            <x-ui.card>
                <x-ui.card-header>
                    <x-ui.card-title>Activity</x-ui.card-title>
                    <x-ui.card-description>Recent audit trail entries for this party.</x-ui.card-description>
                </x-ui.card-header>
                <x-ui.card-content>
                    @forelse ($trail as $entry)
                        <div class="border-b last:border-0 py-2 text-sm flex justify-between">
                            <span>{{ \LaraSlice\Slices\Audit\Controllers\AuditWebController::actionLabel($entry->action) }}</span>
                            <span class="text-muted-foreground">{{ $entry->created_at }}</span>
                        </div>
                    @empty
                        <p class="text-sm text-muted-foreground">No recorded activity.</p>
                    @endforelse
                </x-ui.card-content>
            </x-ui.card>
        </div>

        <div class="space-y-6">
            <x-ui.card>
                <x-ui.card-header>
                    <x-ui.card-title>Linked login</x-ui.card-title>
                    <x-ui.card-description>A Person party links to at most one login (principal).</x-ui.card-description>
                </x-ui.card-header>
                <x-ui.card-content class="space-y-3 text-sm">
                    @if ($principalUser)
                        <p><strong>{{ $principalUser->name }}</strong><br>{{ $principalUser->email }}</p>
                    @elseif ($party->isPerson() && $canManage)
                        <form method="POST" action="{{ route('parties.link-principal', $party->id) }}" class="space-y-2">
                            @csrf
                            <div class="space-y-1.5">
                                <x-ui.label for="link-user">User id (from Users)</x-ui.label>
                                <x-ui.input id="link-user" type="number" name="user_id" placeholder="e.g. 12" />
                            </div>
                            <x-ui.button type="submit">Link login</x-ui.button>
                        </form>
                    @else
                        <p class="text-muted-foreground">No linked login.</p>
                    @endif
                </x-ui.card-content>
            </x-ui.card>

            @if ($canManage && $transitions)
                <x-ui.card>
                    <x-ui.card-header>
                        <x-ui.card-title>Lifecycle</x-ui.card-title>
                        <x-ui.card-description>Removal is lifecycle-only — parties are never hard-deleted from here.</x-ui.card-description>
                    </x-ui.card-header>
                    <x-ui.card-content class="space-y-2">
                        @foreach ($transitions as $to)
                            <form method="POST" action="{{ route('parties.transition', $party->id) }}">
                                @csrf
                                <x-ui.button type="submit" name="to" value="{{ $to }}">Move to {{ ucfirst($to) }}</x-ui.button>
                            </form>
                        @endforeach
                    </x-ui.card-content>
                </x-ui.card>
            @endif
        </div>
    </div>
</div>
@endsection

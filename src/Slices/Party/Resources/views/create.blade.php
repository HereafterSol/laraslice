@extends('layouts.app')

@section('content')
<div class="w-full max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('parties.index') }}" class="text-sm underline underline-offset-4">Back to Parties</a>
        <h1 class="text-2xl font-bold tracking-tight text-foreground mt-2">New party</h1>
        <p class="text-sm text-muted-foreground">Choose the kind first — a Person can be linked to a login; an Organization cannot.</p>
    </div>

    @if ($errors->any())
        <div class="p-4 rounded-xl border border-destructive/30 bg-destructive/10 text-destructive text-sm">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <x-ui.card>
        <x-ui.card-content class="pt-6">
            <form method="POST" action="{{ route('parties.store') }}" class="space-y-4">
                @csrf
                <div class="space-y-1.5">
                    <x-ui.label for="p-name">Name</x-ui.label>
                    <x-ui.input id="p-name" type="text" name="name" :value="old('name')" placeholder="Full name or organization name" />
                </div>
                <div class="space-y-1.5">
                    <x-ui.label for="p-subtype">Subtype (optional)</x-ui.label>
                    <x-ui.input id="p-subtype" type="text" name="subtype" :value="old('subtype')" placeholder="e.g. family, company, masjid" />
                </div>
                <div class="flex gap-2 pt-2">
                    <x-ui.button type="submit" name="type" value="person">Create Person</x-ui.button>
                    <x-ui.button type="submit" name="type" value="organization">Create Organization</x-ui.button>
                </div>
            </form>
        </x-ui.card-content>
    </x-ui.card>
</div>
@endsection

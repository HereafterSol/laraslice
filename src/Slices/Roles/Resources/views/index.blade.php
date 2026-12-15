@extends('layouts.app')

@section('content')
<div class="w-full mx-auto space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold tracking-tight text-foreground flex items-center gap-2.5">
                Roles & Permissions
                <x-ui.badge variant="secondary" class="font-mono text-xs">v1.0.0</x-ui.badge>
            </h1>
        </div>
        <div class="flex items-center gap-3">
            <x-ui.button href="{{ collect(\LaraSlice\Support\AdminContributions::all())->firstWhere('slice', 'Users')['url'] ?? url('/admin/users') }}" as="a" variant="outline" class="gap-1.5 shadow-xs">
                <x-lucide-users class="size-4" />
                <span>Users List</span>
            </x-ui.button>
            <x-ui.button href="{{ route('roles.create') }}" as="a" class="gap-1.5 shadow-xs">
                <x-lucide-plus class="size-4" />
                <span>Create New Role</span>
            </x-ui.button>
        </div>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-success/30 bg-success/10 text-success text-sm font-medium flex items-center gap-2 shadow-xs">
            <x-lucide-check-circle class="size-4 shrink-0" />
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <x-ui.facet-bar :action="route('roles.index')" search-name="q" :search-value="request('q')" search-placeholder="Search roles by name…" />

    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">Role</th><th class="px-4 py-3">Members</th><th class="px-4 py-3">Permissions</th><th class="px-4 py-3">Updated</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @forelse ($pagedList->items as $role)
                @php
                    $privilegedRoles = class_exists(\LaraSlice\Slices\Users\Services\SecurityPolicyService::class)
                        ? \LaraSlice\Slices\Users\Services\SecurityPolicyService::getPrivilegedRoles()
                        : [];
                    $isMfaRole = in_array($role->slug, $privilegedRoles);
                    $groups = collect($permissionGroups[$role->id] ?? []);
                @endphp
                <tr class="border-b">
                    <td class="px-4 py-3">
                        <a href="{{ route('roles.edit', $role->id) }}" class="font-medium underline-offset-4 hover:underline">{{ $role->name }}</a>
                        <span class="ms-1 px-2 py-0.5 text-xs font-mono font-bold rounded-md bg-primary/10 text-primary border border-primary/20">{{ $role->slug }}</span>
                        @if ($isMfaRole)
                            <span class="ms-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-muted text-muted-foreground border border-border inline-flex items-center gap-1" title="MFA enforced for this role"><x-lucide-shield-alert class="size-2.5" /> MFA</span>
                        @endif
                        <div class="text-xs text-muted-foreground mt-0.5">{{ $role->description ?? 'No description provided.' }}</div>
                    </td>
                    <td class="px-4 py-3">{{ $role->usersCount }}</td>
                    <td class="px-4 py-3">{{ $role->permissionsCount }}<span class="block text-xs text-muted-foreground">{{ $groups->take(3)->implode(', ') }}{{ $groups->count() > 3 ? ' +'.($groups->count() - 3).' more groups' : '' }}</span></td>
                    <td class="px-4 py-3">{{ $role->updatedAt ?? '—' }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center gap-3">
                            <a href="{{ route('roles.edit', $role->id) }}" class="text-sm font-medium">Edit</a>
                            <form action="{{ route('roles.clone', $role->id) }}" method="POST" class="inline">@csrf<button type="submit" class="text-sm font-medium">Clone</button></form>
                            @if (! in_array($role->slug, ['super-admin', 'super-dev']))
                                <form action="{{ route('roles.destroy', $role->id) }}" method="POST" class="inline" onsubmit="return confirm('Delete this role?')">@csrf @method('DELETE')<button type="submit" class="text-sm font-medium text-red-600">Delete</button></form>
                            @endif
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-8 text-center text-muted-foreground">No roles found. <a href="{{ route('roles.create') }}" class="underline underline-offset-4">Create a role</a> to begin.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

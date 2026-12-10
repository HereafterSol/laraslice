{{-- Admin Mode / Business Mode switch (owner directive 10 Dec 2026).
     One segmented control at the top of the sidebar, permission-gated:
     super admin full, tenant admin scoped, staff see no switch.
     Project tokens only — no foreign admin theme. --}}
@php
    $lsModeUser = auth()->user();
    $lsCanAdminMode = \LaraSlice\Support\AdminMode::canUse($lsModeUser);
    $lsMode = \LaraSlice\Support\AdminMode::current($lsModeUser);
@endphp
@if($lsCanAdminMode)
<div class="px-2 pb-2 pt-1" data-admin-mode-switch>
    <div class="flex rounded-lg border border-sidebar-border bg-sidebar-accent/40 p-0.5" role="group" aria-label="Mode">
        @foreach(['business' => 'Business', 'admin' => 'Admin'] as $lsModeValue => $lsModeLabel)
        <form method="POST" action="{{ route('laraslice.admin_mode') }}" class="flex-1">
            @csrf
            <input type="hidden" name="mode" value="{{ $lsModeValue }}">
            <button type="submit"
                class="w-full rounded-md px-2 py-1 text-[12px] font-semibold transition {{ $lsMode === $lsModeValue ? 'bg-primary text-primary-foreground shadow-xs' : 'text-sidebar-foreground/70 hover:text-sidebar-foreground' }}"
                @if($lsMode === $lsModeValue) aria-current="true" @endif>{{ $lsModeLabel }}</button>
        </form>
        @endforeach
    </div>
    @if($lsMode === 'admin')
    <div class="mt-2 flex items-center justify-between gap-2">
        <span class="inline-flex items-center gap-1 rounded-full bg-primary/15 px-2 py-0.5 text-[10px] font-bold tracking-wider text-primary">ADMIN MODE</span>
        <form method="POST" action="{{ route('laraslice.admin_mode') }}">
            @csrf
            <input type="hidden" name="mode" value="business">
            <button type="submit" class="text-[11px] font-medium text-sidebar-foreground/70 underline-offset-2 hover:text-sidebar-foreground hover:underline">Return to Business</button>
        </form>
    </div>
    <p class="mt-1 px-0.5 text-[11px] text-sidebar-foreground/55">System settings · core slices</p>
    @endif
</div>
@endif

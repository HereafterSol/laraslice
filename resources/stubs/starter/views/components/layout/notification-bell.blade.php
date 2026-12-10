@php
    // Topbar notification bell (Linear pattern). Renders ONLY
    // when the Notifications slice gate is on and its inbox
    // route exists — gate off or slice absent → no bell, no
    // error. Unread count comes from the slice's inbox service.
    $showBell = auth()->check()
        && class_exists(\LaraSlice\Slices\Notifications\Services\NotificationsGate::class)
        && \LaraSlice\Slices\Notifications\Services\NotificationsGate::enabled()
        && \Illuminate\Support\Facades\Route::has('notifications.index');
    $unread = 0;
    if ($showBell) {
        try {
            $unread = app(\LaraSlice\Slices\Notifications\Services\NotificationInboxService::class)
                ->unreadCount((int) auth()->id());
        } catch (\Throwable $e) {
            $unread = 0;
        }
    }
@endphp
@if ($showBell)
    <a href="{{ route('notifications.index') }}"
       class="relative size-8 rounded-lg border border-input bg-background hover:bg-muted text-muted-foreground hover:text-foreground flex items-center justify-center transition"
       title="Notifications{{ $unread > 0 ? ' ('.$unread.' unread)' : '' }}">
        <x-lucide-bell class="size-4" />
        @if ($unread > 0)
            <span class="absolute -top-1 -end-1 min-w-4 h-4 px-0.5 rounded-full bg-primary text-primary-foreground text-[10px] font-bold flex items-center justify-center">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
        <span class="sr-only">Notifications</span>
    </a>
@endif

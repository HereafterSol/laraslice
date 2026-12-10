@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-foreground">Notifications @if ($unreadCount > 0)<span class="ms-2 px-2 py-0.5 rounded-full bg-primary text-primary-foreground text-xs font-semibold align-middle">{{ $unreadCount }} unread</span>@endif</h1>
            <p class="text-sm text-muted-foreground">Your in-app inbox. <a href="{{ route('notifications.preferences') }}" class="underline">Notification preferences</a></p>
        </div>
        @if ($unreadCount > 0)
        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button type="submit" class="px-4 py-2 rounded-lg bg-primary text-primary-foreground text-sm font-medium">Mark all read</button></form>
        @endif
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        <nav class="flex gap-1 rounded-lg border bg-card p-1" aria-label="Inbox tabs">
            <a href="{{ route('notifications.index', array_filter(['type' => $type ?: null])) }}" class="px-3 py-1.5 rounded-md text-sm font-medium {{ $tab === 'all' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground' }}" @if ($tab === 'all') aria-current="page" @endif>All</a>
            <a href="{{ route('notifications.index', array_filter(['tab' => 'unread', 'type' => $type ?: null])) }}" class="px-3 py-1.5 rounded-md text-sm font-medium {{ $tab === 'unread' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground' }}" @if ($tab === 'unread') aria-current="page" @endif>Unread @if ($unreadCount > 0)({{ $unreadCount }})@endif</a>
        </nav>
        @if (count($typesPresent) > 1)
        <nav class="flex flex-wrap gap-1" aria-label="Filter by type">
            <a href="{{ route('notifications.index', $tab === 'unread' ? ['tab' => 'unread'] : []) }}" class="px-2.5 py-1 rounded-full text-xs font-medium border {{ $type === '' ? 'bg-primary text-primary-foreground border-primary' : 'text-muted-foreground hover:text-foreground' }}">All types</a>
            @foreach ($typesPresent as $value => $label)
                <a href="{{ route('notifications.index', array_filter(['tab' => $tab === 'unread' ? 'unread' : null, 'type' => $value])) }}" class="px-2.5 py-1 rounded-full text-xs font-medium border {{ $type === $value ? 'bg-primary text-primary-foreground border-primary' : 'text-muted-foreground hover:text-foreground' }}">{{ $label }}</a>
            @endforeach
        </nav>
        @endif
    </div>

    <div class="rounded-xl border bg-card divide-y">
        @forelse ($notifications as $notification)
            <div class="px-4 py-3 flex items-start gap-3 {{ $notification->read_at === null ? '' : 'text-muted-foreground' }}">
                <span class="mt-1.5 size-2 rounded-full shrink-0 {{ $notification->read_at === null ? 'bg-primary' : 'bg-transparent border border-border' }}" aria-hidden="true"></span>
                <div class="flex-1 min-w-0">
                    <div class="text-sm {{ $notification->read_at === null ? 'font-semibold' : '' }}">{{ $notification->subject }}</div>
                    <div class="text-sm">{{ $notification->body }}</div>
                    <div class="text-xs text-muted-foreground mt-0.5">{{ \LaraSlice\Slices\Notifications\Controllers\NotificationWebController::typeLabel($notification->type) }} · {{ $notification->created_at?->diffForHumans() }}</div>
                </div>
                @if ($notification->read_at === null)
                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">@csrf<button type="submit" class="text-sm shrink-0 font-medium">Mark read</button></form>
                @else
                <span class="text-xs shrink-0">Read</span>
                @endif
            </div>
        @empty
            <div class="px-4 py-8 text-center text-sm text-muted-foreground">{{ $tab === 'unread' ? 'Nothing unread. You are all caught up.' : 'No notifications yet.' }}</div>
        @endforelse
    </div>
</div>
@endsection

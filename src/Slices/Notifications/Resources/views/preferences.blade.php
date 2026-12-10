@extends('layouts.app')

@section('content')
<div class="w-full max-w-7xl mx-auto space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-foreground">Notification preferences</h1>
        <p class="text-sm text-muted-foreground">Choose which channels each notification type may use, and whether mail arrives immediately or in a digest. A disabled channel is never attempted.</p>
    </div>

    @if (session('success'))
        <div class="p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-sm font-medium">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-xl border border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-400 text-sm font-medium">{{ $errors->first() }}</div>
    @endif

    <div class="rounded-xl border bg-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-left"><th class="px-4 py-3">Type</th><th class="px-4 py-3">Channel</th><th class="px-4 py-3">Enabled</th><th class="px-4 py-3">Mail delivery</th><th class="px-4 py-3"></th></tr></thead>
            <tbody>
            @foreach ($types as $type => $spec)
                @foreach ($channels as $channel)
                    @if (in_array($channel, (array) ($spec['channels'] ?? []), true))
                    @php($effective = $service->effective($userId, $type, $channel))
                    <tr class="border-b">
                        <form method="POST" action="{{ route('notifications.preferences.update') }}">
                            @csrf
                            <td class="px-4 py-3">{{ $type }}<input type="hidden" name="type" value="{{ $type }}"></td>
                            <td class="px-4 py-3">{{ $channel }}<input type="hidden" name="channel" value="{{ $channel }}"></td>
                            <td class="px-4 py-3">
                                <select name="enabled" class="border rounded-lg px-2 py-1">
                                    <option value="1" @selected($effective['enabled'])>On</option>
                                    <option value="0" @selected(! $effective['enabled'])>Off</option>
                                </select>
                            </td>
                            <td class="px-4 py-3">
                                @if ($channel === 'mail')
                                <select name="delivery" class="border rounded-lg px-2 py-1">
                                    <option value="immediate" @selected($effective['delivery'] === 'immediate')>Immediate</option>
                                    <option value="digest" @selected($effective['delivery'] === 'digest')>Digest</option>
                                </select>
                                @else — @endif
                            </td>
                            <td class="px-4 py-3"><button type="submit" class="text-sm font-medium">Save</button></td>
                        </form>
                    </tr>
                    @endif
                @endforeach
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

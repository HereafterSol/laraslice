@extends('layouts.app')

@section('content')
<div class="space-y-4">
    <div>
        <h1 class="text-base font-medium text-foreground">Settings</h1>
        <p class="text-xs text-muted-foreground mt-0.5">Every feature's settings live in exactly one named section of this hub.</p>
    </div>

    @if(session('success'))
        <div class="p-3 rounded-xl border border-success/30 bg-success/10 text-success text-[13px] font-medium">{{ session('success') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[270px_1fr] items-start" x-data="{ q: '' }">
        {{-- Rail: search + one flat section menu (built-in pages and declared sections interleaved by declaration order) --}}
        <x-ui.card class="bg-card border shadow-xs p-3 space-y-2">
            <div class="relative">
                <x-ui.icon name="icon:search" class="size-4 text-muted-foreground absolute start-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="text" x-model="q" placeholder="Search settings" aria-label="Search settings"
                    class="h-9 w-full rounded-lg border border-border bg-background ps-8.5 pe-3 text-[13px] text-foreground placeholder:text-muted-foreground" />
            </div>
            <nav class="space-y-0.5">
                @foreach($builtin as $link)
                    <a href="{{ $link['url'] }}" data-title="{{ strtolower($link['title']) }}" x-show="q === '' || $el.dataset.title.includes(q.toLowerCase())"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-[13px] font-medium text-muted-foreground hover:bg-muted/70 hover:text-foreground transition-colors">
                        <x-ui.icon :name="'icon:'.($link['icon'] ?? 'settings')" class="size-4" />
                        {{ $link['title'] }}
                        <x-ui.icon name="icon:external" class="size-3.5 ms-auto opacity-60" />
                    </a>
                @endforeach
                @foreach($sections as $section)
                    <a href="{{ route('settings.hub', ['section' => $section['id']]) }}" data-title="{{ strtolower($section['title']) }}" x-show="q === '' || $el.dataset.title.includes(q.toLowerCase())"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-[13px] font-medium transition-colors {{ ($active['id'] ?? null) === $section['id'] ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground' }}">
                        <x-ui.icon :name="$section['icon'] ? 'icon:'.$section['icon'] : 'icon:settings'" class="size-4" />
                        {{ $section['title'] }}
                    </a>
                @endforeach
                @if($sections === [])
                    <p class="px-2.5 py-2 text-xs text-muted-foreground">No declared sections yet. Slices declare sections under top-level <code class="rounded bg-muted px-1">settings:</code> in their manifest.</p>
                @endif
            </nav>
        </x-ui.card>

        {{-- Active section: one form card with its own Save --}}
        <div>
            @if($active)
                <x-ui.card class="bg-card border shadow-xs">
                    <div class="border-b border-border/60 px-6 py-4">
                        <h2 class="text-sm font-semibold text-foreground">{{ $active['title'] }}</h2>
                        @if($active['description'])
                            <p class="text-xs text-muted-foreground mt-0.5">{{ $active['description'] }}</p>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('settings.hub.save', ['section' => $active['id']]) }}" class="px-6 py-5">
                        @csrf
                        {{-- Fidelity D8/D10 + layout fix (2026-12-09):
                            EVERY row of the section — keyed-rows
                            table, fields of every type, and the save
                            bar — lives inside ONE max-w-[640px]
                            column, and every control spans the full
                            column width, so input, switch and save
                            right edges are the same x. Nothing
                            stretches toward the card/viewport edge. --}}
                        <div class="max-w-[640px] space-y-6">
                        @if (! empty($active['rows']))
                            {{-- Keyed-rows binding (L5): one row per record, toggle columns --}}
                            <div class="overflow-x-auto">
                                <table class="w-full text-[13px]">
                                    <thead>
                                        <tr class="border-b border-border/60 text-start">
                                            <th class="py-2 pe-4 font-medium text-foreground">Event</th>
                                            @foreach ($active['toggle_columns'] as $column)
                                                <th class="py-2 px-3 font-medium text-foreground">{{ \Illuminate\Support\Str::headline($column) }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($active['rows'] as $row)
                                            <tr class="border-b border-border/40">
                                                <td class="py-2 pe-4 text-foreground">{{ $row['label'] }}</td>
                                                @foreach ($active['toggle_columns'] as $column)
                                                    <td class="py-2 px-3">
                                                        <input type="checkbox" name="rows[{{ $row['key'] }}][{{ $column }}]" value="1" @checked($row['toggles'][$column] ?? false)
                                                            class="size-4.5 rounded border-border accent-primary" />
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                        @foreach($active['fields'] as $field)
                            <div>
                                @if($field['type'] === 'toggle')
                                    <div class="flex items-center justify-between gap-4">
                                        <span>
                                            <span class="block text-[13px] font-medium text-foreground">{{ $field['label'] }}</span>
                                            @if($field['help'])<span class="block text-xs text-muted-foreground mt-0.5">{{ $field['help'] }}</span>@endif
                                        </span>
                                        <x-ui.switch name="{{ $field['handle'] }}" value="1" :checked="(string) ($field['value'] ?? $field['default'] ?? '0') === '1'" />
                                    </div>
                                @elseif($field['type'] === 'bytes_mb')
                                    <label class="block text-[13px] font-medium text-foreground mb-1.5" for="fld-{{ $field['handle'] }}">{{ $field['label'] }}</label>
                                    @php($mbValue = rtrim(rtrim(number_format(((float) ($field['value'] ?? $field['default'] ?? 0)) / 1048576, 2, '.', ''), '0'), '.'))
                                    <div class="relative">
                                        <input id="fld-{{ $field['handle'] }}" type="number" step="any" min="0" name="{{ $field['handle'] }}" value="{{ $mbValue === '' ? '0' : $mbValue }}"
                                            class="h-9.5 w-full rounded-lg border border-border bg-background ps-2.5 pe-11 text-[13px] text-foreground" />
                                        <span class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-[13px] text-muted-foreground">MB</span>
                                    </div>
                                    @if($field['help'])<p class="text-xs text-muted-foreground mt-1">{{ $field['help'] }}</p>@endif
                                @elseif($field['type'] === 'chips')
                                    <span class="block text-[13px] font-medium text-foreground mb-1.5">{{ $field['label'] }}</span>
                                    @php($storedChips = array_filter(array_map('trim', explode(',', (string) ($field['value'] ?? '')))))
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($field['options'] as $optValue => $optLabel)
                                            <label class="cursor-pointer">
                                                <input type="checkbox" name="{{ $field['handle'] }}[]" value="{{ $optValue }}" class="peer sr-only" @checked($storedChips === [] || in_array((string) $optValue, $storedChips, true)) />
                                                <span class="inline-flex items-center rounded-full border border-border px-2.5 py-1 text-xs font-medium text-muted-foreground transition-colors peer-checked:border-primary peer-checked:bg-primary/10 peer-checked:text-primary">{{ $optLabel }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @if($field['help'])<p class="text-xs text-muted-foreground mt-1">{{ $field['help'] }}</p>@endif
                                @else
                                    @if($field['type'] === 'roles')
                                        <span id="fld-{{ $field['handle'] }}-label" class="block text-[13px] font-medium text-foreground mb-1.5">{{ $field['label'] }}</span>
                                    @else
                                        <label class="block text-[13px] font-medium text-foreground mb-1.5" for="fld-{{ $field['handle'] }}">{{ $field['label'] }}</label>
                                    @endif
                                    @if($field['type'] === 'select')
                                        <select id="fld-{{ $field['handle'] }}" name="{{ $field['handle'] }}" class="h-9.5 w-full rounded-lg border border-border bg-background px-2.5 text-[13px] text-foreground">
                                            @foreach($field['options'] as $value => $label)
                                                <option value="{{ $value }}" @selected((string) ($field['value'] ?? '') === (string) $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($field['type'] === 'textarea')
                                        <textarea id="fld-{{ $field['handle'] }}" name="{{ $field['handle'] }}" rows="3" class="w-full rounded-lg border border-border bg-background px-2.5 py-2 text-[13px] text-foreground">{{ $field['value'] ?? '' }}</textarea>
                                    @elseif($field['type'] === 'time')
                                        <input id="fld-{{ $field['handle'] }}" type="time" step="1" name="{{ $field['handle'] }}" value="{{ $field['value'] ?? '' }}"
                                            class="h-9.5 w-full rounded-lg border border-border bg-background px-2.5 text-[13px] text-foreground" />
                                    @elseif($field['type'] === 'roles')
                                        <div role="group" aria-labelledby="fld-{{ $field['handle'] }}-label" class="flex flex-col gap-1.5">
                                            @foreach($field['role_options'] ?? [] as $roleId => $roleName)
                                                <label class="inline-flex items-center gap-2 text-[13px] text-foreground cursor-pointer">
                                                    <input type="checkbox" name="{{ $field['handle'] }}[]" value="{{ $roleId }}" @checked(in_array((int) $roleId, (array) ($field['value'] ?? []), true))
                                                        class="size-4.5 rounded border-border accent-primary" />
                                                    <span>{{ $roleName }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif($field['type'] === 'secret')
                                        <input id="fld-{{ $field['handle'] }}" type="password" name="{{ $field['handle'] }}" value="" placeholder="{{ ($field['value'] ?? '') !== '' && $field['value'] !== null ? '•••••••• (leave blank to keep)' : '' }}"
                                            class="h-9.5 w-full rounded-lg border border-border bg-background px-2.5 text-[13px] text-foreground" autocomplete="new-password" />
                                    @else
                                        <input id="fld-{{ $field['handle'] }}" type="{{ $field['type'] === 'number' ? 'number' : 'text' }}" name="{{ $field['handle'] }}" value="{{ $field['value'] ?? '' }}"
                                            class="h-9.5 w-full rounded-lg border border-border bg-background px-2.5 text-[13px] text-foreground" />
                                    @endif
                                    @if($field['help'])<p class="text-xs text-muted-foreground mt-1">{{ $field['help'] }}</p>@endif
                                @endif
                            </div>
                        @endforeach
                        <div class="flex items-center justify-end border-t border-border/60 pt-4">
                            <x-ui.button type="submit" size="sm">Save {{ $active['title'] }} Settings</x-ui.button>
                        </div>
                        </div>
                    </form>
                </x-ui.card>
            @endif
        </div>
    </div>
</div>
@endsection

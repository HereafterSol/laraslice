{{--
    Inspection drawer (S2 shared primitive). Detail-without-
    navigation: the trigger stays in the row/card, the record's
    detail slides in from the inline-end anchored to the trigger
    (motion origin rule), focus is trapped and returned by the
    underlying drawer.
--}}
@props(['title'])

<x-ui.drawer direction="right" {{ $attributes }}>
    <x-ui.drawer-trigger>{{ $trigger }}</x-ui.drawer-trigger>
    <x-ui.drawer-content direction="right">
        <x-ui.drawer-header>
            <x-ui.drawer-title>{{ $title }}</x-ui.drawer-title>
        </x-ui.drawer-header>
        <div class="overflow-y-auto p-4">
            {{ $slot }}
        </div>
    </x-ui.drawer-content>
</x-ui.drawer>

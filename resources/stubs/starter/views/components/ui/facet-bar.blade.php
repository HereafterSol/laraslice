{{--
    Facet bar (S2 shared primitive). A declared filter surface:
    one GET form, labelled facet fields in the default slot, a
    Filter submit and a Clear link back to the bare route. State
    lives in the URL (deep-linkable filters — Vercel WIG).
--}}
@props(['action'])

<form method="GET" action="{{ $action }}" data-slot="facet-bar" {{ $attributes->twMerge('flex flex-wrap items-end gap-2') }}>
    {{ $slot }}
    <x-ui.button type="submit">Filter</x-ui.button>
    <a href="{{ $action }}" class="inline-flex h-9 items-center px-2 text-sm font-medium underline underline-offset-4">Clear</a>
</form>

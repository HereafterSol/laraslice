{{--
    Media thumb cell (C10 blessed primitive, media pilot).
    Renders a preview image inside an aspect-ratio box, or a
    proper type tile for non-image media (centred type icon +
    extension badge — never an empty box). The src must be an
    authorised application URL (e.g. the FM-R10 preview route)
    — never a public file path.
--}}
@props([
    'src' => null,
    'alt' => '',
    'ratio' => null,
    'label' => null,
])

<div
    data-slot="media-thumb"
    {{ $attributes->twMerge('relative w-full overflow-hidden rounded-md bg-muted') }}
    style="aspect-ratio: {{ $ratio ?: '4 / 3' }}"
>
    @if ($src)
        <img src="{{ $src }}" alt="{{ $alt }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
    @else
        <div class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-muted-foreground">
            <x-ui.icon name="file-text" class="size-10" />
            <span class="rounded bg-background/80 px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase tracking-wide">{{ $label ?: 'file' }}</span>
        </div>
    @endif
</div>

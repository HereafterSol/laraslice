{{--
    closeOnOverlay  clicking the backdrop closes the drawer. Set false for a "static
                    backdrop" — a form a stray click shouldn't discard. Escape and the
                    close button are unaffected.
--}}
@props(['direction' => null, 'closeOnOverlay' => true, 'size' => 'lg'])

@php
    // Side-drawer width by the declared size (ui.presentation.drawer_width).
    $sideMaxWidth = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-md',
        'lg' => 'sm:max-w-xl',
        'xl' => 'sm:max-w-3xl',
    ][$size] ?? 'sm:max-w-xl';
    $sideClasses = [
        'bottom' => 'inset-x-0 bottom-0 mt-24 max-h-[80vh] rounded-t-lg border-b-0',
        'top' => 'inset-x-0 top-0 mb-24 max-h-[80vh] rounded-b-lg border-t-0',
        'right' => 'inset-y-0 end-0 w-3/4 border-s '.$sideMaxWidth,
        'left' => 'inset-y-0 start-0 w-3/4 border-e '.$sideMaxWidth,
    ];
    $enterStart = [
        'bottom' => 'translate-y-full',
        'top' => '-translate-y-full',
        'right' => 'translate-x-full',
        'left' => '-translate-x-full',
    ];
@endphp

<template x-teleport="body">
    <div x-show="open" x-cloak class="fixed inset-0 z-50">
        <div
            x-show="open"
            @if ($closeOnOverlay) @click="open = false" @endif
            role="presentation"
            aria-hidden="true"
            data-slot="drawer-overlay"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 bg-black/50"
        ></div>

        <div
            x-show="open"
            x-trap.noscroll.inert="open"
            x-blat-dialog-focus="open"
            @keydown.escape.window="open = false"
            :id="$id('blat-drawer')"
            x-blat-labelledby="{ label: '[data-slot=drawer-title]', description: '[data-slot=drawer-description]' }"
            role="dialog"
            aria-modal="true"
            tabindex="-1"
            data-slot="drawer-content"
            :data-vaul-drawer-direction="direction"
            x-bind:class="{
                'inset-x-0 bottom-0 mt-24 max-h-[80vh] rounded-t-lg border-b-0': direction === 'bottom',
                'inset-x-0 top-0 mb-24 max-h-[80vh] rounded-b-lg border-t-0': direction === 'top',
                'inset-y-0 end-0 w-3/4 border-s {{ $sideMaxWidth }}': direction === 'right',
                'inset-y-0 start-0 w-3/4 border-e {{ $sideMaxWidth }}': direction === 'left'
            }"
            x-transition:enter="transition ease-in-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100 translate-x-0 translate-y-0"
            x-transition:leave="transition ease-in-out duration-200"
            x-transition:leave-start="opacity-100 translate-x-0 translate-y-0"
            x-transition:leave-end="opacity-0"
            {{ $attributes->twMerge('bg-background group/drawer-content fixed z-50 flex h-auto flex-col border') }}
        >
            <div
                x-show="direction === 'bottom'"
                aria-hidden="true"
                class="bg-muted mx-auto mt-4 hidden h-2 w-[100px] shrink-0 rounded-full group-data-[vaul-drawer-direction=bottom]/drawer-content:block"
            ></div>
            {{ $slot }}
        </div>
    </div>
</template>

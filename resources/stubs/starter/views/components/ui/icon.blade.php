{{--
    Semantic icon adapter (C10 U5).
    Views pass LaraSlice registry names only (`icon:download` or
    `download`). The registry resolves the current adapter glyph
    and whether it mirrors in RTL. Decorative by default; pass
    `label` for a meaningful standalone icon.
--}}
@props([
    'name',
    'label' => null,
])

@php
    $entry = \LaraSlice\Core\Ui\IconRegistry::entry($name);
    $component = 'lucide-'.$entry['lucide'];
    $classes = ($entry['rtlMirror'] ? 'rtl:-scale-x-100 ' : '').'size-4 shrink-0';
    // The a11y attributes are precomputed and merged below: a
    // Blade directive (@if) inside a component tag's attribute
    // area breaks Blade's tag parser — the whole
    // <x-dynamic-component> tag is then emitted UNCOMPILED and
    // no icon renders (root-caused in the UI fidelity pass,
    // 2026-12-09; verified via Blade::compileString).
    $a11y = $label !== null
        ? ['role' => 'img', 'aria-label' => $label]
        : ['aria-hidden' => 'true'];
@endphp

<x-dynamic-component
    :component="$component"
    data-slot="icon"
    data-icon="{{ \LaraSlice\Core\Ui\IconRegistry::normalize($name) }}"
    {{ $attributes->merge($a11y)->twMerge($classes) }}
/>

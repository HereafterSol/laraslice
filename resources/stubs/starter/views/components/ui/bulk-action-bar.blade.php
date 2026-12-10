{{--
    Bulk action bar (S2 shared primitive). Pair with checkboxes
    marked `data-bulk-item` (value = record id) anywhere on the
    page: the bar appears once at least one is checked, shows the
    count, and renders the actions given in the slot. Wrap the bar in ONE
    form posting to the bulk endpoint — the checked values are
    mirrored into hidden `ids[]` inputs inside the bar on change.
    One bulk list per page is the supported contract.
--}}
<div
    data-slot="bulk-action-bar"
    x-data="{ count: 0, sync() { this.count = document.querySelectorAll('[data-bulk-item]:checked').length; document.querySelectorAll('[data-bulk-mirror]').forEach((box) => { box.innerHTML = ''; document.querySelectorAll('[data-bulk-item]:checked').forEach((cb) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = cb.value; box.appendChild(i); }); } ) } }"
    x-init="document.addEventListener('change', (e) => { if (e.target.matches('[data-bulk-item]')) sync(); }); sync()"
    x-show="count > 0"
    x-cloak
    {{ $attributes->twMerge('sticky bottom-4 z-40 flex items-center gap-3 rounded-xl border bg-card px-4 py-2 shadow-lg') }}
>
    <span class="text-sm font-medium" aria-live="polite"><span x-text="count"></span> selected</span>
    <span data-bulk-mirror class="hidden"></span>
    {{ $slot }}
</div>

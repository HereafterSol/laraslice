@props([
    'name',
    'label' => 'Items',
    'fields' => [], // [['name' => 'title', 'label' => 'Title', 'type' => 'string', 'required' => false, 'options' => []], ...]
    'initialItems' => [[]],
    'minItems' => 0,
    'maxItems' => 50,
    'addButtonText' => 'Add Item',
    'class' => '',
    // Document arithmetic (D3): ['quantity' => .., 'unit_price' => .., 'amount' => ..,
    // 'type_field' => .., 'tax_amount' => ..] — mirrors Support\DocumentMath live;
    // the server recomputes authoritatively on save.
    'document' => null,
    // Declared grid actions (D-020): [['kind' => 'clear', 'label' => ..],
    // ['kind' => 'fill_weekday_dates', 'label' => .., 'from' => .., 'to' => ..,
    // 'weekday' => .., 'date_field' => .., 'label_field' => ..], ...]
    'actions' => [],
])

@php
    // Link picker seat (D-030): a sub-field declaring a `target`
    // slice renders as a record picker instead of a raw-id number
    // input. Options resolve ONCE here, server-side, through the
    // same SliceRecordOptions semantics the full-form pickers use;
    // the rendered <option>s live inside the Alpine <template>
    // below, so rows added after page load clone a working picker
    // with no per-row fetch.
    $linkOptions = [];
    foreach ($fields as $linkField) {
        $linkTarget = is_array($linkField) ? ($linkField['target'] ?? null) : null;
        $linkName = is_array($linkField) ? ($linkField['name'] ?? null) : null;
        if (is_string($linkTarget) && $linkTarget !== '' && is_string($linkName) && $linkName !== '') {
            try {
                $pairs = [];
                foreach (\LaraSlice\Support\SliceRecordOptions::forSlice($linkTarget) as $optId => $optLabel) {
                    $pairs[] = ['value' => (string) $optId, 'label' => (string) $optLabel];
                }
                $linkOptions[$linkName] = $pairs;
            } catch (\Throwable) {
                $linkOptions[$linkName] = [];
            }
        }
    }
@endphp

<div x-data="{
    items: {{ json_encode(!empty($initialItems) ? $initialItems : [[]]) }},
    doc: {{ json_encode($document) }},
    addItem() {
        if (this.items.length < {{ $maxItems }}) {
            this.items.push({});
        }
    },
    removeItem(idx) {
        if (this.items.length > {{ $minItems }}) {
            this.items.splice(idx, 1);
        }
    },
    clearItems() {
        this.items = [];
    },
    fillWeekdayDates(cfg) {
        // Declared grid action (D-020): fill rows for every
        // occurrence of the form's weekday field between its
        // from/to date fields — the source's Get Weekly Off
        // Dates behaviour. Existing rows for a date are kept,
        // not duplicated; other rows are untouched.
        // NOTE: this script lives inside the double-quoted
        // x-data attribute — it must never contain a double
        // quote character (there is no escaping in HTML
        // attributes; one stray quote kills the component).
        const form = this.$el.closest('form');
        if (!form || !cfg) return;
        const read = (n) => { const el = [...form.querySelectorAll('input, select, textarea')].find(e => e.name === n); return el ? el.value : ''; };
        const fromRaw = read(cfg.from), toRaw = read(cfg.to), weekday = read(cfg.weekday);
        if (!fromRaw || !toRaw || !weekday) return;
        const parse = (s) => { const p = s.split('-').map(Number); return new Date(p[0], (p[1] || 1) - 1, p[2] || 1); };
        const iso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        const have = new Set(this.items.map((it) => String(it[cfg.date_field] || '')));
        const cursor = parse(fromRaw), end = parse(toRaw);
        let guard = 0;
        while (cursor <= end && guard++ < 1100) {
            const dayName = cursor.toLocaleDateString('en-US', { weekday: 'long' });
            if (dayName.toLowerCase() === String(weekday).toLowerCase()) {
                const key = iso(cursor);
                if (!have.has(key)) {
                    const row = {};
                    row[cfg.date_field] = key;
                    if (cfg.label_field) row[cfg.label_field] = dayName;
                    this.items.push(row);
                    have.add(key);
                }
            }
            cursor.setDate(cursor.getDate() + 1);
        }
    },
    lineAmount(item) {
        if (!this.doc) return 0;
        const q = parseFloat(item[this.doc.quantity]) || 0;
        const p = parseFloat(item[this.doc.unit_price]) || 0;
        return Math.round(q * p * 100) / 100;
    },
    rowType(item) {
        return this.doc && this.doc.type_field ? String(item[this.doc.type_field] || 'item').toLowerCase() : 'item';
    },
    subtotal() {
        return this.items.reduce((s, it) => {
            const t = this.rowType(it);
            return t === 'tax' ? s : s + (t === 'discount' ? -1 : 1) * this.lineAmount(it);
        }, 0);
    },
    grandTotal() {
        return this.items.reduce((s, it) => {
            const t = this.rowType(it);
            let v = (t === 'discount' ? -1 : 1) * this.lineAmount(it);
            if (t === 'item' && this.doc && this.doc.tax_amount) v += parseFloat(it[this.doc.tax_amount]) || 0;
            return s + v;
        }, 0);
    },
    money(v) { return (Math.round(v * 100) / 100).toFixed(2); }
}" class="w-full space-y-3 {{ $class }}">
    <div class="flex items-center justify-between">
        <label class="text-xs font-semibold text-foreground tracking-tight flex items-center gap-2">
            <span>{{ $label }}</span>
            <span class="text-[10px] font-mono text-muted-foreground" x-text="'(' + items.length + ')'"></span>
            @if ($minItems === 0)
                {{-- An optional repeater always opens with one blank
                     starter row for discoverability; say plainly that
                     blank rows are ignored (the server drops them) so
                     the row never reads as mandatory. --}}
                <span class="text-[10px] font-normal text-muted-foreground">Optional — blank rows are ignored</span>
            @endif
        </label>
        <div class="flex items-center gap-1.5">
            @foreach (($actions ?? []) as $repAction)
                @if (($repAction['kind'] ?? '') === 'clear')
                    <button type="button"
                            @click="clearItems()"
                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-muted-foreground hover:text-destructive hover:bg-destructive/10 rounded-lg transition shadow-2xs cursor-pointer">
                        <span>{{ $repAction['label'] ?? 'Clear' }}</span>
                    </button>
                @elseif (($repAction['kind'] ?? '') === 'fill_weekday_dates')
                    <button type="button"
                            @click="fillWeekdayDates({{ json_encode($repAction) }})"
                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:bg-muted rounded-lg transition shadow-2xs cursor-pointer">
                        <span>{{ $repAction['label'] ?? 'Fill Dates' }}</span>
                    </button>
                @endif
            @endforeach
            <button type="button"
                    @click="addItem()"
                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-primary bg-primary/10 hover:bg-primary/20 rounded-lg transition shadow-2xs cursor-pointer">
                <span>+</span>
                <span>{{ $addButtonText }}</span>
            </button>
        </div>
    </div>

    {{-- Marker: tells the server this collection was submitted even when every row was removed --}}
    <input type="hidden" name="_repeaters[]" value="{{ $name }}">

    <!-- Items List -->
    <div class="space-y-2">
        <template x-for="(item, index) in items" :key="index">
            <div class="p-3 bg-card border border-border/60 rounded-xl shadow-xs flex items-start gap-3 transition hover:border-border">
                <span class="text-[10px] font-mono text-muted-foreground/60 pt-2" x-text="'#' + (index + 1)"></span>
                <input type="hidden" :name="'{{ $name }}[' + index + '][id]'" x-model="item.id">

                <!-- Fields Grid -->
                <div class="flex-1 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                    @foreach ($fields as $f)
                        @php $fType = $f['type'] ?? 'string'; @endphp
                        <div class="space-y-1">
                            <label class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">{{ $f['label'] ?? ucfirst($f['name']) }}@if (!empty($f['required'])) <span class="text-destructive">*</span>@endif</label>
                            @if (!empty($f['target']))
                                {{-- Link picker (D-030): record labels from the target slice, value = record id; x-model binds the row's value exactly like the number input it replaces --}}
                                <select :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'"
                                        x-model="item.{{ $f['name'] }}"
                                        data-ls-link-picker="{{ $f['name'] }}"
                                        data-ls-link-target="{{ $f['target'] }}"
                                        class="w-full px-2.5 py-1.5 text-xs bg-background border border-input rounded-lg focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs">
                                    <option value="">—</option>
                                    @foreach (($linkOptions[$f['name']] ?? []) as $linkOpt)
                                        <option value="{{ $linkOpt['value'] }}">{{ $linkOpt['label'] }}</option>
                                    @endforeach
                                </select>
                            @elseif (in_array($fType, ['select', 'enum'], true))
                                <select :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'"
                                        x-model="item.{{ $f['name'] }}"
                                        class="w-full px-2.5 py-1.5 text-xs bg-background border border-input rounded-lg focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs">
                                    <option value="">—</option>
                                    @foreach (($f['options'] ?? []) as $optValue => $optLabel)
                                        <option value="{{ is_int($optValue) ? $optLabel : $optValue }}">{{ $optLabel }}</option>
                                    @endforeach
                                </select>
                            @elseif ($fType === 'text')
                                <textarea :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'"
                                          x-model="item.{{ $f['name'] }}"
                                          rows="2"
                                          placeholder="{{ $f['placeholder'] ?? '' }}"
                                          class="w-full px-2.5 py-1.5 text-xs bg-background border border-input rounded-lg focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs"></textarea>
                            @elseif ($fType === 'boolean')
                                <input type="hidden" :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'" value="0">
                                <input type="checkbox"
                                       :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'"
                                       value="1"
                                       x-model="item.{{ $f['name'] }}"
                                       class="mt-1.5 h-4 w-4 rounded border-input text-primary focus:ring-primary">
                            @elseif (($document ?? null) && (($document['amount'] ?? null) === $f['name']))
                                {{-- Computed line amount: displayed live, submitted via the hidden twin; the server recomputes it regardless --}}
                                <input type="text" readonly :value="money(lineAmount(item))"
                                       class="w-full px-2.5 py-1.5 text-xs bg-muted/40 border border-input rounded-lg shadow-2xs" tabindex="-1">
                                <input type="hidden" :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'" :value="lineAmount(item)">
                            @else
                                <input type="{{ match ($fType) { 'integer', 'bigInteger', 'foreign_id', 'decimal', 'float' => 'number', 'date' => 'date', 'datetime', 'timestamp' => 'datetime-local', 'email' => 'email', default => 'text' } }}"
                                       @if (in_array($fType, ['decimal', 'float'], true)) step="any" @elseif (in_array($fType, ['integer', 'bigInteger', 'foreign_id'], true)) step="1" @endif
                                       :name="'{{ $name }}[' + index + '][{{ $f['name'] }}]'"
                                       x-model="item.{{ $f['name'] }}"
                                       placeholder="{{ $f['placeholder'] ?? '' }}"
                                       class="w-full px-2.5 py-1.5 text-xs bg-background border border-input rounded-lg focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs">
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Remove Button -->
                <button type="button"
                        @click="removeItem(index)"
                        title="Remove row"
                        class="min-h-6 min-w-6 p-1.5 text-muted-foreground hover:text-destructive hover:bg-destructive/10 rounded-lg transition mt-5 cursor-pointer" aria-label="Remove row">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                </button>
            </div>
        </template>

        <div x-show="items.length === 0" class="p-6 text-center border-2 border-dashed border-border/50 rounded-xl text-xs text-muted-foreground">
            No items added yet. Click "{{ $addButtonText }}" above to add the first row.
        </div>
    </div>

    @if ($document)
        {{-- Document totals (live mirror of the server-side computation) --}}
        <div class="flex justify-end pt-1">
            <div class="w-64 space-y-1.5 text-xs">
                <div class="flex items-center justify-between text-muted-foreground">
                    <span>Subtotal</span>
                    <span class="font-mono text-foreground" x-text="money(subtotal())"></span>
                </div>
                <div class="flex items-center justify-between border-t border-border pt-1.5 font-bold">
                    <span>Total</span>
                    <span class="font-mono" x-text="money(grandTotal())"></span>
                </div>
            </div>
        </div>
    @endif
</div>

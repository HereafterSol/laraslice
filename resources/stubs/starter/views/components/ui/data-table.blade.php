<style>
    /* Default listing hygiene: long text clamps to two lines (full text in the
       tooltip) instead of stretching rows or forcing columns off-screen. */
    .ls-cell-clamp { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 30rem; white-space: normal; overflow-wrap: anywhere; }
    /* Column sizing (space-utilisation pass): widths are declared on the
       header cells under table-layout:fixed; hiding a column removes its
       header + cells (display:none — the Columns menu or the D-044
       sub-sm shedding) so its width returns to the flexible text
       columns. (A <colgroup> was tried first and reverted: with
       collapsed columns present, the browser gave the last column's
       cells a zero-width box and the row actions became untappable.) */
</style>
@props([
    'columns' => [],      // [['key'=>'name','label'=>'Name','sortable'=>true,'class'=>''], ...]
    'rows' => [],         // [['name'=>'…','email'=>'…'], ...]
    'searchable' => true,
    'searchKey' => null,  // column key to search; defaults to all column keys
    'searchPlaceholder' => null,
    'selectable' => true,
    'pageSize' => 10,
    'rowKey' => 'id',     // row-data key used for stable :keys and passed to the actions slot (item.r[rowKey])
    'actionsLabel' => null,        // header label for the row-actions column (kept sr-only)
    'stickyActions' => false,      // freeze the actions column to the right edge on horizontal scroll
    'exportFilename' => 'export',
    'workflowTransitions' => [], // [['slug'=>'approve','label'=>'Approve','requires_remarks'=>true], ...]
    'workflowBulkUrl' => null,   // route for POST bulk transition
    'bulkDeleteUrl' => null,     // L4: POST endpoint for the native bulk delete
    'workflowSlice' => null,
    'views' => ['table'],        // YAML ui.directory.views: table | board | calendar
    'defaultView' => 'table',    // YAML ui.directory.default_view
    'statusKey' => 'status',     // column key used for board columns
    'boardAxis' => [],           // board-axis vocabulary [{value,label}]; empty = derive from the axis column's options
    'inlineEdit' => [],          // YAML ui.directory.inline_edit e.g. ['status']
    'inlineUpdateUrl' => null,   // POST endpoint template (.../{id}/inline with __ID__) for plain inline edits
    'columnsMenu' => true,       // YAML ui.directory.columns_menu: the Columns toggle in the toolbar
    'dateKey' => null,           // preferred date column for calendar view
    'density' => 'comfortable',  // comfortable | compact (ERP high-density grids)
    'externalBar' => null,       // null = auto: on ERP pages the filter bar is pushed under the topbar (source composition)
])

@php
    $searchPlaceholder ??= __('Start typing to search...');
    $lsPath = request()->path();
    $externalBar ??= $lsPath === 'erp' || str_starts_with($lsPath, 'erp/')
        || str_starts_with($lsPath, 'hr/') || str_starts_with($lsPath, 'crm/');
    $actionsLabel ??= __('Action');

    $htmlFormatters = ['composite_user', 'user_stack', 'code_badge', 'status_pill', 'money_breakdown', 'progress_bar', 'text_with_badge', 'date_overdue', 'badge'];
    $cols = collect($columns)->map(function ($c, $colIdx) use ($htmlFormatters) {
        $fmt = $c['formatter'] ?? $c['type'] ?? null;
        $html = (bool) ($c['html'] ?? ($fmt && in_array($fmt, $htmlFormatters, true)));
        return [
            'key' => $c['key'] ?? $c['handle'] ?? '',
            'label' => $c['label'] ?? ucfirst($c['key'] ?? $c['handle'] ?? ''),
            'sortable' => $c['sortable'] ?? true,
            'width' => $c['width'] ?? null,
            'inline_edit' => $c['inline_edit'] ?? null,
            // Responsive columns (D-044): below the sm
            // breakpoint only the first two data columns stay
            // visible — the rest would squeeze until cell text
            // wrapped mid-token. The Columns menu (x-show)
            // still governs visibility at sm and up.
            'class' => trim(($c['class'] ?? '').($colIdx >= 2 ? ' hidden sm:table-cell' : '')),
            'formatter' => $fmt,
            'html' => $html,
            'badge_from' => $c['badge_from'] ?? null,
            'breakdown' => $c['breakdown'] ?? null,
            // Options normalize to {value, label} pairs here:
            // a value => label map with numeric values (FK ids)
            // has int keys after PHP's key coercion, and the
            // option renderer's int-key branch would mistake
            // the id for a list position and lose it.
            'options' => (isset($c['options']) && is_array($c['options']) && $c['options'] !== [])
                ? (array_is_list($c['options'])
                    ? array_map(fn ($o) => is_array($o)
                        ? ['value' => $o['value'] ?? $o['label'] ?? '', 'label' => $o['label'] ?? $o['value'] ?? '']
                        : ['value' => $o, 'label' => $o], $c['options'])
                    : collect($c['options'])->map(fn ($label, $value) => is_array($label)
                        ? ['value' => $label['value'] ?? $value, 'label' => $label['label'] ?? $value]
                        : ['value' => $value, 'label' => $label])->values()->all())
                : null,
            'field_type' => $c['field_type'] ?? null,
        ];
    })->values();
    // Content-aware column sizing (space-utilisation pass): the grid uses
    // table-layout:fixed with a <colgroup>, so leftover width must be
    // ASSIGNED, not left to the browser's auto-layout (which scattered it
    // across columns that cannot use it — an all-"--" date column rendered
    // 145px wide while the primary text column sat clamped). Typed columns
    // (dates, status editors, avatars, money, codes) get a declared width
    // near their measured content width; every other column stays
    // width-less and absorbs the remainder. A column whose values are all
    // empty in the current dataset still renders, but at a compact width
    // with its header label ellipsised (full label in the tooltip). An
    // explicit 'width' in the column declaration always wins.
    $lsRowVals = collect(is_array($rows) ? $rows : [])
        ->map(fn ($r) => is_array($r) ? ($r['r'] ?? $r) : [])
        ->filter(fn ($r) => is_array($r))->values()->all();
    $cols = $cols->map(function ($col) use ($lsRowVals, $statusKey, $inlineEdit) {
        $key = (string) ($col['key'] ?? '');
        $lk = strtolower($key);
        $vals = [];
        foreach ($lsRowVals as $rv) {
            if (array_key_exists($key, $rv)) {
                $vals[] = trim(strip_tags((string) ($rv[$key] ?? '')));
            }
        }
        $col['empty'] = $vals !== [] && collect($vals)->every(
            fn ($v) => in_array($v, ['', '--', '—', '-'], true)
        );
        $isDate = str_contains($lk, 'date') || str_ends_with($lk, '_at') || str_ends_with($lk, '_on');
        $w = null;
        if ($col['empty'] && $isDate) {
            $w = '6.75rem';
        } elseif (in_array($key, $inlineEdit ?: [], true) || !empty($col['inline_edit'])) {
            // A column rendering an in-cell editor (a select) earns the
            // editor width. 'options' alone must not trigger it: FK
            // columns carry options for filtering yet hold long text
            // (client names measured 217px) that 8.5rem would strangle.
            $w = '8.5rem';
        } elseif ($key === $statusKey) {
            // Status axis rendered as a pill (no in-cell editor): compact.
            $w = '7rem';
        } elseif (($col['formatter'] ?? null) === 'user_stack'
            || (in_array($lk, ['users', 'user', 'assigned_to', 'assignee', 'owner', 'author'], true)
                && ($col['formatter'] ?? null) !== 'composite_user')) {
            // Avatar-STACK columns are compact (initials only, measured
            // ~110px). composite_user is NOT: it carries a name + subtitle
            // (invoice Client, measured 217px) and stays flexible.
            $w = '7.5rem';
        } elseif (($col['formatter'] ?? null) === 'money_breakdown') {
            $w = '10.5rem';
        } elseif (preg_match('/(^|_)(amount|total|price|balance|grand_total)$/', $lk)) {
            $w = '9.5rem';
        } elseif ($isDate) {
            $w = '7.75rem';
        } elseif (str_contains($lk, 'hour') || str_contains($lk, 'logged')) {
            $w = '7.75rem';
        } elseif (preg_match('/(^|_)(code|number|no)$/', $lk) || $lk === 'short_code') {
            $w = '5.5rem';
        }
        $col['declared_width'] = $col['width'] ?? $w;
        return $col;
    })->values();
    $searchKeys = $searchKey ? [$searchKey] : $cols->pluck('key')->all();
    // Board-axis vocabulary, normalized to {value, label} pairs
    // from either a pair list or a value => label map.
    $boardAxisList = collect(is_array($boardAxis ?? null) ? $boardAxis : [])
        ->map(fn ($label, $value) => is_array($label)
            ? ['value' => (string) ($label['value'] ?? $value), 'label' => (string) ($label['label'] ?? $label['value'] ?? $value)]
            : (array_is_list($boardAxis) ? ['value' => (string) $label, 'label' => (string) $label] : ['value' => (string) $value, 'label' => (string) $label]))
        ->values()->all();
@endphp

<!--LS-DIR:start-->
<div
    data-slot="data-table"
    data-ls-dir-root
    x-data="blatDataTable({
        pageSize: @js((int) $pageSize),
        rows: @js(array_values($rows)),
        cols: @js($cols),
        searchKeys: @js($searchKeys),
        exportFilename: @js($exportFilename),
        workflowTransitions: @js($workflowTransitions ?? []),
        workflowBulkUrl: @js($workflowBulkUrl),
        bulkDeleteUrl: @js($bulkDeleteUrl ?? null),
        workflowSlice: @js($workflowSlice),
        csrf: @js(csrf_token()),
        views: @js(array_values($views ?: ['table'])),
        defaultView: @js($defaultView ?: 'table'),
        statusKey: @js($statusKey ?: 'status'),
        boardAxis: @js($boardAxisList),
        inlineEdit: @js(array_values($inlineEdit ?: [])),
        inlineUpdateUrl: @js($inlineUpdateUrl),
        dateKey: @js($dateKey),
        workflowTransitionUrlTemplate: @js(
            \Illuminate\Support\Facades\Route::has('workflows.transition')
                ? url('/admin/workflows/transition/'.($workflowSlice ?: '__SLICE__').'/__ID__')
                : null
        ),
    })"
    x-init="$watch('q', () => page = 1)"
    @export-table.window="exportCsv()"
    @filter-changed.window="setFilter($event.detail.key, $event.detail.val)"
    @filter-reset.window="clearFilters()"
    @table-search.window="q = $event.detail"
    @table-clear-filters.window="clearFilters()"
    x-effect="$dispatch('table-filters-count', activeFiltersCount); $dispatch('table-sidebar-count', sidebarFilterCount)"
    {{ $attributes->twMerge('w-full space-y-3') }}
>
    @if($externalBar)
        {{-- Source composition: the filter bar is pushed into the
             layout's strip directly under the topbar; the table's own
             controls (bulk / views / columns) stay with the table. --}}
        @push('filterbar')
            @include('components.ui.data-table-filterbar')
        @endpush
        {{-- Source composition (owner-caught, 25 Oct 2026): ONE
             row above the table — page actions on the left, the
             view switcher + columns on the right. This row used
             to stack the controls above the actions band, which
             cost a full row of dead space and split what the
             original keeps together. --}}
        <div class="flex items-center gap-2 flex-wrap">
            @if(isset($belowToolbar) && $belowToolbar->isNotEmpty())
                {{ $belowToolbar }}
            @endif
            <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
                @isset($toolbarTools)
                    {{ $toolbarTools }}
                @endisset
                @include('components.ui.data-table-controls')
            </div>
        </div>
    @else
    <!-- Sticky Top Filter Bar (Matches ERP Screenshot 1, 3 & 4) -->
    <div class="sticky top-0 z-20 bg-background/95 backdrop-blur-md py-2 border-b border-border/60 transition-all flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <!-- Left: Quick Filters & Search -->
        <div class="flex items-center gap-2.5 flex-1 flex-wrap">
            @isset($toolbarLead)
                {{ $toolbarLead }}
            @endisset

            @isset($quickFilters)
                {{ $quickFilters }}
            @endisset

            @if ($searchable)
                <div class="relative w-full max-w-xs">
                    <x-lucide-search class="size-3.5 absolute start-3 top-1/2 -translate-y-1/2 text-muted-foreground/70 pointer-events-none" />
                    <input 
                        type="text" 
                        x-model="q" 
                        placeholder="{{ $searchPlaceholder }}" 
                        class="w-full ps-8.5 pe-7 py-1.5 rounded-xl border border-border/80 bg-background text-xs placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs" 
                    />
                    <button type="button" 
                        x-show="q" 
                        @click="q = ''" 
                        class="min-h-6 min-w-6 absolute end-2 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground p-0.5 rounded cursor-pointer"
                        title="Clear search" aria-label="Clear search">
                        <x-lucide-x class="size-3" />
                    </button>
                </div>
            @endif

            <!-- Inline Clear Filter Button (Matches Screenshot 4) -->
            <button 
                type="button" 
                x-show="activeFiltersCount > 0" 
                x-cloak
                @click="clearFilters()" 
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-border bg-card text-muted-foreground hover:text-foreground text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
            >
                <x-lucide-x-circle class="size-3.5 text-rose-500" />
                <span>Clear</span>
            </button>
        </div>

        <!-- Right: table controls. The Filters button is NOT here:
             it is emitted into the quick-filters slot by the
             generator (data-ls-filters-btn) so it travels with the
             filter bar in both compositions. -->
        <div class="flex items-center gap-2">
            @isset($toolbarTools)
                {{ $toolbarTools }}
            @endisset
            @include('components.ui.data-table-controls')
        </div>
    </div>
    @endif

    @if(!$externalBar && isset($belowToolbar) && $belowToolbar->isNotEmpty())
        <div class="flex items-center gap-2 flex-wrap border-b border-border/60 px-3 py-2 bg-muted/10">
            {{ $belowToolbar }}
        </div>
    @endif

    <!-- Board view (YAML ui.directory.views includes board) -->
    <div x-show="viewMode === 'board'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 pt-2">
        <template x-for="col in boardColumns" :key="col.key">
            <div class="rounded-2xl border border-border bg-card/80 min-h-[200px] flex flex-col">
                <div class="px-3 py-2 border-b border-border flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wide text-foreground" x-text="col.label"></span>
                    <span class="text-[10px] font-mono text-muted-foreground" x-text="col.rows.length"></span>
                </div>
                <div class="p-2 space-y-2 flex-1 overflow-y-auto max-h-[28rem]" @dragover.prevent @drop.prevent="dropOnColumn(col)">
                    <template x-for="row in col.rows" :key="row[rowKey] || JSON.stringify(row)">
                        <div class="rounded-xl border border-border/80 bg-background p-2.5 shadow-2xs text-xs space-y-1"
                             :draggable="boardDraggable()" @dragstart="startBoardDrag(row)" @dragend="dragRowId = null">
                            <template x-for="c in cols.slice(0, 3)" :key="c.key">
                                <div class="truncate" x-html="(c.html && row[c.key]) ? row[c.key] : (row[c.key] ?? '—')"></div>
                            </template>
                        </div>
                    </template>
                    <p x-show="col.rows.length === 0" class="text-[11px] text-muted-foreground text-center py-6">Empty</p>
                </div>
            </div>
        </template>
    </div>

    <!-- Calendar placeholder (hook for full calendar component) -->
    <div x-show="viewMode === 'calendar'" x-cloak class="space-y-3 pt-2">
        <div class="flex items-center justify-between gap-2">
            <button type="button" @click="calPrevMonth()" class="rounded-lg border border-border px-2.5 py-1 text-xs font-semibold hover:bg-muted cursor-pointer">←</button>
            <span class="text-sm font-bold text-foreground" x-text="calMonthLabel"></span>
            <button type="button" @click="calNextMonth()" class="rounded-lg border border-border px-2.5 py-1 text-xs font-semibold hover:bg-muted cursor-pointer">→</button>
        </div>
        <div class="grid grid-cols-7 gap-1 text-[10px] font-bold uppercase tracking-wide text-muted-foreground text-center">
            <template x-for="d in ['Sun','Mon','Tue','Wed','Thu','Fri','Sat']" :key="d"><div class="py-1" x-text="d"></div></template>
        </div>
        <div class="grid grid-cols-7 gap-1">
            <template x-for="cell in calCells" :key="cell.key">
                <div class="min-h-[5.5rem] rounded-xl border border-border/70 bg-card p-1.5 flex flex-col gap-1"
                     :class="cell.inMonth ? '' : 'opacity-40'">
                    <span class="text-[11px] font-bold text-muted-foreground" x-text="cell.day"></span>
                    <template x-for="row in cell.rows.slice(0, 3)" :key="row[rowKey] || JSON.stringify(row)">
                        <div class="rounded-md bg-primary/10 text-primary text-[10px] px-1 py-0.5 truncate font-medium"
                             x-text="calendarLabel(row)"></div>
                    </template>
                    <span x-show="cell.rows.length > 3" class="text-[10px] text-muted-foreground" x-text="'+' + (cell.rows.length - 3) + ' more'"></span>
                </div>
            </template>
        </div>
        <p class="text-[11px] text-muted-foreground" x-show="!resolvedDateKey">No date column detected — set a date field in Slice Studio (due_date, start_date, …).</p>
    </div>

    <!-- Off-Canvas Right Filter Sidebar Drawer (Matches ERP Screenshot 3 & 4) -->
    @isset($sidebarFilters)
        <x-ui.sheet id="table-filter-drawer">
            <x-ui.sheet-content :show-close="false" side="right" class="w-80 sm:w-96 p-0 flex flex-col justify-between h-full bg-card">
                <!-- Drawer Header -->
                <div class="px-5 py-4 border-b border-border flex items-center justify-between bg-muted/20">
                    <div class="flex items-center gap-2">
                        <x-lucide-sliders-horizontal class="size-4 text-primary" />
                        <h3 class="text-xs font-bold uppercase tracking-wider text-foreground">Filters</h3>
                    </div>
                    <button type="button" @click="open = false; $dispatch('close-sheet-table-filter-drawer')" class="size-7 rounded-lg hover:bg-muted flex items-center justify-center text-muted-foreground hover:text-foreground cursor-pointer" title="Close" aria-label="Close">
                        <x-lucide-x class="size-4" />
                    </button>
                </div>

                <!-- Drawer Content -->
                <div class="p-5 space-y-4 flex-1 overflow-y-auto text-xs">
                    {{ $sidebarFilters }}
                </div>

                <!-- Drawer Footer -->
                <div class="p-4 border-t border-border flex items-center justify-between bg-muted/20">
                    <button 
                        type="button" 
                        @click="$dispatch('filter-reset')" 
                        class="px-3 py-1.5 rounded-lg border border-border bg-card text-muted-foreground hover:text-foreground text-xs font-semibold cursor-pointer"
                    >
                        Clear All
                    </button>
                    <x-ui.button size="sm" @click="$dispatch('close-sheet-table-filter-drawer')" class="font-semibold shadow-xs">
                        Apply Filters
                    </x-ui.button>
                </div>
            </x-ui.sheet-content>
        </x-ui.sheet>
    @endisset

    <!-- High-Density Data Grid -->
    <div x-show="viewMode === 'table' || !views || views.length <= 1" x-cloak>
    <div class="relative w-full overflow-x-auto rounded-xl border border-border bg-card shadow-2xs">
        <table data-slot="table" style="table-layout:fixed" class="w-full min-w-[36rem] caption-bottom text-[13px]">
            <thead data-slot="table-header" class="bg-muted/50 border-b border-border">
                <tr class="hover:bg-muted/50 border-b transition-colors">
                    @if ($selectable)
                        <th scope="col" class="h-9 w-10 px-3 text-start align-middle">
                            <span class="sr-only">{{ __('Select') }}</span>
                            <button type="button" role="checkbox" aria-label="{{ __('Select all rows') }}" @click="toggleAll()" :aria-checked="allPageSelected" :data-state="allPageSelected ? 'checked' : 'unchecked'"
                                class="border-input data-[state=checked]:bg-primary data-[state=checked]:border-primary data-[state=checked]:text-primary-foreground focus-visible:border-ring focus-visible:ring-ring/50 flex size-6 items-center justify-center rounded-[4px] border shadow-xs outline-none focus-visible:ring-[3px]">
                                <x-lucide-check class="size-3.5" x-show="allPageSelected" x-cloak aria-hidden="true" />
                            </button>
                        </th>
                    @endif
                    @foreach ($cols as $col)
                        <th scope="col" x-show="colVisible('{{ $col['key'] }}')" @if ($col['sortable']) :aria-sort="sortKey === '{{ $col['key'] }}' ? (sortDir === 'asc' ? 'ascending' : 'descending') : 'none'" @endif @if($col['empty']) title="{{ $col['label'] }}" @endif @if($col['declared_width']) style="width: {{ $col['declared_width'] }}" @endif
                            class="text-muted-foreground h-9 px-3 text-start align-middle font-semibold whitespace-nowrap uppercase text-[11px] tracking-wider {{ $col['class'] }} @if($col['empty']) overflow-hidden @endif">
                            @if ($col['sortable'])
                                <button type="button" @click="toggleSort('{{ $col['key'] }}')" class="hover:text-foreground focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] -ms-1 inline-flex items-center gap-1 rounded px-1 py-0.5 transition-colors outline-none cursor-pointer @if($col['empty']) max-w-full @endif">
                                    <span @if($col['empty']) class="overflow-hidden text-ellipsis" @endif>{{ $col['label'] }}</span>
                                    <span class="text-muted-foreground/70 inline-flex" aria-hidden="true">
                                        <span x-show="sortKey === '{{ $col['key'] }}' && sortDir === 'asc'" x-cloak><x-lucide-chevron-up class="size-3" /></span>
                                        <span x-show="sortKey === '{{ $col['key'] }}' && sortDir === 'desc'" x-cloak><x-lucide-chevron-down class="size-3" /></span>
                                        <span x-show="sortKey !== '{{ $col['key'] }}'"><x-lucide-chevrons-up-down class="size-3 opacity-40" /></span>
                                    </span>
                                </button>
                            @else
                                {{ $col['label'] }}
                            @endif
                        </th>
                    @endforeach
                    @isset($actions)
                        <th scope="col" style="width:4rem" @class([
                            'text-muted-foreground h-9 px-3 text-end align-middle font-semibold whitespace-nowrap uppercase text-[11px] tracking-wider w-14',
                            'sticky end-0 border-s bg-card' => $stickyActions,
                        ])>
                            <span>{{ $actionsLabel }}</span>
                        </th>
                    @endisset
                    {{-- Record count at the header band's right
                         end (D-023 — the source's "N of M" sits
                         in the fused grey header, not only in
                         the footer). --}}
                    <th scope="col" style="width:4.5rem" class="h-9 px-3 text-end align-middle whitespace-nowrap text-[11px] font-medium text-muted-foreground">
                        <span x-text="paged.length + ' of ' + filtered.length"></span>
                    </th>
                </tr>
            </thead>
            <tbody data-slot="table-body" class="divide-y divide-border/50">
                <template x-for="item in paged" :key="item.r['{{ $rowKey }}'] ?? item.i">
                    <tr class="hover:bg-muted/40 data-[state=selected]:bg-muted/30 border-b border-border/40 transition-colors" :data-state="selected.includes(item.i) ? 'selected' : null">
                        @if ($selectable)
                            <td class="w-10 {{ ($density ?? 'comfortable') === 'compact' ? 'px-2 py-1.5' : 'px-3 py-2.5' }} align-middle">
                                <button type="button" role="checkbox" aria-label="{{ __('Select row') }}" @click="toggleRow(item.i)" :aria-checked="selected.includes(item.i)" :data-state="selected.includes(item.i) ? 'checked' : 'unchecked'"
                                    class="border-input data-[state=checked]:bg-primary data-[state=checked]:border-primary data-[state=checked]:text-primary-foreground focus-visible:border-ring focus-visible:ring-ring/50 flex size-6 items-center justify-center rounded-[4px] border shadow-xs outline-none focus-visible:ring-[3px]">
                                    <x-lucide-check class="size-3.5" x-show="selected.includes(item.i)" x-cloak aria-hidden="true" />
                                </button>
                            </td>
                        @endif
                        @foreach ($cols as $col)
                            @if (in_array($col['key'] ?? '', $inlineEdit ?: [], true))
                                {{-- Inline-edit cell: the declared progress bar
                                         (its own row key) renders ABOVE the editor; the
                                         plain inline select is the cell's one editor —
                                         the field's declared options post to the slice's
                                         inline endpoint. Without an inline URL the
                                         formatted value (pill) is the read-only form. --}}
                                <td class="{{ ($density ?? 'comfortable') === 'compact' ? 'px-2 py-1.5' : 'px-3 py-2.5' }} align-middle whitespace-nowrap {{ $col['class'] }}" x-show="colVisible('{{ $col['key'] }}')">
                                    <div x-show="item.r['{{ $col['key'] }}__progress']" x-cloak class="mb-1" x-html="item.r['{{ $col['key'] }}__progress']"></div>
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="shrink-0" x-show="!inlineUpdateUrl" x-html="item.r['{{ $col['key'] }}'] || ''"></span>
                                        <select
                                            x-show="inlineUpdateUrl"
                                            x-cloak
                                            class="h-8 min-w-[6.5rem] max-w-[9rem] rounded-lg border border-border bg-background px-2 text-[11px] font-semibold text-foreground focus:outline-none focus:ring-1 focus:ring-primary cursor-pointer"
                                            :value="item.r['{{ $col['key'] }}__raw'] || ''"
                                            @change="applyInlineUpdate(item.r, '{{ $col['key'] }}', $event.target.value)"
                                        >
                                            @foreach (($col['options'] ?? []) as $optKey => $optVal)
                                                @php
                                                    if (is_array($optVal)) { $ov = $optVal['value'] ?? $optKey; $ol = $optVal['label'] ?? $ov; }
                                                    elseif (is_int($optKey)) { $ov = $optVal; $ol = $optVal; }
                                                    else { $ov = $optKey; $ol = $optVal; }
                                                @endphp
                                                <option value="{{ $ov }}">{{ $ol }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </td>
                            @elseif (!empty($col['html']))
                                <td class="{{ ($density ?? 'comfortable') === 'compact' ? 'px-2 py-1.5' : 'px-3 py-2.5' }} align-middle max-w-[36rem] whitespace-normal {{ $col['class'] }}" x-show="colVisible('{{ $col['key'] }}')"><div x-show="item.r['{{ $col['key'] }}__progress']" x-cloak class="mb-1" x-html="item.r['{{ $col['key'] }}__progress']"></div><span x-html="item.r['{{ $col['key'] }}']"></span></td>
                            @else
                                <td class="{{ ($density ?? 'comfortable') === 'compact' ? 'px-2 py-1.5' : 'px-3 py-2.5' }} align-middle text-foreground {{ $col['class'] }}" x-show="colVisible('{{ $col['key'] }}')"><span class="ls-cell-clamp" :title="item.r['{{ $col['key'] }}']" x-text="item.r['{{ $col['key'] }}']"></span></td>
                            @endif
                        @endforeach
                        @isset($actions)
                            <td @class([
                                (($density ?? 'comfortable') === 'compact' ? 'px-2 py-1.5' : 'px-3 py-2.5') . ' align-middle whitespace-nowrap text-end w-14',
                                'sticky end-0 border-s bg-card' => $stickyActions,
                            ])>
                                <div class="flex items-center justify-end">{{ $actions }}</div>
                            </td>
                        @endisset
                    </tr>
                </template>
                <tr x-show="paged.length === 0">
                    <td colspan="{{ $cols->count() + ($selectable ? 1 : 0) + (isset($actions) ? 1 : 0) }}" class="text-muted-foreground h-24 text-center align-middle">{{ \LaraSlice\Support\Kit::current() === 'replica' ? __('No data available in table') : __('No records found.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Pagination footer (inside the card): range + page size + pager.
         Sticky to the viewport bottom while the table scrolls
         (structure correction, 13 Nov 2026 — the source's list
         footer stays stuck at the bottom); the solid card
         background keeps rows from bleeding through. -->
    <div class="sticky bottom-0 z-10 flex flex-col sm:flex-row items-center justify-between gap-3 border-t border-border px-4 py-2.5 mt-0 text-xs bg-card">
        <p class="text-muted-foreground">
            <span>{{ __('Showing') }}</span>
            <span class="font-semibold text-foreground" x-text="filtered.length === 0 ? 0 : (page - 1) * pageSize + 1"></span>
            <span>{{ __('to') }}</span>
            <span class="font-semibold text-foreground" x-text="Math.min(page * pageSize, filtered.length)"></span>
            <span>{{ __('of') }}</span>
            <span class="font-semibold text-foreground" x-text="filtered.length"></span>
            <span>{{ __('entries') }}</span>
            @if ($selectable)
                <span x-show="selected.length > 0" x-cloak class="ms-1.5" x-text="@js(__(':selected selected.')).replace(':selected', selected.length)"></span>
            @endif
            <span class="text-muted-foreground/60 ms-1.5" x-show="filtered.length !== rows.length" x-cloak x-text="'(' + filtered.length + ' matching current filter)'"></span>
        </p>
        <div class="flex items-center gap-2">
            <label class="flex items-center gap-1.5 text-muted-foreground">
                <span class="font-medium">{{ __('Per page') }}</span>
                <select x-model.number="pageSize" @change="page = 1" class="h-7 rounded-md border border-input bg-background px-1.5 text-xs text-foreground cursor-pointer">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="500">500</option>
                    <option value="1000">1000</option>
                    <option value="2500">2500</option>
                </select>
            </label>
            <span class="font-medium text-muted-foreground" x-text="@js(__('Page :page of :pages')).replace(':pages', pageCount).replace(':page', page)"></span>
            <div class="flex items-center gap-1">
                <x-ui.button variant="outline" size="sm" class="h-7 px-2.5 text-xs" x-bind:disabled="page === 1" @click="prev()">{{ __('Previous') }}</x-ui.button>
                <template x-for="p in pageList" :key="'pg' + p">
                    <button type="button" @click="if (typeof p === 'number') page = p" class="h-7 min-w-7 px-2 rounded-md text-xs font-semibold border transition-colors" :class="p === page ? 'bg-primary text-primary-foreground border-primary' : (typeof p === 'number' ? 'border-border bg-card hover:bg-muted cursor-pointer' : 'border-transparent bg-transparent text-muted-foreground')" x-text="p"></button>
                </template>
                <x-ui.button variant="outline" size="sm" class="h-7 px-2.5 text-xs" x-bind:disabled="page === pageCount" @click="next()">{{ __('Next') }}</x-ui.button>
            </div>
        </div>
    </div>
    </div><!-- /table viewMode -->
</div>
<!--LS-DIR:end-->

<script>
if (typeof window.blatDataTable === 'undefined') {
    window.blatDataTable = function(cfg) {
        return {
            q: '',
            sortKey: null,
            sortDir: 'asc',
            page: 1,
            // AJAX directory (performance programme, 9 Nov
            // 2026): quick-filter navigation swaps the
            // directory region in place via the web index's
            // ?ls_fragment=directory JSON (same server-rendered
            // HTML, no full page cycle). Any failure falls
            // back to the ordinary full navigation — the
            // behaviour is an enhancement, never a dependency.
            init() {
                const root = this.$el;
                root.addEventListener('change', (e) => {
                    const sel = e.target.closest('select[data-ls-qf]');
                    if (!sel) return;
                    e.stopPropagation();
                    e.preventDefault();
                    const u = new URL(window.location.href);
                    if (sel.value) { u.searchParams.set(sel.dataset.lsQf, sel.value); } else { u.searchParams.delete(sel.dataset.lsQf); }
                    this.lsSwap(u);
                }, true);
                root.addEventListener('click', (e) => {
                    const a = e.target.closest('a[href]');
                    if (!a) return;
                    let u;
                    try { u = new URL(a.href, window.location.href); } catch (err) { return; }
                    // Same-path + query anchors inside the
                    // directory are filter-tab navigation;
                    // everything else (row actions, export,
                    // create) keeps its ordinary behaviour.
                    if (u.pathname !== window.location.pathname || !u.searchParams.toString()) return;
                    e.preventDefault();
                    this.lsSwap(u);
                }, true);
            },
            async lsSwap(u) {
                const fu = new URL(u.toString());
                fu.searchParams.set('ls_fragment', 'directory');
                try {
                    const res = await fetch(fu.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const data = await res.json();
                    if (!data || !data.directory) { window.location.href = u.toString(); return; }
                    const tpl = document.createElement('template');
                    tpl.innerHTML = data.directory.trim();
                    const fresh = tpl.content.querySelector('[data-ls-dir-root]');
                    if (!fresh) { window.location.href = u.toString(); return; }
                    this.$el.replaceWith(fresh);
                    if (window.Alpine) Alpine.initTree(fresh);
                    if (data.strip) {
                        const stripOld = document.querySelector('[data-ls-strip-root]');
                        if (stripOld) {
                            const t2 = document.createElement('template');
                            t2.innerHTML = data.strip.trim();
                            const sf = t2.content.querySelector('[data-ls-strip-root]');
                            if (sf) { stripOld.replaceWith(sf); if (window.Alpine) Alpine.initTree(sf); }
                        }
                    }
                    history.pushState(null, '', u.toString());
                } catch (err) {
                    window.location.href = u.toString();
                }
            },
            pageSize: cfg.pageSize || 10,
            rows: cfg.rows || [],
            cols: cfg.cols || [],
            searchKeys: cfg.searchKeys || [],
            exportFilename: cfg.exportFilename || 'export',
            selected: [],
            bulkAction: 'none',
            filterDrawerOpen: false,
            filters: {},
            workflowTransitions: cfg.workflowTransitions || [],
            workflowBulkUrl: cfg.workflowBulkUrl || null,
            bulkDeleteUrl: cfg.bulkDeleteUrl || null,
            workflowSlice: cfg.workflowSlice || null,
            csrf: cfg.csrf || '',
            rowKey: cfg.rowKey || 'id',
            views: (cfg.views && cfg.views.length) ? cfg.views : ['table'],
            // The declared default may name a NON-component view
            // (e.g. 'matrix' — a separate server page): fall back
            // to the first component view rather than rendering
            // every panel hidden (blank list).
            viewMode: (cfg.views && cfg.views.includes(cfg.defaultView)) ? cfg.defaultView : ((cfg.views && cfg.views[0]) || 'table'),
            statusKey: cfg.statusKey || 'status',
            boardAxis: cfg.boardAxis || [],
            dragRowId: null,
            get boardColumns() {
                const key = this.statusKey;
                const filtered = this.filtered.map(({ r }) => r);
                const groups = {};
                for (const row of filtered) {
                    const disp = String(row[key] ?? '').replace(/<[^>]*>/g, '').trim();
                    const rawv = row[key + '__raw'];
                    // FK axes (board_column_id) carry the resolved
                    // label as the display value and the id as
                    // __raw: group by the label, order by the id.
                    // Plain status axes group by the raw value.
                    const gk = (disp && disp !== '--' && String(rawv ?? '') !== disp)
                        ? disp
                        : (String(rawv ?? disp ?? 'unknown').replace(/<[^>]*>/g, '').trim() || 'unknown');
                    const ord = (rawv !== undefined && rawv !== null && /^\d+$/.test(String(rawv))) ? parseInt(rawv, 10) : null;
                    if (!groups[gk]) groups[gk] = { rows: [], ord: ord, rawValue: (rawv !== undefined && rawv !== null && String(rawv) !== '') ? rawv : gk };
                    if (ord !== null && (groups[gk].ord === null || ord < groups[gk].ord)) groups[gk].ord = ord;
                    groups[gk].rows.push(row);
                }
                const grouped = Object.keys(groups).sort((a, b) => {
                    const ga = groups[a], gb = groups[b];
                    if (ga.ord !== null && gb.ord !== null) return ga.ord - gb.ord;
                    return a.localeCompare(b);
                }).map(k => ({
                    key: k,
                    label: k.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()),
                    rawValue: groups[k].rawValue,
                    rows: groups[k].rows,
                }));
                // Axis vocabulary: the board renders EVERY value
                // of its axis — the source boards list the empty
                // columns too, as valid drop targets. Merge the
                // vocabulary (an explicit board-axis config wins;
                // otherwise the axis column's resolved options)
                // into the row-formed groups, in vocabulary
                // order, keeping any group it doesn't know.
                let axis = (this.boardAxis && this.boardAxis.length) ? this.boardAxis : null;
                if (!axis) {
                    const axisCol = (this.cols || []).find(c => c.key === key);
                    axis = (axisCol && axisCol.options && axisCol.options.length) ? axisCol.options : [];
                }
                if (!axis || !axis.length) return grouped;
                const byRaw = {};
                for (const g of grouped) byRaw[String(g.rawValue)] = g;
                const labelKeyed = grouped.some(g => String(g.rawValue) !== String(g.key))
                    || axis.every(o => /^\d+$/.test(String(o.value)));
                const used = new Set();
                const merged = [];
                for (const opt of axis) {
                    const hit = byRaw[String(opt.value)];
                    if (hit) {
                        merged.push(hit);
                        used.add(hit.key);
                    } else {
                        merged.push({
                            key: labelKeyed ? String(opt.label ?? opt.value) : String(opt.value),
                            label: String(opt.label ?? opt.value).replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase()),
                            rawValue: opt.value,
                            rows: [],
                        });
                    }
                }
                for (const g of grouped) {
                    if (!used.has(g.key)) merged.push(g);
                }
                return merged;
            },
            hiddenCols: [],
            colMenuOpen: false,
            // Mobile discipline (Stage C-4): below the md
            // breakpoint the table keeps only a priority set of
            // columns — the desktop set truncated mid-text
            // before (emails and names clipped at 390px). Ranks:
            // the identity column and the name/title column
            // outrank status and always-visible, which outrank
            // amount columns, which outrank everything else;
            // the top 4 by rank stay. A measurement pass then
            // sheds the lowest-ranked kept column until the
            // table actually fits its container (a wide
            // composite name cell can still squeeze an email
            // column out at 390px — ranks alone cannot know).
            // Checkbox and row-action columns are separate
            // markup and always stay; shed columns remain in
            // the Columns menu and the record view.
            isNarrow: window.innerWidth < 768,
            mobileShed: [],
            mobileRank(key, index) {
                if (index === 0) return 0;
                const c = this.cols[index];
                // Document identity (invoice_number, order_code)
                // and the record's own name/title outrank the
                // rest; a relation's *_name column (project_name
                // on an invoice) is just another field.
                if (/(^|_)(number|code)$/.test(key) || /^(name|title|subject|heading)$/.test(key)) return 1;
                if ((c && c.alwaysVisible) || key === this.statusKey) return 2;
                if (/(^|_)(amount|total|price|value|balance)$/.test(key)) return 3;
                return 4;
            },
            mobileKeep() {
                const ranked = this.cols.map((c, i) => ({ key: c.key, rank: this.mobileRank(c.key, i), i }));
                ranked.sort((a, b) => a.rank - b.rank || a.i - b.i);
                return new Set(ranked.slice(0, 4).map(r => r.key));
            },
            fitMobileColumns() {
                if (!this.isNarrow) {
                    if (this.mobileShed.length) this.mobileShed = [];
                    return;
                }
                const table = this.$el ? this.$el.querySelector('table') : null;
                if (!table || !table.parentElement) return;
                // Not laid out yet (fonts/Alpine still settling):
                // a near-zero container width would shed every
                // column to the floor. The caller retries on a
                // timer until the layout is real.
                if (table.parentElement.clientWidth < 200) return;
                let guard = 0;
                const check = () => {
                    if (guard++ > 4) return;
                    if (table.scrollWidth <= table.parentElement.clientWidth + 2) return;
                    const keep = [...this.mobileKeep()].filter(k => !this.mobileShed.includes(k));
                    if (keep.length <= 2) return;
                    let worst = keep[0], worstRank = -1;
                    for (const k of keep) {
                        const idx = this.cols.findIndex(c => c.key === k);
                        const r = this.mobileRank(k, idx);
                        if (r >= worstRank) { worstRank = r; worst = k; }
                    }
                    this.mobileShed = [...this.mobileShed, worst];
                    this.$nextTick(check);
                };
                check();
            },
            init() {
                this.initColumnVisibility();
                let resizeTimer = null;
                window.addEventListener('resize', () => {
                    this.isNarrow = window.innerWidth < 768;
                    clearTimeout(resizeTimer);
                    resizeTimer = setTimeout(() => this.fitMobileColumns(), 200);
                });
                // Measure only once the page has truly settled;
                // an early pass reads a half-built layout and
                // sheds columns the final layout could have fit.
                setTimeout(() => this.fitMobileColumns(), 600);
                setTimeout(() => this.fitMobileColumns(), 1600);
            },
            colStorageKey() { return 'ls-cols:' + window.location.pathname; },
            initColumnVisibility() {
                try {
                    const saved = JSON.parse(localStorage.getItem(this.colStorageKey()) || 'null');
                    if (Array.isArray(saved)) {
                        this.hiddenCols = saved.filter(k => this.cols.some(c => c.key === k));
                        return;
                    }
                } catch (e) {}
                // Default discipline: with more than 8 declared columns, show the
                // identity/status columns plus the first ones up to 7 — the rest
                // stay one click away in the Columns menu instead of squeezing
                // the table off-screen.
                if (this.cols.length > 10) {
                    const keep = new Set();
                    if (this.cols[0]) keep.add(this.cols[0].key);
                    for (const c of this.cols) {
                        if (c.alwaysVisible) keep.add(c.key);
                    }
                    for (const c of this.cols) {
                        if (c.key === this.statusKey || /(^|_)(name|title|subject|code|number|amount|total|price)$/.test(c.key)) keep.add(c.key);
                    }
                    for (const c of this.cols) {
                        if (keep.size >= 7) break;
                        keep.add(c.key);
                    }
                    this.hiddenCols = this.cols.map(c => c.key).filter(k => !keep.has(k));
                }
            },
            toggleCol(key) {
                this.hiddenCols = this.hiddenCols.includes(key)
                    ? this.hiddenCols.filter(k => k !== key)
                    : [...this.hiddenCols, key];
                try { localStorage.setItem(this.colStorageKey(), JSON.stringify(this.hiddenCols)); } catch (e) {}
            },
            colVisible(key) {
                if (this.hiddenCols.includes(key)) return false;
                if (this.isNarrow && (!this.mobileKeep().has(key) || this.mobileShed.includes(key))) return false;
                return true;
            },
            inlineEdit: cfg.inlineEdit || [],
            inlineUpdateUrl: cfg.inlineUpdateUrl || null,
            dateKey: cfg.dateKey || null,
            workflowTransitionUrlTemplate: cfg.workflowTransitionUrlTemplate || null,
            calCursor: new Date(),
            get resolvedDateKey() {
                if (this.dateKey) return this.dateKey;
                const candidates = ['due_date', 'start_date', 'date', 'scheduled_at', 'created_at', 'issue_date'];
                for (const c of candidates) {
                    if (this.cols.some(col => col.key === c)) return c;
                }
                for (const col of this.cols) {
                    if ((col.key || '').includes('date') || (col.key || '').endsWith('_at')) return col.key;
                }
                return null;
            },
            get calMonthLabel() {
                return this.calCursor.toLocaleString(undefined, { month: 'long', year: 'numeric' });
            },
            calPrevMonth() { this.calCursor = new Date(this.calCursor.getFullYear(), this.calCursor.getMonth() - 1, 1); },
            calNextMonth() { this.calCursor = new Date(this.calCursor.getFullYear(), this.calCursor.getMonth() + 1, 1); },
            calendarLabel(row) {
                const keys = this.cols.map(c => c.key);
                for (const k of ['title', 'name', 'heading', 'invoice_number', 'subject']) {
                    if (keys.includes(k) && row[k]) return String(row[k]).replace(/<[^>]*>/g, '').slice(0, 40);
                }
                // Fallback: the first text column that is not the
                // calendar's own date key, the row key, or an id —
                // a date-first table (Holidays: date, occassion)
                // would otherwise label every chip with its date.
                const skip = new Set([this.resolvedDateKey, this.rowKey, 'id']);
                for (const k of keys) {
                    if (skip.has(k) || k.endsWith('_id')) continue;
                    const v = row[k + '__raw'] ?? row[k];
                    if (v !== null && v !== undefined && String(v).trim() !== '' && isNaN(Number(v))) {
                        return String(v).replace(/<[^>]*>/g, '').slice(0, 40);
                    }
                }
                return String(row[keys[0]] || 'Item').replace(/<[^>]*>/g, '').slice(0, 40);
            },
            get calCells() {
                const y = this.calCursor.getFullYear();
                const m = this.calCursor.getMonth();
                const first = new Date(y, m, 1);
                const startPad = first.getDay();
                const daysInMonth = new Date(y, m + 1, 0).getDate();
                const key = this.resolvedDateKey;
                const filtered = this.filtered.map(({ r }) => r);
                const byDay = {};
                if (key) {
                    for (const row of filtered) {
                        const raw = String(row[key + '__raw'] ?? row[key] ?? '').replace(/<[^>]*>/g, '').trim();
                        if (!raw) continue;
                        const d = new Date(raw);
                        if (isNaN(d.getTime())) continue;
                        if (d.getFullYear() !== y || d.getMonth() !== m) continue;
                        const day = d.getDate();
                        if (!byDay[day]) byDay[day] = [];
                        byDay[day].push(row);
                    }
                }
                const cells = [];
                const total = Math.ceil((startPad + daysInMonth) / 7) * 7;
                for (let i = 0; i < total; i++) {
                    const dayNum = i - startPad + 1;
                    const inMonth = dayNum >= 1 && dayNum <= daysInMonth;
                    cells.push({
                        key: y + '-' + m + '-' + i,
                        day: inMonth ? dayNum : '',
                        inMonth,
                        rows: inMonth ? (byDay[dayNum] || []) : [],
                    });
                }
                return cells;
            },
            async applyInlineTransition(row, transitionSlug) {
                if (!transitionSlug || !this.workflowSlice) return;
                const id = row[this.rowKey] ?? row.__id ?? row.id;
                if (!id) { alert('Missing record id'); return; }
                let url = this.workflowTransitionUrlTemplate;
                if (!url && this.workflowBulkUrl) {
                    // fallback: single via bulk endpoint
                }
                if (!url) {
                    url = '/admin/workflows/transition/' + encodeURIComponent(this.workflowSlice) + '/' + encodeURIComponent(id);
                } else {
                    url = url.replace('__SLICE__', encodeURIComponent(this.workflowSlice)).replace('__ID__', encodeURIComponent(id));
                }
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ transition: transitionSlug }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.success === false) {
                        alert(data.message || 'Transition failed');
                        return;
                    }
                    // optimistic: update raw status from transition label if present
                    const wt = (this.workflowTransitions || []).find(t => t.slug === transitionSlug);
                    if (wt && this.statusKey) {
                        row[this.statusKey + '__raw'] = wt.label || transitionSlug;
                    }
                    // Confirmed in place — no page reload
                    // (the optimistic row state above stands).
                } catch (e) {
                    alert(e.message || String(e));
                }
            },
            boardDraggable() {
                // Board drag persists through the inline-update
                // channel, so it is offered only when the board axis
                // is declared inline-editable and an endpoint exists
                // — otherwise cards stay static (no fake affordance).
                return !!this.inlineUpdateUrl && (this.inlineEdit || []).includes(this.statusKey);
            },
            startBoardDrag(row) {
                this.dragRowId = row[this.rowKey] ?? row.__id ?? row.id;
            },
            dropOnColumn(col) {
                const id = this.dragRowId;
                this.dragRowId = null;
                if (id === null || id === undefined || !this.boardDraggable()) return;
                const row = this.rows.find(r => String(r[this.rowKey] ?? r.__id ?? r.id) === String(id));
                if (!row) return;
                const target = (col.rawValue !== undefined && col.rawValue !== null) ? col.rawValue : col.key;
                const current = row[this.statusKey + '__raw'] ?? row[this.statusKey];
                if (String(current ?? '') === String(target)) return;
                this.applyInlineUpdate(row, this.statusKey, target);
            },
            async applyInlineUpdate(row, field, value) {
                if (!this.inlineUpdateUrl || !field) return;
                const id = row[this.rowKey] ?? row.__id ?? row.id;
                if (!id) { alert('Missing record id'); return; }
                const url = this.inlineUpdateUrl.replace('__ID__', encodeURIComponent(id));
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ field: field, value: value }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.success === false) {
                        alert(data.message || 'Update failed');
                        window.location.reload();
                        return;
                    }
                    // Inline update confirmed: apply the value
                    // to the reactive row in place — the cell
                    // re-renders from row state. (This used to
                    // reload the whole page, a full directory
                    // cycle for one field change.)
                    row[field + '__raw'] = value;
                    row[field] = value;
                } catch (e) {
                    alert(e.message || String(e));
                }
            },
            get sidebarFilterCount() {
                let count = 0;
                for (const [k, v] of Object.entries(this.filters)) {
                    if (v && v !== 'all' && v !== '') count++;
                }
                return count;
            },
            get activeFiltersCount() {
                return this.sidebarFilterCount + (this.q ? 1 : 0);
            },
            get filtered() {
                const rows = this.rows.map((r, i) => ({ r, i }));
                const stripHtml = (val) => String(val ?? '').replace(/<[^>]*>/g, '').toLowerCase().trim();
                const q = this.q.toLowerCase().trim();

                return rows.filter(({ r }) => {
                    // 1. Text Search across keys
                    if (q && !this.searchKeys.some(k => stripHtml(r[k]).includes(q))) {
                        return false;
                    }

                    // 2. Advanced / Sidebar / Quick Filters
                    for (const [fKey, fVal] of Object.entries(this.filters)) {
                        if (fVal !== undefined && fVal !== null && fVal !== 'all' && fVal !== '') {
                            const rawTarget = String(r[fKey + '__raw'] ?? '').toLowerCase().trim();
                            const target = stripHtml(r[fKey]);
                            const query = String(fVal).toLowerCase().trim();
                            if (rawTarget !== query && !target.includes(query)) {
                                return false;
                            }
                        }
                    }

                    return true;
                });
            },
            get sorted() {
                const arr = [...this.filtered];
                if (this.sortKey) {
                    arr.sort((a, b) => {
                        let x = a.r[this.sortKey] ?? '', y = b.r[this.sortKey] ?? '';
                        const num = x !== '' && y !== '' && !isNaN(parseFloat(x)) && !isNaN(parseFloat(y));
                        const c = num ? parseFloat(x) - parseFloat(y) : String(x).localeCompare(String(y));
                        return this.sortDir === 'asc' ? c : -c;
                    });
                }
                return arr;
            },
            get pageCount() { return Math.max(1, Math.ceil(this.sorted.length / this.pageSize)) },
            get pageList() {
                const total = this.pageCount, cur = this.page;
                if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1);
                const keep = [...new Set([1, 2, cur - 1, cur, cur + 1, total - 1, total])].filter(n => n >= 1 && n <= total).sort((a, b) => a - b);
                const out = [];
                for (let i = 0; i < keep.length; i++) { if (i > 0 && keep[i] - keep[i - 1] > 1) out.push('…'); out.push(keep[i]); }
                return out;
            },
            get paged() { const s = (this.page - 1) * this.pageSize; return this.sorted.slice(s, s + this.pageSize) },
            get pageIndices() { return this.paged.map(p => p.i) },
            get allPageSelected() { const idx = this.pageIndices; return idx.length > 0 && idx.every(i => this.selected.includes(i)) },
            toggleSort(key) { this.sortKey === key ? (this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc') : (this.sortKey = key, this.sortDir = 'asc'); this.page = 1 },
            toggleRow(i) { this.selected.includes(i) ? this.selected = this.selected.filter(x => x !== i) : this.selected.push(i); this.emitSelection(); },
            toggleAll() { const idx = this.pageIndices; this.allPageSelected ? this.selected = this.selected.filter(i => !idx.includes(i)) : idx.forEach(i => this.selected.includes(i) || this.selected.push(i)); this.emitSelection(); },
            selectedRecordIds() {
                // Selection stores indices into `sorted`, whose
                // items wrap the flat row payload as {r, i}; the
                // row's identity lives in its key column, then
                // the framework's __id convention (DataTableRows),
                // then a plain id — the same ladder the rest of
                // this component uses. (The old body searched
                // this.rows for an `i` the flat rows never carry
                // and never read __id, so it resolved [] and the
                // bulk actions posted no ids at all — D-085.)
                const key = this.rowKey || 'id';
                return this.selected.map(i => {
                    const item = this.sorted.find(p => p.i === i);
                    const row = item ? item.r : null;
                    if (!row) return null;
                    return row[key] ?? row.__id ?? row.id ?? null;
                }).filter(id => id !== null && id !== undefined && id !== '');
            },
            emitSelection() {
                const ids = this.selectedRecordIds();
                window.dispatchEvent(new CustomEvent('laraslice-selection-changed', { detail: { count: ids.length, ids } }));
            },
            next() { if (this.page < this.pageCount) this.page++ },
            prev() { if (this.page > 1) this.page-- },
            clearFilters() {
                this.q = '';
                this.filters = {};
                this.page = 1;
                this.$dispatch('filters-reset');
            },
            setFilter(key, val) {
                this.filters[key] = val;
                this.page = 1;
            },
            applyBulkAction() {
                if (this.bulkAction === 'none') {
                    alert('Please select an action from the dropdown.');
                    return;
                }
                if (this.selected.length === 0) {
                    alert('No rows selected.');
                    return;
                }
                if (this.bulkAction === 'delete') {
                    const runBulkDelete = () => {
                        const ids = this.selectedRecordIds();
                        if (this.bulkDeleteUrl) {
                            // L4: real server-side delete via a form
                            // post (the endpoint redirects back with
                            // a flash). The old dispatch-only branch
                            // deleted nothing while claiming success.
                            const f = document.createElement('form');
                            f.method = 'POST'; f.action = this.bulkDeleteUrl;
                            const t = document.createElement('input');
                            t.type = 'hidden'; t.name = '_token'; t.value = this.csrf;
                            f.appendChild(t);
                            ids.forEach(id => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'ids[]'; i.value = id; f.appendChild(i); });
                            document.body.appendChild(f); f.submit();
                            return;
                        }
                        this.$dispatch('bulk-delete', { indices: this.selected, ids });
                        this.selected = [];
                        this.emitSelection();
                    };
                    const bulkMsg = 'Are you sure you want to delete ' + this.selected.length + ' selected record(s)?';
                    if (window.lsConfirm) {
                        window.lsConfirm(bulkMsg, 'Yes, Delete It!').then(ok => { if (ok) runBulkDelete(); });
                    } else if (confirm(bulkMsg)) {
                        runBulkDelete();
                    }
                } else if (this.bulkAction === 'export') {
                    this.exportCsv('selected_' + this.exportFilename);
                    this.selected = [];
                    this.emitSelection();
                } else if (String(this.bulkAction).startsWith('wf:')) {
                    const slug = String(this.bulkAction).slice(3);
                    const meta = (this.workflowTransitions || []).find(t => t.slug === slug) || { slug, label: slug };
                    this.runWorkflowBulk(meta);
                }
            },
            async runWorkflowBulk(meta) {
                const ids = this.selectedRecordIds();
                if (!ids.length) { alert('Could not resolve record ids.'); return; }
                let remarks = '';
                if (meta.requires_remarks) {
                    remarks = prompt((meta.label || meta.slug) + ' — remarks (required):', '') || '';
                    if (!remarks.trim()) { alert('Remarks are required for this transition.'); return; }
                }
                const url = this.workflowBulkUrl || (this.workflowSlice ? ('/admin/workflows/bulk-transition/' + this.workflowSlice) : null);
                if (!url) { alert('Workflow bulk URL not configured.'); return; }
                const body = new FormData();
                body.append('_token', this.csrf);
                body.append('transition', meta.slug);
                body.append('remarks', remarks);
                ids.forEach(id => body.append('ids[]', id));
                try {
                    const res = await fetch(url, { method: 'POST', body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.success === false) {
                        alert(data.message || 'Bulk workflow transition failed');
                        return;
                    }
                    // Confirmed: apply the transition label to
                    // every affected row in place, like the
                    // single-row transition — no page reload.
                    if (this.statusKey) {
                        const idSet = new Set(ids.map(String));
                        for (const r of this.rows) {
                            const rid = r[this.rowKey] ?? r.__id ?? r.id;
                            if (rid !== undefined && idSet.has(String(rid))) {
                                r[this.statusKey + '__raw'] = meta.label || meta.slug;
                            }
                        }
                    }
                    this.selected = [];
                } catch (e) {
                    alert(e.message || 'Network error');
                }
            },
            exportCsv(customName) {
                const rowsToExport = this.selected.length > 0 
                    ? this.rows.filter((_, idx) => this.selected.includes(idx)).map(r => ({ r }))
                    : this.sorted;

                if (rowsToExport.length === 0) {
                    alert('No records available to export.');
                    return;
                }

                const stripHtml = (val) => String(val ?? '').replace(/<[^>]*>/g, '').replace(/(\r\n|\n|\r)/gm, ' ').trim();
                const cols = this.cols;
                const headers = cols.map(c => '"' + String(c.label).replace(/"/g, '""') + '"');
                const csvRows = [headers.join(',')];

                for (const item of rowsToExport) {
                    const line = cols.map(c => {
                        const cell = stripHtml(item.r[c.key]);
                        return '"' + cell.replace(/"/g, '""') + '"';
                    });
                    csvRows.push(line.join(','));
                }

                const csvContent = 'data:text/csv;charset=utf-8,\uFEFF' + encodeURIComponent(csvRows.join('\r\n'));
                const a = document.createElement('a');
                a.setAttribute('href', csvContent);
                const fname = (customName || this.exportFilename) + '_' + new Date().toISOString().slice(0, 10) + '.csv';
                a.setAttribute('download', fname);
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
            }
        };
    };
}
</script>

        <div id="wizard-panel-manage" data-panel-mode="manage" x-show="mainTab === 'studio'" class="grid grid-cols-1 md:grid-cols-12 gap-6">
            <!-- Left: Slice Selector (Grouped by Domain with Accordion) -->
            <div class="col-span-12 md:col-span-5 lg:col-span-4 space-y-4" :class="selectedSlice ? 'max-md:hidden' : ''">
                <div class="bg-card border border-border rounded-2xl p-5 shadow-xl space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-border">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Installed Slices</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-primary/10 text-primary" x-text="slicesLoading ? 'Loading…' : (sliceTotalInstalled || (installedSlices || []).length) + ' Total'"></span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="showPortModal = true" class="inline-flex min-h-7 items-center gap-1 rounded-md bg-indigo-500/10 border border-indigo-500/30 px-2.5 py-1 text-xs font-bold text-indigo-400 hover:bg-indigo-500/20 transition cursor-pointer shadow-2xs">
                                <x-ui.icon name="icon:rocket" /> Port App
                            </button>
                            <button type="button" @click="loadSlices(false)" class="inline-flex min-h-7 items-center gap-1 px-2 text-xs text-primary hover:opacity-80 cursor-pointer" aria-label="Refresh slice catalog">
                                <x-ui.icon name="icon:refresh" class="size-3.5" /> Refresh
                            </button>
                        </div>
                    </div>

                    <!-- Server Search & Domain Group Filters -->
                    <div class="space-y-2">
                        <div class="relative">
                            <input type="text"
                                   x-model="sliceSearchQuery"
                                   @input.debounce.250ms="onSliceSearchInput()"
                                   aria-label="Search slices or domains"
                                   placeholder="Search slices or domains..."
                                   class="w-full ps-8 pe-3 py-1.5 min-h-8 text-xs bg-muted/30 border border-input rounded-xl focus:outline-none focus:ring-1 focus:ring-primary shadow-2xs">
                            <svg class="w-3.5 h-3.5 text-muted-foreground absolute start-2.5 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <div class="flex items-center gap-2" x-show="sliceDomains.length > 0">
                            <select x-model="sliceDomainFilter" @change="onSliceDomainChange()" aria-label="Filter by domain"
                                    class="h-8 w-full rounded-lg border border-input bg-background px-2.5 text-xs text-foreground">
                                <option value="">All Domains (<span x-text="sliceDomains.length"></span>)</option>
                                <template x-for="dom in sliceDomains" :key="dom">
                                    <option :value="dom" x-text="dom"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <!-- Domain Group Accordion List (Virtualised Window) -->
                    <div class="space-y-3 pt-1">
                        <template x-for="grp in groupedSlices()" :key="grp.domain">
                            <div class="rounded-xl border border-border bg-card/60 shadow-2xs">
                                <!-- Accordion Header -->
                                <div class="px-3.5 py-2.5 bg-muted/40 hover:bg-muted/70 transition flex items-center justify-between cursor-pointer select-none transition-colors"
                                     :class="collapsedDomains[grp.domain] ? 'rounded-xl' : 'rounded-t-xl border-b border-border/40'"
                                     @click="toggleDomainCollapse(grp.domain)">
                                    <div class="flex flex-col gap-1 min-w-0">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <svg class="w-3.5 h-3.5 shrink-0 text-muted-foreground transition-transform duration-200"
                                                 :class="collapsedDomains[grp.domain] ? '-rotate-90' : 'rotate-0'"
                                                 fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                            </svg>
                                            <span class="font-bold text-[13px] text-foreground truncate" x-text="grp.domain"></span>
                                            <span x-show="grp.status === 'active'" class="px-1.5 py-0.2 rounded-full text-[9px] font-bold bg-emerald-500/15 text-emerald-600 border border-emerald-500/20">Active</span>
                                            <span x-show="grp.status === 'disabled'" class="px-1.5 py-0.2 rounded-full text-[9px] font-bold bg-rose-500/15 text-rose-500 border border-rose-500/20">Disabled</span>
                                            <span x-show="grp.status === 'partial'" class="px-1.5 py-0.2 rounded-full text-[9px] font-bold bg-amber-500/15 text-amber-600 border border-amber-500/20">Partial</span>
                                        </div>
                                        <div class="flex items-center gap-1.5 ps-5">
                                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono bg-muted text-muted-foreground border border-border/80" x-text="grp.slices.length + ' slice' + (grp.slices.length > 1 ? 's' : '')"></span>
                                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono bg-indigo-500/10 text-indigo-400 border border-indigo-500/20" x-text="grp.totalModels + ' model' + (grp.totalModels > 1 ? 's' : '')"></span>
                                        </div>
                                    </div>

                                    <!-- Domain Actions -->
                                    <div class="flex items-center gap-1 shrink-0" @click.stop>
                                        <!-- Seed Domain Button -->
                                        <button type="button"
                                                @click="seedDomainData(grp.domain, $event)"
                                                title="Seed Demo Data for Domain"
                                                aria-label="Seed Demo Data for Domain"
                                                class="inline-flex min-h-6 min-w-6 items-center justify-center rounded-md text-amber-500 hover:bg-amber-500/15 transition cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                            </svg>
                                        </button>

                                        <!-- Toggle Domain Active Button -->
                                        <button type="button"
                                                @click="toggleDomainActive(grp.domain, $event)"
                                                :title="grp.slices.some(s => s.active !== false) ? 'Disable Entire Domain (Hide in Nav)' : 'Enable Entire Domain'"
                                                :aria-label="grp.slices.some(s => s.active !== false) ? 'Disable Entire Domain' : 'Enable Entire Domain'"
                                                class="inline-flex min-h-6 min-w-6 items-center justify-center rounded-md text-muted-foreground hover:text-foreground hover:bg-muted transition cursor-pointer">
                                            <svg x-show="grp.slices.some(s => s.active !== false)" class="w-3.5 h-3.5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                            <svg x-show="!grp.slices.some(s => s.active !== false)" class="w-3.5 h-3.5 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                                            </svg>
                                        </button>

                                        <!-- Domain Dropdown Menu -->
                                        <div x-data="{ menuOpen: false }" class="relative" @click.stop>
                                            <button type="button" @click="menuOpen = !menuOpen" aria-label="Domain actions menu" class="inline-flex min-h-6 min-w-6 items-center justify-center rounded-md text-muted-foreground hover:text-foreground hover:bg-muted transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z" />
                                                </svg>
                                            </button>
                                            <div x-show="menuOpen" @click.outside="menuOpen = false" x-cloak
                                                 class="absolute end-0 mt-1 w-48 bg-card border border-border rounded-xl shadow-2xl z-50 py-1 text-xs font-medium">
                                                <button type="button" @click="menuOpen = false; seedDomainData(grp.domain, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                    <x-ui.icon name="icon:energy" class="text-amber-500" /> Seed Domain Data
                                                </button>
                                                <button type="button" @click="menuOpen = false; toggleDomainActive(grp.domain, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                    <x-ui.icon name="icon:view" /> Toggle Domain Active
                                                </button>
                                                <button type="button" @click="menuOpen = false; wipeDomainData(grp.domain, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                    <x-ui.icon name="icon:delete" /> Wipe Domain Data
                                                </button>
                                                <div class="border-t border-border/60 my-1"></div>
                                                <button type="button" @click="menuOpen = false; openDeleteModal('domain', grp.domain, $event)" class="w-full text-start px-3 py-1.5 hover:bg-destructive/10 text-destructive flex items-center gap-2 cursor-pointer">
                                                    <x-ui.icon name="icon:delete" /> Remove Domain...
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Accordion Slices Content -->
                                <div x-show="!collapsedDomains[grp.domain]" class="p-2 space-y-1.5 bg-card rounded-b-xl">
                                    <template x-for="s in displayedGroupSlices(grp)" :key="s.path || s.name">
                                        <div @click="selectSlice(s)"
                                             :class="selectedSlice && (selectedSlice.path || selectedSlice.name) === (s.path || s.name) ? 'border-primary bg-primary/10 shadow-xs ring-1 ring-primary/40' : 'border-border/60 bg-muted/20 hover:bg-muted/40'"
                                             class="p-2.5 rounded-lg border cursor-pointer transition flex items-center justify-between group">
                                            <div class="min-w-0 flex items-center gap-2">
                                                <span class="size-2 rounded-full shrink-0"
                                                      :class="s.active !== false ? 'bg-emerald-500 shadow-xs' : 'bg-rose-500/80'"
                                                      :title="s.active !== false ? 'Active & visible in sidebar' : 'Disabled (Hidden from navigation)'"></span>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5">
                                                        <h4 class="font-bold text-xs text-foreground truncate" x-text="s.title || s.name"></h4>
                                                        <span x-show="s.active === false" class="px-1.5 py-0.2 rounded text-[9px] font-mono bg-rose-500/15 text-rose-500 font-semibold">Hidden</span>
                                                    </div>
                                                    <p class="text-[10px] text-muted-foreground font-mono truncate" x-text="'Namespace: ' + s.name"></p>
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-1 shrink-0 ms-2" @click.stop>
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-indigo-500/15 text-indigo-400 border border-indigo-500/20" x-text="'v' + (s.version || '1.0.0')"></span>

                                                <div x-data="{ sMenu: false }" class="relative">
                                                    <button type="button" @click="sMenu = !sMenu" aria-label="Slice item actions" class="inline-flex min-h-6 min-w-6 items-center justify-center rounded text-muted-foreground hover:text-foreground hover:bg-muted transition cursor-pointer">
                                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z" />
                                                        </svg>
                                                    </button>
                                                    <div x-show="sMenu" @click.outside="sMenu = false" x-cloak
                                                         class="absolute end-0 mt-1 w-48 bg-card border border-border rounded-xl shadow-2xl z-50 py-1 text-xs font-medium">
                                                        <button type="button" @click="sMenu = false; seedSliceData(s.name, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                            <x-ui.icon name="icon:energy" class="text-amber-500" /> Seed Demo Data
                                                        </button>
                                                        <button type="button" @click="sMenu = false; toggleSliceActive(s, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                            <span x-text="s.active !== false ? ' Disable (Hide in Nav)' : ' Enable Slice'"></span>
                                                        </button>
                                                        <button type="button" @click="sMenu = false; wipeSliceData(s.name, $event)" class="w-full text-start px-3 py-1.5 hover:bg-muted text-foreground flex items-center gap-2 cursor-pointer">
                                                            <x-ui.icon name="icon:delete" /> Wipe Table Data
                                                        </button>
                                                        <div class="border-t border-border/60 my-1"></div>
                                                        <button type="button" @click="sMenu = false; openDeleteModal('slice', s.name, $event)" class="w-full text-start px-3 py-1.5 hover:bg-destructive/10 text-destructive flex items-center gap-2 cursor-pointer">
                                                            <x-ui.icon name="icon:delete" /> Delete Slice...
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    <button type="button"
                                            x-show="grp.slices.length > sliceWindowLimit"
                                            @click="loadMoreSlices()"
                                            class="w-full rounded-lg border border-dashed border-border py-1.5 min-h-7 text-[11px] font-semibold text-primary hover:bg-muted/40 transition cursor-pointer">
                                        Show more in <span x-text="grp.domain"></span> (<span x-text="grp.slices.length - sliceWindowLimit"></span> remaining)
                                    </button>
                                </div>
                            </div>
                        </template>
                        <button type="button"
                                x-show="sliceHasMore"
                                @click="loadMoreSlices()"
                                class="w-full rounded-xl border border-border bg-muted/30 py-2 min-h-8 text-xs font-semibold text-primary hover:bg-muted/50 transition cursor-pointer">
                            Load next catalog page...
                        </button>
                        <div x-show="slicesLoading" class="rounded-xl border border-dashed border-border bg-muted/20 p-8 text-center">
                            <p class="text-sm font-semibold text-muted-foreground animate-pulse">Loading slices…</p>
                            <p class="text-xs text-muted-foreground mt-1">Reading the cached slice index.</p>
                        </div>
                        <div x-show="!slicesLoading && groupedSlices().length === 0" class="rounded-xl border border-dashed border-border bg-muted/20 p-8 text-center">
                            <p class="text-sm font-semibold text-muted-foreground">No slices match "<span x-text="sliceSearchQuery"></span>"</p>
                            <p class="text-xs text-muted-foreground mt-1">Try a different search term or clear the filter.</p>
                            <button type="button" @click="sliceSearchQuery = ''; sliceDomainFilter = ''; onSliceSearchInput()" class="mt-3 min-h-7 px-3 text-xs text-primary hover:underline">Clear filter</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right, before any selection: an honest placeholder
                 (a fresh install with no slices lands here too) -->
            <div class="col-span-12 md:col-span-7 lg:col-span-8" x-show="!selectedSlice && !slicesLoading" x-cloak>
                <div class="rounded-2xl border border-dashed border-border bg-muted/20 p-10 text-center">
                    <p class="text-sm font-semibold text-foreground">No slice selected</p>
                    <p class="mx-auto mt-1 max-w-sm text-xs text-muted-foreground">Pick a slice from the list to edit its fields, pages, access and activity. On a fresh install there is nothing here yet — your first slice starts in <button type="button" @click="setMode('create')" class="font-semibold text-primary underline">Create</button>.</p>
                </div>
            </div>

            <!-- Right: Slice Schema & Evolution Studio -->
            <div class="col-span-12 md:col-span-7 lg:col-span-8 space-y-6" x-show="selectedSlice">
                <button type="button" @click="selectedSlice = null" class="md:hidden inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-2 text-xs font-bold text-foreground cursor-pointer">← All slices</button>
                <!-- Slice Header Banner with Quick Actions -->
                <div class="bg-card border border-border rounded-2xl p-6 shadow-xl flex flex-wrap items-center justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 class="min-w-0 break-words text-2xl font-black text-foreground" x-text="selectedSlice?.title || selectedSlice?.name"></h2>
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold font-mono bg-primary/20 text-primary border border-primary/30" x-text="'v' + (selectedSlice?.version || '1.0.0')"></span>
                            <span :class="selectedSlice?.active !== false ? 'bg-emerald-500/15 text-emerald-500 border-emerald-500/30' : 'bg-rose-500/15 text-rose-500 border-rose-500/30'"
                                  class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                  x-text="selectedSlice?.active !== false ? '● Active' : '○ Disabled (Hidden)'"></span>
                        </div>
                        <p class="text-xs text-muted-foreground mt-1" x-text="selectedSlice?.description || 'Modular Slice for ' + selectedSlice?.name"></p>
                        <p x-show="selectedSlice?.is_core" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-600 dark:text-amber-400">
                            <x-ui.icon name="icon:lock" class="size-3.5" /> Core slice — read-only in Studio. Extend it from an app slice.
                        </p>
                    </div>
                    {{-- Fix-pass F-2: this row wraps at narrow widths.
                         Without flex-wrap the four actions overflowed
                         the card at 390px and "Open Slice UI" was cut
                         off at the card's right edge (page-level
                         overflow-x-hidden masked the overflow). --}}
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="seedSliceData(selectedSlice.name, $event)" title="Seed Realistic Demo Data" class="px-3.5 py-2 bg-amber-500/10 hover:bg-amber-500/20 text-amber-500 border border-amber-500/30 font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer shadow-xs whitespace-nowrap">
                            <x-ui.icon name="icon:energy" /> Seed Demo Data
                        </button>
                        <button type="button" @click="toggleSliceActive(selectedSlice, $event)" class="px-3.5 py-2 border font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer shadow-xs whitespace-nowrap"
                                :class="selectedSlice?.active !== false ? 'border-border bg-muted/40 hover:bg-muted text-foreground' : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-500'">
                            <span x-text="selectedSlice?.active !== false ? ' Hide from Nav' : ' Show in Nav'"></span>
                        </button>
                        <div x-data="{ dangerOpen: false }" class="relative">
                            <button type="button" @click="dangerOpen = !dangerOpen" title="Destructive actions" class="px-3 py-2 border border-destructive/30 bg-destructive/10 hover:bg-destructive/20 text-destructive font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer shadow-xs whitespace-nowrap">
                                <x-ui.icon name="icon:warning" /> Danger
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                            </button>
                            <div x-show="dangerOpen" @click.outside="dangerOpen = false" x-cloak class="absolute end-0 mt-1.5 w-56 rounded-xl border border-border bg-card shadow-xl p-1.5 z-40">
                                <button type="button" @click="dangerOpen = false; wipeSliceData(selectedSlice.name, $event)" class="w-full text-start px-3 py-2 rounded-lg hover:bg-muted text-xs font-semibold text-foreground flex items-center gap-2 cursor-pointer">
                                    <x-ui.icon name="icon:delete" /> Wipe data…
                                    <span class="ms-auto text-[10px] font-normal text-muted-foreground">asks first</span>
                                </button>
                                <button type="button" @click="dangerOpen = false; openDeleteModal('slice', selectedSlice.name, $event)" class="w-full text-start px-3 py-2 rounded-lg hover:bg-destructive/10 text-xs font-semibold text-destructive flex items-center gap-2 cursor-pointer">
                                    <x-ui.icon name="icon:delete" /> Remove slice…
                                    <span class="ms-auto text-[10px] font-normal text-muted-foreground">options</span>
                                </button>
                            </div>
                        </div>
                        <a :href="selectedSlice?.ui_url || '/' + (selectedSlice?.name ? selectedSlice.name.toLowerCase() : '')" target="_blank" class="px-4 py-2 bg-primary hover:opacity-90 text-primary-foreground font-bold text-xs rounded-xl transition shadow flex items-center gap-1.5 cursor-pointer whitespace-nowrap">
                            <span>Open Slice UI</span>
                            <span>↗</span>
                        </a>
                    </div>
                </div>

                <!-- Manage section tabs: one focused section at
                     a time instead of an endless scroll. The bar
                     sticks while the section scrolls. -->
                <div class="sticky top-2 z-20 flex flex-wrap items-center gap-1.5 rounded-2xl border border-border bg-card/95 p-1.5 shadow-lg backdrop-blur">
                    <template x-for="mt in [{ id: 'structure', icon: '', label: 'Structure' }, { id: 'data', icon: '', label: 'Data & Relations' }, { id: 'pages', icon: '', label: 'Pages' }, { id: 'access', icon: '', label: 'Access' }, { id: 'activity', icon: '', label: 'Activity' }]" :key="mt.id">
                        <button type="button" @click="manageTab = mt.id; if (mt.id === 'pages') showAdvancedUi = true"
                                class="rounded-xl px-3 py-1.5 text-xs font-semibold transition cursor-pointer"
                                :class="manageTab === mt.id ? 'bg-primary text-primary-foreground shadow' : 'text-muted-foreground hover:text-foreground hover:bg-accent'">
                            <span x-text="mt.icon + ' ' + mt.label"></span>
                        </button>
                    </template>
                    <span class="ms-auto hidden px-2 text-[11px] text-muted-foreground lg:block">One section at a time — nothing is lost when you switch.</span>
                </div>

                <!-- Relation Graph & Impact View ("what breaks if I change this slice") -->
                <div x-show="manageTab === 'structure' && sliceImpact" x-cloak class="bg-card border border-border rounded-2xl p-5 shadow-xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-2.5">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Impact &amp; Relation Graph</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                  :class="sliceImpact?.breaking_risk === 'high' ? 'bg-amber-500/15 text-amber-600' : 'bg-emerald-500/15 text-emerald-600'"
                                  x-text="sliceImpact?.breaking_risk === 'high' ? 'High Impact' : 'Low Impact'"></span>
                        </div>
                        <span class="text-[11px] text-muted-foreground" x-text="sliceImpact?.summary || ''"></span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                        <div class="rounded-xl border border-border bg-muted/20 p-3 space-y-1.5">
                            <div class="font-bold text-foreground">Inbound Dependents (<span x-text="(sliceImpact?.affected_slices || []).length"></span>)</div>
                            <p class="text-[11px] text-muted-foreground" x-show="!(sliceImpact?.affected_slices || []).length">No other slice depends on this slice.</p>
                            <div class="flex flex-wrap gap-1">
                                <template x-for="dep in (sliceImpact?.inbound_dependents || [])" :key="dep.from + dep.via">
                                    <span class="px-2 py-0.5 rounded-md bg-amber-500/10 border border-amber-500/20 font-mono text-[10px] text-foreground" x-text="dep.from + ' (' + dep.kind + ')'"></span>
                                </template>
                            </div>
                        </div>
                        <div class="rounded-xl border border-border bg-muted/20 p-3 space-y-1.5">
                            <div class="font-bold text-foreground">Outbound Dependencies (<span x-text="(sliceImpact?.depends_on_slices || []).length"></span>)</div>
                            <p class="text-[11px] text-muted-foreground" x-show="!(sliceImpact?.depends_on_slices || []).length">Self-contained slice.</p>
                            <div class="flex flex-wrap gap-1">
                                <template x-for="out in (sliceImpact?.outbound_dependencies || [])" :key="out.to + out.via">
                                    <span class="px-2 py-0.5 rounded-md bg-primary/10 border border-primary/20 font-mono text-[10px] text-primary" x-text="out.to + ' (' + out.kind + ')'"></span>
                                </template>
                            </div>
                        </div>
                        <div class="rounded-xl border border-border bg-muted/20 p-3 space-y-1.5">
                            <div class="font-bold text-foreground">Planned Journeys (<span x-text="(sliceImpact?.affected_journeys || []).length"></span>)</div>
                            <p class="text-[11px] text-muted-foreground" x-show="!(sliceImpact?.affected_journeys || []).length">No referenced SystemMind journeys.</p>
                            <div class="flex flex-wrap gap-1">
                                <template x-for="j in (sliceImpact?.affected_journeys || [])" :key="j.name">
                                    <span class="px-2 py-0.5 rounded-md bg-muted border border-border text-[10px] text-foreground" x-text="j.name"></span>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Slice Tables & Child Entities (Multi-Table Aggregate Manager) -->
                <div x-show="manageTab === 'structure'" class="bg-card border border-border rounded-2xl p-6 shadow-xl space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-border">
                        <div class="flex items-center gap-2.5">
                            <div class="size-8 rounded-lg bg-indigo-500/10 text-indigo-500 flex items-center justify-center font-bold text-sm">
                                <svg class="inline-block size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5V19A9 3 0 0 0 21 19V5"/><path d="M3 12A9 3 0 0 0 21 12"/></svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-foreground text-base">Slice Tables & Child Entities</h3>
                                <p class="text-xs text-muted-foreground mt-0.5">Aggregate Root database tables and Eloquent relationships</p>
                            </div>
                        </div>

                        <button @click="showAddChildTable = !showAddChildTable; if(showAddChildTable) { const root = selectedSlice?.tables_data?.find(t => t.is_primary); newChildTable.foreignKey = root?.foreign_key || ''; }"
                            class="px-3.5 py-1.5 rounded-xl bg-primary text-primary-foreground font-bold text-xs hover:opacity-90 transition shadow-xs flex items-center gap-1.5">
                            <svg class="inline-block size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
                            <span>+ Add Child Table / Entity</span>
                        </button>
                    </div>

                    <!-- List of Registered Tables in this Slice -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                        <template x-for="tbl in (selectedSlice?.tables_data || [])" :key="tbl.name">
                            <div @click="selectTable(tbl)"
                                 :class="selectedTable?.name === tbl.name ? 'border-primary ring-2 ring-primary/30 bg-primary/10 shadow-sm' : 'border-border bg-muted/10 hover:bg-muted/30 hover:border-border/80'"
                                 class="p-3.5 rounded-xl border transition-all cursor-pointer flex items-center justify-between group">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="size-2 rounded-full shrink-0" :class="tbl.is_primary ? 'bg-primary' : 'bg-indigo-400'"></span>
                                        <span class="font-bold text-xs text-foreground font-mono truncate" x-text="tbl.name"></span>
                                    </div>
                                    <p class="text-[11px] text-muted-foreground mt-1" x-text="(tbl.columns ? tbl.columns.length : 0) + ' column(s) • ' + (tbl.is_primary ? 'Primary Root' : 'Child Entity')"></p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0 ms-2">
                                    <span x-show="tbl.is_primary" class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-primary/20 text-primary font-bold">Root</span>
                                    <span x-show="!tbl.is_primary" class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-indigo-500/20 text-indigo-400 font-bold">Child</span>
                                    <span x-show="selectedTable?.name === tbl.name" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-primary text-white shadow-xs">Active</span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Interactive Child Table Creator Modal / Panel -->
                    <div x-show="showAddChildTable" x-transition class="p-5 rounded-xl border border-indigo-500/30 bg-indigo-500/5 space-y-4">
                        <div class="flex items-center justify-between pb-2 border-b border-indigo-500/20">
                            <div>
                                <h4 class="font-bold text-sm text-foreground">+ Add New Child Table to <span x-text="selectedSlice?.name || ''"></span></h4>
                                <p class="text-xs text-muted-foreground">Scaffolds child migration, Eloquent model, declarative schema, and links foreign key</p>
                            </div>
                            <button @click="showAddChildTable = false" class="text-xs text-muted-foreground hover:text-foreground"> Cancel</button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div>
                                <label class="block text-[11px] font-bold text-muted-foreground mb-1">Child Table Name *</label>
                                <input type="text" x-model="newChildTable.tableName" placeholder="e.g. product_images, reviews" class="w-full px-3 py-2 bg-background border border-border rounded-lg text-foreground focus:border-primary focus:outline-none" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-muted-foreground mb-1">Relationship Type</label>
                                <select x-model="newChildTable.relationType" class="w-full px-3 py-2 bg-background border border-border rounded-lg text-foreground focus:border-primary focus:outline-none">
                                    <option value="hasMany">hasMany (One-to-Many Child Table)</option>
                                    <option value="hasOne">hasOne (One-to-One)</option>
                                    <option value="belongsToMany">belongsToMany (Many-to-Many Pivot)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-muted-foreground mb-1">Parent Foreign Key</label>
                                <input type="text" x-model="newChildTable.foreignKey" placeholder="e.g. product_id" class="w-full px-3 py-2 bg-background border border-border rounded-lg text-foreground focus:border-primary focus:outline-none" />
                            </div>
                        </div>

                        <!-- Initial Fields for Child Table -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between text-xs font-bold text-muted-foreground">
                                <span>Initial Columns for Child Table</span>
                                <button type="button" @click="addChildTableField()" class="text-primary hover:underline">+ Add Column</button>
                            </div>

                            <template x-for="(col, cIdx) in newChildTable.fields" :key="cIdx">
                                <div class="flex items-center gap-2">
                                    <input type="text" x-model="col.name" placeholder="Column name (e.g. url, title, rating)" class="grow px-3 py-1.5 text-xs bg-background border border-border rounded-lg text-foreground focus:border-primary focus:outline-none" />
                                    <select x-model="col.type" class="w-48 px-2 py-1.5 text-xs bg-background border border-border rounded-lg text-foreground focus:border-primary focus:outline-none">
                                        <option value="string">string (VARCHAR 255)</option>
                                        <option value="text">text (Textarea)</option>
                                        <option value="mediumText">mediumText</option>
                                        <option value="longText">longText</option>
                                        <option value="integer">integer (Int)</option>
                                        <option value="bigInteger">bigInteger (BigInt)</option>
                                        <option value="smallInteger">smallInteger</option>
                                        <option value="tinyInteger">tinyInteger</option>
                                        <option value="boolean">boolean (Toggle/Checkbox)</option>
                                        <option value="decimal">decimal (Price/Currency)</option>
                                        <option value="float">float</option>
                                        <option value="double">double</option>
                                        <option value="date">date (YYYY-MM-DD)</option>
                                        <option value="datetime">datetime (Timestamp)</option>
                                        <option value="time">time</option>
                                        <option value="json">json (Object/Array)</option>
                                        <option value="uuid">uuid</option>
                                        <option value="foreignId">foreignId (Relation)</option>
                                    </select>
                                    <label class="flex items-center gap-1 text-[11px] text-muted-foreground shrink-0">
                                        <input type="checkbox" x-model="col.nullable" class="rounded border-border text-primary" />
                                        <span>Null</span>
                                    </label>
                                    <button type="button" @click="removeChildTableField(cIdx)" class="text-destructive hover:opacity-80 px-1.5 text-xs" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                </div>
                            </template>
                        </div>

                        <div class="flex items-center justify-between pt-2 border-t border-indigo-500/20">
                            <span class="text-xs font-semibold" :class="childTableFeedback.includes('Error') ? 'text-destructive' : 'text-success'" x-text="childTableFeedback"></span>
                            <button type="button" @click="submitChildTable()" :disabled="isCreatingChildTable" class="px-4 py-2 bg-primary text-primary-foreground font-bold text-xs rounded-xl hover:opacity-90 transition flex items-center gap-2">
                                <span x-show="isCreatingChildTable" class="animate-spin">⌛</span>
                                <span x-text="isCreatingChildTable ? 'Scaffolding & Migrating...' : 'Create Child Table & Migration'"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Blueprint Builder Style FIELDS Grid (Image 4) -->
                <div x-show="manageTab === 'structure'" class="rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3.5">
                        <div class="flex items-center gap-3">
                            <h2 class="text-sm font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-2">
                                <x-ui.icon name="icon:dna" />
                                FIELDS
                                <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary" x-text="studioFields.length"></span>
                            </h2>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold"
                                  :class="selectedTable?.is_primary ? 'bg-primary/10 text-primary' : 'bg-indigo-500/10 text-indigo-400'"
                                  x-text="selectedTable?.is_primary ? 'Aggregate Root Table' : 'Child Entity Table'"></span>
                        </div>

                        <!-- Target Table Selector & Add Field Button -->
                        {{-- F-2 follow-up (found on the fix-pass contact sheet): this row also clipped at 390px — wrap it and keep the button uncut. --}}
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="flex min-w-0 flex-wrap items-center gap-2 bg-background px-3 py-1 rounded-xl border border-primary/40 shadow-xs">
                                <span class="text-xs font-bold text-foreground"><x-ui.icon name="icon:target" /> Target Table:</span>
                                <select x-model="targetTable" @change="const tbl = (selectedSlice?.tables_data || []).find(t => t.name === targetTable); if (tbl) selectTable(tbl);"
                                        class="px-2 py-0.5 rounded bg-card border border-border text-foreground font-mono text-xs font-bold focus:border-primary focus:outline-none">
                                    <template x-for="t in (selectedSlice?.tables_data || [])" :key="t.name">
                                        <option :value="t.name" :selected="targetTable === t.name" x-text="t.name + (t.is_primary ? ' (Primary Root)' : ' (Child Table)')"></option>
                                    </template>
                                </select>
                            </div>

                            <button type="button" @click="addStudioField()" class="inline-flex whitespace-nowrap items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/10 px-3 py-1.5 text-xs font-semibold text-primary hover:bg-primary/20 transition shadow-xs cursor-pointer">
                                <span>+</span> Add Field
                            </button>
                        </div>
                    </div>

                    <!-- Fields Data Grid Table -->
                    <div class="overflow-x-auto rounded-xl border border-border">
                        <table class="w-full min-w-full text-start text-[13px]">
                            <thead class="bg-muted/50 text-[11px] font-bold uppercase tracking-wider text-muted-foreground border-b border-border">
                                <tr>
                                    <th class="w-12 px-2.5 py-2.5 text-center">#</th>
                                    <th class="w-48 px-3 py-2.5">Field Handle (Column)</th>
                                    <th class="w-48 px-3 py-2.5">Display Label</th>
                                    <th class="w-40 px-3 py-2.5">Data Type</th>
                                    <th class="w-32 px-2.5 py-2.5 text-center">Width</th>
                                    <th class="w-14 px-2 py-2.5 text-center">Req</th>
                                    <th class="w-14 px-2 py-2.5 text-center">Null</th>
                                    <th class="w-12 px-2 py-2.5 text-center" title="Show in Create/Edit Form">Form</th>
                                    <th class="w-12 px-2 py-2.5 text-center" title="Show in Data Table List">Table</th>
                                    <th class="w-12 px-2 py-2.5 text-center" title="Hide on UI">Hide</th>
                                    <th class="w-32 px-2.5 py-2.5">Length / Options</th>
                                    <th class="w-32 px-2.5 py-2.5">Default Value</th>
                                    <th class="w-12 px-2.5 py-2.5 text-end"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/60 bg-card">
                                <template x-for="(field, fIdx) in studioFields" :key="fIdx">
                                    <tr class="hover:bg-muted/20 transition-colors even:bg-muted/10" :class="field.is_existing ? '' : 'bg-primary/5'">
                                        <!-- Reorder Arrows -->
                                        <td class="px-2 py-2 text-center text-muted-foreground font-mono">
                                            <div class="flex items-center justify-center gap-0.5">
                                                <button type="button" @click="moveStudioFieldUp(fIdx)" :disabled="fIdx === 0" title="Move Up" class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-20 transition">↑</button>
                                                <button type="button" @click="moveStudioFieldDown(fIdx)" :disabled="fIdx === studioFields.length - 1" title="Move Down" class="p-0.5 rounded text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-20 transition">↓</button>
                                            </div>
                                        </td>
                                        <!-- Handle -->
                                        <td class="px-3 py-2">
                                            <input type="text" x-model="field.handle" placeholder="e.g. sku, price" class="h-8 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 font-mono text-[13px] font-semibold text-foreground focus:bg-background focus:outline-none">
                                        </td>
                                        <!-- Label -->
                                        <td class="px-3 py-2">
                                            <input type="text" x-model="field.label" placeholder="e.g. Variant SKU" class="h-8 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 text-[13px] text-foreground focus:bg-background focus:outline-none">
                                        </td>
                                        <!-- Type -->
                                        <td class="px-3 py-2">
                                            <select x-model="field.type" class="h-8 w-full rounded border border-input bg-card px-2 text-[13px] font-medium text-foreground focus:ring-1 focus:ring-primary">
                                                <option value="string">string (varchar)</option>
                                                <option value="text">text (longtext)</option>
                                                <option value="integer">integer</option>
                                                <option value="bigInteger">bigInteger</option>
                                                <option value="decimal">decimal</option>
                                                <option value="float">float</option>
                                                <option value="boolean">boolean</option>
                                                <option value="date">date</option>
                                                <option value="datetime">datetime</option>
                                                <option value="timestamp">timestamp</option>
                                                <option value="foreign_id">foreign_id (FK)</option>
                                                <option value="email">email</option>
                                                <option value="url">url</option>
                                                <option value="json">json</option>
                                                <option value="uuid">uuid</option>
                                            </select>
                                        </td>
                                        <!-- Width (Statamic pills) -->
                                        <td class="px-2.5 py-2 text-center">
                                            <div class="inline-flex rounded-md border border-input bg-card p-0.5 text-[10px] font-mono">
                                                <button type="button" @click="field.width = 33" :class="field.width === 33 ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition" title="33% Width">33%</button>
                                                <button type="button" @click="field.width = 50" :class="(field.width === 50 || !field.width) ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition" title="50% Width">50%</button>
                                                <button type="button" @click="field.width = 100" :class="field.width === 100 ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition" title="100% Width">100%</button>
                                            </div>
                                        </td>
                                        <!-- Required -->
                                        <td class="px-2 py-2 text-center">
                                            <input type="checkbox" x-model="field.required" @change="onStudioRequiredToggle(field)" class="rounded border-input text-primary focus:ring-primary h-3.5 w-3.5 cursor-pointer" title="Required NOT NULL constraint">
                                        </td>
                                        <!-- Nullable -->
                                        <td class="px-2 py-2 text-center">
                                            <input type="checkbox" x-model="field.nullable" @change="onStudioNullableToggle(field)" class="rounded border-input text-amber-500 focus:ring-amber-500 h-3.5 w-3.5 cursor-pointer" title="Allow NULL values">
                                        </td>
                                        <!-- Form Visibility -->
                                        <td class="px-2 py-2 text-center">
                                            <input type="checkbox" x-model="field.show_in_form" :disabled="field.hidden" class="rounded border-input text-primary focus:ring-primary h-3.5 w-3.5 cursor-pointer disabled:opacity-30" title="Show in Create/Edit Form">
                                        </td>
                                        <!-- Table Visibility -->
                                        <td class="px-2 py-2 text-center">
                                            <input type="checkbox" x-model="field.show_in_list" :disabled="field.hidden" class="rounded border-input text-primary focus:ring-primary h-3.5 w-3.5 cursor-pointer disabled:opacity-30" title="Show in Data Table Listing">
                                        </td>
                                        <!-- Hide on UI toggle -->
                                        <td class="px-2 py-2 text-center">
                                            <button type="button" @click="field.hidden = !field.hidden; if(field.hidden){field.show_in_form = false; field.show_in_list = false;}else{field.show_in_form = true; field.show_in_list = true;}" :class="min-h-6 min-w-6 field.hidden ? 'text-rose-500 bg-rose-500/10' : 'text-muted-foreground hover:text-foreground'" class="p-1 rounded transition cursor-pointer" :title="field.hidden ? 'Field is hidden from UI' : 'Click to hide from UI'" aria-label="field.hidden ? &#039;Field is hidden from UI&#039; : &#039;Click to hide from UI&#039;">
                                                <svg x-show="!field.hidden" class="size-3.5 mx-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <svg x-show="field.hidden" class="size-3.5 mx-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>
                                            </button>
                                        </td>
                                        <!-- Length / Options -->
                                        <td class="px-2.5 py-2">
                                            <input type="text" x-model="field.length" placeholder="255 or 10,2" class="h-7 w-full rounded border border-input bg-card px-2 font-mono text-xs text-foreground focus:ring-1 focus:ring-primary placeholder:text-muted-foreground/40" title="Column length (e.g. 255 or 10,2)">
                                        </td>
                                        <!-- Default -->
                                        <td class="px-2.5 py-2">
                                            <input type="text" x-model="field.default" placeholder="NULL" class="h-7 w-full rounded border border-input bg-card px-2 font-mono text-xs text-foreground focus:ring-1 focus:ring-primary placeholder:text-muted-foreground/40" title="Default column value">
                                        </td>
                                        <!-- Action -->
                                        <td class="px-2.5 py-2 text-end">
                                            <button type="button" @click="removeStudioField(fIdx)" title="Delete Field" class="min-h-6 min-w-6 p-1 rounded text-muted-foreground hover:text-destructive hover:bg-destructive/10 transition cursor-pointer" aria-label="Delete Field">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>

                        <!-- Table Footer Add Button -->
                        <div class="border-t border-border bg-muted/20 px-4 py-2.5 flex items-center justify-center">
                            <button type="button" @click="addStudioField()" class="inline-flex items-center gap-1.5 rounded-lg border border-input bg-background px-4 py-1.5 text-xs font-semibold text-foreground hover:bg-muted transition shadow-xs cursor-pointer">
                                <span>+</span> Add Field
                            </button>
                        </div>
                    </div>

                    <!-- UI Config Editor (Page & UI Architecture Plan) -->
                    <div class="rounded-2xl border border-indigo-500/30 bg-card p-5 shadow-sm space-y-4 mt-4" x-data="{ showUiEditor: false }" x-init="if (!uiInitialized) refreshUiFromFields()">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <div>
                                <h2 class="text-sm font-bold uppercase tracking-wider text-foreground flex items-center gap-2">
                                    <x-ui.icon name="icon:file-text" class="flex size-7 items-center justify-center rounded-lg bg-indigo-500/10 text-indigo-400 border border-indigo-500/20 text-sm" />
                                    <span>Page & UI Architecture</span>
                                    <span class="rounded-full bg-indigo-500/10 px-2 py-0.5 text-[10px] font-bold text-indigo-400">BlatUI 4-Step</span>
                                    <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-400">Editable</span>
                                </h2>
                                <p class="text-xs text-muted-foreground mt-0.5">Full UI config editor — changes flow into <code class="font-mono bg-muted px-1 rounded">slice.yaml</code> on generate. No need to visit Blueprint Studio.</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="refreshUiFromFields()"
                                    class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground" title="Re-detect from fields">
                                     Re-detect
                                </button>
                                <button type="button" @click="showUiEditor = !showUiEditor"
                                    class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground">
                                    <span x-text="showUiEditor ? 'Hide Editor' : 'Edit UI Config'"></span>
                                </button>
                            </div>
                        </div>
                        <div x-show="showUiEditor" class="space-y-4">
                            <!-- Quick Filters Editor -->
                            <div class="rounded-xl border border-border/80 bg-muted/10 p-3.5">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-bold text-foreground"><x-ui.icon name="icon:bookmark" /> Quick Filters <span class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] text-primary" x-text="uiQuickFilters.length"></span> <span class="text-[10px] font-normal text-muted-foreground">tab order = display order</span></p>
                                    <div class="flex items-center gap-2" x-data="{ qfField: '' }">
                                        <select x-model="qfField" class="rounded-md border border-border bg-background px-2 py-1 text-[11px]">
                                            <option value="">+ From field...</option>
                                            <template x-for="f in studioFields" :key="f.handle">
                                                <option :value="f.handle" x-text="(f.label || f.handle) + ' (' + f.handle + ')'"></option>
                                            </template>
                                        </select>
                                        <button type="button" @click="if(qfField){ const f = studioFields.find(x => x.handle === qfField); uiQuickFilters.push({handle: qfField, label: f.label || qfField, type: 'select', options_from: 'distinct:' + qfField, searchable: true}); qfField=''; }"
                                            class="text-[11px] font-semibold text-primary hover:underline">+ Add</button>
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <template x-for="(qf, i) in uiQuickFilters" :key="i">
                                        <div class="flex items-center gap-2 rounded-lg border border-border/40 bg-card px-2 py-1.5">
                                            <span class="flex flex-col gap-0.5">
                                                <button type="button" @click="if(i>0){ const t=uiQuickFilters[i-1]; uiQuickFilters[i-1]=uiQuickFilters[i]; uiQuickFilters[i]=t; }" :disabled="i===0" class="text-[9px] text-muted-foreground hover:text-foreground disabled:opacity-20 leading-none">▲</button>
                                                <button type="button" @click="if(i<uiQuickFilters.length-1){ const t=uiQuickFilters[i+1]; uiQuickFilters[i+1]=uiQuickFilters[i]; uiQuickFilters[i]=t; }" :disabled="i===uiQuickFilters.length-1" class="text-[9px] text-muted-foreground hover:text-foreground disabled:opacity-20 leading-none">▼</button>
                                            </span>
                                            <input type="text" x-model="qf.label" placeholder="Label" class="flex-1 rounded-md border border-border bg-background px-2 py-1 text-xs">
                                            <input type="text" x-model="qf.handle" placeholder="handle" class="w-28 rounded-md border border-border bg-background px-2 py-1 text-xs font-mono">
                                            <input type="text" x-model="qf.options_from" placeholder="distinct:field" title="Options source: distinct:field or manual" class="w-32 rounded-md border border-border bg-background px-2 py-1 text-[11px] font-mono text-muted-foreground">
                                            <button type="button" @click="uiQuickFilters.splice(i, 1)" class="text-destructive text-xs px-1" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </div>
                                    </template>
                                    <p x-show="!uiQuickFilters.length" class="text-[11px] text-muted-foreground">None. Pick a field above or click  Re-detect.</p>
                                </div>
                            </div>
                            <!-- Sidebar Filters Editor -->
                            <div class="rounded-xl border border-border/80 bg-muted/10 p-3.5">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-bold text-foreground"><x-ui.icon name="icon:sliders" /> Sidebar Filters <span class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] text-primary" x-text="uiSidebarFilters.length"></span> <span class="text-[10px] font-normal text-muted-foreground">date ranges & FK dropdowns</span></p>
                                    <div class="flex items-center gap-2" x-data="{ sfField: '', sfType: 'date_range' }">
                                        <select x-model="sfField" class="rounded-md border border-border bg-background px-2 py-1 text-[11px]">
                                            <option value="">+ From field...</option>
                                            <template x-for="f in studioFields" :key="f.handle">
                                                <option :value="f.handle" x-text="(f.label || f.handle) + ' (' + f.handle + ')'"></option>
                                            </template>
                                        </select>
                                        <select x-model="sfType" class="rounded-md border border-border bg-background px-2 py-1 text-[11px]">
                                            <option value="date_range">Date range</option>
                                            <option value="select">Dropdown</option>
                                        </select>
                                        <button type="button" @click="if(sfField){ const f = studioFields.find(x => x.handle === sfField); uiSidebarFilters.push({handle: sfField, label: f.label || sfField, type: sfType}); sfField=''; }"
                                            class="text-[11px] font-semibold text-primary hover:underline">+ Add</button>
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <template x-for="(sf, i) in uiSidebarFilters" :key="i">
                                        <div class="flex items-center gap-2 rounded-lg border border-border/40 bg-card px-2 py-1.5">
                                            <span class="rounded px-1.5 py-0.5 text-[10px] font-bold" :class="sf.type === 'date_range' ? 'bg-blue-500/10 text-blue-600' : 'bg-amber-500/10 text-amber-600'" x-text="sf.type === 'date_range' ? '' : '▾'"></span>
                                            <input type="text" x-model="sf.label" placeholder="Label" class="flex-1 rounded-md border border-border bg-background px-2 py-1 text-xs">
                                            <input type="text" x-model="sf.handle" placeholder="handle" class="w-28 rounded-md border border-border bg-background px-2 py-1 text-xs font-mono">
                                            <button type="button" @click="uiSidebarFilters.splice(i, 1)" class="text-destructive text-xs px-1" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </div>
                                    </template>
                                    <p x-show="!uiSidebarFilters.length" class="text-[11px] text-muted-foreground">None. Pick a field above or click  Re-detect.</p>
                                </div>
                            </div>
                            <!-- Summary Cards Editor -->
                            <div class="rounded-xl border border-border/80 bg-muted/10 p-3.5">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-bold text-foreground"><x-ui.icon name="icon:chart" /> Summary Cards <span class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] text-primary" x-text="uiSummaryCards.length"></span></p>
                                    <button type="button" @click="uiSummaryCards.push({handle: 'amount', label: 'Total', aggregate: 'sum', formatter: 'money'})"
                                        class="text-[11px] font-semibold text-primary hover:underline">+ Add</button>
                                </div>
                                <div class="space-y-1.5">
                                    <template x-for="(sc, i) in uiSummaryCards" :key="i">
                                        <div class="flex items-center gap-2">
                                            <input type="text" x-model="sc.label" placeholder="Label" class="flex-1 rounded-md border border-border bg-background px-2 py-1 text-xs">
                                            <input type="text" x-model="sc.handle" placeholder="field" class="w-24 rounded-md border border-border bg-background px-2 py-1 text-xs font-mono">
                                            <select x-model="sc.aggregate" class="rounded-md border border-border bg-background px-2 py-1 text-xs">
                                                <option value="sum">Sum</option><option value="count">Count</option><option value="avg">Avg</option>
                                            </select>
                                            <button type="button" @click="uiSummaryCards.splice(i, 1)" class="text-destructive text-xs px-1" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </div>
                                    </template>
                                    <p x-show="!uiSummaryCards.length" class="text-[11px] text-muted-foreground">None. Click + Add or  Re-detect.</p>
                                </div>
                            </div>
                            <!-- Row Actions Editor -->
                            <div class="rounded-xl border border-indigo-500/30 bg-card p-3.5">
                                <div class="flex items-center justify-between mb-2">
                                    <p class="text-xs font-bold text-foreground"><x-ui.icon name="icon:energy" /> Row Actions <span class="rounded-full bg-primary/10 px-1.5 py-0.5 text-[10px] text-primary" x-text="uiRowActions.items.length"></span></p>
                                    <div class="flex items-center gap-1">
                                        <button type="button" @click="uiRowActions.display = 'dropdown'" :class="uiRowActions.display === 'dropdown' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'" class="rounded px-2 py-0.5 text-[11px] font-bold">⋯ Menu</button>
                                        <button type="button" @click="uiRowActions.display = 'inline'" :class="uiRowActions.display === 'inline' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'" class="rounded px-2 py-0.5 text-[11px] font-bold">Inline</button>
                                        <button type="button" @click="uiRowActions.display = 'hybrid'" :class="uiRowActions.display === 'hybrid' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'" class="rounded px-2 py-0.5 text-[11px] font-bold">Hybrid</button>
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <template x-for="(a, i) in uiRowActions.items" :key="i">
                                        <div class="flex items-center gap-2">
                                            <input type="text" x-model="a.label" placeholder="Label" class="flex-1 rounded-md border border-border bg-background px-2 py-1 text-xs">
                                            <select x-model="a.placement" class="rounded-md border border-border bg-background px-2 py-1 text-xs">
                                                <option value="inline">Inline</option><option value="dropdown">Dropdown</option>
                                            </select>
                                            <button type="button" @click="uiRowActions.items.splice(i, 1)" class="text-destructive text-xs px-1" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </div>
                                    </template>
                                </div>
                                <button type="button" @click="uiRowActions.items.push({handle: 'custom_' + Date.now(), label: 'Custom', icon: 'plus', placement: 'dropdown'})"
                                    class="mt-2 text-[11px] font-semibold text-primary hover:underline">+ Add Action</button>
                            </div>
                            <!-- Bulk Actions -->
                            <div class="rounded-xl border border-border/80 bg-muted/10 p-3.5">
                                <p class="text-xs font-bold text-foreground mb-2"><x-ui.icon name="icon:package" /> Bulk Actions</p>
                                <div class="flex flex-wrap gap-2">
                                    <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" :checked="uiBulkActions.includes('delete')" @change="$event.target.checked ? uiBulkActions.push('delete') : uiBulkActions.splice(uiBulkActions.indexOf('delete'), 1)" class="rounded"> Delete</label>
                                    <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" :checked="uiBulkActions.includes('export')" @change="$event.target.checked ? uiBulkActions.push('export') : uiBulkActions.splice(uiBulkActions.indexOf('export'), 1)" class="rounded"> Export</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Create & Edit Form Sections Editor -->
                    <div class="rounded-2xl border border-indigo-500/30 bg-card p-5 shadow-sm space-y-4 mt-4" x-data="{ showFormEditor: false }" x-init="if (!uiFormInitialized) refreshFormSections()">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <div>
                                <h2 class="text-sm font-bold uppercase tracking-wider text-foreground flex items-center gap-2">
                                    <x-ui.icon name="icon:file-text" class="flex size-7 items-center justify-center rounded-lg bg-indigo-500/10 text-indigo-400 border border-indigo-500/20 text-sm" />
                                    <span>Create & Edit Form</span>
                                    <span class="rounded-full bg-indigo-500/10 px-2 py-0.5 text-[10px] font-bold text-indigo-400">Step 3</span>
                                    <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-400" x-text="uiFormSections.length + ' Sections'"></span>
                                </h2>
                                <p class="text-xs text-muted-foreground mt-0.5">Design form section cards — fields, layout, and presentation mode.</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="inline-flex rounded-lg border border-input bg-card p-0.5">
                                    <button type="button" @click="uiFormMode = 'drawer'" :class="uiFormMode === 'drawer' ? 'bg-primary text-primary-foreground font-bold' : 'text-muted-foreground'" class="rounded-md px-2.5 py-1 text-[11px] transition cursor-pointer"><x-ui.icon name="icon:folder" /> Drawer</button>
                                    <button type="button" @click="uiFormMode = 'page'" :class="uiFormMode === 'page' ? 'bg-primary text-primary-foreground font-bold' : 'text-muted-foreground'" class="rounded-md px-2.5 py-1 text-[11px] transition cursor-pointer"><x-ui.icon name="icon:file-text" /> Page</button>
                                </div>
                                <button type="button" @click="refreshFormSections()" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground" title="Re-generate from fields" aria-label="Refresh form sections"><x-ui.icon name="icon:refresh" class="size-3.5" /><span>Refresh</span></button>
                                <button type="button" @click="showFormEditor = !showFormEditor" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground">
                                    <span x-text="showFormEditor ? 'Hide' : 'Edit Sections'"></span>
                                </button>
                            </div>
                        </div>
                        <div x-show="showFormEditor" class="space-y-3">
                            <template x-for="(sec, sIdx) in uiFormSections" :key="sIdx">
                                <div class="rounded-xl border border-border bg-muted/10 p-3.5 space-y-2.5">
                                    <div class="flex items-center gap-2">
                                        <span class="size-6 rounded-md bg-primary/10 text-primary flex items-center justify-center font-bold text-xs" x-text="'S' + (sIdx + 1)"></span>
                                        <input type="text" x-model="sec.title" placeholder="Section title" class="flex-1 rounded-lg border border-input bg-background px-2.5 py-1.5 text-xs font-bold">
                                        <select x-model="sec.columns" class="rounded-lg border border-input bg-background px-2 py-1.5 text-xs">
                                            <option value="1">1 Col</option><option value="2">2 Cols</option><option value="3">3 Cols</option>
                                        </select>
                                        <button type="button" @click="uiFormSections.splice(sIdx, 1)" class="text-rose-500 hover:text-rose-400 text-xs px-1" title="Delete section" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <template x-for="(fld, fIdx) in sec.fields" :key="fIdx">
                                            <div class="flex items-center gap-1 rounded-lg border border-border/60 bg-card px-2 py-1">
                                                <span class="text-[11px] font-mono font-semibold" x-text="fld.handle"></span>
                                                <select x-model="fld.span" class="rounded border border-input bg-background px-1 py-0.5 text-[10px]">
                                                    <option value="1">1c</option><option value="2">2c</option>
                                                </select>
                                                <button type="button" @click="sec.fields.splice(fIdx, 1)" class="text-rose-500 text-[10px]" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                            </div>
                                        </template>
                                    </div>
                                    <div class="flex items-center gap-2" x-data="{ addFld: '' }">
                                        <select x-model="addFld" class="rounded-lg border border-border bg-background px-2 py-1 text-[11px]">
                                            <option value="">+ Add field...</option>
                                            <template x-for="f in studioFields" :key="f.handle">
                                                <option :value="f.handle" x-text="f.label || f.handle"></option>
                                            </template>
                                        </select>
                                        <button type="button" @click="if(addFld){ const f = studioFields.find(x => x.handle === addFld); if(f) sec.fields.push({handle: f.handle, label: f.label || f.handle, span: 1, width: 50, searchable: false}); addFld=''; }" class="rounded bg-primary/10 text-primary px-2 py-1 text-[11px] font-semibold">Add</button>
                                    </div>
                                </div>
                            </template>
                            <button type="button" @click="uiFormSections.push({title: 'New Section', description: '', columns: 2, fields: []})"
                                class="w-full rounded-xl border border-dashed border-border py-2.5 text-xs font-semibold text-muted-foreground hover:text-foreground hover:border-primary">+ Add Section Card</button>
                        </div>
                    </div>


                    <!-- Slice Studio GitOps: persona roles, views, YAML+JSON sync -->
                    <div class="rounded-2xl border border-emerald-500/30 bg-card p-5 shadow-sm space-y-4 mt-4 max-h-[80vh] overflow-y-auto" x-show="selectedSlice" x-ref="gitopsPanel">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <div>
                                <h2 class="text-sm font-bold uppercase tracking-wider text-foreground flex items-center gap-2">
                                    <span class="flex size-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-sm"></span>
                                    <span>Studio Config & GitOps</span>
                                    <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-400">JSON + YAML</span>
                                    <span class="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary">History</span>
                                </h2>
                                <p class="text-xs text-muted-foreground mt-0.5">Primary DX surface — persona nav, directory views, dashboard widgets. Saves <code class="font-mono bg-muted px-1 rounded">slice.yaml</code> with version ledger; optional DB workflow sync.</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Sidebar module group</label>
                                <select x-model="navGroup" class="h-8 rounded-lg border border-border bg-background px-2 text-xs w-full max-w-xs mb-2">
                                    <option value="CRM">CRM</option>
                                    <option value="Work">Work</option>
                                    <option value="HR">HR</option>
                                    <option value="Finance">Finance</option>
                                    <option value="Orders">Orders</option>
                                    <option value="Tickets">Tickets</option>
                                    <option value="Events">Events</option>
                                    <option value="Messages">Messages</option>
                                    <option value="Settings">Settings</option>
                                    <option value="General">General</option>
                                </select>
                                <p class="text-[10px] text-muted-foreground mb-2">Demo-aligned section in the app sidebar (not the ERP domain folder name).</p>
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Persona roles (navigation.roles)</label>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="role in ['admin','employee','client','manager','user']" :key="role">
                                        <label class="flex items-center gap-1.5 text-xs border border-border rounded-lg px-2 py-1 cursor-pointer hover:border-primary" :title="['admin','employee','client'].includes(role) ? 'Core ERP persona' : 'Extended role (use for custom personas)'">
                                            <input type="checkbox" class="rounded" :value="role"
                                                :checked="navRoles.includes(role)"
                                                @change="navRoles = $event.target.checked ? [...new Set([...navRoles, role])] : navRoles.filter(r => r !== role)">
                                            <span x-text="role"></span>
                                        </label>
                                    </template>
                                </div>
                                <p class="text-[10px] text-muted-foreground mt-1">Core: admin / employee / client. Manager / user for custom personas.</p>
                                <label class="flex items-center gap-2 text-xs mt-2">
                                    <input type="checkbox" class="rounded" x-model="navVisible">
                                    <span>Visible in sidebar</span>
                                </label>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Directory views</label>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="v in ['table','board','calendar']" :key="v">
                                        <label class="flex items-center gap-1.5 text-xs border border-border rounded-lg px-2 py-1 cursor-pointer">
                                            <input type="checkbox" class="rounded"
                                                :checked="uiViews.includes(v)"
                                                @change="uiViews = $event.target.checked ? [...new Set([...uiViews, v])] : uiViews.filter(x => x !== v)">
                                            <span x-text="v"></span>
                                        </label>
                                    </template>
                                </div>
                                <label class="text-[11px] font-bold uppercase text-muted-foreground block mt-2">Default view</label>
                                <select x-model="uiDefaultView" class="h-8 rounded-lg border border-border bg-background px-2 text-xs w-full max-w-xs">
                                    <option value="table">table</option>
                                    <option value="board">board</option>
                                    <option value="calendar">calendar</option>
                                </select>
                                <label class="flex items-center gap-2 text-xs mt-2">
                                    <input type="checkbox" class="rounded" :checked="uiInlineEdit.includes('status')"
                                        @change="uiInlineEdit = $event.target.checked ? [...new Set([...uiInlineEdit, 'status'])] : uiInlineEdit.filter(x => x !== 'status')">
                                    <span>Inline edit status (workflow)</span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2 border-t border-border">
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Bulk actions</label>
                                <div class="flex flex-wrap gap-2">
                                    <template x-for="ba in ['delete','export','approve','reject','complete']" :key="ba">
                                        <label class="flex items-center gap-1.5 text-xs border border-border rounded-lg px-2 py-1 cursor-pointer">
                                            <input type="checkbox" class="rounded"
                                                :checked="uiBulkActions.includes(ba)"
                                                @change="uiBulkActions = $event.target.checked ? [...new Set([...uiBulkActions, ba])] : uiBulkActions.filter(x => x !== ba)">
                                            <span x-text="ba"></span>
                                        </label>
                                    </template>
                                </div>
                                <p class="text-[10px] text-muted-foreground">Native delete/export + workflow transition handles (approve/reject/complete).</p>
                            </div>
                            <div class="space-y-2">
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Row actions display</label>
                                <select x-model="uiRowActions.display" class="h-8 rounded-lg border border-border bg-background px-2 text-xs w-full max-w-xs">
                                    <option value="dropdown">Dropdown</option>
                                    <option value="hybrid">Hybrid (view inline + menu)</option>
                                    <option value="inline">Inline icons</option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-2 pt-2 border-t border-border">
                            <label class="text-[11px] font-bold uppercase text-muted-foreground">Dashboard widgets (index KPI strip)</label>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="(w, wi) in uiDashboardWidgets" :key="wi">
                                    <div class="flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs">
                                        <input type="text" x-model="w.label" class="h-7 w-24 rounded border border-border bg-background px-1 text-[11px]" placeholder="Label">
                                        <input type="text" x-model="w.handle" class="h-7 w-20 rounded border border-border bg-background px-1 text-[11px] font-mono" placeholder="handle">
                                        <select x-model="w.query" class="h-7 rounded border border-border bg-background px-1 text-[11px]">
                                            <option value="count">count</option>
                                            <option value="sum">sum</option>
                                        </select>
                                        <button type="button" @click="uiDashboardWidgets.splice(wi, 1)" class="text-rose-500 text-[10px]" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                    </div>
                                </template>
                                <button type="button" @click="uiDashboardWidgets.push({ type: 'counter', handle: 'total', label: 'Total', aggregate: 'count' })"
                                    class="rounded-lg border border-dashed border-border px-2 py-1 text-[11px] font-semibold text-muted-foreground hover:text-foreground">+ Widget</button>
                            </div>
                        </div>

                        <div class="space-y-3 pt-2 border-t border-border" x-show="selectedSlice">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-[11px] font-bold uppercase text-muted-foreground">Workflow (states & transitions)</label>
                                <label class="flex items-center gap-1.5 text-xs">
                                    <input type="checkbox" class="rounded" x-model="includeWorkflow" @change="if (includeWorkflow && !workflowConfig) initDefaultWorkflow()">
                                    <span>Enabled</span>
                                </label>
                            </div>
                            <div x-show="includeWorkflow" class="space-y-2">
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="(st, sIdx) in (workflowConfig?.states || [])" :key="sIdx">
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-border bg-muted/40 px-2 py-0.5 text-[11px] font-semibold">
                                            <span class="font-mono" x-text="st.slug || st.name"></span>
                                            <button type="button" class="text-rose-500" @click="workflowConfig.states.splice(sIdx, 1)" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </span>
                                    </template>
                                    <button type="button" @click="if (!workflowConfig) initDefaultWorkflow(); workflowConfig.states.push({ slug: 'state_' + (workflowConfig.states.length+1), label: 'New state', color: 'slate' })"
                                        class="rounded-lg border border-dashed border-border px-2 py-0.5 text-[11px] text-muted-foreground">+ State</button>
                                </div>
                                <div class="space-y-1">
                                    <p class="text-[10px] text-muted-foreground font-semibold uppercase">Transitions</p>
                                    <template x-for="(tr, tIdx) in (workflowConfig?.transitions || [])" :key="tIdx">
                                        <div class="flex flex-wrap items-center gap-1 text-[11px]">
                                            <input type="text" x-model="tr.slug" class="h-7 w-24 rounded border border-border bg-background px-1 font-mono" placeholder="slug">
                                            <input type="text" x-model="tr.name" class="h-7 w-28 rounded border border-border bg-background px-1" placeholder="Label">
                                            <input type="text" class="h-7 w-28 rounded border border-border bg-background px-1 font-mono" placeholder="from (comma-sep)"
                                                :value="Array.isArray(tr.from) ? tr.from.join(', ') : (tr.from || '')"
                                                @input="tr.from = $event.target.value.split(',').map(s => s.trim()).filter(Boolean)"
                                                title="Comma-separated source states">
                                            <span class="text-muted-foreground">→</span>
                                            <input type="text" x-model="tr.to" class="h-7 w-24 rounded border border-border bg-background px-1 font-mono" placeholder="to state"
                                                :value="typeof tr.to === 'string' ? tr.to : (tr.to_state || '')"
                                                @input="tr.to = $event.target.value; tr.to_state = $event.target.value">
                                            <button type="button" class="text-rose-500" @click="workflowConfig.transitions.splice(tIdx, 1)" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                        </div>
                                    </template>
                                    <button type="button" @click="if (!workflowConfig) initDefaultWorkflow(); workflowConfig.transitions = workflowConfig.transitions || []; workflowConfig.transitions.push({ slug: 'go', name: 'Go', from: ['draft'], to: 'pending' })"
                                        class="rounded-lg border border-dashed border-border px-2 py-0.5 text-[11px] text-muted-foreground">+ Transition</button>
                                </div>
                                <p class="text-[10px] text-muted-foreground">Saved into <code class="font-mono">slice.yaml</code> workflow + synced to DB on Save.</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-border">
                            <button type="button" @click="saveStudioConfig()" :disabled="studioConfigSaving"
                                class="rounded-xl bg-primary text-primary-foreground px-4 py-2 text-xs font-bold shadow-sm hover:opacity-90 disabled:opacity-50">
                                <span x-text="studioConfigSaving ? 'Saving…' : 'Save config (JSON + YAML)'"></span>
                            </button>
                            <button type="button" @click="syncManifestPrefer('json')" :disabled="studioConfigSaving"
                                class="rounded-xl border border-border px-3 py-2 text-xs font-semibold hover:bg-muted">
                                Sync → DB (prefer JSON)
                            </button>
                            <button type="button" @click="syncManifestPrefer('yaml')" :disabled="studioConfigSaving"
                                class="rounded-xl border border-border px-3 py-2 text-xs font-semibold hover:bg-muted">
                                Sync from YAML
                            </button>
                            <span class="text-xs text-emerald-500" x-text="studioConfigMessage" x-show="studioConfigMessage"></span>
                        </div>
                        <div class="text-[11px] text-muted-foreground" x-show="selectedSlice?.version_history?.length">
                            History entries: <span class="font-mono font-semibold text-foreground" x-text="selectedSlice?.version_history?.length || 0"></span>
                            · Version <span class="font-mono" x-text="selectedSlice?.version || '1.0.0'"></span>
                        </div>
                    </div>

                    <!-- Schema Action Bar -->
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-3 border-t border-border">
                        <div class="flex items-center gap-2 text-xs font-mono text-muted-foreground">
                            <span class="font-bold text-foreground" x-text="studioFields.length + ' column(s) active'"></span>
                            <span x-show="studioFields.filter(f => !f.is_existing && f.handle.trim()).length > 0" class="text-emerald-500 font-semibold"
                                  x-text="'• ' + studioFields.filter(f => !f.is_existing && f.handle.trim()).length + ' new column(s) not yet in the slice'"></span>
                            <span x-show="deletedStudioFields.length > 0" class="text-rose-400 font-semibold"
                                  x-text="'• ' + deletedStudioFields.length + ' column(s) queued to drop'"></span>
                        </div>
                        <button type="button" @click="applyStudioSchema()" :disabled="isSavingStudioFields"
                                class="w-full sm:w-auto px-6 py-2.5 bg-primary hover:opacity-90 text-primary-foreground font-bold text-xs rounded-xl transition shadow flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50">
                            <span x-show="!isSavingStudioFields"><x-ui.icon name="icon:rocket" /> Apply Schema Changes & Run Migration</span>
                            <span x-show="isSavingStudioFields">Generating Migration & Updating Database...</span>
                        </button>
                    </div>

                    <div x-show="fieldFeedback" class="p-3 bg-emerald-500/10 border border-emerald-500/30 text-xs text-emerald-400 font-semibold rounded-xl" x-text="fieldFeedback"></div>
                </div>

                <!-- Dedicated SLICE RELATIONSHIPS & FOREIGN KEYS Card (Image 4) -->
                <div x-show="manageTab === 'data'" class="rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3.5">
                        <div>
                            <h2 class="text-sm font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-2">
                                <svg class="size-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                Slice Relationships & Foreign Keys
                                <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary" x-text="studioRelations.length"></span>
                            </h2>
                            <p class="text-xs text-muted-foreground mt-0.5">
                                Configure Eloquent associations across models in this slice (hasMany, belongsTo, hasOne, belongsToMany) or with external models.
                            </p>
                        </div>
                        <button type="button" @click="addStudioRelationship()" class="inline-flex items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/10 px-3 py-1.5 text-xs font-semibold text-primary hover:bg-primary/20 transition shadow-xs cursor-pointer">
                            <span>+</span> Add Relationship
                        </button>
                    </div>

                    <template x-if="studioRelations.length === 0">
                        <div class="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            No cross-model relationships configured yet. Click <span class="font-semibold text-primary">Add Relationship</span> above to connect models with foreign keys.
                        </div>
                    </template>

                    <template x-if="studioRelations.length > 0">
                        <div class="overflow-x-auto rounded-xl border border-border">
                            <table class="w-full min-w-full text-start text-[13px]">
                                <thead class="bg-muted/50 text-[11px] font-bold uppercase tracking-wider text-muted-foreground border-b border-border">
                                    <tr>
                                        <th class="w-10 px-3 py-2.5 text-center">#</th>
                                        <th class="w-48 px-3 py-2.5">Source Model (From)</th>
                                        <th class="w-36 px-3 py-2.5">Relationship Type</th>
                                        <th class="w-48 px-3 py-2.5">Target Model (To)</th>
                                        <th class="w-44 px-3 py-2.5">Foreign Key Column</th>
                                        <th class="w-40 px-3 py-2.5">Method Name</th>
                                        <th class="w-14 px-3 py-2.5 text-end"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60 bg-card">
                                    <template x-for="(rel, rIdx) in studioRelations" :key="rIdx">
                                        <tr class="hover:bg-muted/20 transition-colors">
                                            <td class="px-2 py-2 text-center text-muted-foreground font-mono" x-text="rIdx + 1"></td>
                                            <!-- Source Model -->
                                            <td class="px-3 py-2">
                                                <select x-model="rel.source_model" class="h-7 w-full rounded border border-input bg-card px-2 text-xs font-semibold text-foreground focus:ring-1 focus:ring-primary">
                                                    <template x-for="m in (selectedSlice?.models || [])" :key="'src-' + m.handle">
                                                        <option :value="m.handle" x-text="m.handle + (m.root ? ' (Root)' : '')" :selected="rel.source_model === m.handle"></option>
                                                    </template>
                                                    <template x-if="!selectedSlice?.models || selectedSlice?.models.length === 0">
                                                        <option :value="selectedSlice?.name ? selectedSlice.name.toLowerCase() : 'model'" x-text="(selectedSlice?.name || 'model') + ' (Root)'"></option>
                                                    </template>
                                                </select>
                                            </td>
                                            <!-- Relation Type -->
                                            <td class="px-3 py-2">
                                                <select x-model="rel.type" @change="onStudioRelationTypeChange(rel)" class="h-8 w-full rounded border border-input bg-card px-2 text-[13px] font-medium text-foreground focus:ring-1 focus:ring-primary">
                                                    <option value="belongsTo">belongsTo</option>
                                                    <option value="hasMany">hasMany</option>
                                                    <option value="hasOne">hasOne</option>
                                                    <option value="belongsToMany">belongsToMany</option>
                                                </select>
                                            </td>
                                            <!-- Target Model -->
                                            <td class="px-3 py-2">
                                                <select x-model="rel.model" @change="onStudioRelationTargetChange(rel)" class="h-7 w-full rounded border border-input bg-card px-2 text-xs font-mono text-foreground focus:ring-1 focus:ring-primary">
                                                    <option value="" disabled>Select target model...</option>
                                                    <optgroup label="Current Slice Models">
                                                        <template x-for="m in (selectedSlice?.models || [])" :key="'tgt-' + m.handle">
                                                            <option :value="m.handle" x-text="m.handle + ' (' + (m.table || m.handle + 's') + ')'" :selected="rel.model === m.handle"></option>
                                                        </template>
                                                    </optgroup>
                                                    <optgroup label="External Models">
                                                        <option value="user">user (users)</option>
                                                        <option value="category">category (categories)</option>
                                                        <option value="role">role (roles)</option>
                                                        <option value="permission">permission (permissions)</option>
                                                        <option value="tag">tag (tags)</option>
                                                        <option value="order">order (orders)</option>
                                                    </optgroup>
                                                    <optgroup label="Installed Slices">
                                                        <template x-for="s in installedSlices" :key="'sl-' + s.name">
                                                            <option :value="s.name.toLowerCase()" x-text="s.name"></option>
                                                        </template>
                                                    </optgroup>
                                                </select>
                                            </td>
                                            <!-- Foreign Key -->
                                            <td class="px-3 py-2">
                                                <input type="text" x-model="rel.foreign_key" placeholder="e.g. shop_product_id" class="h-7 w-full rounded border border-input bg-card px-2 font-mono text-xs text-foreground focus:ring-1 focus:ring-primary">
                                            </td>
                                            <!-- Method Name -->
                                            <td class="px-3 py-2">
                                                <input type="text" x-model="rel.method" placeholder="e.g. variants, category" class="h-7 w-full rounded border border-input bg-card px-2 font-mono text-xs font-semibold text-foreground focus:ring-1 focus:ring-primary">
                                            </td>
                                            <!-- Delete Action -->
                                            <td class="px-3 py-2 text-end">
                                                <button type="button" @click="removeStudioRelation(rIdx)" title="Delete Relationship" class="min-h-6 min-w-6 p-1 rounded text-muted-foreground hover:text-destructive hover:bg-destructive/10 transition cursor-pointer" aria-label="Delete Relationship">
                                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                </button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- Save Relationships Button -->
                    <div class="pt-2 flex justify-end">
                        <button type="button" @click="saveStudioRelationships()" :disabled="isSavingStudioRelations"
                                class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs rounded-xl transition shadow flex items-center gap-2 cursor-pointer disabled:opacity-50">
                            <span x-show="!isSavingStudioRelations"><x-ui.icon name="icon:save" /> Save & Sync Eloquent Relationships</span>
                            <span x-show="isSavingStudioRelations">Injecting Model Relations...</span>
                        </button>
                    </div>
                </div>

                
                <!-- Progressive disclosure: UI architecture collapsed until requested -->
                <div x-show="manageTab === 'pages'" class="flex items-center justify-between">
                    <button type="button" @click="showAdvancedUi = !showAdvancedUi"
                            class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-foreground hover:bg-accent">
                        <span x-text="showAdvancedUi ? '▾ Hide UI customization' : '▸ Customize directory & forms'"></span>
                    </button>
                </div>
                <div x-show="manageTab === 'pages' && showAdvancedUi" x-cloak class="rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4" x-data="{ uiTab: 'directory' }">

                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3.5">
                        <div class="flex items-center gap-2.5">
                            <div class="size-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold text-sm">
                                
                            </div>
                            <div>
                                <h3 class="font-bold text-foreground text-base">Declarative UI Architecture & Layout Studio</h3>
                                <p class="text-xs text-muted-foreground mt-0.5">Composite semantic directory columns, searchable filters, responsive form sections, and drawer modes</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <!-- Link to full visual Blueprint Studio -->
                            <a :href="'/laraslice/wizard/blueprint?slice=' + (selectedSlice?.name || '')" 
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-indigo-500/40 bg-indigo-500/10 text-indigo-400 hover:bg-indigo-500/20 text-xs font-semibold shadow-xs transition">
                                <span>⌘</span>
                                <span>Open in Blueprint Studio</span>
                            </a>
                        </div>
                    </div>

                    <!-- Sub-tabs: Directory (Index) vs Forms -->
                    <div class="flex items-center justify-between border-b border-border/60 pb-2">
                        <div class="inline-flex rounded-lg p-0.5 bg-muted/60 border border-border text-xs">
                            <button type="button" @click="uiTab = 'directory'" :class="uiTab === 'directory' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-3 py-1.5 rounded-md transition cursor-pointer flex items-center gap-1.5">
                                <span><x-ui.icon name="icon:clipboard" /> Directory Columns & Semantic Formatters</span>
                            </button>
                            <button type="button" @click="uiTab = 'filters'" :class="uiTab === 'filters' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-3 py-1.5 rounded-md transition cursor-pointer flex items-center gap-1.5">
                                <span><x-ui.icon name="icon:search" /> Multi-Dimensional Filters (Searchable Combobox)</span>
                            </button>
                            <button type="button" @click="uiTab = 'forms'" :class="uiTab === 'forms' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-3 py-1.5 rounded-md transition cursor-pointer flex items-center gap-1.5">
                                <span><x-ui.icon name="icon:ruler" /> Create & Edit Form Sections & Drawer Mode</span>
                            </button>
                        </div>
                    </div>

                    <!-- TAB 1: DIRECTORY COLUMNS & SEMANTIC FORMATTERS -->
                    <div x-show="uiTab === 'directory'" class="space-y-3">
                        <div class="overflow-x-auto rounded-xl border border-border">
                            <table class="w-full min-w-full text-start text-[13px]">
                                <thead class="bg-muted/50 text-[11px] font-bold uppercase tracking-wider text-muted-foreground border-b border-border">
                                    <tr>
                                        <th class="w-12 px-3 py-2 text-center">In Table</th>
                                        <th class="w-40 px-3 py-2">Field Handle</th>
                                        <th class="w-48 px-3 py-2">Column Header</th>
                                        <th class="w-56 px-3 py-2">Composite Semantic Formatter</th>
                                        <th class="w-20 px-3 py-2 text-center">Sortable</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60 bg-card">
                                    <template x-for="(f, fIdx) in studioFields" :key="'col-' + fIdx">
                                        <tr class="hover:bg-muted/20 transition-colors">
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" x-model="f.show_in_list" class="rounded border-input text-primary size-3.5 cursor-pointer">
                                            </td>
                                            <td class="px-3 py-2 font-mono font-semibold text-foreground text-xs" x-text="f.handle"></td>
                                            <td class="px-3 py-2">
                                                <input type="text" :value="f.column_label || f.label || ''" @input="f.column_label = $event.target.value" class="h-7 w-full rounded border border-input bg-card px-2 text-xs text-foreground focus:ring-1 focus:ring-primary">
                                            </td>
                                            <td class="px-3 py-2">
                                                <select x-model="f.formatter" class="h-7 w-full rounded border border-input bg-card px-2 text-xs text-foreground focus:ring-1 focus:ring-primary">
                                                    <option value="text">text (Standard Raw Output)</option>
                                                    <option value="code_badge">code_badge (Mono Badge EMP-01 / INV-2024)</option>
                                                    <option value="composite_user">composite_user (Avatar + Name + Subtitle)</option>
                                                    <option value="status_pill">status_pill (Color-coded Active / Inactive pill)</option>
                                                    <option value="money_breakdown">money_breakdown (Amount + Currency Pill)</option>
                                                    <option value="progress_bar">progress_bar (0-100% Visual Progress)</option>
                                                    <option value="date_time">date_time (Formatted Timestamp)</option>
                                                </select>
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" checked class="rounded border-input text-primary size-3.5 cursor-pointer">
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- TAB 2: MULTI-DIMENSIONAL FILTERS -->
                    <div x-show="uiTab === 'filters'" class="space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="p-3.5 rounded-xl border border-border bg-muted/20 space-y-2">
                                <div class="flex items-center justify-between border-b border-border/40 pb-1.5">
                                    <span class="font-bold text-xs text-foreground flex items-center gap-1.5">
                                        <x-ui.icon name="icon:energy" /> Quick Filter Bar (Above Table)
                                    </span>
                                    <span class="text-[10px] text-primary font-mono">Instant Filter</span>
                                </div>
                                <p class="text-[11px] text-muted-foreground">Appears directly above the data table for instant keystroke filtering</p>
                                <div class="space-y-1.5 pt-1">
                                    <template x-for="f in studioFields.filter(f => f.type === 'foreign_id' || f.handle.includes('status') || f.handle.includes('type') || f.handle.includes('category'))" :key="'qf-' + f.handle">
                                        <div class="flex items-center justify-between p-2 rounded-lg border border-border bg-card text-xs">
                                            <div class="flex items-center gap-2">
                                                <input type="checkbox" checked class="rounded border-border text-primary size-3.5">
                                                <span class="font-bold text-foreground" x-text="f.label || f.handle"></span>
                                            </div>
                                            <label class="inline-flex items-center gap-1.5 text-[10px] text-indigo-400 font-semibold cursor-pointer">
                                                <input type="checkbox" checked class="rounded border-indigo-500/40 text-indigo-500 size-3">
                                                <span><x-ui.icon name="icon:search" /> Searchable Dropdown (&lt;x-ui.searchable-select&gt;)</span>
                                            </label>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl border border-border bg-muted/20 space-y-2">
                                <div class="flex items-center justify-between border-b border-border/40 pb-1.5">
                                    <span class="font-bold text-xs text-foreground flex items-center gap-1.5">
                                        <x-ui.icon name="icon:sliders" /> Off-Canvas Drawer Filters
                                    </span>
                                    <span class="text-[10px] text-indigo-400 font-mono">Deep Filter Drawer</span>
                                </div>
                                <p class="text-[11px] text-muted-foreground">Slide-over drawer for multi-attribute filtering (date ranges, multi-select tags, secondary dimensions)</p>
                                <div class="p-3 rounded-lg border border-border/80 bg-card text-[11px] text-muted-foreground space-y-1">
                                    <div class="font-semibold text-foreground">BlatUI Off-Canvas Filter Drawer Active</div>
                                    <p>Opens seamlessly when user clicks the "Filters" toolbar button; preserves active filter states in the browser query string.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: FORMS & DRAWER MODE -->
                    <div x-show="uiTab === 'forms'" class="space-y-3">
                        <!-- Form Presentation Standard Toggle -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl border border-primary/30 bg-primary/5">
                            <div>
                                <span class="font-bold text-xs text-foreground flex items-center gap-1.5">
                                    <x-ui.icon name="icon:energy" /> Form Presentation Architecture
                                </span>
                                <p class="text-[11px] text-muted-foreground mt-0.5">Choose how Add and Edit forms open for users of this slice</p>
                            </div>
                            <div class="inline-flex rounded-lg p-0.5 bg-background border border-border text-xs">
                                <button type="button" class="px-3 py-1.5 rounded-md bg-indigo-600 text-white font-bold shadow-xs transition cursor-pointer flex items-center gap-1.5">
                                    <span><x-ui.icon name="icon:energy" /> Instant Slide-Over Drawer (?drawer=create)</span>
                                </button>
                                <button type="button" class="px-3 py-1.5 rounded-md text-muted-foreground hover:text-foreground transition cursor-pointer flex items-center gap-1.5">
                                    <span><x-ui.icon name="icon:file-text" /> Standalone Page (/create)</span>
                                </button>
                            </div>
                        </div>

                        <!-- Form Widths & Searchable Selects Table -->
                        <div class="overflow-x-auto rounded-xl border border-border">
                            <table class="w-full min-w-full text-start text-[13px]">
                                <thead class="bg-muted/50 text-[11px] font-bold uppercase tracking-wider text-muted-foreground border-b border-border">
                                    <tr>
                                        <th class="w-12 px-3 py-2 text-center">In Form</th>
                                        <th class="w-40 px-3 py-2">Field Handle</th>
                                        <th class="w-44 px-3 py-2">Display Label</th>
                                        <th class="w-44 px-3 py-2 text-center">Field Span Width</th>
                                        <th class="w-48 px-3 py-2 text-center">Searchable Combobox</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border/60 bg-card">
                                    <template x-for="(f, fIdx) in studioFields" :key="'form-' + fIdx">
                                        <tr class="hover:bg-muted/20 transition-colors">
                                            <td class="px-3 py-2 text-center">
                                                <input type="checkbox" x-model="f.show_in_form" class="rounded border-input text-primary size-3.5 cursor-pointer">
                                            </td>
                                            <td class="px-3 py-2 font-mono font-semibold text-foreground text-xs" x-text="f.handle"></td>
                                            <td class="px-3 py-2">
                                                <input type="text" x-model="f.label" class="h-7 w-full rounded border border-input bg-card px-2 text-xs text-foreground focus:ring-1 focus:ring-primary">
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <div class="inline-flex rounded-md border border-input bg-card p-0.5 text-[10px] font-mono">
                                                    <button type="button" @click="f.width = 33" :class="f.width === 33 ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition">33%</button>
                                                    <button type="button" @click="f.width = 50" :class="(f.width === 50 || !f.width) ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition">50%</button>
                                                    <button type="button" @click="f.width = 66" :class="f.width === 66 ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition">66%</button>
                                                    <button type="button" @click="f.width = 100" :class="f.width === 100 ? 'bg-primary text-primary-foreground font-bold rounded' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 transition">100%</button>
                                                </div>
                                            </td>
                                            <td class="px-3 py-2 text-center">
                                                <label class="inline-flex items-center gap-1.5 text-[10px] text-muted-foreground cursor-pointer">
                                                    <input type="checkbox" :checked="f.type === 'foreign_id' || f.handle.endsWith('_id') || f.searchable" @change="f.searchable = $event.target.checked" class="rounded border-border text-primary size-3.5">
                                                    <span :class="(f.type === 'foreign_id' || f.handle.endsWith('_id') || f.searchable) ? 'text-indigo-400 font-bold' : ''"><x-ui.icon name="icon:search" /> Searchable</span>
                                                </label>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Navigation & Permissions Settings (October CMS Builder equivalent) -->
                <div x-show="manageTab === 'access'" class="bg-card border border-border rounded-2xl p-6 shadow-xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-border">
                        <div>
                            <h3 class="font-bold text-foreground text-base flex items-center gap-2">
                                <x-ui.icon name="icon:compass" /> Backend Navigation & Permissions
                            </h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Control where this slice appears in admin menus and who can access it</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Navigation Menu Title</label>
                            <input type="text" x-model="navConfig.title" class="w-full px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs focus:border-primary focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Menu Icon & Live Preview</label>
                            <div class="flex items-center gap-2">
                                                                <span class="size-9 shrink-0 rounded-lg bg-primary/10 border border-primary/20 text-primary flex items-center justify-center text-base shadow-xs transition"
                                      :title="'Live Preview: ' + (navConfig.icon || 'box')"
                                      x-html="renderNavIcon(navConfig.icon)">
                                </span>
                                <input type="text" x-model="navConfig.icon" placeholder="shopping-bag, settings, users, shield, file-text" class="flex-1 px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs focus:border-primary focus:outline-none font-mono">
                            </div>
                            <!-- Quick Select Icon Chips -->
                            <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                <span class="text-[10px] text-muted-foreground font-semibold">Quick pick:</span>
                                <template x-for="ic in [
                                    { id: 'shopping-bag', label: 'Products' },
                                    { id: 'users', label: 'Users' },
                                    { id: 'shield', label: 'Roles' },
                                    { id: 'settings', label: 'Settings' },
                                    { id: 'file-text', label: 'Invoices' },
                                    { id: 'pie-chart', label: 'Analytics' },
                                    { id: 'layout-dashboard', label: 'Dashboard' },
                                    { id: 'wallet', label: 'Billing' },
                                    { id: 'bell', label: 'Alerts' },
                                    { id: 'message-square', label: 'Chat' },
                                    { id: 'boxes', label: 'Inventory' },
                                    { id: 'tag', label: 'Tags' }
                                ]" :key="ic.id">
                                    <button type="button" 
                                            @click="navConfig.icon = ic.id"
                                            :class="navConfig.icon === ic.id ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'bg-muted/40 hover:bg-muted text-muted-foreground hover:text-foreground border border-border'"
                                            class="px-2 py-0.5 rounded-md text-[10px] flex items-center gap-1 transition cursor-pointer">
                                        <span x-text="ic.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Route / Target URL</label>
                            <input type="text" x-model="navConfig.url" placeholder="e.g. /e-commerce/products" class="w-full px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs font-mono focus:border-primary focus:outline-none">
                            <p class="text-[10px] text-muted-foreground mt-0.5">Customize URL prefix (e.g. change /e-commerce/shop_products to /e-commerce/products)</p>
                            <div class="flex flex-col sm:flex-row sm:items-center gap-3 mt-2">
                                <label class="flex items-center gap-1.5 cursor-pointer select-none">
                                    <input type="checkbox" x-model="navConfig.redirect_old" class="rounded border-border text-primary size-3.5">
                                    <span class="text-[11px] font-medium text-foreground">Create 301 Permanent Redirect from old URL</span>
                                </label>
                                <label class="flex items-center gap-1.5 cursor-pointer select-none text-rose-400">
                                    <input type="checkbox" x-model="navConfig.hidden" class="rounded border-border text-rose-500 size-3.5">
                                    <span class="text-[11px] font-medium">Hide from Sidebar Navigation</span>
                                </label>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Sidebar Section / Group</label>
                            <input type="text" x-model="navConfig.group" placeholder="e.g. E-Commerce, System, Sales" class="w-full px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs focus:border-primary focus:outline-none">
                            <p class="text-[10px] text-muted-foreground mt-0.5">Grouping header in sidebar navigation</p>
                        </div>
                                                    <div class="md:col-span-2 p-3 bg-muted/40 rounded-xl border border-border/80 text-[11px] text-muted-foreground space-y-1">
                                <div class="font-bold text-foreground flex items-center gap-1.5 text-xs">
                                    <x-ui.icon name="icon:globe" /> Domain & Group Navigation Ordering
                                </div>
                                <p>
                                    Domains (e.g. <strong>Billing</strong>, <strong>CRM</strong>, <strong>E-Commerce</strong>) act as collapsible section headers grouping your slices.
                                    The order of domain groups in the sidebar is determined by the lowest <strong>Menu Order</strong> among its member slices (e.g. order <code class="font-mono text-primary font-semibold">10</code> appears before order <code class="font-mono text-primary font-semibold">20</code>).
                                </p>
                            </div>
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Menu Order</label>
                            <input type="number" x-model="navConfig.order" class="w-full px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs focus:border-primary focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase font-bold text-muted-foreground mb-1">Sidebar Navigation Gate</label>
                            <div class="flex items-center gap-1.5">
                                <select x-model="navConfig.permission" class="w-full px-3 py-2 bg-muted/30 border border-border rounded-lg text-foreground text-xs font-mono focus:border-primary focus:outline-none">
                                    <option value="">Public / Unrestricted (Visible to all)</option>
                                    <template x-for="p in navConfig.permissions" :key="formatPerm(p)">
                                        <option :value="formatPerm(p)" x-text="formatPerm(p)"></option>
                                    </template>
                                </select>
                            </div>
                            <p class="text-[10px] text-muted-foreground mt-0.5">Permission required for this item to appear in the sidebar</p>
                        </div>
                    </div>

                    <!-- Slice Permissions & Capabilities Roster -->
                    <div class="pt-4 border-t border-border/60 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                            <div>
                                <label class="text-xs font-bold text-foreground flex items-center gap-1.5">
                                    <svg class="inline-block size-3.5 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                                    <span>Declared Slice Permissions & Capabilities</span>
                                    <span class="text-[10px] font-mono px-1.5 py-0.5 rounded-full bg-primary/10 text-primary font-semibold" x-text="(navConfig.permissions || []).length + ' capabilities'"></span>
                                </label>
                                <p class="text-[11px] text-muted-foreground">All authorization keys generated and enforced for this slice. Auto-synced to Roles & Permissions.</p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="text" x-model="newPermInput" @keydown.enter.prevent="addPermissionToList()" placeholder="e.g. publish, export" class="h-8 px-2.5 bg-background border border-border rounded-lg text-xs font-mono text-foreground focus:border-primary focus:outline-none w-36">
                                <button type="button" @click="addPermissionToList()" class="h-8 px-3 bg-primary text-primary-foreground text-xs font-semibold rounded-lg hover:bg-primary/90 transition flex items-center gap-1 cursor-pointer">
                                    <svg class="inline-block size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
                                    <span>Add</span>
                                </button>
                            </div>
                        </div>

                        <!-- Permissions Badges Grid -->
                        <div class="flex flex-wrap gap-2 pt-1">
                            <template x-for="(perm, pIdx) in navConfig.permissions" :key="pIdx">
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-mono transition"
                                     :class="navConfig.permission === formatPerm(perm) ? 'bg-primary/10 border-primary/40 text-primary font-bold shadow-xs' : 'bg-muted/30 border-border text-foreground'">
                                    <span class="size-2 rounded-full" :class="formatPerm(perm).endsWith('.view') ? 'bg-blue-500' : (formatPerm(perm).endsWith('.create') ? 'bg-emerald-500' : (formatPerm(perm).endsWith('.edit') ? 'bg-amber-500' : (formatPerm(perm).endsWith('.delete') ? 'bg-rose-500' : 'bg-slate-500')))"></span>
                                    <span x-text="formatPerm(perm)"></span>
                                    <span x-show="navConfig.permission === formatPerm(perm)" class="text-[9px] uppercase px-1 py-0.2 rounded bg-primary text-primary-foreground font-semibold">Sidebar Gate</span>
                                    <button type="button" @click="navConfig.permissions.splice(pIdx, 1); if (navConfig.permission === formatPerm(perm)) navConfig.permission = formatPerm(navConfig.permissions[0] || '')"
                                            class="text-muted-foreground hover:text-destructive transition ms-1 cursor-pointer font-bold" title="Remove capability">
                                        &times;
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Submenu Dropdown Items (e.g. Categories, Inventory) -->
                    <div class="pt-3 border-t border-border/60 space-y-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <label class="text-xs font-bold text-foreground flex items-center gap-1.5">
                                    <x-ui.icon name="icon:document" /> Dropdown Submenu Links (Child Items)
                                </label>
                                <p class="text-[11px] text-muted-foreground">Define child links that will collapse and expand under this slice in the sidebar (e.g. Categories, Inventory)</p>
                            </div>
                            <button type="button" @click="navConfig.children.push({ label: '', url: '' })"
                                    class="px-2.5 py-1.5 bg-muted hover:bg-muted/80 text-foreground border border-border text-xs font-bold rounded-lg transition cursor-pointer flex items-center gap-1">
                                <span>+</span> Add Submenu Item
                            </button>
                        </div>

                                                <div class="space-y-2" x-show="navConfig.children && navConfig.children.length > 0">
                            <template x-for="(sub, sIdx) in navConfig.children" :key="sIdx">
                                <div class="flex items-center gap-2 bg-muted/20 p-2.5 rounded-xl border border-border/80">
                                    <!-- Move Up / Down Buttons -->
                                    <div class="flex items-center gap-1 shrink-0 mt-3.5">
                                        <button type="button" @click="moveSubmenu(sIdx, -1)" :disabled="sIdx === 0"
                                                class="size-7 rounded-lg bg-background border border-border text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-30 disabled:pointer-events-none flex items-center justify-center transition cursor-pointer text-[10px] font-bold"
                                                title="Move item up">
                                            ▲
                                        </button>
                                        <button type="button" @click="moveSubmenu(sIdx, 1)" :disabled="sIdx === navConfig.children.length - 1"
                                                class="size-7 rounded-lg bg-background border border-border text-muted-foreground hover:text-foreground hover:bg-muted disabled:opacity-30 disabled:pointer-events-none flex items-center justify-center transition cursor-pointer text-[10px] font-bold"
                                                title="Move item down">
                                            ▼
                                        </button>
                                    </div>
                                    <div class="flex-1">
                                        <label class="block text-[9px] uppercase font-bold text-muted-foreground mb-0.5">Label</label>
                                        <input type="text" x-model="sub.label" placeholder="e.g. Categories"
                                               class="w-full px-2.5 py-1.5 bg-background border border-border rounded-lg text-foreground text-xs font-medium focus:border-primary focus:outline-none">
                                    </div>
                                    <div class="flex-1">
                                        <label class="block text-[9px] uppercase font-bold text-muted-foreground mb-0.5">URL or Route Name</label>
                                        <input type="text" x-model="sub.url" placeholder="e.g. /products?view=categories or users.index"
                                               class="w-full px-2.5 py-1.5 bg-background border border-border rounded-lg text-foreground text-xs font-mono focus:border-primary focus:outline-none">
                                    </div>
                                    <button type="button" @click="navConfig.children.splice(sIdx, 1)"
                                            class="size-8 mt-3.5 rounded-lg text-muted-foreground hover:text-destructive hover:bg-destructive/10 flex items-center justify-center transition cursor-pointer shrink-0"
                                            title="Remove submenu link" aria-label="Remove submenu link">
                                        <svg class="inline-block size-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button @click="submitNavigation()" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-foreground font-bold text-xs rounded-lg transition shadow cursor-pointer">
                            Save Navigation Settings
                        </button>
                    </div>
                </div>

                <!-- Version History (October CMS version.yaml equivalent) -->
                <div x-show="manageTab === 'activity'" class="bg-card border border-border rounded-2xl p-6 shadow-xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-border">
                        <div>
                            <h3 class="font-bold text-foreground text-base flex items-center gap-2">
                                <x-ui.icon name="icon:history" /> Version History & Migration Changelog
                            </h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Chronological record of schema evolutions, migrations, and rollbacks</p>
                        </div>
                    </div>

                    <div class="space-y-2 text-xs">
                        <template x-for="(hist, hIdx) in (selectedSlice?.version_history || [])" :key="hist.version + hist.date + hIdx">
                            <div class="p-3 bg-muted/30 rounded-xl border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-muted/40 transition">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-bold text-primary font-mono text-xs" x-text="'v' + hist.version"></span>
                                        <span class="text-foreground/90 font-medium" x-text="hist.description"></span>
                                        
                                        <!-- Type / Migration Badge -->
                                        <template x-if="hist.migration && hist.migration !== 'undefined'">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-indigo-500/10 text-indigo-400 border border-indigo-500/20" x-text="'Migration: ' + hist.migration"></span>
                                        </template>
                                        <template x-if="(!hist.migration || hist.migration === 'undefined') && (hist.type === 'navigation_update' || hist.description?.includes('Route') || hist.description?.includes('Menu'))">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-500/10 text-amber-500 border border-amber-500/20"><x-ui.icon name="icon:compass" /> Navigation & Route</span>
                                        </template>
                                        <template x-if="hist.type === 'rollback'">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-500/10 text-slate-400 border border-slate-500/20">↺ Restored Version</span>
                                        </template>
                                        <template x-if="hist.type === 'relationships_update'">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-500/10 text-blue-400 border border-blue-500/20"><x-ui.icon name="icon:link" /> Relationships</span>
                                        </template>
                                        <template x-if="(!hist.migration || hist.migration === 'undefined') && !hist.type && !hist.description?.includes('Route') && !hist.description?.includes('Menu')">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-500/10 text-emerald-500 border border-emerald-500/20"><x-ui.icon name="icon:sprout" /> Baseline Scaffold</span>
                                        </template>
                                    </div>
                                    <div class="text-[10px] text-muted-foreground font-mono flex items-center gap-2">
                                        <span x-text="hist.date"></span>
                                        <span x-show="hist.author" x-text="'• ' + hist.author"></span>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button"
                                            @click="rollbackVersion(hist, hIdx)"
                                            :disabled="isRollingBack"
                                            class="px-3 py-1.5 bg-background hover:bg-rose-500/10 text-muted-foreground hover:text-rose-400 border border-border hover:border-rose-500/30 rounded-lg text-xs font-semibold transition cursor-pointer flex items-center gap-1.5 shadow-2xs disabled:opacity-40"
                                            :title="'Restore slice to version ' + hist.version">
                                        <span>↺</span>
                                        <span x-text="hIdx === (selectedSlice?.version_history?.length - 1) ? 'Undo This Change' : 'Restore to this Version'"></span>
                                    </button>
                                </div>
                            </div>
                        </template>
                        <div x-show="!selectedSlice?.version_history || selectedSlice?.version_history.length === 0" class="text-muted-foreground text-xs py-2">
                            Initial baseline version v1.0.0. Use "+ Add Field" above to evolve this slice.
                        </div>
                    </div>
                </div>

                <!-- Declaration History for this slice (slice:history) -->
                <div x-show="manageTab === 'activity'" class="bg-card border border-border rounded-2xl p-6 shadow-xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-border">
                        <div>
                            <h3 class="font-bold text-foreground text-base flex items-center gap-2">
                                <x-ui.icon name="icon:receipt" /> Declaration History
                                <span class="px-2 py-0.5 rounded-full bg-primary/10 text-primary text-[10px] font-mono font-bold" x-text="sliceHistory.length + ' change(s)'"></span>
                            </h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Every recorded change to this slice's declarations (Mind, Body, Heart) — the same append-only record <code class="font-mono bg-muted px-1 rounded">php artisan slice:history</code> reads. Diffs: <code class="font-mono bg-muted px-1 rounded">slice:history --diff=&lt;id&gt;</code></p>
                        </div>
                        <button type="button" @click="loadSliceHistory(selectedSlice)" class="px-3 py-1.5 bg-muted/40 hover:bg-muted text-foreground border border-border rounded-lg text-xs font-semibold transition cursor-pointer">↺ Refresh</button>
                    </div>
                    <div x-show="sliceHistory.length === 0" class="text-xs text-muted-foreground">No declaration changes recorded for this slice yet. Changes are recorded automatically when declarations sync (<code class="font-mono bg-muted px-1 rounded">slice:cache</code> / <code class="font-mono bg-muted px-1 rounded">slice:sync</code>).</div>
                    <div class="space-y-2">
                        <template x-for="entry in sliceHistory" :key="entry.id">
                            <div class="flex flex-wrap items-center gap-2 rounded-xl border border-border bg-background px-3 py-2 text-xs">
                                <span class="font-mono font-bold text-primary" x-text="entry.id"></span>
                                <span class="text-muted-foreground" x-text="entry.recorded_at"></span>
                                <span class="rounded-full bg-muted px-2 py-0.5 font-mono text-[10px]" x-text="entry.command || '—'"></span>
                                <span class="text-muted-foreground" x-text="(entry.files || []).join(', ')"></span>
                                <span class="ms-auto text-muted-foreground" x-text="'by ' + (entry.by || entry.actor || 'system')"></span>
                                <button type="button" @click="loadDeclarationDiff(entry)" class="rounded-md border border-border px-2 py-1 text-primary hover:bg-muted">View diff</button>
                                <pre x-show="sliceHistoryDiffs[entry.id]" class="w-full overflow-auto rounded-md bg-muted/40 p-3 text-[10px]" x-text="Object.entries(sliceHistoryDiffs[entry.id] || {}).map(([path, diff]) => '--- ' + path + String.fromCharCode(10) + diff).join(String.fromCharCode(10))"></pre>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Enterprise Audit Trail & Compliance Activity Log -->
                <div x-show="manageTab === 'activity'" class="bg-card border border-border rounded-2xl p-6 shadow-xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-border">
                        <div>
                            <h3 class="font-bold text-foreground text-base flex items-center gap-2">
                                <svg class="inline-block size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                                <span>Enterprise Audit Trail & Activity Logs</span>
                                <span class="px-2 py-0.5 rounded-full bg-primary/10 text-primary text-[10px] font-mono font-bold" x-text="auditLogs.length + ' entries'"></span>
                            </h3>
                            <p class="text-xs text-muted-foreground mt-0.5">Immutable regulatory compliance log capturing entity creations, updates, and deletions</p>
                        </div>
                        <button type="button" @click="showAuditPruneModal = true"
                                    class="px-3 py-1.5 bg-rose-500/10 hover:bg-rose-500/20 text-rose-500 border border-rose-500/30 rounded-lg text-xs font-semibold transition flex items-center gap-1.5 cursor-pointer">
                                <svg class="size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                                <span>Prune Logs</span>
                            </button>
                            <button type="button" @click="loadAuditLogs(selectedSlice?.name)" :disabled="isLoadingAuditLogs"
                                class="px-3 py-1.5 bg-muted/40 hover:bg-muted text-foreground border border-border rounded-lg text-xs font-semibold transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50">
                            <span :class="isLoadingAuditLogs ? 'animate-spin' : ''">↺</span>
                            <span>Refresh Logs</span>
                        </button>
                    </div>

                                        <!-- Audit Search & Action Filter Toolbar -->
                    <div class="p-3 bg-muted/30 rounded-xl border border-border/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="flex-1 relative">
                            <input type="text" x-model="auditSearch" @input.debounce.300ms="loadAuditLogs(selectedSlice?.name)"
                                   placeholder="Search by ID, user email, IP, or payload changes..."
                                   class="w-full bg-background border border-border rounded-lg ps-8 pe-3 py-1.5 text-xs text-foreground placeholder:text-muted-foreground focus:ring-1 focus:ring-primary focus:border-primary">
                            <x-ui.icon name="icon:search" class="absolute start-2.5 top-2 text-muted-foreground text-xs" />
                            <button type="button" x-show="auditSearch" @click="auditSearch = ''; loadAuditLogs(selectedSlice?.name)" class="absolute end-2.5 top-2 text-muted-foreground hover:text-foreground text-xs" aria-label="Clear search"><x-ui.icon name="icon:close" class="size-4" /></button>
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <button type="button" @click="auditActionFilter = 'all'; loadAuditLogs(selectedSlice?.name)"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition"
                                    :class="auditActionFilter === 'all' ? 'bg-primary text-primary-foreground shadow-xs' : 'bg-muted/60 text-muted-foreground hover:text-foreground'">
                                All (<span x-text="auditCounts.all || 0"></span>)
                            </button>
                            <button type="button" @click="auditActionFilter = 'created'; loadAuditLogs(selectedSlice?.name)"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition"
                                    :class="auditActionFilter === 'created' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-muted/60 text-emerald-600 hover:text-foreground'">
                                Created (<span x-text="auditCounts.created || 0"></span>)
                            </button>
                            <button type="button" @click="auditActionFilter = 'updated'; loadAuditLogs(selectedSlice?.name)"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition"
                                    :class="auditActionFilter === 'updated' ? 'bg-amber-600 text-white shadow-xs' : 'bg-muted/60 text-amber-600 hover:text-foreground'">
                                Updated (<span x-text="auditCounts.updated || 0"></span>)
                            </button>
                            <button type="button" @click="auditActionFilter = 'deleted'; loadAuditLogs(selectedSlice?.name)"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-semibold transition"
                                    :class="auditActionFilter === 'deleted' ? 'bg-rose-600 text-white shadow-xs' : 'bg-muted/60 text-rose-600 hover:text-foreground'">
                                Deleted (<span x-text="auditCounts.deleted || 0"></span>)
                            </button>
                        </div>
                    </div>

                    <div class="space-y-3 text-xs">
                        <template x-for="log in auditLogs" :key="log.id">
                            <div class="p-3.5 bg-muted/20 hover:bg-muted/30 rounded-xl border border-border/80 transition space-y-2.5">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <!-- Action Badge -->
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider"
                                              :class="{
                                                  'bg-emerald-500/10 text-emerald-500 border border-emerald-500/20': log.action === 'created',
                                                  'bg-amber-500/10 text-amber-500 border border-amber-500/20': log.action === 'updated',
                                                  'bg-rose-500/10 text-rose-500 border border-rose-500/20': log.action === 'deleted',
                                                  'bg-blue-500/10 text-blue-400 border border-blue-500/20': !['created', 'updated', 'deleted'].includes(log.action)
                                              }"
                                              x-text="log.action"></span>

                                        <span class="font-bold text-foreground text-xs" x-text="(log.entity_type ? log.entity_type.split('\\').pop() : 'Record') + (log.entity_id ? ' #' + log.entity_id : '')"></span>
                                        <span class="text-muted-foreground">•</span>
                                        <span class="text-[11px] text-foreground/80 font-medium" x-text="log.actor_email || (log.actor_id ? 'User #' + log.actor_id : 'System / Background')"></span>
                                    </div>

                                    <div class="flex items-center gap-3 text-[10px] text-muted-foreground font-mono">
                                        <span x-text="log.created_at"></span>
                                        <button type="button" @click="expandedAuditLogId = (expandedAuditLogId === log.id ? null : log.id)"
                                                class="px-2 py-0.5 rounded bg-muted hover:bg-muted/80 text-foreground transition cursor-pointer font-sans text-[11px] font-semibold flex items-center gap-1">
                                            <span x-text="expandedAuditLogId === log.id ? 'Hide Diff' : 'View Diff'"></span>
                                            <span x-text="expandedAuditLogId === log.id ? '▲' : '▼'" class="text-[8px]"></span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Expanded Field Diff Viewer -->
                                <div x-show="expandedAuditLogId === log.id" class="pt-2 border-t border-border/60 space-y-2">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-[11px]">
                                        <!-- Old Values (if updated or deleted) -->
                                        <div x-show="log.old_values && Object.keys(log.old_values).length > 0" class="bg-card/70 p-2.5 rounded-lg border border-rose-500/20">
                                            <p class="font-bold text-rose-400 text-[10px] uppercase mb-1.5">Previous State</p>
                                            <div class="space-y-1 font-mono text-[10px]">
                                                <template x-for="(val, key) in log.old_values" :key="key">
                                                    <div class="flex items-start justify-between gap-2 border-b border-border/30 pb-0.5">
                                                        <span class="text-muted-foreground font-semibold" x-text="key + ':'"></span>
                                                        <span class="text-rose-300 truncate max-w-[200px]" x-text="typeof val === 'object' ? JSON.stringify(val) : val"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- New Values (if created or updated) -->
                                        <div x-show="log.new_values && Object.keys(log.new_values).length > 0" class="bg-card/70 p-2.5 rounded-lg border border-emerald-500/20">
                                            <p class="font-bold text-emerald-400 text-[10px] uppercase mb-1.5">New State</p>
                                            <div class="space-y-1 font-mono text-[10px]">
                                                <template x-for="(val, key) in log.new_values" :key="key">
                                                    <div class="flex items-start justify-between gap-2 border-b border-border/30 pb-0.5">
                                                        <span class="text-muted-foreground font-semibold" x-text="key + ':'"></span>
                                                        <span class="text-emerald-300 truncate max-w-[200px]" x-text="typeof val === 'object' ? JSON.stringify(val) : val"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- IP & User Agent Metadata -->
                                    <div class="flex flex-wrap items-center gap-3 text-[10px] text-muted-foreground font-mono pt-1">
                                        <span x-show="log.ip_address" x-text="'IP: ' + log.ip_address"></span>
                                        <span x-show="log.user_agent" x-text="'Client: ' + log.user_agent" class="truncate max-w-sm"></span>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <div x-show="auditLogs.length === 0 && !isLoadingAuditLogs" class="text-muted-foreground text-xs py-4 text-center border border-dashed border-border rounded-xl">
                            <svg class="inline-block size-6 text-muted-foreground/40 mx-auto mb-1.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                            <p class="font-semibold text-foreground/80">No audit records captured yet for this slice.</p>
                            <p class="text-[11px] text-muted-foreground mt-0.5">Model actions utilizing the <code class="text-primary font-mono font-semibold">AuditableSlice</code> trait will automatically appear here with granular field diffs.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

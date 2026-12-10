<div id="wizard-shared-modals">
<!-- Modal: Add Pipeline Stage -->
                    <div x-show="showAddStateModal" x-cloak role="dialog" aria-modal="true" aria-label="Add Pipeline Stage" x-trap.noscroll.inert="showAddStateModal" x-blat-dialog-focus="showAddStateModal" @keydown.escape.window="showAddStateModal = false" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
                        <div @click.away="showAddStateModal = false" class="w-full max-w-md bg-card border border-border rounded-2xl p-6 shadow-2xl space-y-4">
                            <div class="flex items-center justify-between border-b border-border pb-3">
                                <h3 class="font-bold text-sm text-foreground">Add Pipeline Stage</h3>
                                <button type="button" @click="showAddStateModal = false" class="min-h-6 min-w-6 inline-flex items-center justify-center text-muted-foreground hover:text-foreground text-xs cursor-pointer" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
                            </div>
                            <div class="space-y-3 text-xs">
                                <div>
                                    <label class="block font-semibold text-muted-foreground mb-1">Stage Label *</label>
                                    <input type="text" x-model="newState.label" placeholder="e.g. Scrutiny Review" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs focus:ring-1 focus:ring-primary focus:outline-none">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-semibold text-muted-foreground mb-1">Slug</label>
                                        <input type="text" x-model="newState.slug" placeholder="e.g. scrutiny_review" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs font-mono focus:ring-1 focus:ring-primary focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-muted-foreground mb-1">Theme Color</label>
                                        <select x-model="newState.color" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs focus:outline-none cursor-pointer">
                                            <option value="slate">Slate (Neutral)</option>
                                            <option value="amber">Amber (Pending)</option>
                                            <option value="sky">Sky (Action)</option>
                                            <option value="indigo">Indigo (Review)</option>
                                            <option value="purple">Purple (Escalated)</option>
                                            <option value="emerald">Emerald (Success)</option>
                                            <option value="rose">Rose (Rejected)</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block font-semibold text-muted-foreground mb-1">SLA Hours (Optional)</label>
                                        <input type="number" x-model="newState.sla_hours" placeholder="e.g. 48" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs focus:ring-1 focus:ring-primary focus:outline-none">
                                    </div>
                                    <div class="flex items-center pt-5">
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="checkbox" x-model="newState.terminal" class="size-4 rounded border-input text-primary">
                                            <span class="font-medium text-foreground text-xs">Terminal Final State</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t border-border">
                                <button type="button" @click="showAddStateModal = false" class="px-4 py-2 rounded-xl text-xs text-muted-foreground hover:text-foreground">Cancel</button>
                                <button type="button" @click="addWorkflowState()" class="px-5 py-2 rounded-xl bg-primary text-primary-foreground text-xs font-bold hover:bg-primary/90">Add Stage</button>
                            </div>
                        </div>
                    </div>

                    <!-- Modal: Add Custom Role -->
                    <div x-show="showAddRoleModal" x-cloak role="dialog" aria-modal="true" aria-label="Add Slice-Scoped Role" x-trap.noscroll.inert="showAddRoleModal" x-blat-dialog-focus="showAddRoleModal" @keydown.escape.window="showAddRoleModal = false" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
                        <div @click.away="showAddRoleModal = false" class="w-full max-w-md bg-card border border-border rounded-2xl p-6 shadow-2xl space-y-4">
                            <div class="flex items-center justify-between border-b border-border pb-3">
                                <h3 class="font-bold text-sm text-foreground">Add Slice-Scoped Role</h3>
                                <button type="button" @click="showAddRoleModal = false" class="min-h-6 min-w-6 inline-flex items-center justify-center text-muted-foreground hover:text-foreground text-xs cursor-pointer" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
                            </div>
                            <div class="space-y-3 text-xs">
                                <div>
                                    <label class="block font-semibold text-muted-foreground mb-1">Role Title *</label>
                                    <input type="text" x-model="newRole.name" placeholder="e.g. Compliance Officer" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs focus:ring-1 focus:ring-primary focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-muted-foreground mb-1">Slug</label>
                                    <input type="text" x-model="newRole.slug" placeholder="e.g. compliance_officer" class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs font-mono focus:ring-1 focus:ring-primary focus:outline-none">
                                </div>
                                <div>
                                    <label class="block font-semibold text-muted-foreground mb-1">Functional Description</label>
                                    <input type="text" x-model="newRole.description" placeholder="Responsible for regulatory scrutiny..." class="w-full px-3 py-2 bg-muted/30 border border-input rounded-xl text-foreground text-xs focus:ring-1 focus:ring-primary focus:outline-none">
                                </div>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t border-border">
                                <button type="button" @click="showAddRoleModal = false" class="px-4 py-2 rounded-xl text-xs text-muted-foreground hover:text-foreground">Cancel</button>
                                <button type="button" @click="addCustomRole()" class="px-5 py-2 rounded-xl bg-primary text-primary-foreground text-xs font-bold hover:bg-primary/90">Add Role</button>
                            </div>
                        </div>
                    </div>

        <!-- Floating Toast Notification -->
        <div x-show="toastMessage" x-cloak
             role="status" aria-live="polite"
             class="fixed bottom-6 end-6 z-50 max-w-sm px-4 py-3 rounded-2xl shadow-2xl border flex items-center gap-3 animate-in slide-in-from-bottom-5 duration-200"
             :class="toastType === 'error' ? 'bg-destructive text-white border-destructive' : 'bg-card text-foreground border-primary/40 shadow-primary/10'">
            <span class="text-base" x-text="toastType === 'error' ? '' : ''"></span>
            <span class="text-xs font-semibold leading-relaxed" x-text="toastMessage"></span>
            <button type="button" @click="toastMessage = ''" class="ms-auto min-h-6 min-w-6 inline-flex items-center justify-center text-muted-foreground hover:text-foreground text-xs font-bold cursor-pointer" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
        </div>

        <!-- Action Running Floating Indicator -->
        <div x-show="isActionRunning" x-cloak
             role="status" aria-live="polite"
             class="fixed top-6 end-6 z-50 px-4 py-2.5 rounded-2xl shadow-2xl border border-primary/40 bg-card text-foreground flex items-center gap-3 animate-pulse">
            <svg class="animate-spin size-4 text-primary" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <span class="text-xs font-bold" x-text="actionStatusText || 'Working on slices...'"></span>
        </div>
        <!-- Delete Slice / Domain Confirmation Modal -->
        <div x-show="deleteModal.open" x-cloak
             role="alertdialog" aria-modal="true" aria-label="Confirm deletion" x-trap.noscroll.inert="deleteModal.open" x-blat-dialog-focus="deleteModal.open"
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background/80 backdrop-blur-sm animate-in fade-in duration-150"
             @keydown.escape.window="if (!deleteModal.isDeleting) deleteModal.open = false">
            <div class="relative w-full max-w-lg bg-card border border-destructive/30 rounded-2xl shadow-2xl p-6 space-y-5 animate-in zoom-in-95 duration-150"
                 @click.outside="if (!deleteModal.isDeleting) deleteModal.open = false">
                <!-- Header -->
                <div class="flex items-start gap-4">
                    <div class="size-11 rounded-xl bg-destructive/15 text-destructive border border-destructive/20 flex items-center justify-center shrink-0 text-xl font-bold">
                        <x-ui.icon name="icon:delete" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <h3 class="text-base font-bold text-foreground flex items-center gap-2">
                            <span>Remove</span>
                            <span class="capitalize" x-text="deleteModal.targetType"></span>:
                            <span class="text-destructive font-mono" x-text="deleteModal.targetName"></span>
                        </h3>
                        <p class="text-xs text-muted-foreground mt-1">
                            Choose how you would like to handle the codebase, database tables, and routes for this <span x-text="deleteModal.targetType"></span>.
                        </p>
                    </div>
                    <button type="button" @click="deleteModal.open = false" :disabled="deleteModal.isDeleting"
                            class="min-h-6 min-w-6 inline-flex items-center justify-center text-muted-foreground hover:text-foreground p-1 rounded-lg hover:bg-muted transition cursor-pointer" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
                </div>

                <!-- Error Notice -->
                <div x-show="deleteModal.errorMessage" x-cloak class="p-3 bg-destructive/10 border border-destructive/30 rounded-xl text-destructive text-xs flex items-center gap-2">
                    <x-ui.icon name="icon:warning" />
                    <span x-text="deleteModal.errorMessage"></span>
                </div>

                <!-- Granular Removal Mode Selection -->
                <div class="space-y-2">
                    <label class="block text-[10px] uppercase font-bold text-muted-foreground">Select Deletion Scope</label>
                    
                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition"
                           :class="deleteModal.mode === 'complete' ? 'border-destructive bg-destructive/10 text-foreground ring-1 ring-destructive/40' : 'border-border/60 bg-muted/20 hover:bg-muted/40 text-muted-foreground'">
                        <input type="radio" name="deleteMode" value="complete" x-model="deleteModal.mode" class="mt-0.5 text-destructive focus:ring-destructive">
                        <div>
                            <div class="font-bold text-xs text-foreground flex items-center gap-1.5">
                                <span>Complete Removal</span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded bg-destructive text-destructive-foreground font-semibold">Recommended</span>
                            </div>
                            <p class="text-[11px] text-muted-foreground mt-0.5">Removes slice folder, views, controllers, routes, and drops all database tables.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition"
                           :class="deleteModal.mode === 'code_only' ? 'border-primary bg-primary/10 text-foreground ring-1 ring-primary/40' : 'border-border/60 bg-muted/20 hover:bg-muted/40 text-muted-foreground'">
                        <input type="radio" name="deleteMode" value="code_only" x-model="deleteModal.mode" class="mt-0.5 text-primary focus:ring-primary">
                        <div>
                            <div class="font-bold text-xs text-foreground">Code & Routes Only</div>
                            <p class="text-[11px] text-muted-foreground mt-0.5">Deletes slice code, views, and routes, but keeps database tables and records intact.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition"
                           :class="deleteModal.mode === 'db_only' ? 'border-amber-500 bg-amber-500/10 text-foreground ring-1 ring-amber-500/40' : 'border-border/60 bg-muted/20 hover:bg-muted/40 text-muted-foreground'">
                        <input type="radio" name="deleteMode" value="db_only" x-model="deleteModal.mode" class="mt-0.5 text-amber-500 focus:ring-amber-500">
                        <div>
                            <div class="font-bold text-xs text-foreground">Database Tables Only</div>
                            <p class="text-[11px] text-muted-foreground mt-0.5">Drops all database tables, but preserves PHP classes and Blade files.</p>
                        </div>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition"
                           :class="deleteModal.mode === 'wipe_data' ? 'border-amber-500 bg-amber-500/10 text-foreground ring-1 ring-amber-500/40' : 'border-border/60 bg-muted/20 hover:bg-muted/40 text-muted-foreground'">
                        <input type="radio" name="deleteMode" value="wipe_data" x-model="deleteModal.mode" class="mt-0.5 text-amber-500 focus:ring-amber-500">
                        <div>
                            <div class="font-bold text-xs text-foreground">Wipe Data Only (Truncate)</div>
                            <p class="text-[11px] text-muted-foreground mt-0.5">Truncates all records from associated tables while keeping table structures and code.</p>
                        </div>
                    </label>
                </div>

                <!-- Footer Actions -->
                <div class="pt-3 border-t border-border/60 flex items-center justify-end gap-3">
                    <button type="button" @click="deleteModal.open = false" :disabled="deleteModal.isDeleting"
                            class="px-4 py-2 bg-muted hover:bg-muted/80 text-foreground text-xs font-semibold rounded-xl transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" @click="confirmDelete()" :disabled="deleteModal.isDeleting"
                            class="px-5 py-2 bg-destructive hover:bg-destructive/90 text-white text-xs font-bold rounded-xl transition shadow flex items-center gap-2 cursor-pointer disabled:opacity-50">
                        <svg x-show="deleteModal.isDeleting" class="animate-spin size-3.5 text-white" viewBox="0 0 24 24" fill="none">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="deleteModal.isDeleting ? 'Deleting...' : 'Confirm Remove'"></span>
                    </button>
                </div>
            </div>
        </div>

        @include('laraslice::partials.porting-modal')

    <!-- YAML diff confirm modal (no silent overwrite). This block must stay
         INSIDE #laraslice-wizard-root: its x-show/x-text/@click bindings
         resolve against the wizard component's state, and placed after the
         root's closing tag Alpine resolves them against the Studio shell
         instead — "showDiffModal is not defined" on every Manage mount,
         and the modal could never open (Day-2 drill F2). -->
    <div x-show="showDiffModal" x-cloak role="dialog" aria-modal="true" aria-label="Review YAML changes before save" x-trap.noscroll.inert="showDiffModal" x-blat-dialog-focus="showDiffModal" class="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-4"
         @keydown.escape.window="showDiffModal = false">
        <div class="w-full max-w-3xl rounded-2xl border border-border bg-card shadow-2xl flex flex-col max-h-[85vh]">
            <div class="flex items-center justify-between border-b border-border px-5 py-3">
                <h3 class="text-sm font-bold text-foreground">Review YAML changes before save</h3>
                <button type="button" @click="showDiffModal = false" class="text-muted-foreground hover:text-foreground text-xs">Close</button>
            </div>
            <pre class="flex-1 overflow-auto p-4 text-[11px] font-mono leading-relaxed text-foreground bg-muted/30" x-text="pendingDiff || '(no changes)'"></pre>
            <div class="flex items-center justify-end gap-2 border-t border-border px-5 py-3">
                <button type="button" @click="showDiffModal = false; pendingSavePayload = null"
                        class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-accent">Cancel</button>
                <button type="button" @click="confirmStudioSave()"
                        class="rounded-lg bg-primary px-3 py-1.5 text-xs font-bold text-primary-foreground hover:bg-primary/90">Save & write history</button>
            </div>
        </div>
    </div>

</div>

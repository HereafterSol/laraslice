        <div id="wizard-panel-create" data-panel-mode="create" class="grid grid-cols-1 md:grid-cols-12 gap-6" x-show="mainTab === 'wizard'">
            <!-- Mobile progress (compact) -->
            <div class="col-span-12 md:hidden flex items-center gap-2 px-1">
                <template x-for="n in [1,2,3,4,5]" :key="n">
                    <button type="button" @click="(n === 1 || projectName) && (step = n)"
                            class="flex-1 h-6.5 rounded-full transition"
                            :class="step >= n ? 'bg-primary' : 'bg-muted'"
                            :aria-label="'Step ' + n"></button>
                </template>
                <span class="text-[10px] font-mono text-muted-foreground shrink-0" x-text="step + '/5'"></span>
            </div>
            <!-- Left Steps Sidebar (hidden on small screens — progress bar replaces it) -->
            <div class="hidden md:block col-span-12 md:col-span-5 lg:col-span-4 space-y-6">
                <div class="bg-card border border-border rounded-2xl p-6 space-y-4 shadow-xl">
                    <!-- Step 1 Indicator -->
                    <div class="flex items-center space-x-4 cursor-pointer" @click="step = 1">
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition"
                             :class="step >= 1 ? 'bg-primary text-white shadow-lg shadow-amber-500/30' : 'bg-gray-800 text-muted-foreground'">
                            1
                        </div>
                        <div>
                            <p class="text-sm font-semibold" :class="step === 1 ? 'text-foreground' : 'text-muted-foreground'">Project Information</p>
                            <p class="text-xs text-muted-foreground">Basic project details</p>
                        </div>
                    </div>

                    <!-- Step 2 Indicator -->
                    <div class="flex items-center space-x-4" :class="projectName ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'" @click="projectName && (step = 2)">
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition"
                             :class="step >= 2 ? 'bg-primary text-white shadow-lg shadow-amber-500/30' : 'bg-gray-800 text-muted-foreground'">
                            2
                        </div>
                        <div>
                            <p class="text-sm font-semibold" :class="step === 2 ? 'text-foreground' : 'text-muted-foreground'">Platform & Architecture</p>
                            <p class="text-xs text-muted-foreground">UI, client & data fields</p>
                        </div>
                    </div>

                    <!-- Step 3 Indicator -->
                    <div class="flex items-center space-x-4" :class="projectName ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'" @click="projectName && (step = 3)">
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition"
                             :class="step >= 3 ? 'bg-primary text-white shadow-lg shadow-amber-500/30' : 'bg-gray-800 text-muted-foreground'">
                            3
                        </div>
                        <div>
                            <p class="text-sm font-semibold" :class="step === 3 ? 'text-foreground' : 'text-muted-foreground'">Workflow & Roles Studio</p>
                            <p class="text-xs text-muted-foreground">Stages, gates & scoped roles</p>
                        </div>
                    </div>

                    <!-- Step 4 Indicator -->
                    <div class="flex items-center space-x-4" :class="projectName ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'" @click="projectName && (step = 4)">
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition"
                             :class="step >= 4 ? 'bg-primary text-white shadow-lg shadow-amber-500/30' : 'bg-gray-800 text-muted-foreground'">
                            4
                        </div>
                        <div>
                            <p class="text-sm font-semibold" :class="step === 4 ? 'text-foreground' : 'text-muted-foreground'">Access Control & RBAC</p>
                            <p class="text-xs text-muted-foreground">Capabilities & security</p>
                        </div>
                    </div>

                    <!-- Step 5 Indicator -->
                    <div class="flex items-center space-x-4" :class="projectName ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'" @click="projectName && (step = 5)">
                        <div class="w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold transition"
                             :class="step >= 5 ? 'bg-primary text-white shadow-lg shadow-amber-500/30' : 'bg-gray-800 text-muted-foreground'">
                            5
                        </div>
                        <div>
                            <p class="text-sm font-semibold" :class="step === 5 ? 'text-foreground' : 'text-muted-foreground'">Review & Generate</p>
                            <p class="text-xs text-muted-foreground">Scaffold solution</p>
                        </div>
                    </div>
                </div>

                <!-- Quick Summary Card (shown from step 3 — progressive disclosure) -->
                <div x-show="step >= 3" x-cloak class="bg-card border border-border rounded-2xl p-6 space-y-3 shadow-xl text-xs">
                    <p class="font-bold text-muted-foreground uppercase tracking-wider text-[10px]">Your Project Summary</p>
                    <div class="flex justify-between py-1 border-b border-border/60">
                        <span class="text-muted-foreground">Name:</span>
                        <span class="text-primary font-bold" x-text="projectName || 'Not set'"></span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-border/60">
                        <span class="text-muted-foreground">Backend:</span>
                        <span class="text-foreground">Laravel 13+</span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-border/60">
                        <span class="text-muted-foreground">Web UI:</span>
                        <span class="text-foreground font-bold" x-text="uiFramework.toUpperCase()"></span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-border/60">
                        <span class="text-muted-foreground">Mobile Client:</span>
                        <span class="text-cyan-400 font-bold" x-text="includeFlutter ? 'Flutter (AOT)' : 'Disabled'"></span>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-muted-foreground">Workflow:</span>
                        <span class="text-green-400 font-bold" x-text="includeWorkflow ? ((workflowConfig?.states?.length || 0) + ' States, ' + selectedRolesForGeneration().length + ' Roles') : 'Standard CRUD'"></span>
                    </div>
                </div>
            </div>

            <!-- Right Wizard Forms -->
            <div class="col-span-12 md:col-span-7 lg:col-span-8 min-w-0">
                <div class="bg-card border border-border rounded-2xl p-8 shadow-xl">
                    <!-- Step 1: Project Information -->
                    <div x-show="step === 1" class="space-y-6">
                        <div class="border-b border-border pb-4">
                            <h2 class="text-xl font-bold text-foreground flex items-center gap-2">
                                <x-ui.icon name="icon:package" class="text-primary" /> Project & Entity Information
                            </h2>
                            <p class="text-xs text-muted-foreground mt-1">Configure your vertical slice core identity</p>
                        </div>

                        <!-- Blueprint Starter Templates & Categories -->
                        <div class="space-y-3.5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-border/80 pb-2.5">
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-muted-foreground">Select Blueprint Starter Template</label>
                                    <p class="text-[11px] text-muted-foreground">Choose between full role-governed enterprise pipelines or clean transactional CRUD entities.</p>
                                </div>
                                <!-- Segmented Category Tabs -->
                                <div class="inline-flex rounded-xl p-1 bg-muted/60 border border-border shrink-0">
                                    <button type="button" @click="presetCategory = 'enterprise'"
                                            :class="presetCategory === 'enterprise' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer flex items-center gap-1.5">
                                        <span><x-ui.icon name="icon:energy" /> Enterprise Workflows</span>
                                        <span class="text-[10px] px-1.5 py-0.2 rounded-full" :class="presetCategory === 'enterprise' ? 'bg-white/20' : 'bg-primary/10 text-primary'">4 Models</span>
                                    </button>
                                    <button type="button" @click="presetCategory = 'crud'"
                                            :class="presetCategory === 'crud' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                                            class="px-3 py-1.5 rounded-lg text-xs transition cursor-pointer flex items-center gap-1.5">
                                        <span><x-ui.icon name="icon:package" /> Standard CRUD</span>
                                        <span class="text-[10px] px-1.5 py-0.2 rounded-full" :class="presetCategory === 'crud' ? 'bg-white/20' : 'bg-primary/10 text-primary'">3 Models</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Category B: Full Enterprise Workflows Grid -->
                            <div x-show="presetCategory === 'enterprise'" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                                <button type="button" @click="applyPreset('legal_dispute_adjudication')" class="p-3.5 rounded-xl border border-indigo-500/40 bg-indigo-500/5 hover:bg-indigo-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:scale" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-indigo-500/20 text-indigo-400">11 States · 5 Roles · 6 Slices</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-indigo-400">Dispute Adjudication Suite</div>
                                        <div class="text-[10px] text-muted-foreground mt-1 line-clamp-2">Scrutiny → Hearings → Evidence → Speaking Order</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-indigo-400 pt-2 mt-2 border-t border-border/40">Includes Judicial Roles & Summons</div>
                                </button>

                                <button type="button" @click="applyPreset('grant_subsidy_pipeline')" class="p-3.5 rounded-xl border border-emerald-500/40 bg-emerald-500/5 hover:bg-emerald-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:wallet" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400">6 States · 5 Roles</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-emerald-400">Grant & Capital Disbursement</div>
                                        <div class="text-[10px] text-muted-foreground mt-1 line-clamp-2">Intake → Scrutiny → Committee Sanction → Pre-Audit → Bank Release</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-emerald-400 pt-2 mt-2 border-t border-border/40">Includes Committee & Audit Roles</div>
                                </button>

                                <button type="button" @click="applyPreset('executive_procurement_approval')" class="p-3.5 rounded-xl border border-amber-500/40 bg-amber-500/5 hover:bg-amber-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:clipboard" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-400">6 States · 4 Roles</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-amber-400">Executive Requisition Approval</div>
                                        <div class="text-[10px] text-muted-foreground mt-1 line-clamp-2">Draft → Scrutiny → Board Sanction → PO Generation</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-amber-400 pt-2 mt-2 border-t border-border/40">Includes Executive Signoff Gates</div>
                                </button>

                                <button type="button" @click="applyPreset('support_service_ticket')" class="p-3.5 rounded-xl border border-slate-500/40 bg-slate-500/5 hover:bg-slate-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:ticket" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-slate-500/20 text-slate-400">6 States · 3 Roles</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-slate-400">Support Ticket & Escalation</div>
                                        <div class="text-[10px] text-muted-foreground mt-1 line-clamp-2">Triage → In-Progress → Engineering Bug Escalation → Resolved</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-slate-400 pt-2 mt-2 border-t border-border/40">Includes SLA Timers & Triage Roles</div>
                                </button>
                            </div>

                            <!-- Category A: Standard CRUD Blueprints Grid -->
                            <div x-show="presetCategory === 'crud'" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <button type="button" @click="applyPreset('asset_inventory')" class="p-3.5 rounded-xl border border-cyan-500/40 bg-cyan-500/5 hover:bg-cyan-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:laptop" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-cyan-500/20 text-cyan-400">Single Slice · 7 Fields</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-cyan-400">Asset & Equipment Inventory</div>
                                        <div class="text-[10px] text-muted-foreground mt-1">Hardware asset tags, serial numbers, allocation state, and maintenance logs</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-cyan-400 pt-2 mt-2 border-t border-border/40">Pure CRUD · Workflow Optional</div>
                                </button>

                                <button type="button" @click="applyPreset('crm_suite')" class="p-3.5 rounded-xl border border-blue-500/40 bg-blue-500/5 hover:bg-blue-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:briefcase" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-blue-500/20 text-blue-400">3 Slices Suite</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-blue-400">CRM Suite (Companies, Contacts, Deals)</div>
                                        <div class="text-[10px] text-muted-foreground mt-1">B2B accounts, people contacts, deal pipeline stages</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-blue-400 pt-2 mt-2 border-t border-border/40">Multi-Slice Domain Suite</div>
                                </button>

                                <button type="button" @click="applyPreset('ecommerce_suite')" class="p-3.5 rounded-xl border border-amber-500/40 bg-amber-500/5 hover:bg-amber-500/15 text-start transition cursor-pointer group flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <x-ui.icon name="icon:cart" class="text-xl" />
                                            <span class="text-[9px] font-bold uppercase px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-400">4 Slices Suite</span>
                                        </div>
                                        <div class="text-xs font-bold text-foreground group-hover:text-amber-400">E-Commerce Suite (Catalog & Orders)</div>
                                        <div class="text-[10px] text-muted-foreground mt-1">Products, variants, customer orders, and store inventory</div>
                                    </div>
                                    <div class="text-[10px] font-semibold text-amber-400 pt-2 mt-2 border-t border-border/40">Multi-Slice Domain Suite</div>
                                </button>
                            </div>

                            <!-- Dedicated Toggleable Workflow Pipeline Checkbox Card -->
                            <div class="p-3.5 rounded-xl border border-border bg-card flex items-center justify-between gap-3">
                                <label class="flex items-center gap-3 cursor-pointer">
                                    <input type="checkbox" x-model="includeWorkflow" @change="toggleWorkflow(includeWorkflow)" class="size-4.5 rounded border-input text-primary focus:ring-primary">
                                    <div>
                                        <span class="text-xs font-bold text-foreground flex items-center gap-2">
                                            <span>Enable Workflow Pipeline & State Machine Engine</span>
                                            <template x-if="includeWorkflow">
                                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-500 border border-emerald-500/30">Active</span>
                                            </template>
                                        </span>
                                        <p class="text-[10px] text-muted-foreground mt-0.5">Scaffolds stage transitions, forwarding columns, and audit history. You can configure stages & roles in Step 3.</p>
                                    </div>
                                </label>
                                <template x-if="includeWorkflow && workflowConfig?.states">
                                    <div class="text-end shrink-0">
                                        <span class="text-xs font-bold font-mono text-primary" x-text="workflowConfig.states.length + ' States'"></span>
                                        <span class="text-[10px] text-muted-foreground block" x-text="(selectedRolesForGeneration()?.length ?? 0) + ' Roles pre-mapped'"></span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-foreground mb-2">Feature / Slice Name(s) *</label>
                                <input type="text" x-model="projectName" @input="refreshRbacList()" placeholder="e.g., Invoice or Companies, Contacts, Deals"
                                       class="w-full px-4 py-3 bg-muted/30 border border-border rounded-xl text-foreground text-sm focus:border-primary focus:outline-none">
                                <p class="text-[10px] text-muted-foreground mt-1">Separate with commas to batch scaffold multi-slice domain suites in 1-click.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-foreground mb-2">Domain / Group</label>
                                <input type="text" x-model="domain" placeholder="e.g., CRM, E-Commerce, Operations"
                                       class="w-full px-4 py-3 bg-muted/30 border border-border rounded-xl text-foreground text-sm focus:border-primary focus:outline-none">
                                <p class="text-[10px] text-muted-foreground mt-1">Groups slices in sidebar, routes & namespace.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-foreground mb-2">Root Namespace *</label>
                                <input type="text" x-model="namespace" placeholder="App\Slices" readonly aria-describedby="slice-namespace-help"
                                       class="w-full px-4 py-3 bg-muted/30 border border-border rounded-xl text-foreground text-sm opacity-80">
                                <p class="text-[10px] text-muted-foreground mt-1" x-text="'App\\Slices\\' + (domain ? domain.replace(/[^A-Za-z0-9]/g, '') + '\\...' : '...')"></p>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-foreground mb-2">Description</label>
                            <textarea x-model="description" rows="3" placeholder="Brief description of this feature slice..."
                                      class="w-full px-4 py-3 bg-muted/30 border border-border rounded-xl text-foreground text-sm focus:border-primary focus:outline-none"></textarea>
                        </div>

                        <div class="flex justify-end pt-4">
                            <button @click="if(projectName) step = 2; else alert('Please enter a Project Name')"
                                    class="px-6 py-3 bg-primary hover:bg-primary/90 text-white font-bold rounded-xl text-sm transition flex items-center gap-2 cursor-pointer">
                                Next Step →
                            </button>
                        </div>
                    </div>

                    <!-- Step 2: Platform & Architecture -->
                    <div x-show="step === 2" class="space-y-6">
                        <div class="border-b border-border pb-4">
                            <h2 class="text-xl font-bold text-foreground flex items-center gap-2">
                                <x-ui.icon name="icon:construction" class="text-primary" /> Platform & Architecture
                            </h2>
                            <p class="text-xs text-muted-foreground mt-1">Select frontend component library and cross-platform targets</p>
                        </div>

                        <!-- UI Framework Choice (Locked to BlatUI Standard) -->
                        <div class="space-y-2">
                            <label class="block text-xs font-semibold uppercase tracking-wider text-muted-foreground">UI Framework</label>
                            <div class="border border-primary/40 bg-primary/10 p-4 rounded-xl flex items-center justify-between">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2">
                                        <p class="font-bold text-sm text-foreground">BlatUI (Core Standard)</p>
                                        <span class="rounded-full bg-primary/20 text-primary px-2 py-0.5 text-[10px] font-semibold">100% Enforced</span>
                                    </div>
                                    <p class="text-xs text-muted-foreground">Modern shadcn/ui architecture for Blade, Tailwind CSS v4, Alpine.js & Lucide icons</p>
                                </div>
                                <div class="text-primary text-xl"></div>
                            </div>
                        </div>

                        <!-- Flutter Cross-Platform Target -->
                        <div class="border border-cyan-500/20 bg-cyan-500/5 p-5 rounded-xl space-y-2">
                            <label class="flex items-center space-x-3 cursor-pointer">
                                <input type="checkbox" x-model="includeFlutter" class="w-5 h-5 rounded border-border text-cyan-500 focus:ring-cyan-500">
                                <div>
                                    <span class="font-bold text-sm text-cyan-300">Generate Flutter Mobile Client Slice</span>
                                    <p class="text-xs text-muted-foreground">Scaffold Dart models, typed HTTP clients, and native Flutter screens</p>
                                </div>
                            </label>
                        </div>

                        <!-- Domain Suite Multi-Slice Tabs (When slices are configured) -->
                        <div x-show="slicesList().length > 0" class="rounded-xl border border-primary/30 bg-primary/5 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-primary uppercase tracking-wider"><x-ui.icon name="icon:package" /> Domain Suite Slices</span>
                                    <span class="rounded-full bg-primary/20 px-2 py-0.5 text-[10px] font-bold text-primary" x-text="slicesList().length + (slicesList().length === 1 ? ' Slice' : ' Slices') + ' in [' + (domain || 'General') + ']'"></span>
                                </div>
                                <p class="text-[11px] text-muted-foreground">Select a slice below to configure its independent fields & tables, or add more slices:</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <template x-for="(sName, sIdx) in slicesList()" :key="sIdx">
                                    <div class="inline-flex items-center rounded-lg border transition shadow-xs"
                                         :class="activeSliceIdx === sIdx ? 'bg-primary border-primary text-primary-foreground font-bold ring-2 ring-primary/40' : 'bg-card border-border text-foreground hover:bg-muted'">
                                        <button type="button" @click="switchSliceTab(sIdx)"
                                                class="px-3.5 py-2 text-xs flex items-center gap-2 cursor-pointer">
                                            <span class="size-2 rounded-full" :class="activeSliceIdx === sIdx ? 'bg-white' : 'bg-primary'"></span>
                                            <span x-text="sName"></span>
                                            <span class="rounded-md bg-black/10 dark:bg-white/10 px-1.5 py-0.5 text-[10px]" x-text="getSliceFieldsCount(sName) + ' fields'"></span>
                                        </button>
                                        <template x-if="slicesList().length > 1">
                                            <button type="button" @click.stop="removeSlice(sIdx)" class="pe-2 ps-0.5 py-2 text-xs opacity-60 hover:opacity-100 hover:text-destructive cursor-pointer" title="Remove slice">
                                                ×
                                            </button>
                                        </template>
                                    </div>
                                </template>
                                <div x-data="{ adding: false, newSliceNameInput: '' }" class="inline-flex items-center">
                                    <template x-if="!adding">
                                        <button type="button" @click="adding = true; $nextTick(() => $refs.wizardNewSliceInput?.focus())" class="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-primary/50 bg-primary/10 hover:bg-primary/20 text-primary px-3 py-2 text-xs font-bold transition shadow-xs cursor-pointer" title="Add another slice to this domain suite">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                            <span>+ Add More Slice</span>
                                        </button>
                                    </template>
                                    <template x-if="adding">
                                        <div class="inline-flex items-center gap-1.5 rounded-lg border border-primary/60 bg-card p-1 shadow-sm">
                                            <input x-ref="wizardNewSliceInput" type="text" x-model="newSliceNameInput" @keydown.enter.prevent="if (newSliceNameInput.trim()) { addNamedSlice(newSliceNameInput); newSliceNameInput = ''; adding = false; }" @keydown.escape="adding = false" placeholder="Slice name (e.g. Invoices)..." class="h-8 w-44 rounded-md border border-input bg-background px-2.5 text-xs text-foreground focus:ring-1 focus:ring-primary focus:outline-none">
                                            <button type="button" @click="if (newSliceNameInput.trim()) { addNamedSlice(newSliceNameInput); newSliceNameInput = ''; adding = false; }" class="rounded-md bg-primary px-3 py-1.5 text-xs font-bold text-primary-foreground hover:bg-primary/90 cursor-pointer">Add</button>
                                            <button type="button" @click="adding = false" class="rounded px-2 py-1.5 text-xs text-muted-foreground hover:text-foreground cursor-pointer" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <section class="rounded-xl border border-border bg-card p-4 space-y-4" aria-labelledby="slice-fields-heading">
                            <!-- High-Density Header Bar (Blueprint Studio Style) -->
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-3">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary" x-text="' FIELDS ' + currentFieldsList().length"></span>
                                    <span class="rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground" x-text="wizardTargetTable === 'root' ? 'Aggregate Root Table' : 'Child Entity (' + (childTables[wizardTargetTable]?.relation || 'hasMany') + ')'"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Target Table Dropdown -->
                                    <div class="flex items-center gap-1.5 text-xs bg-muted/30 border border-border rounded-lg px-2.5 py-1">
                                        <span class="text-muted-foreground font-medium"><x-ui.icon name="icon:target" /> Target Table:</span>
                                        <select x-model="wizardTargetTable" class="bg-transparent text-xs font-semibold text-foreground focus:outline-none cursor-pointer">
                                            <option value="root" x-text="activeSliceName().toLowerCase().replace(/[^a-z0-9_]/g, '_') + 's (Primary Root)'"></option>
                                            <template x-for="(ct, cIdx) in childTables" :key="cIdx">
                                                <option :value="cIdx" x-text="ct.name + ' (' + ct.relation + ')'"></option>
                                            </template>
                                        </select>
                                    </div>
                                    <button type="button" @click="addWizardField()" class="inline-flex items-center gap-1 rounded-lg bg-primary/10 hover:bg-primary/20 text-primary border border-primary/30 px-3 py-1.5 text-xs font-bold transition shadow-xs cursor-pointer">
                                        <span>+</span> Add Field
                                    </button>
                                    <button type="button" @click="showAddChildModal = true" class="inline-flex items-center gap-1 rounded-lg bg-secondary/80 hover:bg-secondary text-secondary-foreground border border-border px-3 py-1.5 text-xs font-semibold transition shadow-xs cursor-pointer">
                                        <svg class="inline-block size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3"/><path d="M12 12V8"/></svg>
                                        <span>+ Add Child Table</span>
                                    </button>
                                    <template x-if="wizardTargetTable !== 'root'">
                                        <button type="button" @click="removeChildTable(wizardTargetTable)" class="inline-flex items-center gap-1 rounded-lg bg-destructive/10 hover:bg-destructive/20 text-destructive border border-destructive/30 px-2.5 py-1.5 text-xs font-semibold transition cursor-pointer" title="Remove this child table">
                                            <svg class="inline-block size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                            <span>Delete Table</span>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <template x-if="currentFieldsList().length === 0">
                                <p class="rounded-lg border border-dashed border-border p-6 text-center text-xs text-muted-foreground">No fields configured yet. Click "+ Add Field" above to add columns to this table.</p>
                            </template>

                            <!-- High-Density Data Grid Table (Responsive for 1280-1440px desktop) -->
                            <div x-show="currentFieldsList().length > 0" class="overflow-x-auto rounded-xl border border-border">
                                <table class="w-full min-w-full text-start text-[13px]">
                                    <thead class="bg-muted/50 text-[10px] font-bold uppercase tracking-wider text-muted-foreground border-b border-border">
                                        <tr>
                                            <th class="w-10 px-2 py-2.5 text-center">#</th>
                                            <th class="w-44 px-2.5 py-2.5">Field Handle (Column)</th>
                                            <th class="w-44 px-2.5 py-2.5">Display Label</th>
                                            <th class="w-36 px-2.5 py-2.5">Data Type</th>
                                            <th class="w-32 px-2 py-2.5 text-center">Width</th>
                                            <th class="w-12 px-1.5 py-2.5 text-center">Req</th>
                                            <th class="w-12 px-1.5 py-2.5 text-center">Null</th>
                                            <th class="w-28 px-2 py-2.5">Length / Options</th>
                                            <th class="w-28 px-2 py-2.5">Default Value</th>
                                            <th class="w-10 px-2 py-2.5 text-end"></th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border/60 bg-card">
                                        <template x-for="(field, fIdx) in currentFieldsList()" :key="fIdx">
                                            <tr class="hover:bg-muted/20 transition-colors">
                                                <!-- Reorder Arrows -->
                                                <td class="px-1.5 py-2 text-center text-muted-foreground font-mono">
                                                    <div class="flex items-center justify-center gap-0.5">
                                                        <button type="button" @click="moveWizardField(fIdx, -1)" :disabled="fIdx === 0" title="Move Up" class="p-0.5 rounded text-muted-foreground hover:text-foreground disabled:opacity-20 transition cursor-pointer">↑</button>
                                                        <button type="button" @click="moveWizardField(fIdx, 1)" :disabled="fIdx === currentFieldsList().length - 1" title="Move Down" class="p-0.5 rounded text-muted-foreground hover:text-foreground disabled:opacity-20 transition cursor-pointer">↓</button>
                                                    </div>
                                                </td>
                                                <!-- Field Handle -->
                                                <td class="px-2.5 py-2">
                                                    <input type="text" x-model="field.name" placeholder="e.g. title, sku" class="h-8 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 font-mono text-[13px] font-semibold text-foreground focus:bg-background focus:outline-none">
                                                </td>
                                                <!-- Display Label -->
                                                <td class="px-2.5 py-2">
                                                    <input type="text" x-model="field.label" placeholder="Display Label" class="h-8 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 text-[13px] text-foreground focus:bg-background focus:outline-none">
                                                </td>
                                                <!-- Data Type -->
                                                <td class="px-2.5 py-2">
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
                                                        <option value="email">email</option>
                                                        <option value="foreign_id">foreign_id (FK)</option>
                                                        <option value="select">select (options)</option>
                                                    </select>
                                                </td>
                                                <!-- Statamic Width Pills -->
                                                <td class="px-2 py-2 text-center">
                                                    <div class="inline-flex rounded-md border border-input bg-card p-0.5 text-[10px] font-mono">
                                                        <button type="button" @click="field.width = '33%'" :class="field.width === '33%' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 rounded transition cursor-pointer">33%</button>
                                                        <button type="button" @click="field.width = '50%'" :class="field.width === '50%' || !field.width ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 rounded transition cursor-pointer">50%</button>
                                                        <button type="button" @click="field.width = '100%'" :class="field.width === '100%' ? 'bg-primary text-primary-foreground font-bold shadow-xs' : 'text-muted-foreground hover:text-foreground'" class="px-1.5 py-0.5 rounded transition cursor-pointer">100%</button>
                                                    </div>
                                                </td>
                                                <!-- Req Checkbox -->
                                                <td class="px-1.5 py-2 text-center">
                                                    <input type="checkbox" x-model="field.required" @change="if(field.required) field.nullable = false" class="size-4 rounded border-input text-primary">
                                                </td>
                                                <!-- Null Checkbox -->
                                                <td class="px-1.5 py-2 text-center">
                                                    <input type="checkbox" x-model="field.nullable" @change="if(field.nullable) field.required = false" class="size-4 rounded border-input text-primary">
                                                </td>
                                                <!-- Length / Options -->
                                                <td class="px-2 py-2">
                                                    <input type="text" x-model="field.optionsText" placeholder="255 or opt1,opt2" class="h-7 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 font-mono text-[11px] text-muted-foreground focus:bg-background focus:text-foreground focus:outline-none">
                                                </td>
                                                <!-- Default Value -->
                                                <td class="px-2 py-2">
                                                    <input type="text" x-model="field.default" placeholder="NULL" class="h-7 w-full rounded border border-transparent hover:border-input focus:border-input bg-transparent px-1.5 font-mono text-[11px] text-muted-foreground focus:bg-background focus:text-foreground focus:outline-none">
                                                </td>
                                                <!-- Delete Action -->
                                                <td class="px-2 py-2 text-end">
                                                    <button type="button" @click="removeWizardField(fIdx)" class="min-h-6 min-w-6 p-1 rounded text-muted-foreground hover:text-destructive hover:bg-destructive/10 transition cursor-pointer" title="Delete Field" aria-label="Delete Field">
                                                        <svg class="inline-block size-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                                                    </button>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Add Child Table Modal -->
                            <div x-show="showAddChildModal" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-xs p-4">
                                <div class="bg-card border border-border rounded-2xl p-5 max-w-md w-full shadow-2xl space-y-4">
                                    <div class="flex items-center justify-between border-b border-border/70 pb-3">
                                        <div class="flex items-center gap-2">
                                            <svg class="inline-block size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="16" y="16" width="6" height="6" rx="1"/><rect x="2" y="16" width="6" height="6" rx="1"/><rect x="9" y="2" width="6" height="6" rx="1"/><path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3"/><path d="M12 12V8"/></svg>
                                            <h3 class="font-bold text-sm text-foreground">Add Child Entity / Relationship</h3>
                                        </div>
                                        <button type="button" @click="showAddChildModal = false" class="text-muted-foreground hover:text-foreground" aria-label="Close"><x-ui.icon name="icon:close" class="size-4" /></button>
                                    </div>
                                    <div class="space-y-3">
                                        <div>
                                            <label class="block text-xs font-semibold text-muted-foreground mb-1">Child Table Name</label>
                                            <input type="text" x-model="newChildName" placeholder="e.g. product_variants, contacts, ticket_replies" class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs font-mono text-foreground focus:ring-1 focus:ring-primary focus:outline-none">
                                            <p class="text-[10px] text-muted-foreground mt-1">Automatically linked to aggregate root via foreign key & Eloquent relation.</p>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold text-muted-foreground mb-1">Relationship Type</label>
                                            <select x-model="newChildRelation" class="w-full rounded-lg border border-input bg-background px-3 py-2 text-xs text-foreground focus:ring-1 focus:ring-primary focus:outline-none">
                                                <option value="hasMany">hasMany (One to Many Aggregate - e.g. Variants, Items, Replies)</option>
                                                <option value="hasOne">hasOne (One to One Extension - e.g. Profile, Settings)</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="flex justify-end gap-2 pt-2 border-t border-border/70">
                                        <button type="button" @click="showAddChildModal = false" class="px-3 py-1.5 text-xs text-muted-foreground hover:text-foreground">Cancel</button>
                                        <button type="button" @click="addChildTable()" class="px-4 py-1.5 rounded-lg bg-primary hover:bg-primary/90 text-primary-foreground text-xs font-bold transition">Add Child Table</button>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <div class="flex justify-between pt-4">
                            <button @click="step = 1" class="px-5 py-2.5 text-muted-foreground hover:text-foreground text-sm">← Previous</button>
                            <button @click="step = 3" class="px-6 py-3 bg-primary hover:bg-primary/90 text-white font-bold rounded-xl text-sm transition cursor-pointer">
                                Next Step →
                            </button>
                        </div>
                    </div>

                    <!-- Step 3: Workflow & Roles Studio -->
                    <div x-show="step === 3" class="space-y-6">
                        <div class="border-b border-border pb-4">
                            <h2 class="text-xl font-bold text-foreground flex items-center gap-2">
                                <span class="text-primary"></span> Workflow & Roles Studio
                            </h2>
                            <p class="text-xs text-muted-foreground mt-1">Configure lifecycle progression stages, turnaround SLA hours, and domain-scoped operational roles</p>
                        </div>

                        <!-- Workflow Master Toggle -->
                        <div class="space-y-3">
                            <label class="flex items-center space-x-3 cursor-pointer p-4 bg-card rounded-xl border border-border shadow-xs hover:border-primary/40 transition">
                                <input type="checkbox" x-model="includeWorkflow" class="w-4 h-4 rounded text-primary">
                                <div>
                                    <span class="font-bold text-sm text-foreground">Workflow & State Machine Engine</span>
                                    <p class="text-xs text-muted-foreground">Declarative state transitions, guards, desk forwarding, and SLA tracking</p>
                                </div>
                            </label>
                        </div>

                        <!-- Active Workflow Configuration Cards -->
                        <div x-show="includeWorkflow" x-transition class="space-y-5">
                            <!-- 1. Pipeline Stages & SLA Card -->
                            <div class="rounded-xl border border-border bg-card p-5 space-y-3 shadow-xs">
                                <div class="flex items-center justify-between border-b border-border/60 pb-3">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                        <h3 class="font-bold text-sm text-foreground">Workflow Pipeline Stages & SLA</h3>
                                        <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary" x-text="workflowConfig?.states?.length ?? 0"></span>
                                    </div>
                                    <button type="button" @click="showAddStateModal = true" class="h-8 px-3 rounded-lg bg-primary/10 text-primary hover:bg-primary hover:text-white transition text-xs font-semibold flex items-center gap-1.5 cursor-pointer">
                                        <span>+ Add Stage</span>
                                    </button>
                                </div>
                                <p class="text-xs text-muted-foreground">Lifecycle progression milestones. Each stage defines resolution SLA targets and whether it marks terminal completion.</p>

                                <!-- Stages Grid -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                                    <template x-for="(st, sIdx) in (workflowConfig?.states ?? [])" :key="sIdx">
                                        <div class="flex items-center justify-between p-3 rounded-xl border border-border/80 bg-muted/20 hover:bg-muted/40 transition gap-2">
                                            <div class="flex items-center gap-2.5 min-w-0">
                                                <span class="size-2.5 rounded-full shrink-0"
                                                    :class="{
                                                        'bg-amber-500 shadow-xs shadow-amber-500/50': st.color === 'amber',
                                                        'bg-sky-500 shadow-xs shadow-sky-500/50': st.color === 'sky',
                                                        'bg-indigo-500 shadow-xs shadow-indigo-500/50': st.color === 'indigo',
                                                        'bg-slate-500 shadow-xs shadow-slate-500/50': st.color === 'purple',
                                                        'bg-emerald-500 shadow-xs shadow-emerald-500/50': st.color === 'emerald',
                                                        'bg-rose-500 shadow-xs shadow-rose-500/50': st.color === 'rose',
                                                        'bg-slate-400': !st.color || st.color === 'slate'
                                                    }"></span>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="font-bold text-xs text-foreground truncate" x-text="st.label"></span>
                                                        <span x-show="st.terminal" class="px-1.5 py-0.2 rounded text-[9px] font-bold uppercase bg-destructive/15 text-destructive border border-destructive/20">Terminal</span>
                                                        <span x-show="st.initial" class="px-1.5 py-0.2 rounded text-[9px] font-bold uppercase bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-500/20">Initial</span>
                                                    </div>
                                                    <div class="text-[11px] font-mono text-muted-foreground truncate" x-text="st.slug"></div>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 shrink-0">
                                                <span x-show="st.sla_hours" class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-600 dark:text-amber-400 font-mono text-[10px] font-bold flex items-center gap-1 border border-amber-500/20">
                                                    <svg class="size-3" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                                    <span x-text="st.sla_hours + 'h SLA'"></span>
                                                </span>
                                                <button type="button" @click="removeWorkflowState(sIdx)" class="text-muted-foreground hover:text-destructive text-sm font-bold px-1 cursor-pointer" title="Remove stage" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- 2. Domain Roles & Personas Card -->
                            <div class="rounded-xl border border-border bg-card p-5 space-y-3 shadow-xs">
                                <div class="flex items-center justify-between border-b border-border/60 pb-3">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                        <h3 class="font-bold text-sm text-foreground">Domain Personas & Scoped Roles</h3>
                                        <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary" x-text="workflowRoles.length"></span>
                                    </div>
                                    <button type="button" @click="showAddRoleModal = true" class="h-8 px-3 rounded-lg bg-primary/10 text-primary hover:bg-primary hover:text-white transition text-xs font-semibold flex items-center gap-1.5 cursor-pointer">
                                        <span>+ Add Role</span>
                                    </button>
                                </div>
                                <p class="text-xs text-muted-foreground">Domain-scoped roles eligible for forward handoffs and transitions. Demo user accounts can be seeded automatically.</p>

                                <!-- Roles List -->
                                <div class="space-y-2 pt-1">
                                    <template x-for="(role, rIdx) in workflowRoles" :key="rIdx">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between p-3.5 rounded-xl border border-border/80 bg-muted/20 hover:bg-muted/40 transition gap-3">
                                            <div class="min-w-0 space-y-1">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <span class="font-bold text-xs text-foreground" x-text="role.name"></span>
                                                    <code class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-muted text-primary border border-border/60" x-text="role.slug"></code>
                                                </div>
                                                <p class="text-[11px] text-muted-foreground leading-snug" x-text="role.description"></p>
                                            </div>
                                            <div class="flex items-center gap-3 shrink-0 self-end sm:self-center">
                                                <label class="flex items-center gap-1.5 text-xs text-muted-foreground cursor-pointer select-none bg-muted/40 px-2.5 py-1 rounded-lg border border-border/50 hover:bg-muted">
                                                    <input type="checkbox" x-model="role.seedUser" class="rounded text-primary size-3.5 border-input">
                                                    <span class="text-[11px] font-medium text-foreground">Demo Account</span>
                                                </label>
                                                <button type="button" @click="removeWorkflowRole(rIdx)" class="text-muted-foreground hover:text-destructive text-sm font-bold px-1.5 py-0.5 cursor-pointer" title="Remove role" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Workflow Disabled Info -->
                        <div x-show="!includeWorkflow" class="p-6 rounded-xl border border-dashed border-border text-center space-y-2 bg-muted/10">
                            <p class="text-sm font-bold text-foreground">Workflow Engine is Disabled</p>
                            <p class="text-xs text-muted-foreground max-w-md mx-auto">Enable the checkbox above to design custom lifecycle stages, configure turnaround SLA hours, and manage scoped operational roles.</p>
                        </div>

                        <div class="flex justify-between pt-4">
                            <button @click="step = 2" class="px-5 py-2.5 text-muted-foreground hover:text-foreground text-sm cursor-pointer">← Previous</button>
                            <button @click="step = 4" class="px-6 py-3 bg-primary hover:bg-primary/90 text-white font-bold rounded-xl text-sm transition cursor-pointer">
                                Next: Access Control & RBAC →
                            </button>
                        </div>
                    </div>

                    <!-- Step 4: Access Control & RBAC -->
                    <div x-show="step === 4" class="space-y-6">
                        <div class="border-b border-border pb-4">
                            <h2 class="text-xl font-bold text-foreground flex items-center gap-2">
                                <x-ui.icon name="icon:shield" class="text-primary" /> Access Control & RBAC
                            </h2>
                            <p class="text-xs text-muted-foreground mt-1">Configure granular capabilities, CRUD policies, and API services</p>
                        </div>

                        <div class="space-y-3">
                            <label class="flex items-center space-x-3 cursor-pointer p-4 bg-card rounded-xl border border-border shadow-xs hover:border-primary/40 transition">
                                <input type="checkbox" x-model="includeApi" class="w-4 h-4 rounded text-primary" checked>
                                <div>
                                    <span class="font-bold text-sm text-foreground">REST API Controller</span>
                                    <p class="text-xs text-muted-foreground">Pre-wired endpoints with OpenAPI specifications for Mobile, Web, and External Integrations</p>
                                </div>
                            </label>
                        </div>

                        <!-- RBAC & Security Capabilities Card -->
                        <div class="rounded-xl border border-border bg-card p-5 space-y-3 shadow-xs">
                            <div class="flex items-center justify-between border-b border-border/50 pb-3">
                                <div class="flex items-center gap-2">
                                    <svg class="inline-block size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                                    <span class="font-bold text-sm text-foreground">RBAC & Security Capabilities</span>
                                    <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary" x-text="permissions.length"></span>
                                </div>
                                <label class="flex items-center gap-2 cursor-pointer text-xs text-muted-foreground">
                                    <input type="checkbox" x-model="autoGenerateRbac" @change="refreshRbacList()" class="rounded border-input text-primary">
                                    <span>Auto-Generate Standard CRUD</span>
                                </label>
                            </div>
                            <p class="text-xs text-muted-foreground">Granular permissions synced to database and guarded by Gate & BaseSliceWebController</p>

                            <!-- Permissions List -->
                            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                <template x-for="(perm, pIdx) in permissions" :key="pIdx">
                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-border/80 bg-muted/30 px-2.5 py-1 text-xs font-mono text-foreground">
                                        <span x-text="perm"></span>
                                        <button type="button" @click="removeRbac(pIdx)" class="text-muted-foreground hover:text-destructive text-xs cursor-pointer" aria-label="Remove"><x-ui.icon name="icon:delete" class="size-4" /></button>
                                    </span>
                                </template>
                            </div>

                            <!-- Add Custom Capability -->
                            <div class="flex items-center gap-2 pt-2">
                                <input type="text" x-model="newPermInput" @keydown.enter.prevent="addCustomRbac()" placeholder="e.g. publish, export, approve" class="h-8 rounded-lg border border-input bg-background px-3 text-xs font-mono text-foreground flex-1 max-w-xs focus:ring-1 focus:ring-primary">
                                <button type="button" @click="addCustomRbac()" class="h-8 px-3 rounded-lg border border-border bg-muted/30 text-xs font-semibold hover:bg-muted transition cursor-pointer">+ Add</button>
                            </div>
                        </div>

                        <div class="flex justify-between pt-4">
                            <button @click="step = 3" class="px-5 py-2.5 text-muted-foreground hover:text-foreground text-sm cursor-pointer">← Previous</button>
                            <button @click="step = 5" class="px-6 py-3 bg-primary hover:bg-primary/90 text-white font-bold rounded-xl text-sm transition cursor-pointer">
                                Review & Generate →
                            </button>
                        </div>
                    </div>

                    <!-- Step 5: Review & Generate -->
                    <div x-show="step === 5" class="space-y-6">
                        <div class="border-b border-border pb-4">
                            <h2 class="text-xl font-bold text-foreground flex items-center gap-2">
                                <x-ui.icon name="icon:rocket" class="text-primary" /> Review & Generate Solution
                            </h2>
                            <p class="text-xs text-muted-foreground mt-1">Review your configuration before scaffolding the slice</p>
                        </div>

                        <!-- 2-Column Responsive Layout: Configuration Summary on Left, Monospace Project Directory Tree on Right -->
                        <div class="flex flex-col xl:flex-row gap-5 items-start w-full">
                            <!-- Left: Project Configuration Summary -->
                            <div class="w-full xl:w-7/12 bg-muted/20 border border-border rounded-2xl p-5 space-y-4" style="flex: 1 1 58%; min-width: 0;">
                                <h3 class="text-sm font-bold text-foreground border-b border-border/60 pb-2 flex items-center gap-2">
                                    <svg class="inline-block size-4 text-primary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/></svg>
                                    <span>Project Configuration Summary</span>
                                </h3>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Project / Slices:</span>
                                        <span class="font-bold text-foreground text-sm" x-text="isMultiSlice() ? (projectName + ' (' + slicesList().length + ' Slices Suite)') : (projectName || 'Unnamed')"></span>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Domain / Group:</span>
                                        <span class="font-semibold text-primary" x-text="domain || 'General'"></span>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Root Namespace:</span>
                                        <span class="font-mono text-foreground select-all" x-text="isMultiSlice() ? ('App\\Slices\\' + (domain || 'General') + '\\...') : ('App\\Slices\\' + (projectName || 'Feature'))"></span>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Output Directory:</span>
                                        <span class="font-mono text-muted-foreground select-all" x-text="isMultiSlice() ? ('app/Slices/' + (domain || 'General') + '/*') : ('app/Slices/' + (projectName || 'Feature'))"></span>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Target Framework:</span>
                                        <span class="text-foreground font-semibold">Laravel 12+ / 13+</span>
                                    </div>
                                    <div>
                                        <span class="text-muted-foreground block text-[11px]">Platform Type:</span>
                                        <span class="text-foreground font-semibold" x-text="includeFlutter ? 'Web Application + Flutter Mobile Client' : 'Web Application (SPA/Blade)'"></span>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <span class="text-muted-foreground block text-[11px]">Component Strategy:</span>
                                        <span class="text-foreground font-semibold">BlatUI Standard (Blade + Tailwind v4 + Alpine.js + Lucide)</span>
                                    </div>
                                </div>

                                <div class="pt-2 border-t border-border/60 space-y-2">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Included Features</h4>
                                    <div class="space-y-1.5 text-xs">
                                        <div class="flex items-center gap-2 text-foreground">
                                            <span class="text-emerald-500 font-bold"></span>
                                            <span>Authentication & RBAC (<strong class="text-primary font-mono" x-text="permissions.length"></strong> capabilities guarded by Gate)</span>
                                        </div>
                                        <div class="flex items-center gap-2 text-foreground">
                                            <span class="text-emerald-500 font-bold"></span>
                                            <span>Multi-Table Aggregate Architecture (<strong class="text-foreground" x-text="customFields.filter(f => f.name).length + ' root fields'"></strong><span x-show="childTables.length > 0" x-text="', ' + childTables.length + ' child entities'"></span>)</span>
                                        </div>
                                        <div class="flex items-center gap-2 text-foreground">
                                            <span class="text-emerald-500 font-bold"></span>
                                            <span>API Controllers & Client Services (RESTful endpoints with JSON contracts)</span>
                                        </div>
                                        <div class="flex items-center gap-2 text-foreground">
                                            <span class="text-emerald-500 font-bold"></span>
                                            <span>Typed Contracts & DTOs (FormBusinessObject, ListingBusinessObject)</span>
                                        </div>
                                        <div class="flex items-center gap-2 text-foreground">
                                            <span class="text-emerald-500 font-bold"></span>
                                            <span>BlatUI Component Views (index.blade.php & form.blade.php)</span>
                                        </div>
                                        <template x-if="includeWorkflow">
                                            <div class="flex items-center gap-2 text-emerald-400 font-semibold">
                                                <span></span>
                                                <span>Workflow & State Machine Transitions</span>
                                            </div>
                                        </template>
                                        <template x-if="includeFlutter">
                                            <div class="flex items-center gap-2 text-cyan-400 font-semibold">
                                                <span></span>
                                                <span>Flutter Native Mobile Client Slice (Dart Models & HTTP Client)</span>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Generated Project Structure (Theme-Aware Code Tree) -->
                            <div class="w-full xl:w-5/12 bg-card dark:bg-slate-950 border border-border dark:border-slate-800 rounded-2xl p-5 space-y-3 font-mono shadow-xs" style="flex: 1 1 42%; min-width: 0;">
                                <div class="flex items-center justify-between border-b border-border dark:border-slate-800/80 pb-2">
                                    <div class="flex items-center gap-2 text-foreground dark:text-slate-200 text-xs font-bold">
                                        <svg class="inline-block size-4 text-amber-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-2.5a1 1 0 0 1-.8-.4l-.9-1.2A1 1 0 0 0 15 3h-2a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1Z"/><path d="M20 21a1 1 0 0 0 1-1v-3a1 1 0 0 0-1-1h-2.9a1 1 0 0 1-.88-.55l-.42-.85a1 1 0 0 0-.92-.6H13a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1Z"/><path d="M3 5v14a2 2 0 0 0 2 2h7"/><path d="M3 12h5"/></svg>
                                        <span>Generated Project Structure</span>
                                    </div>
                                    <span class="text-[10px] text-muted-foreground dark:text-slate-500 font-mono">LaraSlice v1.0</span>
                                </div>

                                <div class="text-[11px] leading-relaxed text-foreground/80 dark:text-slate-300 space-y-0.5 overflow-x-auto select-all max-h-96 pe-2">
                                    <!-- Multi-Slice Domain Suite Tree View -->
                                    <template x-if="isMultiSlice()">
                                        <div class="space-y-3">
                                            <div class="flex items-center gap-1.5 font-bold text-amber-600 dark:text-amber-300">
                                                <x-ui.icon name="icon:folder" />
                                                <span x-text="'app/Slices/' + (domain ? domain.replace(/[^A-Za-z0-9_-]/g, '') + '/' : '')"></span>
                                            </div>
                                            <template x-for="(sName, sIdx) in slicesList()" :key="sIdx">
                                                <div class="ps-3 border-l-2 border-primary/20 space-y-0.5 my-1">
                                                    <div class="flex items-center gap-1.5 font-bold text-primary">
                                                        <x-ui.icon name="icon:package" />
                                                        <span x-text="sName + '/'"></span>
                                                    </div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-foreground dark:text-slate-300">slice.yaml</span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-amber-600 dark:text-amber-400 font-semibold">Contracts/</span><span class="text-foreground dark:text-slate-300" x-text="sName + 'BusinessObjects.php'"></span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-cyan-600 dark:text-cyan-400 font-semibold">Controllers/</span><span class="text-foreground dark:text-slate-300" x-text="sName + 'WebController.php, ' + sName + 'ApiController.php'"></span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-slate-600 dark:text-slate-400 font-semibold">Migrations/</span><span class="text-foreground dark:text-slate-300" x-text="'create_' + sName.toLowerCase().replace(/[^a-z0-9_]/g, '_') + 's_table.php'"></span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-emerald-600 dark:text-emerald-400 font-semibold">Models/</span><span class="text-emerald-600 dark:text-emerald-400 font-semibold" x-text="sName + '.php'"></span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-rose-600 dark:text-rose-400 font-semibold">Resources/views/</span><span class="text-foreground dark:text-slate-300">index.blade.php, form.blade.php</span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-blue-600 dark:text-blue-400 font-semibold">Routes/</span><span class="text-foreground dark:text-slate-300">web.php, api.php</span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-indigo-600 dark:text-indigo-400 font-semibold">Schemas/</span><span class="text-foreground dark:text-slate-300" x-text="sName + 'Schema.php'"></span></div>
                                                    <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">└── <span class="text-teal-600 dark:text-teal-400 font-semibold">Services/</span><span class="text-foreground dark:text-slate-300" x-text="sName + 'SliceService.php'"></span></div>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <!-- Single Slice Tree View -->
                                    <template x-if="!isMultiSlice()">
                                        <div>
                                            <div class="flex items-center gap-1.5 font-bold text-amber-600 dark:text-amber-300">
                                                <x-ui.icon name="icon:folder" />
                                                <span x-text="'app/Slices/' + (projectName || 'Feature') + '/'"></span>
                                            </div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-foreground dark:text-slate-300">slice.yaml</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-amber-600 dark:text-amber-400 font-semibold">Contracts/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'FormBusinessObject.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'ListingBusinessObject.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'FilterBusinessObject.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-cyan-600 dark:text-cyan-400 font-semibold">Controllers/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'WebController.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'ApiController.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-slate-600 dark:text-slate-400 font-semibold">Migrations/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300" x-text="'2026_01_01_000001_create_' + (projectName || 'item').toLowerCase().replace(/[^a-z0-9_]/g, '_') + 's_table.php'"></span></div>
                                            <template x-for="(ct, cIdx) in childTables" :key="cIdx">
                                                <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-slate-600 dark:text-slate-300 font-semibold" x-text="'2026_01_01_00000' + (cIdx+2) + '_create_' + ct.name + '_table.php'"></span></div>
                                            </template>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-emerald-600 dark:text-emerald-400 font-semibold">Models/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-emerald-600 dark:text-emerald-400 font-semibold" x-text="(projectName || 'Feature') + '.php'"></span></div>
                                            <template x-for="(ct, cIdx) in childTables" :key="cIdx">
                                                <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-cyan-600 dark:text-cyan-300 font-semibold" x-text="ct.label.replace(/\s+/g, '') + '.php'"></span></div>
                                            </template>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-rose-600 dark:text-rose-400 font-semibold">Resources/views/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300">index.blade.php</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-foreground dark:text-slate-300">form.blade.php</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-blue-600 dark:text-blue-400 font-semibold">Routes/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   ├── <span class="text-foreground dark:text-slate-300">web.php</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-foreground dark:text-slate-300">api.php</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-indigo-600 dark:text-indigo-400 font-semibold">Schemas/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">│   └── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'Schema.php'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">└── <span class="text-teal-600 dark:text-teal-400 font-semibold">Services/</span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-6">    └── <span class="text-foreground dark:text-slate-300" x-text="(projectName || 'Feature') + 'SliceService.php'"></span></div>
                                        </div>
                                    </template>

                                    <!-- Flutter Mobile Tree -->
                                    <template x-if="includeFlutter">
                                        <div class="pt-3 mt-3 border-t border-border dark:border-slate-800 text-cyan-600 dark:text-cyan-400">
                                            <div class="flex items-center gap-1.5 font-bold">
                                                <x-ui.icon name="icon:smartphone" />
                                                <span x-text="'flutter_app/lib/slices/' + (isMultiSlice() ? (domain || 'suite').toLowerCase() : (projectName || 'feature').toLowerCase()) + '/'"></span>
                                            </div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-cyan-600 dark:text-cyan-300 font-semibold">models/</span><span class="text-foreground dark:text-slate-300" x-text="(isMultiSlice() ? (domain || 'suite').toLowerCase() : (projectName || 'feature').toLowerCase()) + '_model.dart'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">├── <span class="text-cyan-600 dark:text-cyan-300 font-semibold">services/</span><span class="text-foreground dark:text-slate-300" x-text="(isMultiSlice() ? (domain || 'suite').toLowerCase() : (projectName || 'feature').toLowerCase()) + '_api_service.dart'"></span></div>
                                            <div class="text-muted-foreground/60 dark:text-slate-500 ps-3">└── <span class="text-cyan-600 dark:text-cyan-300 font-semibold">views/</span><span class="text-foreground dark:text-slate-300" x-text="(isMultiSlice() ? (domain || 'suite').toLowerCase() : (projectName || 'feature').toLowerCase()) + '_screen.dart'"></span></div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 flex flex-col sm:flex-row justify-between items-center gap-3">
                            <button @click="step = 4" class="px-5 py-2.5 text-muted-foreground hover:text-foreground text-sm cursor-pointer self-start sm:self-auto">← Previous</button>
                            <div class="flex flex-wrap items-center gap-4">
                                <label class="flex items-center gap-2 text-xs text-muted-foreground hover:text-foreground cursor-pointer select-none">
                                    <input type="checkbox" x-model="autoMigrate" class="rounded border-border text-amber-500 focus:ring-amber-400">
                                    <span><x-ui.icon name="icon:energy" /> Run migration immediately</span>
                                </label>
                                <button @click="generateSlice()" :disabled="isGenerating" class="px-8 py-3.5 bg-primary hover:bg-primary/90 text-primary-foreground font-extrabold rounded-xl shadow-lg shadow-primary/25 transition flex items-center gap-2 cursor-pointer disabled:opacity-50">
                                    <span x-show="!isGenerating"><x-ui.icon name="icon:sparkles" /> Generate Vertical Slice</span>
                                    <span x-show="isGenerating" x-text="generateStage || 'Scaffolding Slice...'">Scaffolding Slice...</span>
                                </button>
                            </div>
                        </div>

                        <!-- Success Result Box with Direct UI Link (Theme-Aware & High Contrast) -->
                        <div x-show="resultData" class="p-6 bg-card border-2 border-emerald-500/40 dark:border-emerald-500/50 rounded-2xl space-y-4 shadow-xl shadow-emerald-500/5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="size-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-bold text-base shadow-xs"></div>
                                    <div>
                                        <h3 class="font-extrabold text-foreground text-base tracking-tight">Slice Scaffolded Successfully!</h3>
                                        <p class="text-xs text-emerald-600 dark:text-emerald-400 font-medium" x-text="resultMessage"></p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <a :href="resultData?.design_url" class="px-4 py-2 bg-primary hover:bg-primary/90 text-primary-foreground font-bold text-xs rounded-xl transition shadow-sm flex items-center gap-1.5 cursor-pointer">
                                        <span>Open in Design</span>
                                        <span>→</span>
                                    </a>
                                    <button type="button" @click="openInManage()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs rounded-xl transition shadow-sm flex items-center gap-1.5 cursor-pointer">
                                        <span>Open in Manage</span>
                                        <span>→</span>
                                    </button>
                                    <a :href="resultData?.web_url" target="_blank" class="px-4 py-2 bg-primary hover:bg-primary/90 text-primary-foreground font-bold text-xs rounded-xl transition shadow-sm flex items-center gap-1.5 cursor-pointer">
                                        <span>Open Web UI</span>
                                        <span>↗</span>
                                    </a>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs bg-muted/40 dark:bg-muted/20 p-4 rounded-xl border border-border">
                                <div>
                                    <span class="text-muted-foreground block mb-0.5 font-medium text-[11px]">Backend Folder Created:</span>
                                    <code class="text-amber-700 dark:text-amber-300 font-mono select-all text-[11px] font-semibold" x-text="resultData?.path"></code>
                                </div>
                                <div>
                                    <span class="text-muted-foreground block mb-0.5 font-medium text-[11px]">Primary Web UI Route:</span>
                                    <code class="text-primary font-mono text-[11px] font-semibold" x-text="resultData?.web_url"></code>
                                </div>
                                <div>
                                    <span class="text-muted-foreground block mb-0.5 font-medium text-[11px]">REST API Endpoint:</span>
                                    <code class="text-sky-600 dark:text-sky-400 font-mono text-[11px] font-semibold" x-text="resultData?.api_url"></code>
                                </div>
                                <div x-show="resultData?.flutterPath">
                                    <span class="text-muted-foreground block mb-0.5 font-medium text-[11px]">Flutter Slice:</span>
                                    <code class="text-emerald-600 dark:text-emerald-400 font-mono text-[11px] font-semibold" x-text="resultData?.flutterPath"></code>
                                </div>
                            </div>

                                                <!-- Multi-Slice Breakdown: Show ALL Generated Slices with Direct Links -->
                            <div x-show="resultData?.allSlices && resultData.allSlices.length > 0" class="space-y-2.5 pt-2 border-t border-border/80">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-foreground uppercase tracking-wider"> All Slices in this Suite (<span x-text="resultData?.allSlices?.length ?? 0"></span>)</span>
                                    <span class="text-[11px] text-muted-foreground">Each slice is isolated and directly accessible:</span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <template x-for="(sl, sIdx) in (resultData?.allSlices ?? [])" :key="sIdx">
                                        <div class="flex items-center justify-between p-3 rounded-xl border border-border bg-muted/30 hover:bg-muted/60 transition gap-2">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <span class="size-2 rounded-full bg-emerald-500"></span>
                                                    <span class="font-bold text-xs text-foreground truncate" x-text="sl.name"></span>
                                                </div>
                                                <div class="text-[11px] font-mono text-muted-foreground truncate" x-text="sl.web_url"></div>
                                            </div>
                                            <a :href="sl.web_url" target="_blank" class="shrink-0 px-3 py-1.5 rounded-lg bg-primary/10 hover:bg-primary text-primary hover:text-primary-foreground border border-primary/20 text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                                                <span>Open</span>
                                                <span>↗</span>
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Migration Status & 1-Click Action in Generation Message -->
                            <div x-show="migrationSuccess" class="p-4 bg-emerald-500/10 dark:bg-emerald-500/15 border border-emerald-500/30 rounded-xl space-y-2">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2 text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                        <span class="text-emerald-600 dark:text-emerald-400 font-extrabold"></span>
                                        <span>Database Migration Live: Tables created and ready for operations!</span>
                                    </div>
                                    <span class="text-[11px] px-2.5 py-0.5 bg-emerald-500/20 text-emerald-800 dark:text-emerald-200 font-mono rounded font-bold">Live</span>
                                </div>
                                <div x-show="migrationOutput" class="text-[11px] font-mono text-muted-foreground bg-muted/60 dark:bg-black/30 p-2.5 rounded-lg overflow-x-auto whitespace-pre-wrap max-h-28" x-text="migrationOutput"></div>
                            </div>

                            <div x-show="!migrationSuccess" class="p-4 bg-amber-500/10 dark:bg-amber-500/15 border border-amber-500/25 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="flex items-start sm:items-center gap-2.5">
                                    <x-ui.icon name="icon:energy" class="text-amber-600 dark:text-amber-400 font-bold text-base leading-none" />
                                    <div>
                                        <div class="text-xs font-bold text-amber-950 dark:text-amber-200">Database Migration Pending</div>
                                        <div class="text-[11px] text-amber-900/80 dark:text-amber-300/80 mt-0.5">
                                            Execute migration now to create database tables, or run <code class="bg-amber-500/20 dark:bg-black/50 text-amber-950 dark:text-amber-200 px-1.5 py-0.5 rounded font-mono font-bold">php artisan migrate</code> in terminal.
                                        </div>
                                    </div>
                                </div>
                                <button @click="runMigrationNow()" :disabled="isMigrating" class="shrink-0 px-4 py-2 bg-primary hover:bg-primary/90 text-primary-foreground font-extrabold text-xs rounded-xl shadow-sm transition flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50">
                                    <span x-show="!isMigrating"><x-ui.icon name="icon:energy" /> Run Migration Now</span>
                                    <span x-show="isMigrating" class="flex items-center gap-1.5">
                                        <svg class="animate-spin h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                        </svg>
                                        Migrating...
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div x-show="resultMessage && !resultData" class="p-4 bg-rose-500/10 border border-rose-500/30 text-rose-600 dark:text-rose-400 rounded-xl text-xs font-semibold">
                             <span x-text="resultMessage"></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

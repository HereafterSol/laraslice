@extends('laraslice::studio-layout')

@section('title', 'Dev Studio')

@section('content')
<div class="min-h-screen w-full max-w-[100vw] overflow-x-hidden bg-background" x-data="oneStudioShell(@js($initialMode), @js($hasSlices), @js($sliceCount ?? 0))" x-cloak>
    <header class="sticky top-0 z-40 w-full max-w-[100vw] overflow-x-hidden border-b border-border bg-card/95 backdrop-blur">
        <div class="mx-auto flex w-full max-w-[1600px] flex-wrap items-center justify-between gap-3 px-4 py-2.5 md:px-6">
            <div class="flex min-w-0 items-center gap-3">
                {{-- Fix-pass F-1: the "Collapse Nav" host-sidebar toggle
                     is gone — the shell renders in its own document
                     (laraslice::studio-layout), so there is no host
                     sidebar to collapse. One chrome, this header. --}}
                <button type="button" @click="setMode('home')" class="text-start" title="Studio Home (⌘0)">
                    <h1 class="text-lg font-bold leading-tight text-foreground">Dev Studio</h1>
                    <p class="text-[11px] leading-tight text-muted-foreground">
                        One surface. Seven modes.<span x-show="sliceCount > 0" x-cloak> · <span x-text="sliceCount"></span> slices</span>
                    </p>
                </button>
            </div>
            {{-- Mode switcher: destinations, not steps. Segmented tabs on desktop, dropdown on mobile. --}}
            <nav aria-label="Studio modes" class="flex items-center gap-1">
                <div class="hidden items-center gap-0.5 rounded-full bg-muted p-1 sm:flex" role="tablist">
                    <template x-for="m in modes" :key="m.id">
                        <button type="button" role="tab" @click="setMode(m.id)"
                                :class="mode === m.id ? 'bg-background text-foreground shadow-sm font-semibold' : 'text-muted-foreground hover:text-foreground'"
                                :aria-selected="mode === m.id"
                                :title="m.label + ' (⌘' + m.key + ')'"
                                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs transition">
                            <template x-if="m.id === 'port'"><x-ui.icon name="icon:port" /></template><template x-if="m.id === 'design'"><x-ui.icon name="icon:design" /></template><template x-if="m.id === 'create'"><x-ui.icon name="icon:create" /></template><template x-if="m.id === 'manage'"><x-ui.icon name="icon:manage" /></template><template x-if="m.id === 'plan'"><x-ui.icon name="icon:plan" /></template><template x-if="m.id === 'operate'"><x-ui.icon name="icon:operate" /></template>
                            <span x-text="m.label"></span>
                        </button>
                    </template>
                </div>
                <div class="relative sm:hidden" x-data="{ open: false }">
                    <button type="button" @click="open = !open" class="inline-flex h-9 items-center gap-1.5 rounded-full border border-border bg-card px-3 text-xs font-semibold">
                        <template x-if="mode === 'port'"><x-ui.icon name="icon:port" /></template><template x-if="mode === 'design'"><x-ui.icon name="icon:design" /></template><template x-if="mode === 'create'"><x-ui.icon name="icon:create" /></template><template x-if="mode === 'manage'"><x-ui.icon name="icon:manage" /></template><template x-if="mode === 'plan'"><x-ui.icon name="icon:plan" /></template><template x-if="mode === 'operate'"><x-ui.icon name="icon:operate" /></template><template x-if="mode === 'history'"><x-ui.icon name="icon:history" /></template><template x-if="mode === 'home'"><x-ui.icon name="icon:home" /></template>
                        <span x-text="modes.find(m => m.id === mode)?.label || 'Home'"></span>
                        <span>▾</span>
                    </button>
                    <div x-show="open" @click.outside="open = false" x-cloak
                         class="absolute end-0 top-full z-50 mt-1 min-w-[170px] rounded-xl border border-border bg-card py-1 shadow-lg">
                        <button type="button" @click="setMode('home'); open = false" class="w-full px-3 py-2 text-start text-xs hover:bg-accent inline-flex items-center gap-2"><x-ui.icon name="icon:home" /> Home</button>
                        <template x-for="m in modes" :key="m.id">
                            <button type="button" @click="setMode(m.id); open = false"
                                    class="w-full px-3 py-2 text-start text-xs hover:bg-accent"
                                    ><span class="inline-flex items-center gap-2"><template x-if="m.id === 'port'"><x-ui.icon name="icon:port" /></template><template x-if="m.id === 'design'"><x-ui.icon name="icon:design" /></template><template x-if="m.id === 'create'"><x-ui.icon name="icon:create" /></template><template x-if="m.id === 'manage'"><x-ui.icon name="icon:manage" /></template><template x-if="m.id === 'plan'"><x-ui.icon name="icon:plan" /></template><template x-if="m.id === 'operate'"><x-ui.icon name="icon:operate" /></template><span x-text="m.label"></span></span></button>
                        </template>
                    </div>
                </div>
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full max-w-[1600px] px-3 py-4 sm:px-6">
        {{-- HOME: the front door. Pick a starting point; modes are destinations. --}}
        <div x-show="mode === 'home'" x-cloak>
            <div class="mx-auto max-w-4xl py-4 sm:py-8">
                <h2 class="text-xl font-bold text-foreground sm:text-2xl">What are you starting from?</h2>
                <p class="mt-1 text-sm text-muted-foreground">Every path lands in the same Studio. Pick the one that matches what you have — you can switch modes anytime<span class="hidden sm:inline"> (⌘1–⌘4)</span>.</p>

                {{-- AI / BRD entry: describes the app, lands in Design with the text carried over --}}
                <div class="mt-6 rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5">
                    <div class="flex items-center gap-2">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-base"><x-ui.icon name="icon:magic" /></span>
                        <div>
                            <p class="text-sm font-semibold text-foreground">Describe your app — or paste a BRD</p>
                            <p class="text-xs text-muted-foreground">AI drafts a blueprint from it. You review the YAML diff in Design before anything is written.</p>
                        </div>
                    </div>
                    <textarea x-model="kickoffText" rows="4" placeholder="e.g. A clinic app: Patients, Doctors, Appointments (book, reschedule, cancel), Invoices with payments. Doctors have schedules; patients get reminders… or paste your full BRD here."
                              class="mt-3 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground/60 focus:outline-none focus:ring-2 focus:ring-primary/40"></textarea>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button type="button" @click="startFromText()" class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90">
                            Draft blueprint in Design →
                        </button>
                        <span class="text-[11px] text-muted-foreground">Freelancer fast-path and team BRD flow use the same door.</span>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <button type="button" @click="setMode('port')" class="group rounded-2xl border border-border bg-card p-4 text-start shadow-sm transition hover:shadow-md">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-muted text-base"><x-ui.icon name="icon:port" /></span>
                        <p class="mt-2.5 text-sm font-semibold text-foreground">Port a legacy app</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-muted-foreground">Analyze a legacy Laravel app or database, review journeys, then execute when ready — no files written until you confirm.</p>
                        <p class="mt-2 text-xs font-semibold text-primary">Open Port →</p>
                    </button>
                    <button type="button" @click="setMode('design')" class="group rounded-2xl border border-border bg-card p-4 text-start shadow-sm transition hover:shadow-md">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-muted text-base"><x-ui.icon name="icon:design" /></span>
                        <p class="mt-2.5 text-sm font-semibold text-foreground">Design a domain</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-muted-foreground">Model slices in YAML or visually, plan the blueprint, then apply.</p>
                        <p class="mt-2 text-xs font-semibold text-primary">Open Design →</p>
                    </button>
                    <button type="button" @click="setMode(hasSlices ? 'manage' : 'create')" class="group rounded-2xl border border-border bg-card p-4 text-start shadow-sm transition hover:shadow-md">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-muted text-base"><template x-if="hasSlices"><x-ui.icon name="icon:manage" /></template><template x-if="!hasSlices"><x-ui.icon name="icon:create" /></template></span>
                        <p class="mt-2.5 text-sm font-semibold text-foreground" x-text="hasSlices ? 'Manage existing slices' : 'Create your first slice'"></p>
                        <p class="mt-0.5 text-xs leading-relaxed text-muted-foreground" x-text="hasSlices ? 'Fields, UI, workflows and version history for installed slices.' : 'Guided scaffold: one slice, step by step.'"></p>
                        <p class="mt-2 text-xs font-semibold text-primary" x-text="hasSlices ? 'Open Manage →' : 'Open Create →'"></p>
                    </button>
                </div>
            </div>
        </div>

        {{-- PORT: lazy-mounted panel --}}
        <div x-show="mode === 'port'" x-cloak>
            <div x-show="!portLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Port…</div>
            <div id="one-studio-port" x-show="portLoaded"></div>
        </div>
        <div x-show="mode === 'design'" x-cloak>
            <div x-show="kickoffBrief" x-cloak class="mb-4 rounded-2xl border border-primary/30 bg-primary/5 p-4">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-xs font-semibold text-foreground inline-flex items-center gap-1.5"><x-ui.icon name="icon:file-text" /> Kickoff brief from Studio Home</p>
                    <button type="button" @click="dismissKickoff()" class="text-[11px] font-semibold text-muted-foreground hover:text-foreground">Dismiss</button>
                </div>
                <p class="mt-1 text-[11px] text-muted-foreground">Carried from your BRD / description. With an AI provider connected (Settings → AI), draft a starting blueprint from it — the draft lands in Design as an unsaved draft for your review; nothing is generated until you say so.</p>
                <pre class="mt-2 max-h-40 overflow-auto whitespace-pre-wrap rounded-lg bg-background/70 p-3 text-[11px] leading-relaxed text-foreground" x-text="kickoffBrief"></pre>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="button" @click="draftBlueprintFromBrief()" :disabled="briefDrafting" class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-[11px] font-bold text-primary-foreground hover:opacity-90 disabled:opacity-50 cursor-pointer">
                        <span x-text="briefDrafting ? 'Drafting…' : 'Draft blueprint from this brief'"></span>
                    </button>
                    <span x-show="briefDraftStatus" class="text-[11px] text-muted-foreground" x-text="briefDraftStatus"></span>
                </div>
                <div x-show="briefMind" x-cloak class="mt-3 rounded-xl border border-border bg-background/70 p-3">
                    <p class="text-[11px] font-semibold text-foreground">Mind seed drafted from this brief</p>
                    <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground" x-text="briefMind ? briefMind.purpose : ''"></p>
                    <p class="mt-1 text-[11px] text-muted-foreground" x-show="briefMind">
                        <span class="font-semibold text-foreground">Actors:</span> <span x-text="briefMind ? briefMind.actors.join(', ') : ''"></span><template x-if="briefMind && briefMind.journeys.length"><span> · <span class="font-semibold text-foreground">Journeys:</span> <span x-text="briefMind.journeys.join(', ')"></span></span></template>
                    </p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <button type="button" @click="applyBriefMind()" :disabled="briefMindBusy" class="inline-flex items-center gap-1.5 rounded-lg bg-secondary px-3 py-1.5 text-[11px] font-bold text-secondary-foreground hover:opacity-90 disabled:opacity-50 cursor-pointer">Add as the app's Mind (Plan)</button>
                        <button type="button" @click="briefMind = null" class="text-[11px] font-semibold text-muted-foreground hover:text-foreground">Skip</button>
                        <span x-show="briefMindStatus" class="text-[11px] text-muted-foreground" x-text="briefMindStatus"></span>
                    </div>
                    <p class="mt-1 text-[10px] text-muted-foreground">Applies only when the app has no Mind yet — an existing Mind is never overwritten; it is edited in Plan.</p>
                </div>
            </div>
            <div class="mb-4 flex w-fit items-center gap-0.5 rounded-full bg-muted p-1" role="tablist" aria-label="Design views">
                <button type="button" role="tab" @click="setDesignView('blueprint')"
                        :class="designView === 'blueprint' ? 'bg-background text-foreground shadow-sm font-semibold' : 'text-muted-foreground hover:text-foreground'"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs transition"><x-ui.icon name="icon:design" /> Blueprint</button>
                <button type="button" role="tab" @click="setDesignView('schema')"
                        :class="designView === 'schema' ? 'bg-background text-foreground shadow-sm font-semibold' : 'text-muted-foreground hover:text-foreground'"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs transition"><x-ui.icon name="icon:schema" /> Schema</button>
            </div>
            <div x-show="designView === 'blueprint'">
                <div x-show="!designLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Design…</div>
                <div class="md:hidden desktop-recommended-gate rounded-xl border border-border bg-card p-4" data-mobile-tier="desktop-recommended">
                    <p class="text-sm font-semibold text-foreground">Desktop recommended for Design</p>
                    <p class="mt-1 text-xs text-muted-foreground">The blueprint canvas is optimized for a larger screen. Switch to Plan or Manage on this device.</p>
                </div>
                <div id="one-studio-design" class="hidden md:block" x-show="designLoaded"></div>
            </div>
            <div x-show="designView === 'schema'" x-cloak>
                <div x-show="!schemaLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Schema…</div>
                <div class="md:hidden desktop-recommended-gate rounded-xl border border-border bg-card p-4" data-mobile-tier="desktop-recommended">
                    <p class="text-sm font-semibold text-foreground">Desktop recommended for Schema</p>
                    <p class="mt-1 text-xs text-muted-foreground">The field-and-relation canvas needs a larger screen. Use the read-only summary or open Design on desktop.</p>
                </div>
                <div id="one-studio-schema" class="hidden md:block" x-show="schemaLoaded"></div>
            </div>
        </div>
        {{-- OPERATE: lazy-mounted panel (health, backups, audit, access) --}}
        <div x-show="mode === 'operate'" x-cloak>
            <div x-show="!operateLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Operate…</div>
            <div id="one-studio-operate" x-show="operateLoaded"></div>
        </div>
        {{-- PLAN: lazy-mounted panel (the Mind) --}}
        <div x-show="mode === 'plan'" x-cloak>
            <div x-show="!planLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Plan…</div>
            <div id="one-studio-plan" x-show="planLoaded"></div>
        </div>
        {{-- HISTORY: lazy-mounted panel (declaration ledger, diff, revert) --}}
        <div x-show="mode === 'history'" x-cloak>
            <div x-show="!historyLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading History…</div>
            <div id="one-studio-history" x-show="historyLoaded"></div>
        </div>
        {{-- CREATE + MANAGE share one mounted wizard panel; the shell mode drives its tab. --}}
        <div x-show="mode === 'create' || mode === 'manage'" x-cloak>
            <div x-show="!wizardLoaded" class="py-12 text-center text-sm text-muted-foreground">Loading Studio…</div>
            <div id="one-studio-wizard" x-show="wizardLoaded"></div>
        </div>
    </main>
</div>

<script>
/* The Design editor's component factory ships as a shared, cacheable
   package asset instead of inline panel code (~113 KB per Design load).
   mountDesign awaits this loader before initializing the panel; the
   shell also prefetches it so Design usually opens instantly. */
window.__loadDesignFactory = window.__loadDesignFactory || function () {
    if (window.blueprintStudio) return Promise.resolve(window.blueprintStudio);
    if (window.__designFactoryPromise) return window.__designFactoryPromise;
    window.__designFactoryPromise = new Promise(function (resolve, reject) {
        var s = document.createElement('script');
        s.src = '/laraslice/studio/blueprint/design-factory';
        s.onload = function () { window.blueprintStudio ? resolve(window.blueprintStudio) : reject(new Error('design factory asset did not define the editor')); };
        s.onerror = function () { reject(new Error('design factory failed to load')); };
        document.head.appendChild(s);
    }).catch(function (e) {
        /* Never cache a rejection: a transient load failure must not
           poison every later Design open in this page (R31). */
        window.__designFactoryPromise = null;
        throw e;
    });
    return window.__designFactoryPromise;
};

/* Fix-pass F-3: when a panel fetch fails with a server-rendered
   Studio fragment (the missing-slice 404 carries the "Slice not
   found" explanation and the did-you-mean suggestions), show THAT
   to the user instead of collapsing every failure into a generic
   "Could not load …" line — the suggestion used to be computed
   server-side and then thrown away by the shell's error path.
   Only bodies that are recognisably Studio fragments are injected;
   anything else (framework error pages, empty bodies) falls back
   to the generic message. */
window.__lsPanelError = window.__lsPanelError || async function (el, res, label) {
    try {
        const body = await res.text();
        if (res.status === 404 && body && body.indexOf('Slice not found') !== -1) {
            el.innerHTML = body;
            return;
        }
    } catch (e) { /* fall through to the generic message */ }
    el.innerHTML = '<p class="text-sm text-destructive">Could not load ' + label + '.</p>';
};

window.__lsCopyText = window.__lsCopyText || async function (text) {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    const copied = document.execCommand('copy');
    ta.remove();
    return copied;
};
</script>
<script>
function oneStudioShell(initialMode, hasSlices, sliceCount) {
    const allowed = ['home', 'port', 'design', 'create', 'manage', 'plan', 'operate', 'history'];
    const start = allowed.includes(initialMode) ? initialMode : 'home';
    return {
        mode: start,
        hasSlices: !!hasSlices,
        sliceCount: sliceCount || 0,
        portLoaded: false,
        planLoaded: false,
        operateLoaded: false,
        historyLoaded: false,
        designLoaded: false,
        _designMounting: null,
        _designGen: 0,
        wizardLoaded: false,
        wizardMountedTabs: { create: false, manage: false },
        schemaLoaded: false,
        ensureWizardFactory() {
            if (typeof window.larasliceWizard === 'function') return Promise.resolve(window.larasliceWizard);
            if (window.__wizardFactoryPromise) return window.__wizardFactoryPromise;
            window.__wizardFactoryPromise = new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = @js(route('laraslice.studio.wizard_factory'));
                s.onload = () => typeof window.larasliceWizard === 'function' ? resolve(window.larasliceWizard) : reject(new Error('wizard factory did not define editor'));
                s.onerror = () => reject(new Error('wizard factory failed to load'));
                document.head.appendChild(s);
            });
            return window.__wizardFactoryPromise;
        },
        designView: new URLSearchParams(window.location.search).get('view') === 'schema' ? 'schema' : 'blueprint',
        kickoffText: '',
        kickoffBrief: '',
        briefDrafting: false,
        briefDraftStatus: '',
        briefMind: null,
        briefMindHandle: '',
        briefMindStatus: '',
        briefMindBusy: false,
        modes: [
            { id: 'port', key: '1', icon: 'icon:port', label: 'Port' },
            { id: 'design', key: '2', icon: 'icon:design', label: 'Design' },
            { id: 'create', key: '3', icon: 'icon:create', label: 'Create' },
            { id: 'manage', key: '4', icon: 'icon:manage', label: 'Manage' },
            { id: 'plan', key: '5', icon: 'icon:plan', label: 'Plan' },
            { id: 'operate', key: '6', icon: 'icon:operate', label: 'Operate' },
            { id: 'history', key: '7', icon: 'icon:history', label: 'History' },
        ],
        init() {
            if (window.__loadDesignFactory) window.__loadDesignFactory().catch(() => {});
            window.__oneStudioSetMode = (id) => this.setMode(id);
            window.__oneStudioDesignSlice = (slice) => this.reloadDesignWithSlice(slice);
            if (this.mode === 'port') {
                this.mountPort();
            }
            if (this.mode === 'design') {
                if (this.designView === 'schema') { this.mountSchema(); } else { this.mountDesign(); }
            }
            if (this.mode === 'create' || this.mode === 'manage') {
                this.mountWizard(this.mode);
            }
            if (this.mode === 'plan') {
                this.mountPlan();
            }
            if (this.mode === 'operate') {
                this.mountOperate();
            }
            if (this.mode === 'history') {
                this.mountHistory();
            }
            document.addEventListener('keydown', (e) => {
                if (!(e.metaKey || e.ctrlKey)) return;
                const t = e.target;
                if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
                if (e.key === '0') { e.preventDefault(); this.setMode('home'); }
                const m = this.modes.find(x => x.key === e.key);
                if (m) { e.preventDefault(); this.setMode(m.id); }
            });
        },
        setMode(id) {
            if (!allowed.includes(id)) return;
            this.mode = id;
            const url = new URL(window.location.href);
            url.searchParams.set('mode', id);
            history.replaceState({}, '', url.pathname + url.search);
            if (id === 'port') {
                this.mountPort();
            }
            if (id === 'design') {
                if (this.designView === 'schema') { this.mountSchema(); } else { this.mountDesign(); }
            }
            if (id === 'create' || id === 'manage') {
                this.mountWizard(id);
            }
            if (id === 'plan') {
                this.mountPlan();
            }
            if (id === 'operate') {
                this.mountOperate();
            }
            if (id === 'history') {
                this.mountHistory();
            }
        },
        startFromText() {
            const text = (this.kickoffText || '').trim();
            if (text) {
                try { sessionStorage.setItem('laraslice_kickoff', text); } catch (e) {}
            }
            this.setMode('design');
        },
        dismissKickoff() {
            this.kickoffBrief = '';
            try { sessionStorage.removeItem('laraslice_kickoff'); } catch (e) {}
        },
        async draftBlueprintFromBrief() {
            if (!this.kickoffBrief || this.briefDrafting) return;
            this.briefDrafting = true;
            this.briefDraftStatus = 'Drafting from your brief… this can take up to a minute.';
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch('/laraslice/studio/blueprint/draft-from-brief', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ brief: this.kickoffBrief }),
                });
                const data = await res.json();
                if (data.drafted && data.source) {
                    try { sessionStorage.setItem('laraslice_drafted_blueprint', data.source); } catch (e) {}
                    this.briefMind = data.mind || null;
                    this.briefMindHandle = data.handle || '';
                    this.briefMindStatus = '';
                    this.briefDraftStatus = 'Draft ready — review every field in Design before generating. Nothing was written.';
                    await this.reloadDesignWithSlice(null);
                } else {
                    this.briefDraftStatus = data.reason || 'Drafting failed.';
                }
            } catch (e) {
                this.briefDraftStatus = 'Drafting failed (network). The brief is still here — try again.';
            } finally {
                this.briefDrafting = false;
            }
        },
        async applyBriefMind() {
            if (!this.briefMindHandle || this.briefMindBusy) return;
            this.briefMindBusy = true;
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const res = await fetch('/laraslice/studio/mind-seed/apply', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ handle: this.briefMindHandle }),
                });
                const data = await res.json();
                if (data.applied) {
                    this.briefMindStatus = 'Mind saved — open Plan (⌘5) to review and complete it.';
                    this.briefMind = null;
                } else {
                    this.briefMindStatus = data.reason || 'The Mind seed could not be applied.';
                }
            } catch (e) {
                this.briefMindStatus = 'Applying the Mind seed failed (network) — try again.';
            } finally {
                this.briefMindBusy = false;
            }
        },
        setDesignView(v) {
            this.designView = v;
            const url = new URL(window.location.href);
            url.searchParams.set('view', v);
            history.replaceState({}, '', url.pathname + url.search);
            if (v === 'schema') { this.mountSchema(); } else { this.mountDesign(); }
        },
        async mountSchema() {
            if (this.schemaLoaded) return;
            const el = document.getElementById('one-studio-schema');
            if (!el) return;
            const res = await fetch(@js(route('laraslice.studio.panel', ['mode' => 'schema'])), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await window.__lsPanelError(el, res, 'Schema');
                this.schemaLoaded = true;
                return;
            }
            const html = await res.text();
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) {
                    s.src = oldScript.src;
                } else {
                    s.textContent = oldScript.textContent;
                }
                document.body.appendChild(s);
                oldScript.remove();
            });
            this.schemaLoaded = true;
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                window.Alpine.initTree(el);
            }
        },
        async mountOperate() {
            if (this.operateLoaded) return;
            const el = document.getElementById('one-studio-operate');
            if (!el) return;
            const res = await fetch(@js(route('laraslice.studio.panel', ['mode' => 'operate'])), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await window.__lsPanelError(el, res, 'Operate');
                this.operateLoaded = true;
                return;
            }
            const html = await res.text();
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) { s.src = oldScript.src; } else { s.textContent = oldScript.textContent; }
                oldScript.replaceWith(s);
            });
            this.operateLoaded = true;
            this.$nextTick(() => { if (window.Alpine) window.Alpine.initTree(el); });
        },
        async mountHistory() {
            if (this.historyLoaded) return;
            const el = document.getElementById('one-studio-history');
            if (!el) return;
            const res = await fetch(@js(route('laraslice.studio.panel', ['mode' => 'history'])), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await window.__lsPanelError(el, res, 'History');
                this.historyLoaded = true;
                return;
            }
            const html = await res.text();
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) { s.src = oldScript.src; } else { s.textContent = oldScript.textContent; }
                oldScript.replaceWith(s);
            });
            this.historyLoaded = true;
            this.$nextTick(() => { if (window.Alpine) window.Alpine.initTree(el); });
        },
        async mountPlan() {
            if (this.planLoaded) return;
            const el = document.getElementById('one-studio-plan');
            if (!el) return;
            const res = await fetch(@js(route('laraslice.studio.panel', ['mode' => 'plan'])), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await window.__lsPanelError(el, res, 'Plan');
                this.planLoaded = true;
                return;
            }
            const html = await res.text();
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) { s.src = oldScript.src; } else { s.textContent = oldScript.textContent; }
                oldScript.replaceWith(s);
            });
            this.planLoaded = true;
            this.$nextTick(() => { if (window.Alpine) window.Alpine.initTree(el); });
        },
        async mountPort() {
            if (this.portLoaded) return;
            const el = document.getElementById('one-studio-port');
            if (!el) return;
            const res = await fetch(@js(route('laraslice.studio.panel', ['mode' => 'port'])), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                await window.__lsPanelError(el, res, 'Port');
                this.portLoaded = true;
                return;
            }
            const html = await res.text();
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) {
                    s.src = oldScript.src;
                } else {
                    s.textContent = oldScript.textContent;
                }
                document.body.appendChild(s);
                oldScript.remove();
            });
            this.portLoaded = true;
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                window.Alpine.initTree(el);
            }
        },
        async reloadDesignWithSlice(slice) {
            // In-shell slice switch: keep the shell, sidebar
            // and scroll context; swap only the Design
            // fragment and record the slice in the URL so a
            // refresh or shared link lands on the same slice.
            const params = new URLSearchParams(window.location.search);
            params.set('mode', 'design');
            if (slice) { params.set('slice', slice); } else { params.delete('slice'); }
            history.replaceState(null, '', window.location.pathname + '?' + params.toString());
            const el = document.getElementById('one-studio-design');
            if (el) { el.innerHTML = '<p class="text-sm text-muted-foreground">Loading Design…</p>'; }
            this.designLoaded = false;
            this._designGen++;
            await this.mountDesign();
        },
        async mountDesign() {
            if (this.designLoaded) return;
            /* Re-entrancy guard (R31): concurrent opens share one
               mount; a slice switch during the mount bumps _designGen,
               the stale mount aborts before injecting, and this
               continuation re-mounts for the new slice. */
            if (this._designMounting) {
                return this._designMounting.then(() => this.designLoaded ? undefined : this.mountDesign());
            }
            this._designMounting = this._mountDesignOnce(this._designGen)
                .finally(() => { this._designMounting = null; });
            return this._designMounting;
        },
        async _mountDesignOnce(gen) {
            const el = document.getElementById('one-studio-design');
            if (!el) return;
            // Forward studio deep-link params (slice / template / source) to the panel.
            const src = new URLSearchParams(window.location.search);
            const fwd = new URLSearchParams();
            ['slice', 'template', 'source', 'load_port'].forEach(k => { if (src.get(k)) fwd.set(k, src.get(k)); });
            try {
                if (sessionStorage.getItem('laraslice_load_port') === '1') { fwd.set('load_port', '1'); sessionStorage.removeItem('laraslice_load_port'); }
                const brief = sessionStorage.getItem('laraslice_kickoff');
                if (brief) { this.kickoffBrief = brief; }
            } catch (e) {}
            const base = @js(route('laraslice.studio.panel', ['mode' => 'design']));
            const url = fwd.toString() ? base + '?' + fwd.toString() : base;
            /* Race guard (R31, 141 JS errors): Alpine's MutationObserver
               initializes x-data the moment markup lands in the DOM, so
               injecting the panel before window.blueprintStudio exists
               cascades "blueprintStudio is not defined" through every
               binding. Fetch and factory load run in parallel, but the
               markup is injected only after BOTH resolve. */
            const factoryPromise = window.__loadDesignFactory
                ? window.__loadDesignFactory()
                : Promise.resolve(null);
            const res = await fetch(url, {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) {
                factoryPromise.catch(() => {});
                await window.__lsPanelError(el, res, 'Design');
                if (gen === this._designGen) this.designLoaded = true;
                return;
            }
            const html = await res.text();
            try {
                await factoryPromise;
            } catch (e) {
                el.innerHTML = '<p class="text-sm text-destructive">The Design editor failed to load. Check your connection, then open Design again.</p>';
                return;
            }
            if (gen !== this._designGen) return;
            el.innerHTML = html;
            el.querySelectorAll('script').forEach((oldScript) => {
                const s = document.createElement('script');
                if (oldScript.src) {
                    s.src = oldScript.src;
                } else {
                    s.textContent = oldScript.textContent;
                }
                document.body.appendChild(s);
                oldScript.remove();
            });
            this.designLoaded = true;
            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                window.Alpine.initTree(el);
            }
            window.dispatchEvent(new CustomEvent('laraslice:design-mounted'));
        },
        async mountWizard(firstMode) {
            const targetKey = firstMode === 'manage' ? 'manage' : 'create';
            const el = document.getElementById('one-studio-wizard');
            if (!el) return;

            if (this.wizardLoaded && this.wizardMountedTabs[targetKey]) {
                this.syncWizardTab();
                return;
            }

            const src = new URLSearchParams(window.location.search);
            const fwd = new URLSearchParams();
            ['slice', 'tab'].forEach(k => { if (src.get(k)) fwd.set(k, src.get(k)); });
            const base = @js(route('laraslice.studio.panel', ['mode' => '__MODE__'])).replace('__MODE__', targetKey);

            try {
                await this.ensureWizardFactory();
            } catch (e) {
                el.innerHTML = '<p class="text-sm text-destructive">Could not load wizard factory script.</p>';
                return;
            }

            if (!this.wizardLoaded) {
                const url = base + (fwd.toString() ? '?' + fwd.toString() : '');
                const res = await fetch(url, {
                    headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) {
                    await window.__lsPanelError(el, res, 'Studio panel');
                    this.wizardLoaded = true;
                    return;
                }
                const html = await res.text();
                el.innerHTML = html;
                el.querySelectorAll('script').forEach((oldScript) => {
                    const s = document.createElement('script');
                    if (oldScript.src) { s.src = oldScript.src; } else { s.textContent = oldScript.textContent; }
                    document.body.appendChild(s);
                    oldScript.remove();
                });
                this.wizardLoaded = true;
                this.wizardMountedTabs[targetKey] = true;
                if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                    window.Alpine.initTree(el);
                }
                this.syncWizardTab();
                return;
            }

            // Second split fragment lazy-loaded inside shared #laraslice-wizard-root
            fwd.set('inner', '1');
            const res = await fetch(base + '?' + fwd.toString(), {
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) return;
            const html = await res.text();
            this.wizardMountedTabs[targetKey] = true;
            const wroot = el.querySelector('#laraslice-wizard-root');
            if (wroot) {
                const tmp = document.createElement('div');
                tmp.innerHTML = html;
                const frag = tmp.firstElementChild;
                if (frag) {
                    const modals = wroot.querySelector('#wizard-shared-modals');
                    if (modals) {
                        wroot.insertBefore(frag, modals);
                    } else {
                        wroot.appendChild(frag);
                    }
                    if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                        window.Alpine.initTree(frag);
                    }
                }
            }
            this.syncWizardTab();
        },
        syncWizardTab() {
            const root = document.getElementById('laraslice-wizard-root');
            if (!root || !window.Alpine || typeof window.Alpine.$data !== 'function') return;
            try {
                const data = window.Alpine.$data(root);
                if (!data) return;
                data.mainTab = this.mode === 'manage' ? 'studio' : 'wizard';
            } catch (e) {}
        },
    };
}
</script>
@endsection

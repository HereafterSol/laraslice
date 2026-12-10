<div x-data="planStudio()" class="bg-background">
    <div class="flex flex-wrap items-start justify-between gap-3 pb-4">
        <div class="max-w-3xl">
            <h2 class="text-base font-bold text-foreground">Plan — the Mind of this system</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Intent, in plain language: structured, ID-backed actors, roles, journeys, metrics, and operations.
                Actor renames propagate automatically to bound journeys. Slices (the Heart) stay the runtime truth.
                @if($mindPath) <span class="font-mono">{{ str_replace(base_path().'/', '', $mindPath) }}</span> @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if(!empty($isLegacyFormat))
                <button type="button" @click="migrateLegacyPlan()" :disabled="busy"
                    class="min-h-6 min-w-6 rounded-lg border border-warning/40 bg-warning/10 px-3 py-1.5 text-xs font-semibold text-warning hover:opacity-90 cursor-pointer">
                    <x-ui.icon name="icon:sparkles" /> Migrate legacy pipe Plan to ID-backed records
                </button>
            @endif
            @if($mind === null)
                <p class="rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-xs font-semibold text-warning">No Mind yet. Run <span class="font-mono">php artisan slice:plan:draft</span> to draft one from discovered slices, or save below to create it.</p>
            @endif
        </div>
    </div>

    @if($mind !== null)
        <div class="grid items-start gap-4 lg:grid-cols-3 pb-6">
            <div class="rounded-xl border border-border bg-card p-4">
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Actors</h3>
                <ul class="mt-2 space-y-2">
                    @foreach($structured['actors'] ?? [] as $actor)
                        <li class="text-sm">
                            <span class="font-semibold text-foreground">{{ $actor['name'] ?? '' }}</span>
                            <span class="text-muted-foreground">· {{ $actor['kind'] ?? '' }}</span>
                            <span class="ms-1 rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">{{ $actor['id'] ?? '' }}</span>
                            <p class="text-xs text-muted-foreground">{{ $actor['description'] ?? '' }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Journeys</h3>
                <ul class="mt-2 space-y-2">
                    @foreach($structured['journeys'] ?? [] as $journey)
                        <li class="text-sm">
                            <span class="font-semibold text-foreground">{{ $journey['name'] ?? '' }}</span>
                            <span class="ms-1 rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">{{ $journey['actor'] ?? '' }}</span>
                            <p class="text-xs text-muted-foreground">{{ implode(' → ', (array) ($journey['steps'] ?? [])) }}</p>
                            <p class="text-xs text-muted-foreground italic">{{ $journey['outcome'] ?? '' }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-xl border border-border bg-card p-4">
                <h3 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Operations</h3>
                <ul class="mt-2 space-y-1">
                    @foreach((array) ($mind['operations'] ?? []) as $key => $value)
                        <li class="text-sm"><span class="font-semibold text-foreground">{{ $key }}</span>
                            <span class="text-muted-foreground">— {{ is_array($value) ? json_encode($value) : $value }}</span></li>
                    @endforeach
                </ul>
                @if(! empty($mind['roles']['overrides']))
                    <h3 class="mt-4 text-xs font-bold uppercase tracking-wide text-muted-foreground">Role overrides</h3>
                    <p class="mt-1 text-xs text-muted-foreground">{{ $mind['roles']['overrides'] }}</p>
                @endif
            </div>
        </div>
    @endif

    <form @submit.prevent="preview()" class="space-y-6">
        <div class="rounded-xl border border-border bg-card p-4">
            <label class="text-xs font-bold uppercase tracking-wide text-muted-foreground" for="plan-purpose">Purpose</label>
            <textarea id="plan-purpose" x-model="structured.purpose" @input="syncStructuredToRaw()" rows="2" class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground">{{ $form['purpose'] }}</textarea>
        </div>

        {{-- Structured Actors --}}
        <section class="rounded-xl border border-border bg-card p-4" aria-labelledby="plan-actors-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3">
                <div>
                    <h3 id="plan-actors-heading" class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Actors (ID-backed records)</h3>
                    <p class="text-[11px] text-muted-foreground">Renaming an actor updates all journeys bound by its stable ID.</p>
                </div>
                <button type="button" @click="addActor()" class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted cursor-pointer">
                    + Add actor
                </button>
            </div>
            <div class="space-y-2">
                <template x-for="(actor, idx) in structured.actors" :key="actor.id">
                    <div class="grid gap-2 rounded-lg border border-border bg-background p-2.5 md:grid-cols-[120px_1fr_130px_2fr_auto] items-center">
                        <span class="font-mono text-[10px] text-muted-foreground truncate" :title="actor.id" x-text="actor.id"></span>
                        <input type="text" x-model="actor.name" @input="syncActorRename(actor)" placeholder="Actor name" aria-label="Actor name" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                        <select x-model="actor.kind" @change="syncStructuredToRaw()" aria-label="Actor kind" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground">
                            <option value="external">external</option>
                            <option value="internal">internal</option>
                        </select>
                        <input type="text" x-model="actor.description" @input="syncStructuredToRaw()" placeholder="What they do" aria-label="Actor description" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                        <button type="button" @click="removeActor(idx)" aria-label="Remove actor" class="min-h-6 min-w-6 rounded-md border border-border px-2 py-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                            <x-ui.icon name="icon:delete" />
                        </button>
                    </div>
                </template>
                <p x-show="structured.actors.length === 0" class="text-xs text-muted-foreground">No actors defined yet.</p>
            </div>
        </section>

        {{-- Structured Roles --}}
        <section class="rounded-xl border border-border bg-card p-4" aria-labelledby="plan-roles-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3">
                <h3 id="plan-roles-heading" class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Roles (Clubs)</h3>
                <button type="button" @click="addRole()" class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted cursor-pointer">
                    + Add role
                </button>
            </div>
            <div class="space-y-2">
                <template x-for="(role, idx) in structured.roles" :key="role.id">
                    <div class="grid gap-2 rounded-lg border border-border bg-background p-2.5 md:grid-cols-[120px_1fr_2fr_auto] items-center">
                        <span class="font-mono text-[10px] text-muted-foreground truncate" x-text="role.id"></span>
                        <input type="text" x-model="role.name" @input="syncStructuredToRaw()" placeholder="Role name" aria-label="Role name" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                        <input type="text" :value="(role.permissions || []).join(', ')" @input="role.permissions = $event.target.value.split(',').map(s => s.trim()).filter(Boolean); syncStructuredToRaw()" placeholder="Comma-separated permissions" aria-label="Role permissions" class="rounded-md border border-input bg-background px-2.5 py-1.5 font-mono text-xs text-foreground" />
                        <button type="button" @click="removeRole(idx)" aria-label="Remove role" class="min-h-6 min-w-6 rounded-md border border-border px-2 py-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                            <x-ui.icon name="icon:delete" />
                        </button>
                    </div>
                </template>
            </div>
        </section>

        {{-- Structured Journeys bound by actor_id --}}
        <section class="rounded-xl border border-border bg-card p-4" aria-labelledby="plan-journeys-heading">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3">
                <div>
                    <h3 id="plan-journeys-heading" class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Journeys (bound by Actor ID)</h3>
                    <p class="text-[11px] text-muted-foreground">Each journey references an actor by stable ID so actor renames stay intact.</p>
                </div>
                <button type="button" @click="addJourney()" class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted cursor-pointer">
                    + Add journey
                </button>
            </div>

            <div class="space-y-3">
                <template x-for="(journey, jIdx) in structured.journeys" :key="journey.id">
                    <div class="rounded-lg border border-border bg-background p-3 space-y-2">
                        <div class="grid gap-2 md:grid-cols-[110px_1fr_180px_1fr_auto] items-center">
                            <span class="font-mono text-[10px] text-muted-foreground truncate" x-text="journey.id"></span>
                            <input type="text" x-model="journey.name" @input="onJourneysMutated()" placeholder="Journey name" aria-label="Journey name" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs font-semibold text-foreground" />
                            <select x-model="journey.actor_id" @change="bindJourneyActor(journey)" aria-label="Journey actor" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground">
                                <option value="">Unassigned actor…</option>
                                <template x-for="actor in structured.actors" :key="actor.id">
                                    <option :value="actor.id" x-text="actor.name"></option>
                                </template>
                            </select>
                            <input type="text" x-model="journey.outcome" @input="onJourneysMutated()" placeholder="Outcome" aria-label="Journey outcome" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                            <button type="button" @click="removeJourney(jIdx)" aria-label="Remove journey" class="min-h-6 min-w-6 rounded-md border border-border px-2 py-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                                <x-ui.icon name="icon:delete" />
                            </button>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5 ps-2">
                            <span class="text-[11px] font-semibold text-muted-foreground">Steps:</span>
                            <template x-for="(step, sIdx) in journey.steps" :key="sIdx">
                                <div class="flex items-center gap-1 rounded-md border border-border bg-card px-2 py-1">
                                    <input type="text" x-model="journey.steps[sIdx]" @input="onJourneysMutated()" aria-label="Journey step" class="min-w-28 bg-transparent text-xs text-foreground focus:outline-none" />
                                    <button type="button" @click="journey.steps.splice(sIdx, 1); onJourneysMutated()" aria-label="Remove step" class="min-h-6 min-w-6 rounded px-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                                        <x-ui.icon name="icon:close" />
                                    </button>
                                </div>
                            </template>
                            <button type="button" @click="journey.steps.push('Next step'); onJourneysMutated()" class="min-h-6 min-w-6 rounded-md border border-dashed border-border px-2 py-1 text-[11px] font-semibold text-muted-foreground hover:text-foreground cursor-pointer">
                                + Step
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-border bg-muted/30 p-3">
                <span class="text-[11px] font-semibold text-foreground"><x-ui.icon name="icon:sparkles" /> Propose with AI:</span>
                <input type="text" x-model="proposeText" @keydown.enter.prevent="proposeJourneys()" placeholder="e.g. Add a journey where a Client pays an invoice online" aria-label="AI journey instruction" class="min-w-64 flex-1 rounded-lg border border-input bg-background px-3 py-1.5 text-xs text-foreground" />
                <button type="button" @click="proposeJourneys()" :disabled="proposeBusy" class="min-h-6 min-w-6 rounded-lg bg-secondary px-3 py-1.5 text-[11px] font-bold text-secondary-foreground hover:opacity-90 disabled:opacity-50 cursor-pointer">Propose journeys</button>
                <span x-show="proposeStatus" class="text-[11px] text-muted-foreground" x-text="proposeStatus"></span>
            </div>

            <div class="mt-3 rounded-xl border border-border bg-muted/30 p-3">
                <p class="text-[11px] font-semibold text-foreground"><x-ui.icon name="icon:compass" /> Quick journey builder</p>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    <input type="text" x-model="jbName" placeholder="Journey name — e.g. Client pays an invoice" aria-label="Quick journey name" class="rounded-lg border border-input bg-background px-3 py-1.5 text-xs text-foreground" />
                    <select x-model="jbActorId" aria-label="Quick journey actor" class="rounded-lg border border-input bg-background px-3 py-1.5 text-xs text-foreground">
                        <option value="">Choose an actor…</option>
                        <template x-for="actor in structured.actors" :key="actor.id">
                            <option :value="actor.id" x-text="actor.name"></option>
                        </template>
                    </select>
                </div>
                <div class="mt-2 space-y-1.5">
                    <template x-for="(step, i) in jbSteps" :key="i">
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-bold text-muted-foreground" x-text="(i + 1) + '.'"></span>
                            <input type="text" x-model="jbSteps[i]" placeholder="Step — e.g. Open Invoices" aria-label="Quick step text" class="flex-1 rounded-lg border border-input bg-background px-3 py-1.5 text-xs text-foreground" />
                            <button type="button" @click="jbSteps.splice(i, 1)" x-show="jbSteps.length > 1" aria-label="Remove builder step" class="min-h-6 min-w-6 rounded px-1.5 text-xs font-bold text-muted-foreground hover:text-destructive cursor-pointer">
                                <x-ui.icon name="icon:close" />
                            </button>
                        </div>
                    </template>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <button type="button" @click="jbSteps.push('')" class="min-h-6 min-w-6 text-[11px] font-semibold text-muted-foreground hover:text-foreground cursor-pointer">+ Add a step</button>
                    <input type="text" x-model="jbOutcome" placeholder="Outcome — e.g. The invoice is marked paid" aria-label="Quick journey outcome" class="min-w-56 flex-1 rounded-lg border border-input bg-background px-3 py-1.5 text-xs text-foreground" />
                    <button type="button" @click="addJourneyFromBuilder()" class="min-h-6 min-w-6 rounded-lg bg-secondary px-3 py-1.5 text-[11px] font-bold text-secondary-foreground hover:opacity-90 cursor-pointer">Add journey</button>
                    <span x-show="jbStatus" class="text-[11px] text-muted-foreground" x-text="jbStatus"></span>
                </div>
            </div>
        </section>

        {{-- Structured Success Metrics & Operations --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-border bg-card p-4" aria-labelledby="plan-metrics-heading">
                <div class="flex items-center justify-between pb-3">
                    <h3 id="plan-metrics-heading" class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Success metrics</h3>
                    <button type="button" @click="addMetric()" class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-semibold text-foreground hover:bg-muted cursor-pointer">+ Add metric</button>
                </div>
                <div class="space-y-2">
                    <template x-for="(metric, mIdx) in structured.metrics" :key="metric.id">
                        <div class="grid gap-2 grid-cols-[1fr_1fr_auto] items-center">
                            <input type="text" x-model="metric.name" @input="syncStructuredToRaw()" placeholder="Metric name" aria-label="Metric name" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                            <input type="text" x-model="metric.target" @input="syncStructuredToRaw()" placeholder="Target" aria-label="Metric target" class="rounded-md border border-input bg-background px-2.5 py-1.5 text-xs text-foreground" />
                            <button type="button" @click="structured.metrics.splice(mIdx, 1); syncStructuredToRaw()" aria-label="Remove metric" class="min-h-6 min-w-6 rounded-md border border-border px-2 py-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                                <x-ui.icon name="icon:delete" />
                            </button>
                        </div>
                    </template>
                </div>
            </section>

            <section class="rounded-xl border border-border bg-card p-4" aria-labelledby="plan-ops-heading">
                <div class="flex items-center justify-between pb-3">
                    <h3 id="plan-ops-heading" class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Operations</h3>
                    <button type="button" @click="addOperation()" class="min-h-6 min-w-6 rounded-lg border border-border bg-background px-2.5 py-1 text-xs font-semibold text-foreground hover:bg-muted cursor-pointer">+ Add policy</button>
                </div>
                <div class="space-y-2">
                    <template x-for="(op, oIdx) in structured.operations" :key="oIdx">
                        <div class="grid gap-2 grid-cols-[1fr_2fr_auto] items-center">
                            <input type="text" x-model="op.key" @input="syncStructuredToRaw()" placeholder="key" aria-label="Operation key" class="rounded-md border border-input bg-background px-2.5 py-1.5 font-mono text-xs text-foreground" />
                            <input type="text" x-model="op.value" @input="syncStructuredToRaw()" placeholder="value" aria-label="Operation value" class="rounded-md border border-input bg-background px-2.5 py-1.5 font-mono text-xs text-foreground" />
                            <button type="button" @click="structured.operations.splice(oIdx, 1); syncStructuredToRaw()" aria-label="Remove operation" class="min-h-6 min-w-6 rounded-md border border-border px-2 py-1 text-xs text-muted-foreground hover:text-destructive cursor-pointer">
                                <x-ui.icon name="icon:delete" />
                            </button>
                        </div>
                    </template>
                </div>
            </section>
        </div>

        {{-- Raw import / advanced DSL view --}}
        <details class="rounded-xl border border-border bg-card p-4">
            <summary class="cursor-pointer text-xs font-bold uppercase tracking-wide text-muted-foreground">
                Import / Edit Raw DSL (pipe-delimited compatibility view)
            </summary>
            <div class="mt-3 space-y-3">
                <p class="text-[11px] text-muted-foreground">Paste legacy pipe-delimited lines below and click <strong>Parse raw DSL into structured records</strong> to import them cleanly with stable IDs.</p>
                <div>
                    <label class="text-xs font-semibold text-muted-foreground" for="plan-actors">Actors — Name | internal/external | Description</label>
                    <textarea id="plan-actors" x-model="form.actors" rows="2" class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-xs text-foreground">{{ $form['actors'] ?? '' }}</textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-muted-foreground" for="plan-roles">Roles — Name | perm1, perm2</label>
                    <textarea id="plan-roles" x-model="form.roles" rows="2" class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-xs text-foreground">{{ $form['roles'] }}</textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-muted-foreground" for="plan-journeys">Journeys — Name | Actor | Step &gt; Step | Outcome</label>
                    <textarea id="plan-journeys" x-model="form.journeys" rows="3" class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-xs text-foreground">{{ $form['journeys'] }}</textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-muted-foreground" for="plan-metrics">Success metrics — Name | target</label>
                    <textarea id="plan-metrics" x-model="form.metrics" rows="2" class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-xs text-foreground">{{ $form['metrics'] ?? '' }}</textarea>
                </div>
                <div>
                    <label class="text-xs font-semibold text-muted-foreground" for="plan-operations">Operations — key: value</label>
                    <textarea id="plan-operations" x-model="form.operations" rows="2" class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 font-mono text-xs text-foreground">{{ $form['operations'] }}</textarea>
                </div>
                <button type="button" @click="importRawDsl()" class="min-h-6 min-w-6 rounded-lg border border-border bg-secondary px-3 py-1.5 text-xs font-bold text-secondary-foreground hover:opacity-90 cursor-pointer">
                    Parse raw DSL into structured records
                </button>
            </div>
        </details>

        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="min-h-6 min-w-6 rounded-lg bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90 cursor-pointer" :disabled="busy">Preview diff</button>
            <button type="button" @click="save()" x-show="diff !== null" class="min-h-6 min-w-6 rounded-lg border border-border bg-card px-4 py-2 text-xs font-bold text-foreground hover:bg-muted cursor-pointer" :disabled="busy">Save the Mind</button>
            <span x-show="saved" class="text-xs font-semibold text-success">Saved — structured Mind records updated; the Heart stays runtime truth.</span>
        </div>

        <pre x-show="diff !== null" x-text="diff" class="overflow-x-auto rounded-xl border border-border bg-muted/40 p-4 font-mono text-[11px] leading-relaxed"></pre>

        <div x-show="impact && impact.has_mind" x-cloak class="rounded-2xl border border-border bg-card p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h4 class="text-xs font-bold uppercase tracking-wide text-muted-foreground">Impact — what these journeys touch</h4>
                <span class="text-[11px] text-muted-foreground" x-text="impact ? (impact.pages + ' pages in ' + impact.sections + ' sections · sources: Mind + slice navigation') : ''"></span>
            </div>
            <ul class="mt-2 space-y-1.5">
                <template x-for="j in (impact && impact.candidate ? impact.candidate.journeys : (impact ? impact.journeys : []))" :key="j.name">
                    <li class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-semibold text-foreground" x-text="j.name"></span>
                        <span class="text-muted-foreground" x-text="j.actor"></span>
                        <template x-if="impact && impact.candidate && impact.candidate.added.includes(j.name)"><span class="rounded bg-success/15 px-1.5 py-0.5 text-[10px] font-bold text-success">NEW</span></template>
                        <span class="ms-auto text-muted-foreground" x-show="j.covered" x-text="j.linked + '/' + j.steps + ' steps linked · ' + j.slices.join(', ')"></span>
                        <span class="ms-auto font-semibold text-warning" x-show="!j.covered">No surface yet — intent only</span>
                    </li>
                </template>
            </ul>
            <p class="mt-2 text-[11px] text-muted-foreground" x-show="impact && impact.candidate && impact.candidate.removed.length" x-text="(impact && impact.candidate) ? 'Saving removes: ' + impact.candidate.removed.join(', ') + ' — their surfaces stay; the declared intent goes.' : ''"></p>
            <p class="mt-1 text-[10px] text-muted-foreground">Step→slice linking follows the App Flow rule: a step is linked when its text names a slice's navigation label.</p>
        </div>
    </form>
</div>

<script>
function planStudio() {
    return {
        structured: @js($structured),
        form: {
            purpose: @js($form['purpose']),
            actors: @js($form['actors'] ?? ''),
            roles: @js($form['roles']),
            journeys: @js($form['journeys']),
            metrics: @js($form['metrics'] ?? ''),
            operations: @js($form['operations']),
        },
        diff: null,
        busy: false,
        saved: false,
        impact: null,
        init() { this.loadImpact(); },
        makeId(prefix, label, list) {
            const slug = (label || 'item').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 20) || 'item';
            const used = new Set((list || []).map(x => x.id));
            let cand = prefix + '_' + slug, n = 2;
            while (used.has(cand)) { cand = prefix + '_' + slug + '_' + n++; }
            return cand;
        },
        addActor() {
            const id = this.makeId('act', 'actor', this.structured.actors);
            this.structured.actors.push({ id, name: 'New Actor', kind: 'external', description: '' });
            this.syncStructuredToRaw();
        },
        removeActor(idx) {
            const removed = this.structured.actors.splice(idx, 1)[0];
            if (removed) {
                (this.structured.journeys || []).forEach(j => {
                    if (j.actor_id === removed.id) { j.actor_id = ''; }
                });
            }
            this.syncStructuredToRaw();
        },
        syncActorRename(actor) {
            (this.structured.journeys || []).forEach(j => {
                if (j.actor_id === actor.id) {
                    j.actor = actor.name;
                }
            });
            this.syncStructuredToRaw();
            this.loadImpact();
        },
        bindJourneyActor(journey) {
            const actor = (this.structured.actors || []).find(a => a.id === journey.actor_id);
            if (actor) { journey.actor = actor.name; }
            this.onJourneysMutated();
        },
        addRole() {
            const id = this.makeId('role', 'role', this.structured.roles);
            this.structured.roles.push({ id, name: 'New Role', permissions: [] });
            this.syncStructuredToRaw();
        },
        removeRole(idx) {
            this.structured.roles.splice(idx, 1);
            this.syncStructuredToRaw();
        },
        addJourney() {
            const id = this.makeId('jrn', 'journey', this.structured.journeys);
            const firstActor = this.structured.actors[0] || null;
            this.structured.journeys.push({
                id,
                name: 'New Journey',
                actor_id: firstActor ? firstActor.id : '',
                actor: firstActor ? firstActor.name : '',
                steps: ['Open dashboard'],
                outcome: 'Completed',
            });
            this.onJourneysMutated();
        },
        removeJourney(idx) {
            this.structured.journeys.splice(idx, 1);
            this.onJourneysMutated();
        },
        addMetric() {
            const id = this.makeId('met', 'metric', this.structured.metrics);
            this.structured.metrics.push({ id, name: 'New Metric', target: '' });
            this.syncStructuredToRaw();
        },
        addOperation() {
            this.structured.operations.push({ key: 'sla', value: '99.9%' });
            this.syncStructuredToRaw();
        },
        onJourneysMutated() {
            this.syncStructuredToRaw();
            this.loadImpact();
        },
        syncStructuredToRaw() {
            this.form.purpose = this.structured.purpose || '';
            this.form.actors = (this.structured.actors || []).map(a => `${a.name} | ${a.kind} | ${a.description || ''}`).join('\n');
            this.form.roles = (this.structured.roles || []).map(r => `${r.name} | ${(r.permissions || []).join(', ')}`).join('\n');
            this.form.journeys = (this.structured.journeys || []).map(j => `${j.name} | ${j.actor || ''} | ${(j.steps || []).join(' > ')} | ${j.outcome || ''}`).join('\n');
            this.form.metrics = (this.structured.metrics || []).map(m => `${m.name} | ${m.target || ''}`).join('\n');
            this.form.operations = (this.structured.operations || []).filter(o => o.key).map(o => `${o.key}: ${o.value ?? ''}`).join('\n');
        },
        async importRawDsl() {
            this.busy = true;
            const res = await fetch(@js(route('laraslice.studio.plan_migrate')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                body: JSON.stringify({ form: this.form, persist: false }),
            });
            const data = await res.json();
            if (data.structured) {
                this.structured = data.structured;
                this.syncStructuredToRaw();
                await this.loadImpact();
            }
            this.busy = false;
        },
        async migrateLegacyPlan() {
            this.busy = true;
            const res = await fetch(@js(route('laraslice.studio.plan_migrate')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                body: '{}',
            });
            const data = await res.json();
            if (data.structured) {
                this.structured = data.structured;
                this.syncStructuredToRaw();
                this.saved = true;
                await this.loadImpact();
            }
            this.busy = false;
        },
        async loadImpact() {
            try {
                const res = await fetch(@js(route('laraslice.studio.plan_impact')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                    body: JSON.stringify({ structured: this.structured, journeys: this.form.journeys }),
                });
                this.impact = await res.json();
            } catch (e) { /* impact is best-effort */ }
        },
        proposeText: '',
        proposeStatus: '',
        proposeBusy: false,
        async proposeJourneys() {
            if (this.proposeBusy || !this.proposeText.trim()) return;
            this.proposeBusy = true;
            this.proposeStatus = 'Asking the AI…';
            try {
                const res = await fetch(@js(route('laraslice.studio.plan_propose_journeys')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                    body: JSON.stringify({ instruction: this.proposeText }),
                });
                const data = await res.json();
                if (data.proposed && data.lines && data.lines.length) {
                    const current = (this.form.journeys || '').replace(/\s+$/, '');
                    this.form.journeys = (current ? current + '\n' : '') + data.lines.join('\n');
                    await this.importRawDsl();
                    this.proposeText = '';
                    this.proposeStatus = 'Added ' + data.lines.length + ' proposed journey(s) — review the diff below, then Save.';
                    await this.preview();
                } else {
                    this.proposeStatus = data.reason || 'No proposal came back.';
                }
            } catch (e) {
                this.proposeStatus = 'Proposing failed (network) — try again.';
            } finally {
                this.proposeBusy = false;
            }
        },
        jbName: '',
        jbActorId: '',
        jbSteps: [''],
        jbOutcome: '',
        jbStatus: '',
        addJourneyFromBuilder() {
            const name = this.jbName.trim();
            const steps = this.jbSteps.map(s => s.trim()).filter(s => s !== '');
            const actor = (this.structured.actors || []).find(a => a.id === this.jbActorId);
            if (name === '') { this.jbStatus = 'Give the journey a name first.'; return; }
            if (!actor) { this.jbStatus = 'Choose who takes this journey (the actor).'; return; }
            if (steps.length === 0) { this.jbStatus = 'Add at least one step — what happens, in plain words.'; return; }
            const exists = (this.structured.journeys || []).some(j => j.name.toLowerCase() === name.toLowerCase());
            if (exists) { this.jbStatus = '"' + name + '" is already in the journeys above.'; return; }
            this.structured.journeys.push({
                id: this.makeId('jrn', name, this.structured.journeys),
                name,
                actor_id: actor.id,
                actor: actor.name,
                steps,
                outcome: this.jbOutcome.trim(),
            });
            this.jbName = ''; this.jbSteps = ['']; this.jbOutcome = '';
            this.jbStatus = 'Added "' + name + '" — see it in the Impact card below, then Preview diff.';
            this.onJourneysMutated();
        },
        async post(url) {
            this.syncStructuredToRaw();
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                body: JSON.stringify(Object.assign({}, this.form, { structured: this.structured })),
            });
            return res.json();
        },
        async preview() {
            this.busy = true; this.saved = false;
            const data = await this.post(@js(route('laraslice.studio.plan_preview')));
            this.diff = data.diff === '' ? '(no changes)' : data.diff;
            this.busy = false;
            await this.loadImpact();
        },
        async save() {
            this.busy = true;
            const data = await this.post(@js(route('laraslice.studio.plan_save')));
            if (data.structured) { this.structured = data.structured; this.syncStructuredToRaw(); }
            this.saved = true; this.busy = false;
            await this.loadImpact();
        },
    };
}
</script>

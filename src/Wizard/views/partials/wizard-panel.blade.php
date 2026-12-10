@php
    $resolvedTab = old('tab', $initialTab ?? (request()->query('tab') ?: (request()->routeIs('*studio*') ? 'studio' : 'wizard')));
    $panelMode = $panelMode ?? 'all';
    $innerOnly = (bool) ($innerOnly ?? false);
@endphp

@if ($innerOnly)
    @if ($panelMode === 'create')
        @include('laraslice::partials.create-panel')
    @elseif ($panelMode === 'manage')
        @include('laraslice::partials.manage-panel')
    @endif
@else
<script>
window.larasliceWizardConfig = Object.assign({}, window.larasliceWizardConfig || {}, @js([
    'initialTab' => $resolvedTab,
    'namespace' => config('laraslice.slices_namespace', 'App\\Slices'),
    'csrfToken' => csrf_token(),
    'routes' => [
        'preview_studio_config' => route('laraslice.wizard.preview_studio_config'),
        'save_studio_config' => route('laraslice.wizard.save_studio_config'),
        'sync_manifest' => route('laraslice.wizard.sync_manifest'),
        'blueprint' => route('laraslice.wizard.blueprint'),
        'slices' => route('laraslice.wizard.slices'),
        'slice_show' => url('/laraslice/wizard/slices'),
        'slice_impact' => route('laraslice.wizard.slice_impact'),
    ],
]));
</script>
@if (! ($deferFactory ?? false))
<script src="{{ route('laraslice.studio.wizard_factory') }}"></script>
@endif

<div id="laraslice-wizard-root" class="space-y-6" x-data="larasliceWizard(@js($resolvedTab))">
    @if ($panelMode !== 'manage')
        @include('laraslice::partials.create-panel')
    @endif

    @if ($panelMode !== 'create')
        @include('laraslice::partials.manage-panel')
    @endif

    @include('laraslice::partials.wizard-modals')
</div>
@endif

{{-- Shared <head> for the standalone sign-in pages; pass $title --}}
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title }}</title>
{{-- Styling/JS come from the host app's own Vite build — never a third-party
     CDN: a sign-in screen must render fully styled on offline and
     self-hosted installs too, and its Alpine-driven passkey UI must boot
     without network access. The guard keeps the package's own test
     environment (no host build) rendering instead of throwing. --}}
{{-- Theme runtime contract: same pre-paint restorer as the app
     shell; sign-in is a fixed-dark surface, so brand dimensions
     apply but mode is pinned dark (no light flash, color-scheme
     matches the slate chrome). --}}
<meta name="color-scheme" content="light dark">
{!! \LaraSlice\Support\ThemeRuntime::restorerScriptTag(\LaraSlice\Support\SettingsUi::savedTheme(), null, true) !!}
@if(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif
<style>
    [x-cloak] { display: none !important; }
</style>

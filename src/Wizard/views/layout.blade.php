<!DOCTYPE html>
<html class="h-full scroll-smooth dark" dir="{{ in_array(app()->getLocale(), ['ar','ur','fa','he','ps','sd'], true) ? 'rtl' : 'ltr' }}" lang="{{ str_replace('_','-',app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>LaraSlice Studio</title>
    {{-- Styling/JS come from the host app's own Vite build — never a third-party
         CDN: the Studio is the framework's showcase surface and must render on
         offline and self-hosted installs too. The Studio keeps its dark identity
         through the host theme's .dark palette (the <html> class above); its
         amber primary is scoped to this page through the theme variables,
         replacing the old CDN Tailwind config. --}}
    {{-- Theme runtime contract: brand dimensions + fixed-dark identity. --}}
    <meta name="color-scheme" content="dark">
    {!! \LaraSlice\Support\ThemeRuntime::restorerScriptTag(\LaraSlice\Support\SettingsUi::savedTheme(), null, true) !!}
    @if(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <style>
        :root {
            --primary: oklch(0.769 0.166 70.08); /* Studio amber, formerly #f59e0b */
            --primary-foreground: oklch(0.145 0 0);
            --ring: oklch(0.769 0.166 70.08);
        }
        [x-cloak] { display: none !important; }
        code, pre, .font-mono { font-family: var(--font-mono); }
    </style>
</head>
<body class="min-h-screen bg-background text-foreground antialiased flex flex-col selection:bg-primary/20 selection:text-primary">

    <!-- Top Navigation Header -->
    <header class="sticky top-0 z-40 w-full bg-card/80 backdrop-blur-md border-b border-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <a href="{{ url('/') }}" class="flex items-center gap-2.5 group">
                    <div class="size-9 rounded-xl bg-primary text-primary-foreground font-black text-base flex items-center justify-center shadow-md">
                        LS
                    </div>
                    <div>
                        <div class="font-extrabold text-foreground tracking-tight text-sm flex items-center gap-2">
                            <span>LaraSlice Studio</span>
                            <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-primary/15 text-primary border border-primary/20 font-bold">v1.0</span>
                        </div>
                    </div>
                </a>
            </div>

            <div class="flex items-center gap-4 text-xs font-semibold">
                <a href="{{ url('/') }}" class="text-muted-foreground hover:text-foreground transition">Home</a>
                <a href="{{ route('laraslice.wizard') }}" class="{{ request()->routeIs('laraslice.wizard') && !request()->routeIs('laraslice.wizard.*') ? 'text-primary font-bold underline' : 'text-muted-foreground hover:text-foreground transition' }}">Wizard</a>
                <a href="{{ route('laraslice.wizard.blueprint') }}" class="{{ request()->routeIs('laraslice.wizard.blueprint*') ? 'text-primary font-bold underline' : 'text-muted-foreground hover:text-foreground transition' }}">Blueprint Studio</a>
                <a href="{{ route('laraslice.wizard.schema_studio') }}" class="{{ request()->routeIs('laraslice.wizard.schema_studio') ? 'text-primary font-bold underline' : 'text-muted-foreground hover:text-foreground transition' }} flex items-center gap-1.5">
                    <span>Schema Studio</span>
                    <span class="px-1.5 py-0.2 rounded bg-emerald-500/20 text-emerald-400 text-[9px] font-mono font-bold">2-Col</span>
                </a>
                <a href="{{ route('settings.ai') }}" class="text-muted-foreground hover:text-foreground transition flex items-center gap-1">
                    <span>AI Settings</span>
                </a>
                @if(Route::has('login'))
                    @auth
                        <span class="text-muted-foreground font-mono text-[11px]">{{ auth()->user()->email }}</span>
                    @else
                        <a href="{{ route('login') }}" class="px-3 py-1.5 rounded-lg bg-primary text-primary-foreground font-bold text-xs">Login</a>
                    @endauth
                @endif
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="flex-1 max-w-7xl w-full mx-auto p-4 sm:p-6 lg:p-8">
        @yield('content')
    </main>

    @include('laraslice-ui::ai-copilot-bubble')
</body>
</html>

<!DOCTYPE html>
<html class="h-full scroll-smooth dark" dir="{{ in_array(app()->getLocale(), ['ar','ur','fa','he','ps','sd'], true) ? 'rtl' : 'ltr' }}" lang="{{ str_replace('_','-',app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dev Studio')</title>
    {{-- Framework features the Studio page carries in its own right
         (not host chrome): the server-saved brand theme seed +
         pre-paint restorer (same block the starter head partial
         emits) and the AI copilot bubble (below, self-gating on its
         setting). Both were previously inherited from the host
         layout; the F-1 single-chrome fix emits them here so they
         survive without the host shell. --}}
    <script>window.__lsTheme = @json(\LaraSlice\Support\SettingsUi::savedTheme());</script>
    <script>
    (function() {
        try {
            const server = window.__lsTheme || {};
            const pick = (key) => (server[key] !== undefined && server[key] !== null && server[key] !== '') ? server[key] : localStorage.getItem('theme:' + key);
            const mode = localStorage.getItem('theme:mode') || 'light';
            const isDark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (isDark) { document.documentElement.classList.add('dark'); } else { document.documentElement.classList.remove('dark'); }
            const base = pick('base');
            if (base && base !== 'neutral') { document.documentElement.setAttribute('data-base', base); } else { document.documentElement.removeAttribute('data-base'); }
            const preset = pick('preset');
            if (preset && preset !== 'default') { document.documentElement.setAttribute('data-theme', preset); } else { document.documentElement.removeAttribute('data-theme'); }
            const radius = pick('radius');
            if (radius) { document.documentElement.setAttribute('data-radius', radius); }
            const font = pick('font');
            if (font && font !== 'sans') { document.documentElement.setAttribute('data-font', font); }
            const inputStyle = pick('inputStyle');
            if (inputStyle && inputStyle !== 'outline') { document.documentElement.setAttribute('data-input-style', inputStyle); }
            const soul = pick('soul');
            if (soul && soul !== 'default') { document.documentElement.setAttribute('data-soul', soul); } else { document.documentElement.removeAttribute('data-soul'); }
        } catch (e) {}
    })();
    </script>
    {{-- The Studio renders in its OWN document, never inside the host
         app's layout (fix-pass F-1). The previous shell preferred the
         host's `layouts.app` when one existed, so the host sidebar,
         host topbar and a second search box rendered around the
         Studio — two chromes, two searches — and "hiding" them
         depended on CSS cooperation from whatever copy of the layout
         the host had published. This layout is the whole document:
         one shell, one header (the Studio's own), one search.
         Styling/JS still come from the host app's own Vite build —
         never a third-party CDN — so the Studio renders on offline
         and self-hosted installs too. --}}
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
<body class="min-h-screen bg-background text-foreground antialiased font-sans text-sm selection:bg-primary/20 selection:text-primary">
    @yield('content')
    @include('laraslice-ui::ai-copilot-bubble')
</body>
</html>

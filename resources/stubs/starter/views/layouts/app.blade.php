@php
    // Kit resolution (LaraSlice\Support\Kit): the active kit
    // skins the APPLICATION (Mind design.kit / config / ?kit=);
    // platform surfaces keep the house identity. A kit is a
    // token + component-style layer over the standard markup —
    // the declarations underneath never change per kit.
    $activeKit = \LaraSlice\Support\Kit::current();

    // Soul emission (server-side, pre-paint): the saved brand
    // theme's soul (Settings → Theme) rides on <html> from the
    // first byte, so the enterprise register applies without a
    // post-boot flash. The head restorer keeps it in sync with
    // this browser's localStorage fallback.
    $activeSoul = \LaraSlice\Support\SettingsUi::savedTheme()['soul'] ?? null;
@endphp
<!DOCTYPE html>
<html class="h-full" dir="{{ in_array(app()->getLocale(), ['ar', 'ur', 'fa', 'he', 'ps', 'sd'], true) ? 'rtl' : 'ltr' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if($activeKit) data-kit="{{ $activeKit }}" @endif @if($activeSoul && $activeSoul !== 'default') data-soul="{{ $activeSoul }}" @endif>
    <head>
        @includeIf('layouts.partials.head')
        <style>
            [x-cloak] { display: none !important; }
            .studio-host [data-slot="sidebar"],
            .studio-host [data-studio-topbar],
            .studio-host [data-studio-search] { display: none !important; }
            .studio-host [data-slot="sidebar-inset"] { margin-inline: 0 !important; width: 100% !important; }
        </style>
        @if(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
        @if($activeKit && \LaraSlice\Support\Kit::stylesheet($activeKit))
            <link rel="stylesheet" href="{{ asset(\LaraSlice\Support\Kit::stylesheet($activeKit)) }}">
        @endif
    </head>
    <body class="min-h-screen bg-background text-foreground antialiased font-sans text-sm flex flex-col selection:bg-primary/20 selection:text-primary {{ request()->routeIs('laraslice.studio') ? 'studio-host' : '' }}"
          x-data="{
              searchOpen: false,
              themeMode: localStorage.getItem('theme:mode') || 'light',
              toggleTheme() {
                  this.themeMode = this.themeMode === 'dark' ? 'light' : 'dark';
                  localStorage.setItem('theme:mode', this.themeMode);
                  if (this.themeMode === 'dark') {
                      document.documentElement.classList.add('dark');
                  } else {
                      document.documentElement.classList.remove('dark');
                  }
              }
          }"
          @keydown.window.cmd.k.prevent="searchOpen = true"
          @keydown.window.ctrl.k.prevent="searchOpen = true"
          x-init="$watch('searchOpen', function (v) { if (v && window.__lsLoadPalette) { window.__lsLoadPalette(); } })">

                @php
            // Navigation structure (Stage C-1): assembled by
            // the framework — grouped items for the shell, the
            // raw slice list, and the group that owns the
            // current page (the only domain group shipped in
            // full; the rest load lazily on first expand).
            $navData = \LaraSlice\Support\NavStructure::build();
            $navSlices = $navData['slices'];
            $navMain = $navData['main'];
            $navActiveGroup = $navData['activeGroup'];
        @endphp

        @php
            $laraSliceVersion = class_exists(\Composer\InstalledVersions::class) && \Composer\InstalledVersions::isInstalled('hereafter/laraslice')
                ? ltrim((string) \Composer\InstalledVersions::getPrettyVersion('hereafter/laraslice'), 'v')
                : '1.0';

            // Slice Studio links only for users who may open it
            $canUseStudio = Route::has('laraslice.wizard') && auth()->check()
                && \LaraSlice\Core\Security\Access::allows(auth()->user(), 'studio.access');

            // AI Copilot is a declared capability (ai.copilot.use):
            // the bubble renders only for users who may use it —
            // its endpoints enforce the same permission.
            $canUseAi = auth()->check()
                && \LaraSlice\Core\Security\Access::allows(auth()->user(), 'ai.copilot.use');

@endphp

        <x-ui.sidebar-provider>
            <x-ui.sidebar>
                <x-ui.sidebar-header>
                    @if($activeKit === 'replica')
                    {{-- Replica shell: company switcher + signed-in user row (source chrome) --}}
                    <div class="flex items-center justify-between px-2 pt-1">
                        <span class="flex items-center gap-1.5 text-[15px] font-bold text-white">{{ config('app.name') }} <x-lucide-chevron-down class="size-4 opacity-70" /></span>
                        <x-lucide-layout-grid class="size-4 text-sidebar-foreground/70" />
                    </div>
                    <div class="flex items-center gap-2 px-2 pb-1 pt-2 text-[13px] text-sidebar-foreground">
                        <span class="size-2 shrink-0 rounded-full bg-emerald-500"></span>
                        <span class="truncate">{{ auth()->user()->name ?? 'Administrator' }}</span>
                    </div>
                    @else
                    {{-- Standard shell brand (Stage E): the app's
                         own identity, not the framework's version
                         switcher — the version rides quietly as
                         the subtitle. --}}
                    @php
                        $brandName = null;
                        try {
                            $brandName = \LaraSlice\Slices\Settings\Models\Setting::get('app_name');
                        } catch (\Throwable) {
                        }
                        if (! is_string($brandName) || trim($brandName) === '') {
                            $brandName = \LaraSlice\Support\SettingsUi::appName();
                        }
                        if ($brandName === 'Laravel') {
                            $brandName = 'LaraSlice';
                        }
                        $brandVersion = preg_match('/^\d+\.\d+\.\d+/', $laraSliceVersion) ? 'v'.$laraSliceVersion : null;
                    @endphp
                    <div class="flex items-center gap-2.5 px-2 py-1">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                            <x-lucide-layers class="size-4" />
                        </span>
                        <span class="min-w-0">
                            <span class="block truncate text-[13.5px] font-semibold leading-tight text-sidebar-foreground">{{ $brandName }}</span>
                            @if($brandVersion)
                            <span class="block text-[11px] leading-tight text-sidebar-foreground/55">{{ $brandVersion }}</span>
                            @endif
                        </span>
                    </div>
                    <div data-studio-search><x-block.search-form placeholder="Search slices, routes..." readonly @focus="searchOpen = true; $el.blur()" @click="searchOpen = true" /></div>
                    @endif
                    @includeIf('layouts.partials.admin-mode-switch')
                </x-ui.sidebar-header>
                <x-ui.sidebar-content class="gap-0">
                    {!! \LaraSlice\Support\NavHtml::cachedShell($navMain, $navActiveGroup) !!}
                    {!! \LaraSlice\Support\NavHtml::activeScript() !!}
                    {!! \LaraSlice\Support\NavHtml::lazyScript(route('laraslice.nav_group'), route('laraslice.nav_index')) !!}
                </x-ui.sidebar-content>
                <x-ui.sidebar-footer>
                    @if($activeKit === 'replica')
                    {{-- Replica shell: collapse affordance + app version (source chrome) --}}
                    <div class="flex w-full items-center justify-between px-1">
                        <x-lucide-chevrons-left class="size-4 text-sidebar-foreground/60" />
                        <span class="text-[11px] text-sidebar-foreground/50">v{{ $laraSliceVersion }}</span>
                    </div>
                    @else
                    <x-block.nav-user
                        name="{{ auth()->user()->name ?? 'Administrator' }}"
                        email="{{ auth()->user()->email ?? 'admin@laraslice.dev' }}"
                        avatar=""
                        fallback="{{ substr(auth()->user()->name ?? 'Admin', 0, 2) }}" />
                    @endif
                </x-ui.sidebar-footer>
                <x-ui.sidebar-rail />
            </x-ui.sidebar>

                <x-ui.sidebar-inset>
                    {{-- Site Header --}}
                    <header data-studio-topbar class="flex h-12 shrink-0 items-center gap-2 border-b border-border px-4 lg:px-6 bg-background/95 backdrop-blur-xs sticky top-0 z-30">
                        @if($activeKit === 'replica')
                        {{-- Replica shell topbar: title + breadcrumb left, setup + utilities right (source chrome) --}}
                        <x-ui.sidebar-trigger class="-ms-1" />
                        @php
                            $crumbMatch = null; $crumbLen = -1; $reqPath = '/'.trim(request()->path(), '/');
                            foreach ($navSlices as $s) {
                                $candidates = [[$s['label'] ?? $s['title'] ?? $s['name'] ?? '', $s['url'] ?? '']];
                                foreach (($s['children'] ?? []) as $c) { $candidates[] = [$c['label'] ?? '', $c['url'] ?? '']; }
                                foreach ($candidates as [$cLabel, $cUrl]) {
                                    $u = '/'.trim((string) parse_url((string) $cUrl, PHP_URL_PATH), '/');
                                    if ($u !== '' && $u !== '/' && ($reqPath === $u || str_starts_with($reqPath, $u.'/')) && strlen($u) > $crumbLen) {
                                        $crumbMatch = $cLabel; $crumbLen = strlen($u);
                                    }
                                }
                            }
                            $pageTitle = trim($__env->yieldPushContent('page-title')) ?: $crumbMatch;
                        @endphp
                        <div class="flex min-w-0 items-baseline gap-3">
                            <span class="truncate text-[16px] font-bold text-foreground">{{ $pageTitle }}</span>
                            <nav class="hidden items-center gap-1.5 whitespace-nowrap text-[12.5px] text-muted-foreground md:flex">
                                <a href="{{ Route::has('dashboard') ? route('dashboard') : url('/') }}" class="hover:text-foreground">Home</a>
                                @if($crumbMatch)
                                <span aria-hidden="true">•</span><span>{{ $crumbMatch }}</span>
                                @if($crumbMatch !== $pageTitle)
                                <span aria-hidden="true">•</span><span class="text-foreground/80">{{ $pageTitle }}</span>
                                @endif
                                @endif
                            </nav>
                        </div>
                        <div class="ms-auto flex items-center gap-1">
                            @php $spSummary = \LaraSlice\Support\SetupProgress::summary(auth()->user()); @endphp
                            @if($spSummary)
                            <a href="{{ route('checklist') }}" class="me-2 hidden items-center gap-2.5 lg:flex" title="Setup Progress">
                                <span class="text-[13px] text-muted-foreground">Setup Progress</span>
                                <span class="block h-1.5 w-28 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full bg-primary" style="width: {{ $spSummary['percent'] }}%"></span></span>
                                <span class="text-xs text-muted-foreground">{{ $spSummary['completed'] }}/{{ $spSummary['total'] }}</span>
                            </a>
                            @endif
                            <button type="button" @click="searchOpen = true" class="flex size-8 items-center justify-center rounded-lg text-muted-foreground transition hover:text-foreground" title="Search">
                                <x-lucide-search class="size-5" />
                            </button>
                            <x-layout.global-timer />
                            <x-layout.quick-create />
                        </div>
                        @else
                        <x-ui.sidebar-trigger class="-ms-1" />
                        <x-ui.separator orientation="vertical" class="me-2 data-[orientation=vertical]:h-4" />
                        
                        <x-ui.breadcrumb class="hidden sm:flex">
                            <x-ui.breadcrumb-list>
                                <x-ui.breadcrumb-item>
                                    <x-ui.breadcrumb-link href="{{ (Route::has('dashboard') ? route('dashboard') : url('/')) }}">Dashboard</x-ui.breadcrumb-link>
                                </x-ui.breadcrumb-item>
                                @php
                                    $activeSlice = null;
                                    $activeChild = null;
                                    foreach ($navSlices as $s) {
                                        if (!empty($s['children'])) {
                                            foreach ($s['children'] as $c) {
                                                if (!empty($c['active'])) {
                                                    $activeSlice = $s;
                                                    $activeChild = $c;
                                                    break 2;
                                                }
                                            }
                                        }
                                        if (!empty($s['active']) && !$activeSlice) {
                                            $activeSlice = $s;
                                        }
                                    }
                                @endphp
                                @if ($activeSlice)
                                    <x-ui.breadcrumb-separator />
                                    @if (!empty($activeSlice['group']))
                                        <x-ui.breadcrumb-item>
                                            <span class="text-muted-foreground">{{ $activeSlice['group'] }}</span>
                                        </x-ui.breadcrumb-item>
                                        <x-ui.breadcrumb-separator />
                                    @endif
                                    @if ($activeChild)
                                        <x-ui.breadcrumb-item>
                                            <x-ui.breadcrumb-link href="{{ $activeSlice['url'] }}">{{ $activeSlice['label'] ?? $activeSlice['title'] ?? $activeSlice['name'] ?? 'Slice' }}</x-ui.breadcrumb-link>
                                        </x-ui.breadcrumb-item>
                                        <x-ui.breadcrumb-separator />
                                        <x-ui.breadcrumb-item>
                                            <x-ui.breadcrumb-page>{{ $activeChild['label'] }}</x-ui.breadcrumb-page>
                                        </x-ui.breadcrumb-item>
                                    @else
                                        <x-ui.breadcrumb-item>
                                            <x-ui.breadcrumb-page>{{ $activeSlice['label'] ?? $activeSlice['title'] ?? $activeSlice['name'] ?? 'Slice' }}</x-ui.breadcrumb-page>
                                        </x-ui.breadcrumb-item>
                                    @endif
                                @endif
                            </x-ui.breadcrumb-list>
                        </x-ui.breadcrumb>

                        <div class="ms-auto flex items-center gap-2">
                            <x-layout.setup-progress />
                            <x-layout.global-timer />
                            <x-layout.quick-create />
                            <!-- Quick Search Button (Cmd+K) -->
                            <button type="button" @click="searchOpen = true"
                                    class="hidden md:flex items-center gap-2 px-3 py-1.5 rounded-lg border border-input bg-muted/30 text-muted-foreground hover:text-foreground text-xs transition cursor-pointer">
                                <x-lucide-search class="size-3.5" />
                                <span>Search slices, routes...</span>
                                <kbd class="px-1.5 py-0.5 rounded bg-muted text-[10px] font-mono border border-border">⌘K</kbd>
                            </button>

                            <!-- Notifications bell (gate-aware component) -->
                            <x-layout.notification-bell />

                            <!-- Theme Toggle (Light / Dark) -->
                            <button type="button" @click="toggleTheme()"
                                    class="size-8 rounded-lg border border-input bg-background hover:bg-muted text-muted-foreground hover:text-foreground flex items-center justify-center transition cursor-pointer"
                                    title="Toggle Dark / Light Mode">
                                <x-lucide-sun class="size-4 dark:hidden" />
                                <x-lucide-moon class="size-4 hidden dark:block" />
                                <span class="sr-only">Toggle theme</span>
                            </button>

                            <!-- Slice Wizard Quick Action -->
                            @if ($canUseStudio)
                            <x-ui.button href="{{ route('laraslice.wizard') }}" as="a" size="sm" class="hidden sm:inline-flex gap-1.5 shadow-xs">
                                <x-lucide-wand-2 class="size-3.5" />
                                <span>Studio</span>
                            </x-ui.button>
                            @endif
                        </div>
                        @endif
                    </header>

                    {{-- Filterbar stack: directory facet bands and overview
                         hub tab strips push here (layout kit). Without this
                         stack those bands silently never render. --}}
                    <div class="sticky top-12 z-20 min-w-0">@stack('filterbar')</div>

                    {{-- Main Content Body --}}
                    <main class="@container/main flex flex-1 flex-col gap-4 px-4 py-4 lg:px-6 lg:py-5 w-full">
                        @yield('content')
                        {{ $slot ?? '' }}
                    </main>
                </x-ui.sidebar-inset>
            </x-ui.sidebar-provider>

            <!-- Command Palette Modal (Cmd+K) -->
            <x-ui.command-dialog x-model="searchOpen">
                <x-ui.command>
                    <x-ui.command-input placeholder="Type a command or search slices..." />
                    <x-ui.command-list>
                        <x-ui.command-empty>No results found.</x-ui.command-empty>
                        <x-ui.command-group heading="Slices & Domains">
                            <div id="ls-palette-slices">
                                <div class="px-2 py-1.5 text-sm text-muted-foreground">Loading slices…</div>
                            </div>
                        </x-ui.command-group>
                        <x-ui.command-separator />
                        <x-ui.command-group heading="Quick Actions">
                            @if ($canUseStudio)
                            <x-ui.command-item href="{{ route('laraslice.wizard') }}">
                                <x-lucide-wand-2 class="size-4 me-2" />
                                <span>Open Slice Studio & Architecture Wizard</span>
                            </x-ui.command-item>
                            @endif
                            @if ($canUseStudio && Route::has('laraslice.wizard.schema_studio'))
                              <x-ui.command-item href="{{ route('laraslice.wizard.schema_studio') }}">
                                  <x-lucide-columns-2 class="size-4 me-2 text-emerald-400" />
                                  <span>Schema Studio (2-Column Visual Builder)</span>
                              </x-ui.command-item>
                            @endif
                            @if (Route::has('settings.ai') && auth()->check() && \LaraSlice\Core\Security\Access::allows(auth()->user(), ['ai.settings.view', 'ai.settings.edit', 'settings.view']))
                              <x-ui.command-item href="{{ route('settings.ai') }}">
                                  <x-lucide-sparkles class="size-4 me-2 text-indigo-400" />
                                  <span>AI Copilot & Model Settings</span>
                              </x-ui.command-item>
                            @endif

                            <x-ui.command-item href="{{ (Route::has('dashboard') ? route('dashboard') : url('/')) }}">
                                <x-lucide-layout-dashboard class="size-4 me-2" />
                                <span>Go to Dashboard Overview</span>
                            </x-ui.command-item>
                        </x-ui.command-group>
                    </x-ui.command-list>
                </x-ui.command>
            </x-ui.command-dialog>

            <x-ui.sonner />

            {{-- Global Double-Submit & Rapid Double-Click Protection --}}
            <script>
            (function () {
                // Prevent duplicate form submissions
                document.addEventListener('submit', function (e) {
                    var form = e.target;
                    if (!form || form.tagName !== 'FORM') return;

                    if (form.getAttribute('data-submitting') === 'true') {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        return false;
                    }

                    form.setAttribute('data-submitting', 'true');

                    var submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
                    setTimeout(function () {
                        submitButtons.forEach(function (btn) {
                            btn.disabled = true;
                            btn.classList.add('opacity-70', 'cursor-not-allowed', 'pointer-events-none');
                        });
                    }, 20);

                    // Safety fallback: re-enable after 8 seconds if navigation did not occur
                    setTimeout(function () {
                        form.removeAttribute('data-submitting');
                        submitButtons.forEach(function (btn) {
                            btn.disabled = false;
                            btn.classList.remove('opacity-70', 'cursor-not-allowed', 'pointer-events-none');
                        });
                    }, 8000);
                }, true);

                // Re-enable buttons on bfcache page restore
                window.addEventListener('pageshow', function () {
                    document.querySelectorAll('form[data-submitting]').forEach(function (form) {
                        form.removeAttribute('data-submitting');
                        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (btn) {
                            btn.disabled = false;
                            btn.classList.remove('opacity-70', 'cursor-not-allowed', 'pointer-events-none');
                        });
                    });
                });
            })();
            </script>
        {{-- Print mode (?print=1): a clean document surface for
             show pages — chrome hidden, print dialog opens on
             load. The media rules also make Ctrl+P anywhere
             produce the document without the app shell. --}}
        <style>
            @media print {
                aside, header, nav, [data-print-hide] { display: none !important; }
                main { margin: 0 !important; padding: 0 !important; }
            }
        </style>
        @if (request()->boolean('print'))
            <style>
                aside, header, nav, [data-print-hide] { display: none !important; }
                main { margin: 0 !important; }
                .ls-print-bar { position: fixed; top: 0; inset-inline: 0; z-index: 40; display: flex; gap: .75rem; align-items: center; padding: .6rem 1rem; background: #18181b; color: #fafafa; font-size: .85rem; }
                @media print { .ls-print-bar { display: none !important; } }
            </style>
            <div class="ls-print-bar">
                <span>Print view — use your browser's Print / Save as PDF to download this document.</span>
                <button type="button" onclick="window.print()" style="background:#fafafa;color:#18181b;border-radius:6px;padding:.3rem .8rem;font-weight:600;">Print / Save as PDF</button>
            </div>
            <script>
                window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 500); });
            </script>
        @endif
        {{-- Shared styled confirmation for destructive actions.
             window.lsConfirm(message, label) -> Promise<boolean>.
             Forms carrying data-ls-confirm, and legacy delete
             forms with onsubmit="return confirm('...')", are
             intercepted in the capture phase and re-submitted
             only when the user confirms — the styled successor
             of the native confirm, worded like the source
             systems' delete dialog. --}}
        <div x-data="{ lsMessage: '', lsLabel: 'Yes, Delete It!' }"
             @ls-confirm-ask.window="lsMessage = $event.detail.message; lsLabel = $event.detail.label || 'Yes, Delete It!'">
            <x-ui.alert-dialog id="ls-confirm">
                <x-ui.alert-dialog-content>
                    <x-ui.alert-dialog-header>
                        <x-ui.alert-dialog-title>Are you sure?</x-ui.alert-dialog-title>
                        <x-ui.alert-dialog-description>
                            <span x-text="lsMessage"></span>
                        </x-ui.alert-dialog-description>
                    </x-ui.alert-dialog-header>
                    <x-ui.alert-dialog-footer>
                        <x-ui.alert-dialog-cancel @click="window.__lsConfirmResolve && window.__lsConfirmResolve(false)">Cancel</x-ui.alert-dialog-cancel>
                        <x-ui.alert-dialog-action class="bg-rose-600 hover:bg-rose-500 text-white" @click="window.__lsConfirmResolve && window.__lsConfirmResolve(true)"><span x-text="lsLabel"></span></x-ui.alert-dialog-action>
                    </x-ui.alert-dialog-footer>
                </x-ui.alert-dialog-content>
            </x-ui.alert-dialog>
        </div>
        <script>
            (function () {
                window.lsConfirm = function (message, label) {
                    return new Promise(function (resolve) {
                        window.__lsConfirmResolve = resolve;
                        window.dispatchEvent(new CustomEvent('ls-confirm-ask', {
                            detail: {
                                message: message || 'You will not be able to recover the deleted record!',
                                label: label || 'Yes, Delete It!'
                            }
                        }));
                        window.dispatchEvent(new CustomEvent('open-alert-dialog-ls-confirm'));
                    });
                };
                document.addEventListener('submit', function (event) {
                    var form = event.target;
                    if (!(form instanceof HTMLFormElement)) { return; }
                    if (form.dataset.lsConfirmed === '1') { return; }
                    var message = form.getAttribute('data-ls-confirm');
                    if (message === null) {
                        var onsubmit = form.getAttribute('onsubmit') || '';
                        var match = onsubmit.match(/confirm\(\s*'([^']*)'\s*\)/) || onsubmit.match(/confirm\(\s*"([^"]*)"\s*\)/);
                        if (!match) { return; }
                        message = match[1];
                    }
                    event.preventDefault();
                    event.stopPropagation();
                    event.stopImmediatePropagation();
                    window.lsConfirm(message, form.getAttribute('data-ls-confirm-label') || undefined).then(function (ok) {
                        if (ok) {
                            form.dataset.lsConfirmed = '1';
                            form.submit();
                        }
                    });
                }, true);
            })();
        </script>
        @if ($canUseAi)
            <x-ui.ai-copilot-bubble />
        @endif
</body>
</html>

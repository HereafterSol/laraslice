<title>{{ config('app.name', 'LaraSlice') }} - Vertical Slice Architecture</title>
<meta charset="utf-8" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
<meta content="follow, index" name="robots" />
<link href="{{ url(request()->path()) }}" rel="canonical" />
<meta content="width=device-width, initial-scale=1, shrink-to-fit=no" name="viewport" />
<meta content="LaraSlice Modular Vertical Slice Enterprise Application" name="description" />

<!-- Theme runtime contract (Step 3): pre-paint restorer generated
     from LaraSlice\Support\ThemeRuntime — server brand theme >
     localStorage > contract default, allow-listed, no-flash.
     Mode (light/dark/system) stays personal. Do not hand-copy
     dimension logic into heads; change the contract table. -->
<meta name="color-scheme" content="light dark" />
{!! \LaraSlice\Support\ThemeRuntime::restorerScriptTag(\LaraSlice\Support\SettingsUi::savedTheme(), null, false, config('laraslice.theme_dark_mode', 'class')) !!}

<?php

declare(strict_types=1);

namespace LaraSlice\Support;

/**
 * Theme runtime contract (Design System programme, Step 3).
 *
 * ONE table drives every surface that touches the theme:
 *   - the pre-paint restorer (no-flash) emitted in <head>,
 *   - the Alpine theme store defaults/allow-lists
 *     (resources/stubs/starter/js/blatui-core.js mirrors this
 *     table; ThemeRuntimeContractTest fails on drift),
 *   - the server save endpoint's validation
 *     (ThemeWebController) and SettingsUi::savedTheme(),
 *   - the CSS dimension selectors in blatui.css (every allowed
 *     value must have a selector, every selector an allowed
 *     value — checked by the same test).
 *
 * Resolution order per brand dimension:
 *   server-saved (Settings → Theme) > localStorage > default.
 * `mode` is personal, never server-saved: localStorage only,
 * default `light`; `system` follows prefers-color-scheme.
 * An unrecognised value at ANY layer is ignored and resolution
 * falls through to the next layer (fallback, never a broken
 * attribute on <html>).
 *
 * Attribute emission: a dimension whose resolved value equals
 * its `omit` value emits NO attribute (the :root/.dark token
 * blocks already carry that look); every other value emits
 * `data-*="<value>"` BEFORE first paint, so the Alpine store
 * booting later changes nothing visually (no-flash invariant).
 * Defaults that differ from the CSS :root look (soul
 * `enterprise`, inputStyle `fill`) therefore DO emit an
 * attribute pre-paint — that is the fix for the historic
 * post-boot flip on radius/soul/inputStyle/shadow/spacing/
 * tracking/fontHeading.
 */
final class ThemeRuntime
{
    /** Contract version; bump on any table/semantics change. */
    public const CONTRACT_VERSION = '1.0.0';

    /**
     * dimension => [attr, default, omit, allowed]
     *
     * @var array<string, array{attr: string, default: string, omit: ?string, allowed: list<string>}>
     */
    public const DIMENSIONS = [
        'base' => [
            'attr' => 'data-base', 'default' => 'neutral', 'omit' => 'neutral',
            'allowed' => ['neutral', 'stone', 'zinc', 'slate', 'gray', 'mauve', 'olive', 'mist', 'taupe'],
        ],
        'preset' => [
            'attr' => 'data-theme', 'default' => 'default', 'omit' => 'default',
            'allowed' => ['default', 'amber', 'blue', 'cyan', 'emerald', 'fuchsia', 'green', 'indigo', 'lime', 'orange', 'pink', 'purple', 'red', 'rose', 'sky', 'teal', 'violet', 'yellow'],
        ],
        // Declared token default is 0.25rem (design-tokens/tokens.json,
        // DESIGN.md, blatui.css :root). The store historically
        // defaulted to the shadcn 0.625 while soul=enterprise
        // overrode it back to 0.25 — two defaults, one look.
        // Canonical default is now 0.25 everywhere; the effective
        // look of an untouched install does not change.
        'radius' => [
            'attr' => 'data-radius', 'default' => '0.25', 'omit' => null,
            'allowed' => ['0', '0.25', '0.3', '0.5', '0.625', '0.75', '1'],
        ],
        'font' => [
            'attr' => 'data-font', 'default' => 'sans', 'omit' => 'sans',
            'allowed' => ['sans', 'system', 'serif', 'mono', 'inter', 'geist', 'manrope', 'jakarta', 'space-grotesk', 'dm-sans', 'outfit', 'sora', 'lora', 'source-serif'],
        ],
        'fontHeading' => [
            'attr' => 'data-font-heading', 'default' => 'sans', 'omit' => 'sans',
            'allowed' => ['sans', 'system', 'serif', 'mono', 'inter', 'geist', 'manrope', 'jakarta', 'space-grotesk', 'dm-sans', 'outfit', 'sora', 'lora', 'source-serif'],
        ],
        'shadow' => [
            'attr' => 'data-shadow', 'default' => 'default', 'omit' => 'default',
            'allowed' => ['none', 'sm', 'default', 'lg', 'xl'],
        ],
        'spacing' => [
            'attr' => 'data-spacing', 'default' => 'default', 'omit' => 'default',
            'allowed' => ['compact', 'default', 'comfortable'],
        ],
        'tracking' => [
            'attr' => 'data-tracking', 'default' => 'normal', 'omit' => 'normal',
            'allowed' => ['tight', 'normal', 'wide'],
        ],
        'inputStyle' => [
            'attr' => 'data-input-style', 'default' => 'fill', 'omit' => 'outline',
            'allowed' => ['outline', 'fill', 'inset'],
        ],
        'soul' => [
            'attr' => 'data-soul', 'default' => 'enterprise', 'omit' => 'default',
            'allowed' => ['default', 'enterprise'],
        ],
    ];

    /** Personal mode values; never server-saved. */
    public const MODES = ['light', 'dark', 'system'];

    public const DEFAULT_MODE = 'light';

    /** @return list<string> brand dimension names, contract order */
    public static function dimensionNames(): array
    {
        return array_keys(self::DIMENSIONS);
    }

    public static function isAllowed(string $dimension, mixed $value): bool
    {
        return is_string($value)
            && isset(self::DIMENSIONS[$dimension])
            && in_array($value, self::DIMENSIONS[$dimension]['allowed'], true);
    }

    /**
     * Pure resolution mirror of the pre-paint restorer JS.
     * Fixtures: conformance/ui/theme-runtime-fixtures.json.
     *
     * @param  array<string, mixed>  $server  server-saved brand theme
     * @param  array<string, mixed>  $local  localStorage theme:* values (keys without prefix)
     * @return array{mode: string, dark: bool, values: array<string, string>, attrs: array<string, string>}
     */
    public static function resolve(array $server, array $local, bool $osDark = false): array
    {
        $mode = in_array($local['mode'] ?? null, self::MODES, true) ? $local['mode'] : self::DEFAULT_MODE;
        $dark = $mode === 'dark' || ($mode === 'system' && $osDark);

        $values = [];
        $attrs = [];
        foreach (self::DIMENSIONS as $dimension => $spec) {
            $value = $spec['default'];
            foreach ([$server[$dimension] ?? null, $local[$dimension] ?? null] as $candidate) {
                if (self::isAllowed($dimension, $candidate)) {
                    $value = $candidate;
                    break;
                }
            }
            $values[$dimension] = $value;
            if ($value !== $spec['omit']) {
                $attrs[$spec['attr']] = $value;
            }
        }

        return ['mode' => $mode, 'dark' => $dark, 'values' => $values, 'attrs' => $attrs];
    }

    /**
     * The pre-paint restorer <script> body, generated from the
     * contract table so heads never hand-copy dimension logic.
     * Emitted before any stylesheet-dependent paint; must stay
     * dependency-free, synchronous and exception-proof (blocked
     * localStorage, missing matchMedia, stale values).
     *
     * @param  array<string, string>  $serverTheme  SettingsUi::savedTheme()
     */
    public static function restorerScript(array $serverTheme, bool $fixedDark = false, mixed $darkMode = 'class'): string
    {
        $table = [];
        foreach (self::DIMENSIONS as $dimension => $spec) {
            $table[] = [$dimension, $spec['attr'], $spec['default'], $spec['omit'], $spec['allowed']];
        }
        $json = json_encode(
            ['server' => (object) $serverTheme, 'dims' => $table, 'modes' => self::MODES, 'defaultMode' => self::DEFAULT_MODE, 'fixedDark' => $fixedDark, 'darkMode' => in_array($darkMode, ['class', 'system'], true) ? $darkMode : (($darkMode === false || $darkMode === 'false') ? false : 'class')],
            JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return <<<JS
        (function(){try{
        var C={$json};window.__lsTheme=C.server;
        var ls=null;try{ls=window.localStorage;}catch(e){}
        var get=function(k){try{return ls?ls.getItem('theme:'+k):null;}catch(e){return null;}};
        var root=document.documentElement;
        var mode=get('mode');if(C.modes.indexOf(mode)<0)mode=C.darkMode==='system'?'system':C.defaultMode;if(C.darkMode===false)mode='light';
        var osDark=false;try{osDark=window.matchMedia('(prefers-color-scheme: dark)').matches;}catch(e){}
        var dark=C.fixedDark||mode==='dark'||(mode==='system'&&osDark);if(C.fixedDark)mode='dark';
        root.classList.toggle('dark',dark);
        root.style.colorScheme=dark?'dark':'light';
        root.setAttribute('data-mode',mode);
        C.dims.forEach(function(d){
          var v=d[2];
          var cand=[C.server[d[0]],get(d[0])];
          for(var i=0;i<cand.length;i++){if(cand[i]!=null&&d[4].indexOf(cand[i])>=0){v=cand[i];break;}}
          if(v===d[3])root.removeAttribute(d[1]);else root.setAttribute(d[1],v);
        });
        }catch(e){}})();
        JS;
    }

    /**
     * Restorer wrapped in a <script> tag, CSP-nonce aware.
     * Pass Vite::cspNonce() (or your CSP nonce) when the host
     * enforces script-src nonces; null emits a plain tag.
     *
     * @param  array<string, string>  $serverTheme
     */
    public static function restorerScriptTag(array $serverTheme, ?string $nonce = null, bool $fixedDark = false, mixed $darkMode = 'class'): string
    {
        $attr = $nonce !== null && $nonce !== '' ? ' nonce="'.htmlspecialchars($nonce, ENT_QUOTES).'"' : '';

        return '<script'.$attr.'>'.self::restorerScript($serverTheme, $fixedDark, $darkMode).'</script>';
    }
}

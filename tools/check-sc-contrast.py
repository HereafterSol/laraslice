#!/usr/bin/env python3
"""sc-* WCAG 2.1 AA contrast gate (WS5 baseline, Phase 0).

Usage: python3 tools/check-sc-contrast.py [--json] [--root DIR]

Checks, in light AND dark:
  1. design-tokens/tokens.json semantic role pairs (OKLCH) — text >= 4.5:1
  2. resources/assets/sc-design-system.css standalone fallbacks (hex in
     :root / .dark) — the single-file HTML seat has no token sheet, so the
     var() fallbacks ARE its theme and must pass on their own:
       text pairs >= 4.5:1 (incl. badge/alert soft backgrounds, modelled
       as the same sRGB color-mix the CSS declares), large/UI pairs and
       focus/border indicators >= 3:1 (WCAG 1.4.11 non-text contrast).
  3. resources/theme-editor/theme-editor.html themed presets — each
     curated preset applied over the editor light defaults exactly as
     preset() does (Object.assign(state.light, PRESETS[name])), plus the
     editor dark defaults, checked with the same pairs. Vars the editor
     does not set (surface-2, accent-soft, info, on-danger) take the
     values apply()/the CSS fallbacks give them.
Exit 1 on any failure. No writes. Stdlib only.
"""
import argparse, json, math, re, sys
from pathlib import Path

# ---------- colour maths ----------
def srgb_to_linear(c):  # c in 0..1 gamma-encoded
    return c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4

def luminance_rgb(rgb):  # rgb: (r,g,b) 0..1 gamma-encoded sRGB
    r, g, b = (srgb_to_linear(c) for c in rgb)
    return 0.2126 * r + 0.7152 * g + 0.0722 * b

def contrast(fg, bg):
    l1, l2 = luminance_rgb(fg), luminance_rgb(bg)
    return (max(l1, l2) + 0.05) / (min(l1, l2) + 0.05)

def hex_rgb(h):
    h = h.lstrip('#')
    if len(h) == 3:
        h = ''.join(c * 2 for c in h)
    return tuple(int(h[i:i+2], 16) / 255 for i in (0, 2, 4))

def mix(fg, pct, bg):
    """color-mix(in srgb, fg pct%, bg) — gamma-space mix, as CSS does."""
    p = pct / 100
    return tuple(fg[i] * p + bg[i] * (1 - p) for i in range(3))

def oklch_rgb(v):
    L, C, H = v['components']
    a, b = C * math.cos(math.radians(H)), C * math.sin(math.radians(H))
    l = L + 0.3963377774 * a + 0.2158037573 * b
    m = L - 0.1055613458 * a - 0.0638541728 * b
    s = L - 0.0894841775 * a - 1.2914855480 * b
    l3, m3, s3 = l ** 3, m ** 3, s ** 3
    lin = (4.0767416621 * l3 - 3.3077115913 * m3 + 0.2309699292 * s3,
           -1.2684380046 * l3 + 2.6097574011 * m3 - 0.3413193965 * s3,
           -0.0041960863 * l3 - 0.7034186147 * m3 + 1.7076147010 * s3)
    # linear -> gamma, clamped to gamut (matches generate-tokens.php clamp)
    return tuple(0.0 if c <= 0 else min(1.0, 1.055 * c ** (1 / 2.4) - 0.055) for c in lin)

# ---------- sources ----------
TOKEN_PAIRS = [  # (fg role, bg role) — every *-foreground on its surface
    ('foreground', 'background'), ('card-foreground', 'card'),
    ('popover-foreground', 'popover'), ('primary-foreground', 'primary'),
    ('secondary-foreground', 'secondary'), ('muted-foreground', 'muted'),
    ('muted-foreground', 'background'), ('muted-foreground', 'card'),
    ('accent-foreground', 'accent'), ('destructive-foreground', 'destructive'),
    ('success-foreground', 'success'), ('warning-foreground', 'warning'),
    ('info-foreground', 'info'), ('sidebar-foreground', 'sidebar'),
    ('sidebar-primary-foreground', 'sidebar-primary'),
    ('sidebar-accent-foreground', 'sidebar-accent'),
]

def token_checks(root):
    tokens = json.loads((root / 'design-tokens/tokens.json').read_text())['color']
    out = []
    for mode in ('light', 'dark'):
        def pick(name):
            tok = tokens[name]
            if mode == 'dark':
                return tok.get('$extensions', {}).get('com.laraslice.mode', {}).get('dark', tok['$value'])
            return tok['$value']
        for fg, bg in TOKEN_PAIRS:
            f, b = pick(fg), pick(bg)
            if 'alpha' in f or 'alpha' in b:
                continue
            out.append((f'tokens[{mode}]', f'{fg} on {bg}', contrast(oklch_rgb(f), oklch_rgb(b)), 4.5))
        for role, pct in (('success', 10), ('warning', 12), ('destructive', 8), ('info', 8)):
            fg = oklch_rgb(pick(role))
            soft = mix(fg, pct, oklch_rgb(pick('card')))
            out.append((f'tokens[{mode}]', f'{role} on {role}-soft (badge/alert)', contrast(fg, soft), 4.5))
    return out

def parse_sc_vars(css, selector):
    """--sc-* hex fallbacks inside the first `selector { ... }` block."""
    m = re.search(re.escape(selector) + r'\s*\{(.*?)\n\}', css, re.S)
    if not m:
        raise ValueError(f'{selector} block not found in sc-design-system.css')
    vars_ = {}
    for name, val in re.findall(r'(--sc-[a-z0-9-]+)\s*:\s*([^;]+);', m.group(1)):
        hexes = re.findall(r'#[0-9a-fA-F]{3,6}\b', val)
        if hexes:  # last hex = var() fallback (or the literal value)
            vars_[name] = hex_rgb(hexes[-1])
    return vars_

def sc_pair_checks(source, v, border_strong_pct):
    """The sc-* pair set for one resolved --sc-* var map (rgb tuples)."""
    out = []
    if True:
        def C(name):
            if name not in v:
                raise ValueError(f'{name} missing ({source})')
            return v[name]
        text = [  # (label, fg, bg)
            ('text on bg', C('--sc-text'), C('--sc-bg')),
            ('text on surface', C('--sc-text'), C('--sc-surface')),
            ('text on surface-2', C('--sc-text'), C('--sc-surface-2')),
            ('muted on bg', C('--sc-muted'), C('--sc-bg')),
            ('muted on surface', C('--sc-muted'), C('--sc-surface')),
            ('muted on surface-2', C('--sc-muted'), C('--sc-surface-2')),
            ('on-primary on primary (btn/toast/avatar)', C('--sc-on-primary'), C('--sc-primary')),
            ('on-accent on accent (btn-accent)', C('--sc-on-accent'), C('--sc-accent')),
            ('on-danger on danger (btn-danger)', C('--sc-on-danger'), C('--sc-danger')),
            ('primary link on surface', C('--sc-primary'), C('--sc-surface')),
            ('primary link on bg', C('--sc-primary'), C('--sc-bg')),
            ('text on accent-soft (badge-soft)', C('--sc-text'), C('--sc-accent-soft')),
        ]
        for role, pct in (('ok', 10), ('warn', 12), ('danger', 8), ('info', 8)):
            soft = mix(C(f'--sc-{role}'), pct, C('--sc-surface'))
            text.append((f'{role} on {role}-bg (badge/alert)', C(f'--sc-{role}'), soft))
            text.append((f'{role} text on surface (error/hint)', C(f'--sc-{role}'), C('--sc-surface')))
        for label, fg, bg in text:
            out.append((source, label, contrast(fg, bg), 4.5))
        border_strong = mix(C('--sc-text'), border_strong_pct, C('--sc-border'))
        nontext = [  # WCAG 1.4.11: >= 3:1 for UI component boundaries/focus
            ('focus outline primary vs bg', C('--sc-primary'), C('--sc-bg')),
            ('focus outline primary vs surface', C('--sc-primary'), C('--sc-surface')),
            ('input border-strong vs surface', border_strong, C('--sc-surface')),
            ('switch border-strong vs surface', border_strong, C('--sc-surface')),
        ]
        for label, fg, bg in nontext:
            out.append((source, label, contrast(fg, bg), 3.0))
    return out

def _border_strong_pct(css):
    return float(re.search(
        r'--sc-border-strong:\s*color-mix\(in srgb, var\(--sc-text\) ([\d.]+)%', css).group(1))

def sc_checks(root):
    css = (root / 'resources/assets/sc-design-system.css').read_text()
    light = parse_sc_vars(css, ':root')
    dark = {**light, **parse_sc_vars(css, '.dark')}  # .dark inherits unset vars
    pct = _border_strong_pct(css)
    return (sc_pair_checks('sc-css[light]', light, pct)
            + sc_pair_checks('sc-css[dark]', dark, pct))

def preset_checks(root):
    """Themed presets from the theme editor, gated like the house theme.

    preset() Object.assigns the preset over state.light only, so a preset
    is a light-mode theme; the editor dark defaults are gated as-is.
    """
    html = (root / 'resources/theme-editor/theme-editor.html').read_text()
    css = (root / 'resources/assets/sc-design-system.css').read_text()
    pct = _border_strong_pct(css)
    tok = re.search(r'const TOKENS=\[(.*?)\];', html, re.S).group(1)
    defaults = {mode: {} for mode in ('light', 'dark')}
    for key, light_hex, dark_hex in re.findall(
            r'\["([^"]+)","(#[0-9a-fA-F]{6})","(#[0-9a-fA-F]{6})"\]', tok):
        defaults['light'][key] = light_hex
        defaults['dark'][key] = dark_hex
    presets = {}
    block = re.search(r'const PRESETS=\{(.*?)\};', html, re.S).group(1)
    for name, body in re.findall(r'(\w+):\{([^}]+)\}', block):
        presets[name] = dict(re.findall(r'"?([\w-]+)"?\s*:\s*"(#[0-9a-fA-F]{6})"', body))
    if not presets:
        raise ValueError('no PRESETS parsed from theme-editor.html')

    def resolve(editor_vars, mode):
        # apply() adapter seam + vars the editor never sets (CSS fallbacks)
        v = {
            '--sc-bg': editor_vars['bg'], '--sc-surface': editor_vars['surface'],
            '--sc-surface-2': '#1a2942' if mode == 'dark' else '#eef1f6',
            '--sc-text': editor_vars['text'], '--sc-muted': editor_vars['muted'],
            '--sc-border': editor_vars['border'], '--sc-primary': editor_vars['primary'],
            '--sc-on-primary': editor_vars['primary-content'],
            '--sc-accent': editor_vars['accent'],
            '--sc-on-accent': editor_vars['accent-content'],
            '--sc-accent-soft': '#2a3d63' if mode == 'dark' else '#f7ecc8',
            '--sc-ok': editor_vars['ok'], '--sc-warn': editor_vars['warn'],
            '--sc-danger': editor_vars['danger'],
            '--sc-on-danger': '#0d1a33' if mode == 'dark' else '#ffffff',
            '--sc-info': '#84caff' if mode == 'dark' else '#175cd3',
        }
        return {k: hex_rgb(x) for k, x in v.items()}

    out = []
    for name, preset in presets.items():
        merged = {**defaults['light'], **preset}
        out += sc_pair_checks(f'preset[{name}]', resolve(merged, 'light'), pct)
    out += sc_pair_checks('preset[editor-dark]', resolve(defaults['dark'], 'dark'), pct)
    return out

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--json', action='store_true')
    ap.add_argument('--root', default=str(Path(__file__).resolve().parent.parent))
    args = ap.parse_args()
    root = Path(args.root)
    checks = token_checks(root) + sc_checks(root) + preset_checks(root)
    rows = [{'source': s, 'pair': p, 'ratio': round(r, 2), 'min': m, 'pass': r >= m}
            for s, p, r, m in checks]
    fails = [r for r in rows if not r['pass']]
    if args.json:
        print(json.dumps({'total': len(rows), 'pass': len(rows) - len(fails),
                          'fail': len(fails), 'checks': rows}, indent=1))
    else:
        for r in rows:
            print(f"{'ok  ' if r['pass'] else 'FAIL'} {r['source']:16} {r['pair']:48} {r['ratio']:5.2f} (min {r['min']})")
        print(f"contrast: {len(rows) - len(fails)}/{len(rows)} pass, {len(fails)} fail")
    return 1 if fails else 0

if __name__ == '__main__':
    sys.exit(main())

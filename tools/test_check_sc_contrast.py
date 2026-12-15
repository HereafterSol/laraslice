#!/usr/bin/env python3
"""Tests for check-sc-contrast.py + sc-* RTL logical-property law.

Run: python3 -m unittest tools.test_check_sc_contrast  (from repo root)
 or: python3 tools/test_check_sc_contrast.py
"""
import importlib.util, re, unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
spec = importlib.util.spec_from_file_location('check_sc_contrast', ROOT / 'tools/check-sc-contrast.py')
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)

class ContrastMath(unittest.TestCase):
    def test_black_on_white_is_21(self):
        self.assertAlmostEqual(gate.contrast((0, 0, 0), (1, 1, 1)), 21.0, places=1)
    def test_same_colour_is_1(self):
        self.assertAlmostEqual(gate.contrast((.5, .5, .5), (.5, .5, .5)), 1.0, places=6)
    def test_hex_and_mix(self):
        self.assertEqual(gate.hex_rgb('#fff'), (1.0, 1.0, 1.0))
        self.assertEqual(gate.mix((0, 0, 0), 50, (1, 1, 1)), (.5, .5, .5))
    def test_oklch_white_black(self):
        self.assertAlmostEqual(gate.contrast(
            gate.oklch_rgb({'components': [1, 0, 0]}),
            gate.oklch_rgb({'components': [0, 0, 0]})), 21.0, places=0)

class BaselineGate(unittest.TestCase):
    def test_full_gate_passes_with_denominator(self):
        checks = gate.token_checks(ROOT) + gate.sc_checks(ROOT)
        self.assertGreaterEqual(len(checks), 88)
        fails = [(s, p, round(r, 2)) for s, p, r, m in checks if r < m]
        self.assertEqual(fails, [])
    def test_both_modes_covered(self):
        sources = {s for s, *_ in gate.token_checks(ROOT) + gate.sc_checks(ROOT)}
        self.assertEqual(sources, {'tokens[light]', 'tokens[dark]', 'sc-css[light]', 'sc-css[dark]'})

class PresetGate(unittest.TestCase):
    """Themed presets (theme editor) through the same AA pairs."""
    def test_sixteen_presets_plus_editor_dark_all_pass(self):
        checks = gate.preset_checks(ROOT)
        sources = {s for s, *_ in checks}
        presets = {s for s in sources if s != 'preset[editor-dark]'}
        self.assertEqual(len(presets), 16, sorted(presets))
        self.assertIn('preset[editor-dark]', sources)
        self.assertEqual(len(checks), 17 * 24)  # 24 pairs per resolved theme
        fails = [(s, p, round(r, 2)) for s, p, r, m in checks if r < m]
        self.assertEqual(fails, [])

class RtlLogicalLaw(unittest.TestCase):
    """sc-* sheets: logical properties only — no physical left/right."""
    SHEETS = ('resources/assets/sc-design-system.css', 'resources/design-seats/sc-blocks.css')
    BANNED = [r'\bmargin-(?:left|right)\b', r'\bpadding-(?:left|right)\b',
              r'\bborder-(?:left|right)\b', r'(?<![-\w])(?:left|right)\s*:',
              r'text-align\s*:\s*(?:left|right)\b', r'\bfloat\s*:\s*(?:left|right)\b']
    def test_no_physical_properties(self):
        for sheet in self.SHEETS:
            css = re.sub(r'/\*.*?\*/', '', (ROOT / sheet).read_text(), flags=re.S)
            for pat in self.BANNED:
                self.assertIsNone(re.search(pat, css), f'{sheet}: physical property {pat}')
    def test_logical_properties_present(self):
        css = (ROOT / self.SHEETS[0]).read_text()
        for needle in ('border-inline-end', 'inset-inline-start', 'margin-inline-end',
                       'padding-inline', 'text-align: start', '[dir="rtl"]'):
            self.assertIn(needle, css)
    def test_focus_visible_and_reduced_motion_and_forced_colors(self):
        css = (ROOT / self.SHEETS[0]).read_text()
        for needle in (':focus-visible', 'prefers-reduced-motion', 'forced-colors'):
            self.assertIn(needle, css)

if __name__ == '__main__':
    unittest.main(verbosity=2)

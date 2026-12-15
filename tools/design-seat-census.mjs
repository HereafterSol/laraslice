#!/usr/bin/env node
// Seat census (Step 6 gate): HTML oracle vs Blade vs React parity on the
// data-primitive / data-block / data-template contract, plus headings,
// buttons and data-state counts. Flutter seat: parity via
// primitiveName/blockName/templateName markers and the ScShellLayout
// enum names (Round 3 Item 4: blocks 6/6, templates 3/3, shells 7/7).
// Shells denominator source is the CSS sheet's data-layout rules.
// Exit 1 on mismatch.
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const seats = {
  html: readFileSync(join(root, 'resources/design-seats/html/gallery.html'), 'utf8'),
  blade: readdirSync(join(root, 'resources/design-seats/blade/sc'))
    .map((f) => readFileSync(join(root, 'resources/design-seats/blade/sc', f), 'utf8')).join('\n'),
  react: readFileSync(join(root, 'resources/design-seats/react/ScPrimitives.jsx'), 'utf8'),
};
const contract = JSON.parse(readFileSync(join(root, 'resources/design-seats/contract.json'), 'utf8'));
const grab = (s, attr) => [...s.matchAll(new RegExp(`${attr}="([^"]+)"`, 'g'))].map((m) => m[1]);
const uniq = (a) => [...new Set(a)].sort();
let fail = 0;
for (const [kind, attr, expected] of [
  ['primitives', 'data-primitive', contract.primitives],
  ['blocks', 'data-block', contract.blocks],
  ['templates', 'data-template', contract.templates],
]) {
  for (const [seat, src] of Object.entries(seats)) {
    const got = uniq(grab(src, attr));
    const ok = JSON.stringify(got) === JSON.stringify([...expected].sort());
    console.log(`${ok ? 'PASS' : 'FAIL'} ${kind} ${seat}: ${got.length}/${expected.length} ${got.join(',')}`);
    if (!ok) fail++;
  }
}
for (const [seat, src] of Object.entries(seats)) {
  const headings = (src.match(/<h[123][ >]/g) || []).length;
  const buttons = (src.match(/<button[ >]/g) || []).length;
  const states = uniq(grab(src, 'data-state'));
  console.log(`INFO ${seat}: headings=${headings} buttons=${buttons} states=${states.length} (${states.join(',')})`);
}
const flutterSrc = (f) => readFileSync(
  join(root, 'resources/design-seats/flutter/lib/src', f), 'utf8');
let checks = 9;
for (const [kind, file, marker, expected] of [
  ['primitives', 'sc_primitives.dart', 'primitiveName', contract.primitives],
  ['blocks', 'sc_blocks.dart', 'blockName', contract.blocks],
  ['templates', 'sc_templates.dart', 'templateName', contract.templates],
]) {
  const got = uniq(
    [...flutterSrc(file).matchAll(new RegExp(`${marker} = '([^']+)'`, 'g'))]
      .map((m) => m[1]));
  const ok = JSON.stringify(got) === JSON.stringify([...expected].sort());
  console.log(`${ok ? 'PASS' : 'FAIL'} ${kind} flutter: ${got.length}/${expected.length} ${got.join(',')}`);
  if (!ok) fail++;
  checks++;
}
// Shells: CSS data-layout rules are the denominator source; the Flutter
// ScShellLayout enum carries the same names as its shellName values.
const css = readFileSync(join(root, 'resources/assets/sc-design-system.css'), 'utf8');
// Only real rules, not the header comment's data-layout="a|b|..." list.
const cssShells = uniq(
  [...css.matchAll(/\.sc-shell\[data-layout="([a-z-]+)"\]/g)].map((m) => m[1]));
const cssOk = JSON.stringify(cssShells) === JSON.stringify([...contract.shells].sort());
console.log(`${cssOk ? 'PASS' : 'FAIL'} shells css: ${cssShells.length}/${contract.shells.length} ${cssShells.join(',')}`);
if (!cssOk) fail++;
checks++;
const flutterShells = uniq(
  [...flutterSrc('sc_shells.dart').matchAll(/^\s+\w+\('([a-z-]+)'\)[,;]/gm)]
    .map((m) => m[1]));
const shellsOk =
  JSON.stringify(flutterShells) === JSON.stringify([...contract.shells].sort());
console.log(`${shellsOk ? 'PASS' : 'FAIL'} shells flutter: ${flutterShells.length}/${contract.shells.length} ${flutterShells.join(',')}`);
if (!shellsOk) fail++;
checks++;
console.log(fail ? `CENSUS FAIL (${fail})` : `CENSUS PASS ${checks}/${checks} seat-kind checks (9 web + flutter primitives/blocks/templates/shells + css shells)`);
process.exit(fail ? 1 : 0);

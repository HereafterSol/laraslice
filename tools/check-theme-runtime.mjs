#!/usr/bin/env node
// Theme runtime fixture check (Design System Step 3).
// Executes the ACTUAL generated pre-paint restorer
// (ThemeRuntime::restorerScript) against every fixture in
// conformance/ui/theme-runtime-fixtures.json with a stubbed
// DOM/localStorage/matchMedia, and asserts the exact <html>
// attribute set, dark class, data-mode and color-scheme.
// The PHP mirror (ThemeRuntime::resolve) is asserted against
// the same fixtures by ThemeRuntimeContractTest, so JS and
// PHP cannot drift apart silently.
//
//   node tools/check-theme-runtime.mjs
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const fixtures = JSON.parse(readFileSync(join(root, 'conformance/ui/theme-runtime-fixtures.json'), 'utf8')).fixtures;

function restorer(server) {
  const php = `require 'src/Support/ThemeRuntime.php'; echo LaraSlice\\Support\\ThemeRuntime::restorerScript(json_decode($argv[1], true) ?: []);`;
  return execFileSync('php', ['-r', php, JSON.stringify(server)], { cwd: root, encoding: 'utf8' });
}

let failures = 0;
for (const fx of fixtures) {
  const attrs = new Map();
  const classes = new Set();
  const rootEl = {
    style: {},
    classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)) },
    setAttribute: (k, v) => attrs.set(k, String(v)),
    removeAttribute: (k) => attrs.delete(k),
  };
  const local = Object.fromEntries(Object.entries(fx.local).map(([k, v]) => ['theme:' + k, v]));
  const window = {
    localStorage: { getItem: (k) => (k in local ? local[k] : null) },
    matchMedia: () => ({ matches: fx.osDark }),
  };
  const document = { documentElement: rootEl };
  new Function('window', 'document', restorer(fx.server))(window, document);

  const gotAttrs = Object.fromEntries([...attrs].filter(([k]) => k !== 'data-mode'));
  const checks = [
    ['dark class', classes.has('dark'), fx.expect.dark],
    ['data-mode', attrs.get('data-mode'), fx.expect.mode],
    ['color-scheme', rootEl.style.colorScheme, fx.expect.dark ? 'dark' : 'light'],
    ['attrs', JSON.stringify(gotAttrs, Object.keys(gotAttrs).sort()), JSON.stringify(fx.expect.attrs, Object.keys(fx.expect.attrs).sort())],
  ];
  for (const [label, got, want] of checks) {
    if (got !== want) {
      failures++;
      console.error(`FAIL ${fx.name} :: ${label} got ${JSON.stringify(got)} want ${JSON.stringify(want)}`);
    }
  }
  if (!checks.some(([, g, w]) => g !== w)) console.log(`ok   ${fx.name}`);
}

// Blocked storage must not throw and must land on defaults.
{
  const attrs = new Map();
  const rootEl = { style: {}, classList: { toggle() {} }, setAttribute: (k, v) => attrs.set(k, v), removeAttribute: (k) => attrs.delete(k) };
  const window = {};
  Object.defineProperty(window, 'localStorage', { get() { throw new Error('blocked'); } });
  window.matchMedia = () => { throw new Error('no matchMedia'); };
  new Function('window', 'document', restorer({ preset: 'blue' }))(window, { documentElement: rootEl });
  const ok = attrs.get('data-theme') === 'blue' && attrs.get('data-soul') === 'enterprise' && attrs.get('data-mode') === 'light';
  console.log(`${ok ? 'ok  ' : 'FAIL'} blocked localStorage + missing matchMedia -> server/defaults, no throw`);
  if (!ok) failures++;
}

console.log(failures === 0 ? `\nPASS ${fixtures.length} fixtures + blocked-storage case` : `\n${failures} FAILURE(S)`);
process.exit(failures === 0 ? 0 : 1);

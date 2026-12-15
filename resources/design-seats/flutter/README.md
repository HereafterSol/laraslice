# sc-* Flutter seat (`sc_design`)

Rendered parity with the HTML/Blade/React seats (`../contract.json`):
**19/19 primitives, 6/6 blocks, 3/3 templates, 7/7 shells**
(Round 2 WS5 + Round 3 Item 4). Blocks compose primitives
(`ScBlockKpiRow`, `ScBlockTableToolbar`, `ScBlockFormSection`,
`ScBlockEmptyState`, `ScBlockAlertBanner`, `ScBlockSettingsPanel`);
templates compose blocks (`ScTemplateDashboard/List/Settings`);
`ScShell` renders the 7 CSS `data-layout` shells (sidebar, topbar,
horizontal, compact-sidebar, two-column-sidebar, dual-header,
dark-sidebar) with the sheet's 820px collapse to a bottom tab bar.

## Use

```dart
import 'package:sc_design/sc_design.dart';

MaterialApp(
  theme: ScTokens.light.themeData(Brightness.light),
  darkTheme: ScTokens.dark.themeData(Brightness.dark),
  home: Scaffold(body: ScButton(label: 'Save', onPressed: () {})),
)
```

Tokens are the gated house fallbacks from
`resources/assets/sc-design-system.css`; a themed preset re-skins by
`ScTokens.copyWith(...)` after passing `tools/check-sc-contrast.py`.
RTL is `Directionality` only; targets are >= 44px; state is never
colour-only.

## Verify

```bash
flutter analyze   # 0 errors (info only: material.dart deprecation on Flutter 3.50)
flutter test      # widget + Dart-side AA pairs + goldens light/dark/RTL @390
node ../../../../tools/design-seat-census.mjs  # flutter 19/19 + 6/6 + 3/3 + 7/7, census 14/14
```

Golden contact sheets: `test/goldens/contact-sheet.png` (primitives) and
`test/goldens/contact-sheet-round3.png` (blocks/templates light/dark/RTL
@390 + shells wide light/dark/RTL + shells @390). Ahem test font —
layout/colour/RTL proof only; real-font and owner-phone visual NOT CHECKED.

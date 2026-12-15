import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sc_design/sc_design.dart';

Widget app(
  Widget child, {
  bool dark = false,
  bool rtl = false,
  Size size = const Size(390, 844),
}) {
  final tokens = dark ? ScTokens.dark : ScTokens.light;
  return MaterialApp(
    theme: tokens.themeData(dark ? Brightness.dark : Brightness.light),
    home: Directionality(
      textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
      child: Scaffold(body: SingleChildScrollView(child: child)),
    ),
  );
}

void setView(WidgetTester tester, Size size) {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
}

const nav = [
  ScNavItem(label: 'Overview', icon: Icons.dashboard_outlined, selected: true),
  ScNavItem(label: 'Register', icon: Icons.list_alt_outlined),
  ScNavItem(label: 'Settings', icon: Icons.settings_outlined),
];

void main() {
  test('census: blocks 6/6, templates 3/3, shells 7/7 declared', () {
    expect(scFlutterBlocks.length, 6);
    expect(scFlutterBlocks.toSet().length, 6);
    expect(scFlutterTemplates, ['dashboard', 'list', 'settings']);
    expect(scFlutterShells.length, 7);
    expect(scFlutterShells.toSet().length, 7);
    expect(ScBlockKpiRow.blockName, 'kpi-row');
    expect(ScBlockTableToolbar.blockName, 'table-toolbar');
    expect(ScBlockFormSection.blockName, 'form-section');
    expect(ScBlockEmptyState.blockName, 'empty-state');
    expect(ScBlockAlertBanner.blockName, 'alert-banner');
    expect(ScBlockSettingsPanel.blockName, 'settings-panel');
    expect(ScTemplateDashboard.templateName, 'dashboard');
    expect(ScTemplateList.templateName, 'list');
    expect(ScTemplateSettings.templateName, 'settings');
    expect(
      ScShellLayout.values.map((l) => l.shellName).toList(),
      scFlutterShells,
    );
  });

  testWidgets('blocks render oracle content and report actions', (
    tester,
  ) async {
    setView(tester, const Size(390, 1600));
    var exported = 0, added = 0, saved = 0, reviewed = 0, registered = 0;
    String? searched;
    await tester.pumpWidget(
      app(
        Column(
          children: [
            const ScBlockKpiRow(),
            ScBlockTableToolbar(
              onSearchChanged: (v) => searched = v,
              onExport: () => exported++,
              onAdd: () => added++,
            ),
            ScBlockFormSection(
              fields: const [
                ScField(label: 'Course', child: ScInput()),
                ScField(
                  label: 'Expiry',
                  child: ScInput(hint: 'YYYY-MM-DD'),
                ),
              ],
              onSave: () => saved++,
            ),
            ScBlockEmptyState(onAction: () => registered++),
            ScBlockAlertBanner(onAction: () => reviewed++),
          ],
        ),
      ),
    );
    for (final s in [
      '93%',
      'Compliant',
      'Expiring in 30 days',
      'Certificate details',
      'No overdue records',
      'Everyone is compliant right now.',
    ]) {
      expect(find.text(s), findsWidgets, reason: s);
    }
    expect(find.textContaining('Action needed:'), findsOneWidget);
    await tester.enterText(find.byType(TextField).first, 'Ayesha');
    expect(searched, 'Ayesha');
    await tester.tap(find.text('Export'));
    await tester.tap(find.text('Add record'));
    await tester.tap(find.text('Save section'));
    await tester.tap(find.text('View full register'));
    await tester.tap(find.text('Review now'));
    expect([exported, added, saved, registered, reviewed], [1, 1, 1, 1, 1]);
    expect(tester.takeException(), isNull);
  });

  testWidgets('settings panel toggles, edits days and saves', (tester) async {
    bool? email, digest;
    String? days;
    var saves = 0;
    await tester.pumpWidget(
      app(
        ScBlockSettingsPanel(
          onEmailRemindersChanged: (v) => email = v,
          onWeeklyDigestChanged: (v) => digest = v,
          onRemindDaysChanged: (v) => days = v,
          onSave: () => saves++,
        ),
      ),
    );
    expect(find.text('Reminder settings'), findsOneWidget);
    expect(find.textContaining('Email reminders: on'), findsOneWidget);
    expect(find.textContaining('Weekly digest: off'), findsOneWidget);
    await tester.tap(find.textContaining('Email reminders'));
    await tester.tap(find.textContaining('Weekly digest'));
    expect(email, isFalse);
    expect(digest, isTrue);
    await tester.enterText(find.byType(TextField), '14');
    expect(days, '14');
    await tester.tap(find.text('Save settings'));
    expect(saves, 1);
  });

  testWidgets('templates compose their oracle blocks', (tester) async {
    setView(tester, const Size(390, 2400));
    await tester.pumpWidget(
      app(
        const Column(
          children: [
            ScTemplateDashboard(),
            ScTemplateList(),
            ScTemplateSettings(),
          ],
        ),
      ),
    );
    expect(find.byType(ScBlockAlertBanner), findsOneWidget);
    expect(find.byType(ScBlockKpiRow), findsOneWidget);
    expect(find.byType(ScBlockTableToolbar), findsOneWidget);
    expect(find.byType(ScBlockEmptyState), findsOneWidget);
    expect(find.byType(ScBlockSettingsPanel), findsOneWidget);
    expect(find.byType(ScBlockFormSection), findsOneWidget);
    expect(find.byType(ScTable), findsNWidgets(2));
    for (final s in [
      'Template: Dashboard',
      'Template: List',
      'Template: Settings',
      'A. Teacher',
      'B. Assistant',
    ]) {
      expect(find.text(s), findsWidgets, reason: s);
    }
    expect(tester.takeException(), isNull);
  });

  testWidgets('every shell renders brand, nav and main at wide width', (
    tester,
  ) async {
    setView(tester, const Size(1024, 700));
    for (final layout in ScShellLayout.values) {
      var taps = 0;
      await tester.pumpWidget(
        MaterialApp(
          theme: ScTokens.light.themeData(Brightness.light),
          home: Scaffold(
            body: ScShell(
              layout: layout,
              brand: 'Acme Register',
              navItems: [
                nav[0],
                ScNavItem(
                  label: 'Register',
                  icon: Icons.list_alt_outlined,
                  onTap: () => taps++,
                ),
                nav[2],
              ],
              secondaryTitle: 'Settings',
              secondaryItems: const [
                ScNavItem(label: 'Reminders', selected: true),
              ],
              subbarText: 'Academy register · 45 staff',
              child: const Text('Main content'),
            ),
          ),
        ),
      );
      expect(find.text('Main content'), findsOneWidget, reason: '$layout');
      expect(tester.takeException(), isNull, reason: '$layout');
      if (layout == ScShellLayout.compactSidebar ||
          layout == ScShellLayout.twoColumnSidebar) {
        // Rail is icon-only: label rides in semantics/tooltip, not text.
        expect(find.text('Register'), findsNothing, reason: '$layout');
        expect(
          find.bySemanticsLabel('Register'),
          findsWidgets,
          reason: '$layout',
        );
      } else {
        expect(find.text('Acme Register'), findsWidgets, reason: '$layout');
        await tester.tap(find.text('Register').first);
        expect(taps, 1, reason: '$layout');
      }
      if (layout == ScShellLayout.twoColumnSidebar) {
        expect(find.text('Reminders'), findsOneWidget);
      }
      if (layout == ScShellLayout.dualHeader) {
        expect(find.text('Academy register · 45 staff'), findsOneWidget);
      }
    }
  });

  testWidgets('sidebar family collapses to tab bar at 390 (CSS 820 rule)', (
    tester,
  ) async {
    setView(tester, const Size(390, 700));
    for (final layout in ScShellLayout.values.where((l) => l.isSidebarFamily)) {
      await tester.pumpWidget(
        MaterialApp(
          theme: ScTokens.light.themeData(Brightness.light),
          home: Scaffold(
            body: ScShell(
              layout: layout,
              brand: 'Acme Register',
              navItems: nav,
              child: const Text('Main content'),
            ),
          ),
        ),
      );
      // Sidebar brand hidden; nav survives in the bottom tab bar.
      expect(find.text('Acme Register'), findsNothing, reason: '$layout');
      expect(find.text('Overview'), findsOneWidget, reason: '$layout');
      expect(find.text('Main content'), findsOneWidget, reason: '$layout');
      expect(tester.takeException(), isNull, reason: '$layout');
    }
  });

  testWidgets('galleries render light, dark and RTL without overflow', (
    tester,
  ) async {
    for (final gallery in <Widget>[
      const ScBlocksGallery(),
      const ScTemplatesGallery(),
      const ScShellsGallery(),
    ]) {
      for (final (dark, rtl) in [
        (false, false),
        (true, false),
        (false, true),
      ]) {
        setView(tester, const Size(390, 844));
        final tokens = dark ? ScTokens.dark : ScTokens.light;
        await tester.pumpWidget(
          MaterialApp(
            theme: tokens.themeData(dark ? Brightness.dark : Brightness.light),
            home: Directionality(
              textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
              child: gallery,
            ),
          ),
        );
        await tester.pump(const Duration(milliseconds: 100));
        expect(
          tester.takeException(),
          isNull,
          reason: '${gallery.runtimeType} dark=$dark rtl=$rtl',
        );
      }
    }
  });

  Future<void> golden(
    WidgetTester tester,
    Widget gallery,
    Size size,
    String file, {
    bool dark = false,
    bool rtl = false,
  }) async {
    setView(tester, size);
    final tokens = dark ? ScTokens.dark : ScTokens.light;
    await tester.pumpWidget(
      MaterialApp(
        theme: tokens.themeData(dark ? Brightness.dark : Brightness.light),
        home: Directionality(
          textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
          child: gallery,
        ),
      ),
    );
    // >200ms so the AnimatedTheme light->dark interpolation between
    // successive goldens in one test has settled before capture.
    await tester.pump(const Duration(milliseconds: 350));
    await expectLater(
      find.byWidget(gallery),
      matchesGoldenFile('goldens/$file'),
    );
  }

  testWidgets('golden: blocks light/dark/RTL 390', (tester) async {
    await golden(
      tester,
      const ScBlocksGallery(),
      const Size(390, 2200),
      'blocks-light-390.png',
    );
    await golden(
      tester,
      const ScBlocksGallery(),
      const Size(390, 2200),
      'blocks-dark-390.png',
      dark: true,
    );
    await golden(
      tester,
      const ScBlocksGallery(),
      const Size(390, 2200),
      'blocks-light-rtl-390.png',
      rtl: true,
    );
  });

  testWidgets('golden: templates light/dark/RTL 390', (tester) async {
    await golden(
      tester,
      const ScTemplatesGallery(),
      const Size(390, 2400),
      'templates-light-390.png',
    );
    await golden(
      tester,
      const ScTemplatesGallery(),
      const Size(390, 2400),
      'templates-dark-390.png',
      dark: true,
    );
    await golden(
      tester,
      const ScTemplatesGallery(),
      const Size(390, 2400),
      'templates-light-rtl-390.png',
      rtl: true,
    );
  });

  testWidgets('golden: shells wide light/dark/RTL + narrow 390', (
    tester,
  ) async {
    await golden(
      tester,
      const ScShellsGallery(),
      const Size(1024, 2600),
      'shells-light-wide.png',
    );
    await golden(
      tester,
      const ScShellsGallery(),
      const Size(1024, 2600),
      'shells-dark-wide.png',
      dark: true,
    );
    await golden(
      tester,
      const ScShellsGallery(),
      const Size(1024, 2600),
      'shells-light-rtl-wide.png',
      rtl: true,
    );
    await golden(
      tester,
      const ScShellsGallery(),
      const Size(390, 2600),
      'shells-light-390.png',
    );
  });
}

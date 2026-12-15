import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:sc_design/sc_design.dart';

Widget app(Widget child, {bool dark = false, bool rtl = false}) {
  final tokens = dark ? ScTokens.dark : ScTokens.light;
  return MaterialApp(
    theme: tokens.themeData(dark ? Brightness.dark : Brightness.light),
    home: Directionality(
      textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
      child: Scaffold(body: SingleChildScrollView(child: child)),
    ),
  );
}

double luminance(Color c) {
  double lin(double v) =>
      v <= 0.04045 ? v / 12.92 : math.pow((v + 0.055) / 1.055, 2.4).toDouble();
  return 0.2126 * lin(c.r) + 0.7152 * lin(c.g) + 0.0722 * lin(c.b);
}

double contrast(Color a, Color b) {
  final l1 = luminance(a), l2 = luminance(b);
  return (math.max(l1, l2) + 0.05) / (math.min(l1, l2) + 0.05);
}

void main() {
  test('census: 19/19 contract primitives declared', () {
    expect(scFlutterPrimitives.length, 19);
    expect(scFlutterPrimitives.toSet().length, 19);
    expect(ScButton.primitiveName, 'button');
    expect(ScSpinner.primitiveName, 'spinner');
  });

  test('token pairs meet WCAG AA in light and dark (Dart-side gate)', () {
    for (final t in [ScTokens.light, ScTokens.dark]) {
      final textPairs = <(Color, Color)>[
        (t.text, t.bg),
        (t.text, t.surface),
        (t.muted, t.surface),
        (t.onPrimary, t.primary),
        (t.onAccent, t.accent),
        (t.onDanger, t.danger),
        (t.primary, t.surface),
        (t.ok, t.okBg),
        (t.warn, t.warnBg),
        (t.danger, t.dangerBg),
        (t.info, t.infoBg),
      ];
      for (final (fg, bg) in textPairs) {
        expect(
          contrast(fg, bg),
          greaterThanOrEqualTo(4.5),
          reason: '$fg on $bg',
        );
      }
      expect(contrast(t.borderStrong, t.surface), greaterThanOrEqualTo(3.0));
      expect(contrast(t.primary, t.bg), greaterThanOrEqualTo(3.0));
    }
  });

  testWidgets('button: tap, disabled and loading states', (tester) async {
    var taps = 0;
    await tester.pumpWidget(
      app(
        Column(
          children: [
            ScButton(label: 'Save', onPressed: () => taps++),
            const ScButton(label: 'Off'),
            const ScButton(label: 'Busy', loading: true),
          ],
        ),
      ),
    );
    await tester.tap(find.text('Save'));
    expect(taps, 1);
    await tester.tap(find.text('Off'));
    await tester.tap(find.text('Busy'));
    expect(taps, 1);
    expect(find.byType(CircularProgressIndicator), findsOneWidget);
    final size = tester.getSize(find.byType(ScButton).first);
    expect(size.height, greaterThanOrEqualTo(44));
  });

  testWidgets('form primitives render and report changes', (tester) async {
    String? typed;
    bool? checked;
    bool? switched;
    await tester.pumpWidget(
      app(
        Column(
          children: [
            ScField(
              label: 'Name',
              error: 'Required',
              child: ScInput(
                hint: 'Name',
                invalid: true,
                onChanged: (v) => typed = v,
              ),
            ),
            const ScTextarea(hint: 'Notes'),
            ScSelect<String>(
              value: 'a',
              items: const [('a', 'A'), ('b', 'B')],
              onChanged: (_) {},
            ),
            ScCheckbox(
              value: false,
              label: 'Agree',
              onChanged: (v) => checked = v,
            ),
            ScRadio<String>(
              value: 'x',
              groupValue: 'x',
              label: 'X',
              onChanged: (_) {},
            ),
            ScSwitch(
              value: false,
              label: 'Mode',
              onChanged: (v) => switched = v,
            ),
          ],
        ),
      ),
    );
    expect(find.text('Required'), findsOneWidget);
    await tester.enterText(find.byType(TextField).first, 'Ayesha');
    expect(typed, 'Ayesha');
    await tester.tap(find.text('Agree'));
    expect(checked, isTrue);
    await tester.tap(find.textContaining('Mode'));
    expect(switched, isTrue);
  });

  testWidgets('badge/alert/card/table/toast/tooltip/skeleton/spinner/link', (
    tester,
  ) async {
    await tester.pumpWidget(
      app(
        Column(
          children: [
            const ScBadge(label: 'Completed', tone: ScTone.ok),
            const ScAlert(message: 'Verified.', tone: ScTone.ok),
            const ScCard(child: Text('Card body')),
            const ScTable(
              columns: ['Person'],
              rows: [
                ['Ayesha'],
              ],
            ),
            const ScToast(message: 'Saved', tone: ScTone.ok),
            const ScTooltip(message: 'Help', child: Text('?')),
            const ScSkeleton(width: 120),
            const ScSpinner(),
            const ScLink(label: 'Register'),
          ],
        ),
      ),
    );
    for (final s in [
      'Completed',
      'Verified.',
      'Card body',
      'Ayesha',
      'Saved',
      'Register',
    ]) {
      expect(find.text(s), findsOneWidget, reason: s);
    }
    expect(find.byType(ScSkeleton), findsOneWidget);
    expect(find.byType(ScSpinner), findsOneWidget);
  });

  testWidgets('tabs switch panels; dialog opens and closes', (tester) async {
    await tester.pumpWidget(
      app(
        Column(
          children: [
            const ScTabs(
              tabs: ['One', 'Two'],
              panels: [Text('Panel one'), Text('Panel two')],
            ),
            Builder(
              builder: (context) => ScButton(
                label: 'Open',
                onPressed: () => showScDialog<void>(
                  context,
                  title: 'Confirm',
                  child: const Text('Body'),
                  actions: [
                    ScButton(
                      label: 'Close',
                      onPressed: () => Navigator.pop(context),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
    expect(find.text('Panel one'), findsOneWidget);
    await tester.tap(find.text('Two'));
    await tester.pump();
    expect(find.text('Panel two'), findsOneWidget);
    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();
    expect(find.text('Confirm'), findsOneWidget);
    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();
    expect(find.text('Confirm'), findsNothing);
  });

  testWidgets('gallery renders light, dark and RTL without overflow', (
    tester,
  ) async {
    for (final (dark, rtl) in [(false, false), (true, false), (false, true)]) {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.reset);
      final tokens = dark ? ScTokens.dark : ScTokens.light;
      await tester.pumpWidget(
        MaterialApp(
          theme: tokens.themeData(dark ? Brightness.dark : Brightness.light),
          home: Directionality(
            textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
            child: const ScGallery(),
          ),
        ),
      );
      await tester.pump(const Duration(milliseconds: 100));
      expect(find.textContaining('19 primitives'), findsOneWidget);
      expect(tester.takeException(), isNull);
    }
  });

  testWidgets('golden: gallery light 390', (tester) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: ScTokens.light.themeData(Brightness.light),
        home: const ScGallery(),
      ),
    );
    await tester.pump(const Duration(milliseconds: 100));
    await expectLater(
      find.byType(ScGallery),
      matchesGoldenFile('goldens/gallery-light-390.png'),
    );
  });

  testWidgets('golden: gallery dark 390', (tester) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: ScTokens.dark.themeData(Brightness.dark),
        home: const ScGallery(),
      ),
    );
    await tester.pump(const Duration(milliseconds: 100));
    await expectLater(
      find.byType(ScGallery),
      matchesGoldenFile('goldens/gallery-dark-390.png'),
    );
  });

  testWidgets('golden: gallery light RTL 390', (tester) async {
    tester.view.physicalSize = const Size(390, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      MaterialApp(
        theme: ScTokens.light.themeData(Brightness.light),
        home: const Directionality(
          textDirection: TextDirection.rtl,
          child: ScGallery(),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 100));
    await expectLater(
      find.byType(ScGallery),
      matchesGoldenFile('goldens/gallery-light-rtl-390.png'),
    );
  });
}

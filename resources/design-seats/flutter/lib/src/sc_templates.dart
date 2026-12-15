import 'package:flutter/material.dart';

import 'sc_blocks.dart';
import 'sc_primitives.dart';
import 'sc_tokens.dart';

/// Rendered sc-* templates, Flutter seat (Round 3 Item 4).
///
/// Parity target: the 3 templates in `resources/design-seats/contract.json`
/// (dashboard, list, settings) as composed by the HTML oracle gallery /
/// React seat from the same blocks + table primitive. Each widget carries
/// `templateName` matching the `data-template` marker the web seats emit.
/// Templates are plain columns — the consumer (shell main, gallery,
/// scroll view) owns scrolling, exactly as the oracle sections sit in
/// the gallery page. Defaults mirror the oracle content.

const _oracleColumns = ['Staff', 'Course', 'Status'];
const _oracleRows = [
  ['A. Teacher', 'Safeguarding', 'Compliant'],
  ['B. Assistant', 'First Aid', 'Overdue'],
];

Widget _title(BuildContext context, String text) {
  final t = ScTokens.of(context);
  return Text(
    text,
    style: TextStyle(
      color: t.text,
      fontSize: 20,
      fontWeight: FontWeight.w700,
      height: 1.3,
    ),
  );
}

List<Widget> _certificateFields() => const [
  ScField(label: 'Course', child: ScInput()),
  ScField(
    label: 'Expiry',
    child: ScInput(hint: 'YYYY-MM-DD'),
  ),
];

// --------------------------------------------------------------- dashboard
/// Oracle dashboard: alert-banner + kpi-row + table.
class ScTemplateDashboard extends StatelessWidget {
  const ScTemplateDashboard({
    super.key,
    this.title = 'Template: Dashboard',
    this.banner,
    this.kpiRow = const ScBlockKpiRow(),
    this.columns = _oracleColumns,
    this.rows = _oracleRows,
  });
  static const templateName = 'dashboard';
  final String title;
  final Widget? banner;
  final Widget kpiRow;
  final List<String> columns;
  final List<List<String>> rows;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _title(context, title),
        const SizedBox(height: 16),
        banner ?? const ScBlockAlertBanner(),
        const SizedBox(height: 16),
        kpiRow,
        const SizedBox(height: 16),
        ScTable(columns: columns, rows: rows),
      ],
    );
  }
}

// -------------------------------------------------------------------- list
/// Oracle list: table-toolbar + table + empty-state.
class ScTemplateList extends StatelessWidget {
  const ScTemplateList({
    super.key,
    this.title = 'Template: List',
    this.toolbar,
    this.columns = _oracleColumns,
    this.rows = _oracleRows,
    this.emptyState = const ScBlockEmptyState(),
  });
  static const templateName = 'list';
  final String title;
  final Widget? toolbar;
  final List<String> columns;
  final List<List<String>> rows;
  final Widget emptyState;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _title(context, title),
        const SizedBox(height: 16),
        toolbar ?? const ScBlockTableToolbar(),
        const SizedBox(height: 16),
        ScTable(columns: columns, rows: rows),
        const SizedBox(height: 16),
        emptyState,
      ],
    );
  }
}

// ---------------------------------------------------------------- settings
/// Oracle settings: settings-panel + form-section.
class ScTemplateSettings extends StatelessWidget {
  const ScTemplateSettings({
    super.key,
    this.title = 'Template: Settings',
    this.settingsPanel = const ScBlockSettingsPanel(),
    this.formSection,
  });
  static const templateName = 'settings';
  final String title;
  final Widget settingsPanel;
  final Widget? formSection;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _title(context, title),
        const SizedBox(height: 16),
        settingsPanel,
        const SizedBox(height: 16),
        formSection ?? ScBlockFormSection(fields: _certificateFields()),
      ],
    );
  }
}

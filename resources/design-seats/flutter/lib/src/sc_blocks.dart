import 'package:flutter/material.dart';

import 'sc_primitives.dart';
import 'sc_tokens.dart';

/// Rendered sc-* blocks, Flutter seat (Round 3 Item 4).
///
/// Parity target: the 6 blocks in `resources/design-seats/contract.json`
/// (kpi-row, table-toolbar, form-section, empty-state, alert-banner,
/// settings-panel) as rendered by the HTML oracle gallery / React seat.
/// Each widget carries `blockName` matching the `data-block` marker the
/// web seats emit, so the seat census counts this seat the same way.
/// Blocks compose primitives only — no new token roles, no raw hex.
/// Defaults mirror the oracle content; every value is parameterised.

TextStyle _h3(ScTokens t) => TextStyle(
  color: t.text,
  fontSize: 16,
  fontWeight: FontWeight.w700,
  height: 1.4,
);

TextStyle _muted(ScTokens t) =>
    TextStyle(color: t.muted, fontSize: 14, height: 1.45);

// ---------------------------------------------------------------- kpi-row
class ScKpi {
  const ScKpi({required this.value, required this.label, this.tone});
  final String value;
  final String label;

  /// Optional value colour role; null = plain text colour (oracle).
  final ScTone? tone;
}

/// `.sc-kpi-row`: auto-fit grid, minmax(9rem, 1fr), gap 1rem.
class ScBlockKpiRow extends StatelessWidget {
  const ScBlockKpiRow({
    super.key,
    this.kpis = const [
      ScKpi(value: '93%', label: 'Compliant'),
      ScKpi(value: '3', label: 'Overdue'),
      ScKpi(value: '12', label: 'Expiring in 30 days'),
      ScKpi(value: '45', label: 'Staff'),
    ],
  });
  static const blockName = 'kpi-row';
  final List<ScKpi> kpis;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return LayoutBuilder(
      builder: (context, constraints) {
        // auto-fit minmax(144px, 1fr) with 16px gaps.
        var columns = ((constraints.maxWidth + 16) / 160).floor();
        if (columns < 1) columns = 1;
        if (columns > kpis.length) columns = kpis.length;
        final cellWidth = (constraints.maxWidth - 16 * (columns - 1)) / columns;
        return Wrap(
          spacing: 16,
          runSpacing: 16,
          children: [
            for (final kpi in kpis)
              SizedBox(
                width: cellWidth,
                child: ScCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        kpi.value,
                        style: TextStyle(
                          color: switch (kpi.tone) {
                            ScTone.ok => t.ok,
                            ScTone.warn => t.warn,
                            ScTone.danger => t.danger,
                            ScTone.info => t.info,
                            ScTone.accent => t.accent,
                            _ => t.text,
                          },
                          fontSize: 28,
                          fontWeight: FontWeight.w700,
                          height: 1.1,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(kpi.label, style: _muted(t)),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    );
  }
}

// ----------------------------------------------------------- table-toolbar
/// `.sc-toolbar` (role=search): search input, status filter, Export,
/// Add record. Wraps like the CSS flex-wrap toolbar; at phone width it
/// stacks search / filter / actions so nothing clips.
class ScBlockTableToolbar extends StatelessWidget {
  const ScBlockTableToolbar({
    super.key,
    this.searchHint = 'Search staff',
    this.onSearchChanged,
    this.filterValue = 'All statuses',
    this.filterOptions = const ['All statuses', 'Overdue'],
    this.onFilterChanged,
    this.exportLabel = 'Export',
    this.onExport,
    this.addLabel = 'Add record',
    this.onAdd,
  });
  static const blockName = 'table-toolbar';
  final String searchHint;
  final ValueChanged<String>? onSearchChanged;
  final String filterValue;
  final List<String> filterOptions;
  final ValueChanged<String?>? onFilterChanged;
  final String exportLabel;
  final VoidCallback? onExport;
  final String addLabel;
  final VoidCallback? onAdd;

  @override
  Widget build(BuildContext context) {
    final search = Semantics(
      label: searchHint,
      textField: true,
      child: ScInput(hint: searchHint, onChanged: onSearchChanged),
    );
    final filter = Semantics(
      label: 'Status filter',
      child: ScSelect<String>(
        value: filterValue,
        items: [for (final o in filterOptions) (o, o)],
        onChanged: onFilterChanged,
      ),
    );
    final export = ScButton(
      label: exportLabel,
      variant: ScButtonVariant.ghost,
      onPressed: onExport,
    );
    final add = ScButton(label: addLabel, onPressed: onAdd);
    return Semantics(
      container: true,
      label: 'Table toolbar',
      child: LayoutBuilder(
        builder: (context, constraints) {
          if (constraints.maxWidth >= 640) {
            return Row(
              children: [
                Expanded(child: search),
                const SizedBox(width: 8),
                SizedBox(width: 176, child: filter),
                const SizedBox(width: 8),
                export,
                const SizedBox(width: 8),
                add,
              ],
            );
          }
          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              search,
              const SizedBox(height: 8),
              filter,
              const SizedBox(height: 8),
              Wrap(spacing: 8, runSpacing: 8, children: [export, add]),
            ],
          );
        },
      ),
    );
  }
}

// ------------------------------------------------------------ form-section
/// Card + heading + `.sc-form-grid` (auto-fit minmax(13rem, 1fr)) +
/// save action, as in the oracle "Certificate details" section.
class ScBlockFormSection extends StatelessWidget {
  const ScBlockFormSection({
    super.key,
    this.title = 'Certificate details',
    required this.fields,
    this.saveLabel = 'Save section',
    this.onSave,
  });
  static const blockName = 'form-section';
  final String title;
  final List<Widget> fields;
  final String saveLabel;
  final VoidCallback? onSave;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return ScCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: _h3(t)),
          const SizedBox(height: 16),
          LayoutBuilder(
            builder: (context, constraints) {
              var columns = ((constraints.maxWidth + 16) / 224).floor();
              if (columns < 1) columns = 1;
              if (columns > fields.length) columns = fields.length;
              final cellWidth =
                  (constraints.maxWidth - 16 * (columns - 1)) / columns;
              return Wrap(
                spacing: 16,
                runSpacing: 16,
                children: [
                  for (final field in fields)
                    SizedBox(width: cellWidth, child: field),
                ],
              );
            },
          ),
          const SizedBox(height: 16),
          ScButton(label: saveLabel, onPressed: onSave),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------- empty-state
/// `.sc-empty.sc-card`: centred title, muted message, one action.
/// Padding 2.5rem/1rem as the CSS empty state.
class ScBlockEmptyState extends StatelessWidget {
  const ScBlockEmptyState({
    super.key,
    this.title = 'No overdue records',
    this.message = 'Everyone is compliant right now.',
    this.actionLabel = 'View full register',
    this.onAction,
  });
  static const blockName = 'empty-state';
  final String title;
  final String message;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return ScCard(
      padding: 0,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 40),
        child: Column(
          children: [
            Text(title, style: _h3(t), textAlign: TextAlign.center),
            const SizedBox(height: 8),
            Text(message, style: _muted(t), textAlign: TextAlign.center),
            if (actionLabel != null) ...[
              const SizedBox(height: 16),
              ScButton(label: actionLabel!, onPressed: onAction),
            ],
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------ alert-banner
/// `.sc-alert.sc-alert-banner` (role=alert): strong lead-in, message,
/// inline action link. Oracle tone is warn (data-state="warn").
class ScBlockAlertBanner extends StatelessWidget {
  const ScBlockAlertBanner({
    super.key,
    this.lead = 'Action needed:',
    this.message = '3 certificates expired.',
    this.actionLabel = 'Review now',
    this.onAction,
    this.tone = ScTone.warn,
  });
  static const blockName = 'alert-banner';
  final String? lead;
  final String message;
  final String? actionLabel;
  final VoidCallback? onAction;
  final ScTone tone;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final (fg, bg) = switch (tone) {
      ScTone.ok => (t.ok, t.okBg),
      ScTone.warn => (t.warn, t.warnBg),
      ScTone.danger => (t.danger, t.dangerBg),
      ScTone.info => (t.info, t.infoBg),
      ScTone.accent => (t.accent, t.accentSoft),
      ScTone.neutral => (t.text, t.surface2),
    };
    return Semantics(
      liveRegion: tone == ScTone.danger,
      container: true,
      child: Container(
        padding: const EdgeInsetsDirectional.fromSTEB(16, 8, 16, 8),
        decoration: BoxDecoration(
          color: bg,
          borderRadius: BorderRadius.circular(t.radiusCard),
          border: Border.all(color: fg.withValues(alpha: 0.4)),
        ),
        child: Wrap(
          spacing: 8,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text.rich(
              TextSpan(
                children: [
                  if (lead != null)
                    TextSpan(
                      text: '$lead ',
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                  TextSpan(text: message),
                ],
              ),
              style: TextStyle(color: fg, fontSize: 14, height: 1.5),
            ),
            if (actionLabel != null)
              ScLink(label: actionLabel!, onTap: onAction),
          ],
        ),
      ),
    );
  }
}

// ----------------------------------------------------------- settings-panel
/// Oracle "Reminder settings": two switches, a numeric field, save.
/// Holds its own state seeded from the initial values; every change is
/// also reported through the optional callbacks.
class ScBlockSettingsPanel extends StatefulWidget {
  const ScBlockSettingsPanel({
    super.key,
    this.title = 'Reminder settings',
    this.emailReminders = true,
    this.weeklyDigest = false,
    this.remindDays = 30,
    this.onEmailRemindersChanged,
    this.onWeeklyDigestChanged,
    this.onRemindDaysChanged,
    this.saveLabel = 'Save settings',
    this.onSave,
  });
  static const blockName = 'settings-panel';
  final String title;
  final bool emailReminders;
  final bool weeklyDigest;
  final int remindDays;
  final ValueChanged<bool>? onEmailRemindersChanged;
  final ValueChanged<bool>? onWeeklyDigestChanged;
  final ValueChanged<String>? onRemindDaysChanged;
  final String saveLabel;
  final VoidCallback? onSave;

  @override
  State<ScBlockSettingsPanel> createState() => _ScBlockSettingsPanelState();
}

class _ScBlockSettingsPanelState extends State<ScBlockSettingsPanel> {
  late bool _email = widget.emailReminders;
  late bool _digest = widget.weeklyDigest;
  late final TextEditingController _days = TextEditingController(
    text: '${widget.remindDays}',
  );

  @override
  void dispose() {
    _days.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return ScCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(widget.title, style: _h3(t)),
          const SizedBox(height: 8),
          ScSwitch(
            value: _email,
            label: 'Email reminders',
            onChanged: (v) {
              setState(() => _email = v);
              widget.onEmailRemindersChanged?.call(v);
            },
          ),
          ScSwitch(
            value: _digest,
            label: 'Weekly digest',
            onChanged: (v) {
              setState(() => _digest = v);
              widget.onWeeklyDigestChanged?.call(v);
            },
          ),
          const SizedBox(height: 12),
          ScField(
            label: 'Remind days before expiry',
            child: ScInput(
              controller: _days,
              keyboardType: TextInputType.number,
              onChanged: widget.onRemindDaysChanged,
            ),
          ),
          const SizedBox(height: 16),
          ScButton(label: widget.saveLabel, onPressed: widget.onSave),
        ],
      ),
    );
  }
}

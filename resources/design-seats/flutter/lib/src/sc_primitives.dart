import 'package:flutter/material.dart';

import 'sc_tokens.dart';

/// Rendered sc-* primitives, Flutter seat.
///
/// Parity target: the 19 primitives in `resources/design-seats/contract.json`
/// (button, link, input, textarea, select, checkbox, radio, switch, field,
/// badge, alert, card, dialog, tabs, table, toast, tooltip, skeleton,
/// spinner). Each widget carries `primitiveName` matching the
/// `data-primitive` marker the HTML/Blade/React seats emit, so the seat
/// census can count this seat the same way.
///
/// Rules carried from the contract: semantic tokens only (no raw hex in
/// widgets), >= 44px targets, direction-aware layout (RTL = Directionality
/// only), state never colour-only (error/alert/badge carry text), loading
/// disables and announces via Semantics.
enum ScTone { neutral, ok, warn, danger, info, accent }

Color _toneFg(ScTokens t, ScTone tone) => switch (tone) {
  ScTone.neutral => t.text,
  ScTone.ok => t.ok,
  ScTone.warn => t.warn,
  ScTone.danger => t.danger,
  ScTone.info => t.info,
  ScTone.accent => t.accent,
};

Color _toneBg(ScTokens t, ScTone tone) => switch (tone) {
  ScTone.neutral => t.surface2,
  ScTone.ok => t.okBg,
  ScTone.warn => t.warnBg,
  ScTone.danger => t.dangerBg,
  ScTone.info => t.infoBg,
  ScTone.accent => t.accentSoft,
};

TextStyle _body(
  ScTokens t, {
  double size = 14,
  FontWeight w = FontWeight.w400,
}) => TextStyle(color: t.text, fontSize: size, fontWeight: w, height: 1.4);

// ---------------------------------------------------------------- spinner
class ScSpinner extends StatelessWidget {
  const ScSpinner({super.key, this.size = 18, this.label = 'Loading'});
  static const primitiveName = 'spinner';
  final double size;
  final String label;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Semantics(
      label: label,
      child: SizedBox(
        width: size,
        height: size,
        child: CircularProgressIndicator(strokeWidth: 2.5, color: t.primary),
      ),
    );
  }
}

// ----------------------------------------------------------------- button
enum ScButtonVariant { primary, secondary, ghost, danger, accent }

class ScButton extends StatelessWidget {
  const ScButton({
    super.key,
    required this.label,
    this.onPressed,
    this.variant = ScButtonVariant.primary,
    this.loading = false,
  });
  static const primitiveName = 'button';
  final String label;
  final VoidCallback? onPressed;
  final ScButtonVariant variant;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final enabled = onPressed != null && !loading;
    final (bg, fg, border) = switch (variant) {
      ScButtonVariant.primary => (t.primary, t.onPrimary, Colors.transparent),
      ScButtonVariant.accent => (t.accent, t.onAccent, Colors.transparent),
      ScButtonVariant.danger => (t.danger, t.onDanger, Colors.transparent),
      ScButtonVariant.secondary => (t.surface, t.text, t.borderStrong),
      ScButtonVariant.ghost => (
        Colors.transparent,
        t.primary,
        Colors.transparent,
      ),
    };
    return Semantics(
      button: true,
      enabled: enabled,
      label: loading ? '$label, loading' : label,
      child: Material(
        color: enabled ? bg : t.surface2,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(t.radiusControl),
          side: BorderSide(color: border),
        ),
        child: InkWell(
          onTap: enabled ? onPressed : null,
          borderRadius: BorderRadius.circular(t.radiusControl),
          child: Container(
            constraints: BoxConstraints(minHeight: t.target),
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (loading) ...[
                  SizedBox(
                    width: 16,
                    height: 16,
                    child: CircularProgressIndicator(strokeWidth: 2, color: fg),
                  ),
                  const SizedBox(width: 8),
                ],
                Text(
                  label,
                  style: TextStyle(
                    color: enabled ? fg : t.muted,
                    fontSize: 14,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------- link
class ScLink extends StatelessWidget {
  const ScLink({super.key, required this.label, this.onTap});
  static const primitiveName = 'link';
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Semantics(
      link: true,
      enabled: onTap != null,
      label: label,
      child: InkWell(
        onTap: onTap,
        child: Container(
          constraints: BoxConstraints(minHeight: t.target),
          alignment: AlignmentDirectional.centerStart,
          child: Text(
            label,
            style: TextStyle(
              color: onTap == null ? t.muted : t.primary,
              fontSize: 14,
              fontWeight: FontWeight.w600,
              decoration: TextDecoration.underline,
            ),
          ),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ field
/// Label + hint + error wrapper (sc-field). Error is text, never colour-only.
class ScField extends StatelessWidget {
  const ScField({
    super.key,
    required this.label,
    required this.child,
    this.hint,
    this.error,
  });
  static const primitiveName = 'field';
  final String label;
  final Widget child;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: _body(t, w: FontWeight.w600)),
        const SizedBox(height: 6),
        child,
        if (error != null) ...[
          const SizedBox(height: 6),
          Semantics(
            liveRegion: true,
            child: Text(
              error!,
              style: TextStyle(color: t.danger, fontSize: 13),
            ),
          ),
        ] else if (hint != null) ...[
          const SizedBox(height: 6),
          Text(hint!, style: TextStyle(color: t.muted, fontSize: 13)),
        ],
      ],
    );
  }
}

InputDecoration _decoration(ScTokens t, {String? hint, bool invalid = false}) {
  OutlineInputBorder border(Color c, [double w = 1]) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(t.radiusControl),
    borderSide: BorderSide(color: c, width: w),
  );
  return InputDecoration(
    hintText: hint,
    hintStyle: TextStyle(color: t.muted, fontSize: 14),
    filled: true,
    fillColor: t.surface,
    contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
    enabledBorder: border(invalid ? t.danger : t.borderStrong),
    focusedBorder: border(invalid ? t.danger : t.primary, 2),
    disabledBorder: border(t.border),
  );
}

// ------------------------------------------------------------------ input
class ScInput extends StatelessWidget {
  const ScInput({
    super.key,
    this.controller,
    this.hint,
    this.enabled = true,
    this.invalid = false,
    this.loading = false,
    this.onChanged,
    this.keyboardType,
  });
  static const primitiveName = 'input';
  final TextEditingController? controller;
  final String? hint;
  final bool enabled;
  final bool invalid;
  final bool loading; // readonly + busy, value preserved (contract)
  final ValueChanged<String>? onChanged;
  final TextInputType? keyboardType;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Semantics(
      textField: true,
      enabled: enabled,
      child: TextField(
        controller: controller,
        enabled: enabled,
        readOnly: loading,
        onChanged: onChanged,
        keyboardType: keyboardType,
        style: _body(t),
        decoration: _decoration(t, hint: hint, invalid: invalid).copyWith(
          suffixIcon: loading
              ? const Padding(
                  padding: EdgeInsets.all(12),
                  child: ScSpinner(size: 16),
                )
              : null,
        ),
      ),
    );
  }
}

// --------------------------------------------------------------- textarea
class ScTextarea extends StatelessWidget {
  const ScTextarea({
    super.key,
    this.controller,
    this.hint,
    this.enabled = true,
    this.invalid = false,
    this.minLines = 3,
    this.onChanged,
  });
  static const primitiveName = 'textarea';
  final TextEditingController? controller;
  final String? hint;
  final bool enabled;
  final bool invalid;
  final int minLines;
  final ValueChanged<String>? onChanged;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return TextField(
      controller: controller,
      enabled: enabled,
      onChanged: onChanged,
      minLines: minLines,
      maxLines: minLines + 4,
      style: _body(t),
      decoration: _decoration(t, hint: hint, invalid: invalid),
    );
  }
}

// ----------------------------------------------------------------- select
class ScSelect<T> extends StatelessWidget {
  const ScSelect({
    super.key,
    required this.value,
    required this.items,
    required this.onChanged,
    this.invalid = false,
  });
  static const primitiveName = 'select';
  final T value;
  final List<(T, String)> items;
  final ValueChanged<T?>? onChanged;
  final bool invalid;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return DropdownButtonFormField<T>(
      initialValue: value,
      onChanged: onChanged,
      style: _body(t),
      dropdownColor: t.surface,
      decoration: _decoration(t, invalid: invalid),
      items: [
        for (final (v, label) in items)
          DropdownMenuItem(value: v, child: Text(label)),
      ],
    );
  }
}

// --------------------------------------------------------------- checkbox
class ScCheckbox extends StatelessWidget {
  const ScCheckbox({
    super.key,
    required this.value,
    required this.label,
    this.onChanged,
    this.tristate = false,
  });
  static const primitiveName = 'checkbox';
  final bool? value;
  final String label;
  final ValueChanged<bool?>? onChanged;
  final bool tristate;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return InkWell(
      onTap: onChanged == null
          ? null
          : () => onChanged!(value == true ? false : true),
      child: Container(
        constraints: BoxConstraints(minHeight: t.target),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Checkbox(
              value: value,
              tristate: tristate,
              onChanged: onChanged,
              activeColor: t.primary,
              checkColor: t.onPrimary,
              side: BorderSide(color: t.borderStrong, width: 1.5),
            ),
            Flexible(child: Text(label, style: _body(t))),
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ radio
class ScRadio<T> extends StatelessWidget {
  const ScRadio({
    super.key,
    required this.value,
    required this.groupValue,
    required this.label,
    required this.onChanged,
  });
  static const primitiveName = 'radio';
  final T value;
  final T groupValue;
  final String label;
  final ValueChanged<T?>? onChanged;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return InkWell(
      onTap: onChanged == null ? null : () => onChanged!(value),
      child: Container(
        constraints: BoxConstraints(minHeight: t.target),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Radio<T>(
              value: value,
              // ignore: deprecated_member_use
              groupValue: groupValue,
              // ignore: deprecated_member_use
              onChanged: onChanged,
              activeColor: t.primary,
            ),
            Flexible(child: Text(label, style: _body(t))),
          ],
        ),
      ),
    );
  }
}

// ----------------------------------------------------------------- switch
class ScSwitch extends StatelessWidget {
  const ScSwitch({
    super.key,
    required this.value,
    required this.label,
    this.onChanged,
  });
  static const primitiveName = 'switch';
  final bool value;
  final String label;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return InkWell(
      onTap: onChanged == null ? null : () => onChanged!(!value),
      child: Container(
        constraints: BoxConstraints(minHeight: t.target),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Switch(
              value: value,
              onChanged: onChanged,
              activeThumbColor: t.onPrimary,
              activeTrackColor: t.primary,
              inactiveThumbColor: t.surface,
              inactiveTrackColor: t.surface2,
              trackOutlineColor: WidgetStatePropertyAll(t.borderStrong),
            ),
            Flexible(
              child: Text('$label: ${value ? 'on' : 'off'}', style: _body(t)),
            ),
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ badge
class ScBadge extends StatelessWidget {
  const ScBadge({super.key, required this.label, this.tone = ScTone.neutral});
  static const primitiveName = 'badge';
  final String label;
  final ScTone tone;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: _toneBg(t, tone),
        borderRadius: BorderRadius.circular(9999),
      ),
      child: Text(
        label,
        style: TextStyle(
          color: _toneFg(t, tone),
          fontSize: 12.5,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ alert
class ScAlert extends StatelessWidget {
  const ScAlert({
    super.key,
    required this.message,
    this.tone = ScTone.info,
    this.onDismiss,
  });
  static const primitiveName = 'alert';
  final String message;
  final ScTone tone;
  final VoidCallback? onDismiss;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Semantics(
      liveRegion: tone == ScTone.danger,
      child: Container(
        padding: const EdgeInsetsDirectional.fromSTEB(14, 12, 8, 12),
        decoration: BoxDecoration(
          color: _toneBg(t, tone),
          borderRadius: BorderRadius.circular(t.radiusControl),
          border: BorderDirectional(
            start: BorderSide(color: _toneFg(t, tone), width: 3),
          ),
        ),
        child: Row(
          children: [
            Expanded(
              child: Text(
                message,
                style: TextStyle(color: _toneFg(t, tone), fontSize: 14),
              ),
            ),
            if (onDismiss != null)
              IconButton(
                icon: Icon(Icons.close, size: 18, color: _toneFg(t, tone)),
                tooltip: 'Dismiss',
                onPressed: onDismiss,
                constraints: BoxConstraints(
                  minWidth: t.target,
                  minHeight: t.target,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------- card
class ScCard extends StatelessWidget {
  const ScCard({super.key, required this.child, this.padding = 16});
  static const primitiveName = 'card';
  final Widget child;
  final double padding;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Container(
      padding: EdgeInsets.all(padding),
      decoration: BoxDecoration(
        color: t.surface,
        borderRadius: BorderRadius.circular(t.radiusCard),
        border: Border.all(color: t.border),
      ),
      child: child,
    );
  }
}

// ----------------------------------------------------------------- dialog
class ScDialog extends StatelessWidget {
  const ScDialog({
    super.key,
    required this.title,
    required this.child,
    this.actions = const [],
  });
  static const primitiveName = 'dialog';
  final String title;
  final Widget child;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return AlertDialog(
      backgroundColor: t.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(t.radiusCard),
      ),
      title: Text(title, style: _body(t, size: 18, w: FontWeight.w700)),
      content: DefaultTextStyle(style: _body(t), child: child),
      actions: actions,
    );
  }
}

/// Modal dialog; Esc/back returns focus to the opener (Navigator does this).
Future<T?> showScDialog<T>(
  BuildContext context, {
  required String title,
  required Widget child,
  List<Widget> actions = const [],
}) {
  return showDialog<T>(
    context: context,
    builder: (_) => ScDialog(title: title, child: child, actions: actions),
  );
}

// ------------------------------------------------------------------- tabs
class ScTabs extends StatefulWidget {
  const ScTabs({
    super.key,
    required this.tabs,
    required this.panels,
    this.initialIndex = 0,
  });
  static const primitiveName = 'tabs';
  final List<String> tabs;
  final List<Widget> panels;
  final int initialIndex;

  @override
  State<ScTabs> createState() => _ScTabsState();
}

class _ScTabsState extends State<ScTabs> {
  late int _index = widget.initialIndex;

  @override
  Widget build(BuildContext context) {
    assert(widget.tabs.length == widget.panels.length);
    final t = ScTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            children: [
              for (var i = 0; i < widget.tabs.length; i++)
                Semantics(
                  button: true,
                  selected: i == _index,
                  label: widget.tabs[i],
                  child: InkWell(
                    onTap: () => setState(() => _index = i),
                    child: Container(
                      constraints: BoxConstraints(minHeight: t.target),
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        border: Border(
                          bottom: BorderSide(
                            color: i == _index ? t.primary : Colors.transparent,
                            width: 2.5,
                          ),
                        ),
                      ),
                      child: Text(
                        widget.tabs[i],
                        style: TextStyle(
                          color: i == _index ? t.primary : t.muted,
                          fontSize: 14,
                          fontWeight: i == _index
                              ? FontWeight.w700
                              : FontWeight.w500,
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
        Divider(height: 1, color: t.border),
        Padding(
          padding: const EdgeInsets.only(top: 14),
          child: widget.panels[_index],
        ),
      ],
    );
  }
}

// ------------------------------------------------------------------ table
class ScTable extends StatelessWidget {
  const ScTable({
    super.key,
    required this.columns,
    required this.rows,
    this.caption,
  });
  static const primitiveName = 'table';
  final List<String> columns;
  final List<List<String>> rows;
  final String? caption;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    Widget cell(String s, {bool head = false}) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      child: Text(
        s,
        textAlign: TextAlign.start,
        style: head
            ? _body(t, size: 13, w: FontWeight.w700)
            : _body(t, size: 14),
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (caption != null) ...[
          Text(caption!, style: _body(t, w: FontWeight.w600)),
          const SizedBox(height: 8),
        ],
        Container(
          decoration: BoxDecoration(
            color: t.surface,
            borderRadius: BorderRadius.circular(t.radiusCard),
            border: Border.all(color: t.border),
          ),
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Table(
              defaultColumnWidth: const IntrinsicColumnWidth(),
              border: TableBorder(
                horizontalInside: BorderSide(color: t.border),
              ),
              children: [
                TableRow(
                  decoration: BoxDecoration(color: t.surface2),
                  children: [for (final c in columns) cell(c, head: true)],
                ),
                for (final row in rows)
                  TableRow(children: [for (final c in row) cell(c)]),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

// ------------------------------------------------------------------ toast
class ScToast extends StatelessWidget {
  const ScToast({super.key, required this.message, this.tone = ScTone.neutral});
  static const primitiveName = 'toast';
  final String message;
  final ScTone tone;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final filled = tone != ScTone.neutral;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: filled ? _toneBg(t, tone) : t.text,
        borderRadius: BorderRadius.circular(t.radiusControl),
      ),
      child: Text(
        message,
        style: TextStyle(
          color: filled ? _toneFg(t, tone) : t.bg,
          fontSize: 14,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

void showScToast(
  BuildContext context,
  String message, {
  ScTone tone = ScTone.neutral,
}) {
  final t = ScTokens.of(context);
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      backgroundColor: Colors.transparent,
      elevation: 0,
      behavior: SnackBarBehavior.floating,
      content: ScToast(message: message, tone: tone),
      duration: const Duration(seconds: 4),
    ),
  );
  // tokens referenced so a missing extension fails loudly in debug builds
  assert(t.target >= 44);
}

// ---------------------------------------------------------------- tooltip
class ScTooltip extends StatelessWidget {
  const ScTooltip({super.key, required this.message, required this.child});
  static const primitiveName = 'tooltip';
  final String message;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Tooltip(
      message: message,
      decoration: BoxDecoration(
        color: t.text,
        borderRadius: BorderRadius.circular(t.radiusControl),
      ),
      textStyle: TextStyle(color: t.bg, fontSize: 13),
      child: child,
    );
  }
}

// --------------------------------------------------------------- skeleton
class ScSkeleton extends StatefulWidget {
  const ScSkeleton({
    super.key,
    this.width,
    this.height = 16,
    this.label = 'Loading content',
  });
  static const primitiveName = 'skeleton';
  final double? width;
  final double height;
  final String label;

  @override
  State<ScSkeleton> createState() => _ScSkeletonState();
}

class _ScSkeletonState extends State<ScSkeleton>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
  );

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // prefers-reduced-motion: no shimmer.
    if (MediaQuery.disableAnimationsOf(context)) {
      _c.stop();
    } else if (!_c.isAnimating) {
      _c.repeat(reverse: true);
    }
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Semantics(
      label: widget.label,
      child: AnimatedBuilder(
        animation: _c,
        builder: (_, _) => Container(
          width: widget.width,
          height: widget.height,
          decoration: BoxDecoration(
            color: Color.lerp(t.surface2, t.border, _c.value),
            borderRadius: BorderRadius.circular(t.radiusControl),
          ),
        ),
      ),
    );
  }
}

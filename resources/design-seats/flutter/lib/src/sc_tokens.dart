import 'package:flutter/material.dart';

/// Semantic token roles for the sc-* Flutter seat.
///
/// Values are the house fallbacks declared in
/// `resources/assets/sc-design-system.css` (`:root` / `.dark`) — the same
/// resolved theme `tools/check-sc-contrast.py` gates at WCAG 2.1 AA
/// (text >= 4.5:1, non-text >= 3:1). A themed preset re-skins every
/// primitive by swapping this extension; no widget changes.
@immutable
class ScTokens extends ThemeExtension<ScTokens> {
  const ScTokens({
    required this.bg,
    required this.surface,
    required this.surface2,
    required this.text,
    required this.muted,
    required this.border,
    required this.primary,
    required this.onPrimary,
    required this.accent,
    required this.onAccent,
    required this.accentSoft,
    required this.ok,
    required this.warn,
    required this.danger,
    required this.onDanger,
    required this.info,
    this.radiusControl = 8,
    this.radiusCard = 12,
    this.target = 44,
  });

  final Color bg;
  final Color surface;
  final Color surface2;
  final Color text;
  final Color muted;
  final Color border;
  final Color primary;
  final Color onPrimary;
  final Color accent;
  final Color onAccent;
  final Color accentSoft;
  final Color ok;
  final Color warn;
  final Color danger;
  final Color onDanger;
  final Color info;
  final double radiusControl;
  final double radiusCard;

  /// Minimum interactive target (contract: 44px; CSS seat ships 40px
  /// buttons / 44px checks — Flutter uses 44 throughout).
  final double target;

  /// color-mix(in srgb, role pct%, surface) as the CSS soft backgrounds do.
  Color soft(Color role, double pct) =>
      Color.alphaBlend(role.withValues(alpha: pct / 100), surface);

  Color get okBg => soft(ok, 10);
  Color get warnBg => soft(warn, 12);
  Color get dangerBg => soft(danger, 8);
  Color get infoBg => soft(info, 8);

  /// --sc-border-strong: color-mix(text 45%, border), >= 3:1 vs surface.
  Color get borderStrong =>
      Color.alphaBlend(text.withValues(alpha: 0.45), border);

  static const light = ScTokens(
    bg: Color(0xFFF6F7F9),
    surface: Color(0xFFFFFFFF),
    surface2: Color(0xFFEEF1F6),
    text: Color(0xFF0F1C33),
    muted: Color(0xFF5B6B82),
    border: Color(0xFFE3E8F0),
    primary: Color(0xFF14264C),
    onPrimary: Color(0xFFFFFFFF),
    accent: Color(0xFF8A6D00),
    onAccent: Color(0xFFFFFFFF),
    accentSoft: Color(0xFFF7ECC8),
    ok: Color(0xFF166534),
    warn: Color(0xFF92400E),
    danger: Color(0xFFB91C1C),
    onDanger: Color(0xFFFFFFFF),
    info: Color(0xFF175CD3),
  );

  static const dark = ScTokens(
    bg: Color(0xFF0B1220),
    surface: Color(0xFF111C30),
    surface2: Color(0xFF1A2942),
    text: Color(0xFFEEF3FB),
    muted: Color(0xFFA9B8D0),
    border: Color(0xFF22314F),
    primary: Color(0xFFDBE7FF),
    onPrimary: Color(0xFF0D1A33),
    accent: Color(0xFFE3C565),
    onAccent: Color(0xFF0D1A33),
    accentSoft: Color(0xFF2A3D63),
    ok: Color(0xFF4ADE80),
    warn: Color(0xFFFBBF24),
    danger: Color(0xFFF87171),
    onDanger: Color(0xFF0D1A33),
    info: Color(0xFF84CAFF),
  );

  static ScTokens of(BuildContext context) =>
      Theme.of(context).extension<ScTokens>() ??
      (Theme.of(context).brightness == Brightness.dark ? dark : light);

  /// Material theme carrying these tokens, for apps that want both.
  ThemeData themeData(Brightness brightness) {
    final scheme =
        ColorScheme.fromSeed(
          seedColor: primary,
          brightness: brightness,
        ).copyWith(
          primary: primary,
          onPrimary: onPrimary,
          surface: surface,
          onSurface: text,
          error: danger,
          onError: onDanger,
        );
    return ThemeData(
      brightness: brightness,
      colorScheme: scheme,
      scaffoldBackgroundColor: bg,
      extensions: [this],
    );
  }

  @override
  ScTokens copyWith({
    Color? bg,
    Color? surface,
    Color? surface2,
    Color? text,
    Color? muted,
    Color? border,
    Color? primary,
    Color? onPrimary,
    Color? accent,
    Color? onAccent,
    Color? accentSoft,
    Color? ok,
    Color? warn,
    Color? danger,
    Color? onDanger,
    Color? info,
    double? radiusControl,
    double? radiusCard,
    double? target,
  }) {
    return ScTokens(
      bg: bg ?? this.bg,
      surface: surface ?? this.surface,
      surface2: surface2 ?? this.surface2,
      text: text ?? this.text,
      muted: muted ?? this.muted,
      border: border ?? this.border,
      primary: primary ?? this.primary,
      onPrimary: onPrimary ?? this.onPrimary,
      accent: accent ?? this.accent,
      onAccent: onAccent ?? this.onAccent,
      accentSoft: accentSoft ?? this.accentSoft,
      ok: ok ?? this.ok,
      warn: warn ?? this.warn,
      danger: danger ?? this.danger,
      onDanger: onDanger ?? this.onDanger,
      info: info ?? this.info,
      radiusControl: radiusControl ?? this.radiusControl,
      radiusCard: radiusCard ?? this.radiusCard,
      target: target ?? this.target,
    );
  }

  @override
  ScTokens lerp(ThemeExtension<ScTokens>? other, double t) {
    if (other is! ScTokens) return this;
    Color c(Color a, Color b) => Color.lerp(a, b, t)!;
    return ScTokens(
      bg: c(bg, other.bg),
      surface: c(surface, other.surface),
      surface2: c(surface2, other.surface2),
      text: c(text, other.text),
      muted: c(muted, other.muted),
      border: c(border, other.border),
      primary: c(primary, other.primary),
      onPrimary: c(onPrimary, other.onPrimary),
      accent: c(accent, other.accent),
      onAccent: c(onAccent, other.onAccent),
      accentSoft: c(accentSoft, other.accentSoft),
      ok: c(ok, other.ok),
      warn: c(warn, other.warn),
      danger: c(danger, other.danger),
      onDanger: c(onDanger, other.onDanger),
      info: c(info, other.info),
      radiusControl: radiusControl + (other.radiusControl - radiusControl) * t,
      radiusCard: radiusCard + (other.radiusCard - radiusCard) * t,
      target: target,
    );
  }
}

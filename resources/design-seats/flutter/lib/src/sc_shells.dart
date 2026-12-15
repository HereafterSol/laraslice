import 'package:flutter/material.dart';

import 'sc_tokens.dart';

/// Rendered sc-* layout shells, Flutter seat (Round 3 Item 4).
///
/// Parity target: the 7 `.sc-shell[data-layout]` shells in
/// `resources/assets/sc-design-system.css` (sidebar, topbar, horizontal,
/// compact-sidebar, two-column-sidebar, dual-header, dark-sidebar).
/// Geometry mirrors the sheet: sidebar 16.75rem (268px), rail 4.5rem
/// (72px), two-column panel 13.75rem (220px), main padding 1.5rem,
/// collapse breakpoint 820px — below it the sidebar family hides its
/// sidebar/rail and shows the bottom tab bar, exactly as the CSS does.
/// RTL is Directionality only (Row order mirrors); targets >= 44px;
/// the current nav item is marked by semantics + weight, not colour
/// alone.
enum ScShellLayout {
  sidebar('sidebar'),
  topbar('topbar'),
  horizontal('horizontal'),
  compactSidebar('compact-sidebar'),
  twoColumnSidebar('two-column-sidebar'),
  dualHeader('dual-header'),
  darkSidebar('dark-sidebar');

  const ScShellLayout(this.shellName);

  /// Matches the CSS `data-layout` value.
  final String shellName;

  bool get isSidebarFamily => switch (this) {
    ScShellLayout.sidebar ||
    ScShellLayout.compactSidebar ||
    ScShellLayout.twoColumnSidebar ||
    ScShellLayout.darkSidebar => true,
    _ => false,
  };
}

class ScNavItem {
  const ScNavItem({
    required this.label,
    this.icon,
    this.selected = false,
    this.onTap,
  });
  final String label;
  final IconData? icon;
  final bool selected;
  final VoidCallback? onTap;
}

/// One shell widget, seven layouts. [child] is the `.sc-main` content
/// and owns its own scrolling. [secondaryItems] fills the second column
/// of two-column-sidebar; [subbarText] fills the `.sc-subbar` strip of
/// dual-header. Horizontal = brand bar + horizontal nav bar;
/// dual-header = brand/nav bar + muted subbar (the sheet defines both
/// as auto/auto/1fr rows over topbar/subbar parts).
class ScShell extends StatelessWidget {
  const ScShell({
    super.key,
    required this.layout,
    required this.brand,
    required this.navItems,
    required this.child,
    this.secondaryTitle,
    this.secondaryItems = const [],
    this.subbarText,
    this.topbarActions = const [],
  });

  /// Census marker kind, mirroring `data-layout` on the web seat.
  static const shellKind = 'shell';

  final ScShellLayout layout;
  final String brand;
  final List<ScNavItem> navItems;
  final Widget child;
  final String? secondaryTitle;
  final List<ScNavItem> secondaryItems;
  final String? subbarText;
  final List<Widget> topbarActions;

  static const collapseBreakpoint = 820.0;
  static const sidebarWidth = 268.0; // 16.75rem
  static const railWidth = 72.0; // 4.5rem
  static const panelWidth = 220.0; // 13.75rem

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return LayoutBuilder(
      builder: (context, constraints) {
        final narrow = constraints.maxWidth <= collapseBreakpoint;
        final main = Container(
          color: t.bg,
          padding: EdgeInsets.all(narrow ? 16 : 24),
          child: child,
        );
        if (narrow && layout.isSidebarFamily) {
          // CSS @media (max-width: 820px): sidebar/rail hidden,
          // sticky bottom tab bar carries the nav.
          return Column(
            children: [
              Expanded(child: main),
              _TabBar(items: navItems),
            ],
          );
        }
        return switch (layout) {
          ScShellLayout.sidebar => Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                width: sidebarWidth,
                child: _Sidebar(brand: brand, items: navItems),
              ),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.darkSidebar => Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                width: sidebarWidth,
                child: _Sidebar(brand: brand, items: navItems, dark: true),
              ),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.compactSidebar => Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                width: railWidth,
                child: _Rail(brand: brand, items: navItems),
              ),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.twoColumnSidebar => Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              SizedBox(
                width: railWidth,
                child: _Rail(brand: brand, items: navItems),
              ),
              SizedBox(
                width: panelWidth,
                child: _Sidebar(
                  brand: secondaryTitle ?? brand,
                  items: secondaryItems.isEmpty ? navItems : secondaryItems,
                ),
              ),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.topbar => Column(
            children: [
              _TopBar(brand: brand, items: navItems, actions: topbarActions),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.horizontal => Column(
            children: [
              _TopBar(brand: brand, items: const [], actions: topbarActions),
              _NavBar(items: navItems),
              Expanded(child: main),
            ],
          ),
          ScShellLayout.dualHeader => Column(
            children: [
              _TopBar(brand: brand, items: navItems, actions: topbarActions),
              _SubBar(text: subbarText ?? ''),
              Expanded(child: main),
            ],
          ),
        };
      },
    );
  }
}

/// Chrome palette for a sidebar/rail. The dark-sidebar identity is
/// dark chrome in BOTH modes (CSS comment); it is rendered from the
/// dark token set instead of the sheet's fixed hexes, which those
/// tokens already carry (#0d1a33/#eef3fb/#a9b8d0/#1a2942/#22314f).
class _Chrome {
  _Chrome(
    this.bg,
    this.fg,
    this.muted,
    this.border,
    this.currentBg,
    this.currentFg,
  );
  factory _Chrome.of(ScTokens t, {required bool dark}) {
    if (dark) {
      const d = ScTokens.dark;
      return _Chrome(
        d.onPrimary, // #0d1a33 fixed-dark sidebar bg
        d.text, // #eef3fb
        d.muted, // #a9b8d0
        d.border, // #22314f
        Color.alphaBlend(d.text.withValues(alpha: 0.14), d.onPrimary),
        Colors.white,
      );
    }
    return _Chrome(
      t.surface,
      t.text,
      t.muted,
      t.border,
      Color.alphaBlend(t.primary.withValues(alpha: 0.09), t.surface),
      t.primary,
    );
  }
  final Color bg;
  final Color fg;
  final Color muted;
  final Color border;
  final Color currentBg;
  final Color currentFg;
}

class _NavLink extends StatelessWidget {
  const _NavLink({
    required this.item,
    required this.chrome,
    this.iconOnly = false,
    this.center = false,
  });
  final ScNavItem item;
  final _Chrome chrome;
  final bool iconOnly;
  final bool center;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final fg = item.selected ? chrome.currentFg : chrome.fg;
    final content = Container(
      constraints: BoxConstraints(minHeight: t.target),
      padding: EdgeInsets.symmetric(horizontal: iconOnly ? 4 : 12, vertical: 8),
      decoration: BoxDecoration(
        color: item.selected ? chrome.currentBg : Colors.transparent,
        borderRadius: BorderRadius.circular(t.radiusControl),
      ),
      child: Row(
        mainAxisSize: (iconOnly || center)
            ? MainAxisSize.max
            : MainAxisSize.min,
        mainAxisAlignment: (iconOnly || center)
            ? MainAxisAlignment.center
            : MainAxisAlignment.start,
        children: [
          if (item.icon != null) Icon(item.icon, size: 20, color: fg),
          if (item.icon != null && !iconOnly) const SizedBox(width: 10),
          if (!iconOnly)
            Flexible(
              child: Text(
                item.label,
                style: TextStyle(
                  color: fg,
                  fontSize: 14,
                  fontWeight: item.selected ? FontWeight.w700 : FontWeight.w500,
                ),
              ),
            ),
        ],
      ),
    );
    return Semantics(
      button: true,
      selected: item.selected,
      label: item.label,
      child: Tooltip(
        message: iconOnly ? item.label : '',
        child: Material(
          color: Colors.transparent,
          child: InkWell(
            onTap: item.onTap,
            borderRadius: BorderRadius.circular(t.radiusControl),
            child: content,
          ),
        ),
      ),
    );
  }
}

class _Sidebar extends StatelessWidget {
  const _Sidebar({required this.brand, required this.items, this.dark = false});
  final String brand;
  final List<ScNavItem> items;
  final bool dark;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final chrome = _Chrome.of(t, dark: dark);
    return Container(
      decoration: BoxDecoration(
        color: chrome.bg,
        border: BorderDirectional(end: BorderSide(color: chrome.border)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsetsDirectional.fromSTEB(12, 4, 12, 16),
            child: Text(
              brand,
              style: TextStyle(
                color: chrome.fg,
                fontSize: 17,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          for (final item in items) ...[
            _NavLink(item: item, chrome: chrome),
            const SizedBox(height: 2),
          ],
        ],
      ),
    );
  }
}

class _Rail extends StatelessWidget {
  const _Rail({required this.brand, required this.items});
  final String brand;
  final List<ScNavItem> items;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final chrome = _Chrome.of(t, dark: false);
    return Container(
      decoration: BoxDecoration(
        color: chrome.bg,
        border: BorderDirectional(end: BorderSide(color: chrome.border)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 12),
      child: Column(
        children: [
          Semantics(
            label: brand,
            child: Icon(Icons.widgets_outlined, size: 24, color: chrome.fg),
          ),
          const SizedBox(height: 16),
          for (final item in items) ...[
            _NavLink(item: item, chrome: chrome, iconOnly: true),
            const SizedBox(height: 2),
          ],
        ],
      ),
    );
  }
}

class _TopBar extends StatelessWidget {
  const _TopBar({
    required this.brand,
    required this.items,
    required this.actions,
  });
  final String brand;
  final List<ScNavItem> items;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final chrome = _Chrome.of(t, dark: false);
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: t.surface,
        border: Border(bottom: BorderSide(color: t.border)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
      child: Wrap(
        spacing: 16,
        runSpacing: 4,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          Text(
            brand,
            style: TextStyle(
              color: t.text,
              fontSize: 17,
              fontWeight: FontWeight.w700,
            ),
          ),
          for (final item in items) _NavLink(item: item, chrome: chrome),
          ...actions,
        ],
      ),
    );
  }
}

class _NavBar extends StatelessWidget {
  const _NavBar({required this.items});
  final List<ScNavItem> items;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final chrome = _Chrome.of(t, dark: false);
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: t.surface,
        border: Border(bottom: BorderSide(color: t.border)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 6),
      child: Wrap(
        spacing: 8,
        runSpacing: 4,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          for (final item in items) _NavLink(item: item, chrome: chrome),
        ],
      ),
    );
  }
}

class _SubBar extends StatelessWidget {
  const _SubBar({required this.text});
  final String text;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: t.bg,
        border: Border(bottom: BorderSide(color: t.border)),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 6),
      child: Text(text, style: TextStyle(color: t.muted, fontSize: 13)),
    );
  }
}

class _TabBar extends StatelessWidget {
  const _TabBar({required this.items});
  final List<ScNavItem> items;

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    final chrome = _Chrome.of(t, dark: false);
    return Container(
      decoration: BoxDecoration(
        color: t.surface,
        border: Border(top: BorderSide(color: t.border)),
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            for (final item in items)
              Expanded(
                child: Container(
                  decoration: BoxDecoration(
                    border: Border(
                      top: BorderSide(
                        color: item.selected ? t.primary : Colors.transparent,
                        width: 2,
                      ),
                    ),
                  ),
                  child: _NavLink(item: item, chrome: chrome, center: true),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

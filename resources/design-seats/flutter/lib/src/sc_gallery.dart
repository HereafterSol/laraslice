import 'package:flutter/material.dart';

import 'sc_blocks.dart';
import 'sc_primitives.dart';
import 'sc_shells.dart';
import 'sc_templates.dart';
import 'sc_tokens.dart';

/// Gallery oracle for the Flutter seat — every primitive rendered once,
/// mirroring html/gallery.html. Used by golden tests (light/dark/RTL/390).
class ScGallery extends StatelessWidget {
  const ScGallery({super.key});

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Scaffold(
      backgroundColor: t.bg,
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'sc-* Flutter seat — 19 primitives',
                style: TextStyle(
                  color: t.text,
                  fontSize: 20,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 14),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  ScButton(label: 'Save record', onPressed: () {}),
                  ScButton(
                    label: 'Cancel',
                    variant: ScButtonVariant.secondary,
                    onPressed: () {},
                  ),
                  ScButton(
                    label: 'Delete',
                    variant: ScButtonVariant.danger,
                    onPressed: () {},
                  ),
                  const ScButton(label: 'Saving', loading: true),
                  const ScButton(label: 'Disabled'),
                  ScLink(label: 'View register', onTap: () {}),
                ],
              ),
              const SizedBox(height: 14),
              const ScField(
                label: 'Staff name',
                hint: 'As on the certificate',
                child: ScInput(hint: 'Ayesha Khan'),
              ),
              const SizedBox(height: 12),
              const ScField(
                label: 'Email',
                error: 'Enter a valid email address',
                child: ScInput(hint: 'name@school.edu', invalid: true),
              ),
              const SizedBox(height: 12),
              const ScField(
                label: 'Notes',
                child: ScTextarea(hint: 'Optional notes'),
              ),
              const SizedBox(height: 12),
              ScField(
                label: 'Role',
                child: ScSelect<String>(
                  value: 'teacher',
                  items: const [('teacher', 'Teacher'), ('admin', 'Admin')],
                  onChanged: (_) {},
                ),
              ),
              const SizedBox(height: 8),
              ScCheckbox(
                value: true,
                label: 'Show former staff',
                onChanged: (_) {},
              ),
              ScRadio<String>(
                value: 'a',
                groupValue: 'a',
                label: 'Option A',
                onChanged: (_) {},
              ),
              ScSwitch(value: true, label: 'Inspector mode', onChanged: (_) {}),
              const SizedBox(height: 12),
              const Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  ScBadge(label: 'Completed', tone: ScTone.ok),
                  ScBadge(label: 'Expiring soon', tone: ScTone.warn),
                  ScBadge(label: 'Overdue', tone: ScTone.danger),
                  ScBadge(label: 'Info', tone: ScTone.info),
                ],
              ),
              const SizedBox(height: 12),
              const ScAlert(message: 'Record verified.', tone: ScTone.ok),
              const SizedBox(height: 8),
              ScAlert(
                message: '7 overdue requirements.',
                tone: ScTone.danger,
                onDismiss: () {},
              ),
              const SizedBox(height: 12),
              ScCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Ayesha Khan',
                      style: TextStyle(
                        color: t.text,
                        fontSize: 16,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      'Teacher · Compliant',
                      style: TextStyle(color: t.muted, fontSize: 14),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              ScTabs(
                tabs: const ['Overview', 'Records'],
                panels: [
                  Text('Overview panel', style: TextStyle(color: t.text)),
                  Text('Records panel', style: TextStyle(color: t.text)),
                ],
              ),
              const SizedBox(height: 12),
              const ScTable(
                caption: 'Records',
                columns: ['Person', 'Status'],
                rows: [
                  ['Ayesha Khan', 'Completed'],
                  ['Omar Farouk', 'Expiring soon'],
                ],
              ),
              const SizedBox(height: 12),
              const ScToast(message: 'Saved', tone: ScTone.ok),
              const SizedBox(height: 12),
              Row(
                children: [
                  ScTooltip(
                    message: 'More information',
                    child: Icon(Icons.info_outline, color: t.muted),
                  ),
                  const SizedBox(width: 16),
                  const ScSpinner(),
                  const SizedBox(width: 16),
                  const Expanded(child: ScSkeleton(height: 18)),
                ],
              ),
              const SizedBox(height: 12),
              ScButton(
                label: 'Open dialog',
                variant: ScButtonVariant.secondary,
                onPressed: () => showScDialog<void>(
                  context,
                  title: 'Confirm',
                  child: const Text('Dialog body'),
                  actions: [
                    ScButton(
                      label: 'Close',
                      onPressed: () => Navigator.pop(context),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

Widget _galleryHeading(BuildContext context, String text) {
  final t = ScTokens.of(context);
  return Text(
    text,
    style: TextStyle(color: t.text, fontSize: 20, fontWeight: FontWeight.w700),
  );
}

Widget _gallerySection(BuildContext context, String title, Widget child) {
  final t = ScTokens.of(context);
  return Container(
    width: double.infinity,
    padding: const EdgeInsets.all(16),
    decoration: BoxDecoration(
      color: t.surface,
      borderRadius: BorderRadius.circular(12),
      border: Border.all(color: t.border),
    ),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          style: TextStyle(
            color: t.text,
            fontSize: 17,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 12),
        child,
      ],
    ),
  );
}

/// Blocks oracle — every block rendered once with oracle content,
/// mirroring the Blocks (6) section of html/gallery.html.
class ScBlocksGallery extends StatelessWidget {
  const ScBlocksGallery({super.key});

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Scaffold(
      backgroundColor: t.bg,
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _galleryHeading(context, 'sc-* Flutter seat — 6 blocks'),
              const SizedBox(height: 14),
              _gallerySection(context, 'KPI row', const ScBlockKpiRow()),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Data table toolbar',
                ScBlockTableToolbar(onExport: () {}, onAdd: () {}),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Form section',
                ScBlockFormSection(
                  fields: const [
                    ScField(label: 'Course', child: ScInput()),
                    ScField(
                      label: 'Expiry',
                      child: ScInput(hint: 'YYYY-MM-DD'),
                    ),
                  ],
                  onSave: () {},
                ),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Empty state',
                ScBlockEmptyState(onAction: () {}),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Alert banner',
                ScBlockAlertBanner(onAction: () {}),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Settings panel',
                ScBlockSettingsPanel(onSave: () {}),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Templates oracle — dashboard/list/settings with oracle content,
/// mirroring the Templates (3) section of html/gallery.html.
class ScTemplatesGallery extends StatelessWidget {
  const ScTemplatesGallery({super.key});

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Scaffold(
      backgroundColor: t.bg,
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _galleryHeading(context, 'sc-* Flutter seat — 3 templates'),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Dashboard',
                ScTemplateDashboard(
                  banner: ScBlockAlertBanner(onAction: () {}),
                ),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'List',
                ScTemplateList(
                  toolbar: ScBlockTableToolbar(onExport: () {}, onAdd: () {}),
                  emptyState: ScBlockEmptyState(onAction: () {}),
                ),
              ),
              const SizedBox(height: 14),
              _gallerySection(
                context,
                'Settings',
                ScTemplateSettings(
                  settingsPanel: ScBlockSettingsPanel(onSave: () {}),
                  formSection: ScBlockFormSection(
                    fields: const [
                      ScField(label: 'Course', child: ScInput()),
                      ScField(
                        label: 'Expiry',
                        child: ScInput(hint: 'YYYY-MM-DD'),
                      ),
                    ],
                    onSave: () {},
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Shells oracle — all 7 layouts at a fixed frame height. At wide
/// widths the sidebar family shows its chrome; at 390 it collapses to
/// the bottom tab bar (the CSS 820px rule), which is the point of the
/// narrow golden.
class ScShellsGallery extends StatelessWidget {
  const ScShellsGallery({super.key, this.frameHeight = 300});
  final double frameHeight;

  static const _nav = [
    ScNavItem(
      label: 'Overview',
      icon: Icons.dashboard_outlined,
      selected: true,
    ),
    ScNavItem(label: 'Register', icon: Icons.list_alt_outlined),
    ScNavItem(label: 'Settings', icon: Icons.settings_outlined),
  ];
  static const _secondary = [
    ScNavItem(
      label: 'Reminders',
      icon: Icons.notifications_outlined,
      selected: true,
    ),
    ScNavItem(label: 'Profile', icon: Icons.person_outline),
  ];

  @override
  Widget build(BuildContext context) {
    final t = ScTokens.of(context);
    return Scaffold(
      backgroundColor: t.bg,
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _galleryHeading(context, 'sc-* Flutter seat — 7 shells'),
              const SizedBox(height: 14),
              for (final layout in ScShellLayout.values) ...[
                Text(
                  layout.shellName,
                  style: TextStyle(
                    color: t.text,
                    fontSize: 17,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 8),
                Container(
                  height: frameHeight,
                  decoration: BoxDecoration(
                    border: Border.all(color: t.borderStrong),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  clipBehavior: Clip.antiAlias,
                  child: ScShell(
                    layout: layout,
                    brand: 'Acme Register',
                    navItems: _nav,
                    secondaryTitle: 'Settings',
                    secondaryItems: _secondary,
                    subbarText: 'Academy register · 45 staff',
                    child: SingleChildScrollView(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Main — ${layout.shellName}',
                            style: TextStyle(
                              color: t.text,
                              fontSize: 18,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                          const SizedBox(height: 8),
                          Text(
                            '42 of 45 staff compliant.',
                            style: TextStyle(color: t.muted, fontSize: 14),
                          ),
                          const SizedBox(height: 12),
                          const ScBlockKpiRow(),
                        ],
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 18),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

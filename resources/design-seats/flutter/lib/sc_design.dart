/// SliceContract sc-* design system — Flutter seat (rendered primitives,
/// blocks, templates and shells).
library;

export 'src/sc_blocks.dart';
export 'src/sc_gallery.dart';
export 'src/sc_primitives.dart';
export 'src/sc_shells.dart';
export 'src/sc_templates.dart';
export 'src/sc_tokens.dart';

/// The 19 contract primitives this seat renders
/// (resources/design-seats/contract.json). Census denominator: 19.
const scFlutterPrimitives = <String>[
  'button',
  'link',
  'input',
  'textarea',
  'select',
  'checkbox',
  'radio',
  'switch',
  'field',
  'badge',
  'alert',
  'card',
  'dialog',
  'tabs',
  'table',
  'toast',
  'tooltip',
  'skeleton',
  'spinner',
];

/// The 6 contract blocks this seat renders. Census denominator: 6.
const scFlutterBlocks = <String>[
  'kpi-row',
  'table-toolbar',
  'form-section',
  'empty-state',
  'alert-banner',
  'settings-panel',
];

/// The 3 contract templates this seat renders. Census denominator: 3.
const scFlutterTemplates = <String>['dashboard', 'list', 'settings'];

/// The 7 shell layouts this seat renders (CSS `data-layout` values).
/// Census denominator: 7.
const scFlutterShells = <String>[
  'sidebar',
  'topbar',
  'horizontal',
  'compact-sidebar',
  'two-column-sidebar',
  'dual-header',
  'dark-sidebar',
];

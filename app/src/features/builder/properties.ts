/**
 * The property registry (docs/p5/DESIGN.md 4.1): one descriptor for every v2 key of the document, of a
 * section (common keys plus those of its layout), of an element per type, of a typed column and of the
 * nested objects. The property panel is driven by this table and nothing else, so a key the format knows
 * is a control the builder shows. `tests/builder-properties.test.ts` checks it against
 * `tests/definition-keys.json` (shared with the PHP validator), so a new key cannot be forgotten.
 *
 * `kind` is the shape of the value, named as in definition-keys.json. `structure` kinds (elements,
 * sections, lists of columns or rows) are edited on the canvas, not in the panel.
 */
import { containersOf, type ContainerKind } from './containers';

export type PropertyGroup = 'general' | 'rules' | 'print' | 'advanced';

export type PropertyDef = {
  key: string;
  kind: string;
  group: PropertyGroup;
  /** enum values */
  values?: readonly string[];
  /** The enum is a pattern list: a value outside it is allowed (prefill). */
  open?: boolean;
  default?: string | number | boolean;
  required?: boolean;
  /** Typed column keys that apply to some types only. */
  whenType?: readonly string[];
};

const CHOICE = ['single_choice', 'multi_choice', 'checkbox_group'] as const;
export const ELEMENT_TYPES = [
  'integer', 'decimal', 'percent', 'currency', 'calculated', 'text', 'long_text', 'date', 'month', 'yes_no', 'declaration',
  'attachment', 'single_choice', 'multi_choice', 'checkbox_group', 'rating', 'auto', 'static_text', 'heading', 'blank',
] as const;
const TYPED = ['integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date', 'month', 'yes_no', 'single_choice', 'multi_choice', 'checkbox_group', 'rating', 'attachment', 'auto', 'calculated', 'declaration'] as const;
const ELEMENT_ENUM = [...TYPED.slice(0, 13), 'static_text', ...TYPED.slice(13)];

const GROUP: Record<string, PropertyGroup> = {
  required: 'rules', na: 'rules', read_only: 'rules', zero: 'rules', min: 'rules', max: 'rules', step: 'rules',
  visible_if: 'rules', default_expr: 'rules', calc: 'rules', blank_as_zero: 'rules', decimals: 'rules', prefill: 'rules',
  suggest_from: 'rules', total: 'rules', carry_forward: 'rules', carry_from: 'rules', running_total: 'rules',
  requires_sign_off: 'rules', filler: 'rules', row_statuses: 'rules', due_rule: 'rules', personal_data: 'rules',
  row_checks: 'rules', block_checks: 'rules', checks: 'rules', derive_rows: 'rules', require_church_rows: 'rules',
  min_rows: 'rules', source: 'rules',
  page_break_before: 'print', keep_together: 'print', print_as: 'print', width: 'print', align: 'print', row_numbers: 'print',
  print: 'print', pages: 'print', printed_rows: 'print', card_layout: 'print', column_groups: 'print', row_label_column: 'print', totals_label: 'print',
  _notes: 'advanced', id: 'advanced', schema_version: 'advanced', applies_from: 'advanced',
};

function def(key: string, kind: string, extra: Partial<PropertyDef> = {}): PropertyDef {
  return { key, kind, group: GROUP[key] ?? 'general', ...extra };
}

const bool = (key: string) => def(key, 'bool');

// ---- the document ----------------------------------------------------------------------------------

export const DOCUMENT_PROPS: PropertyDef[] = [
  def('schema_version', 'enum', { values: [2], required: true } as never),
  def('key', 'key', { required: true }),
  def('title', 'label', { required: true }),
  def('display_name', 'text'),
  def('subtitle', 'label'),
  def('description', 'label'),
  def('instruction', 'label'),
  def('instructions', 'label'),
  def('notes', 'label'),
  def('cycle', 'enum', { values: ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'], required: true }),
  def('subject_level', 'enum', { values: ['district', 'zone'], required: true }),
  def('entry_mode', 'enum', { values: ['district', 'per_church', 'both'], required: true }),
  def('owner_department', 'unit_key'),
  def('applies_from', 'date'),
  def('due_rule', 'object:due_rule'),
  bool('requires_sign_off'),
  def('filler', 'enum', { values: ['pastorate', 'treasury'], default: 'pastorate' }),
  bool('row_statuses'),
  def('header', 'elements'),
  def('sections', 'sections', { required: true }),
  def('checks', 'list:check'),
  def('pages', 'list:page'),
  def('print', 'object:print'),
  def('_notes', 'notes'),
];

// ---- sections ---------------------------------------------------------------------------------------

export const SECTION_COMMON: PropertyDef[] = [
  def('key', 'key', { required: true }),
  def('id', 'text'),
  def('layout', 'enum', { values: ['fields', 'narrative', 'two_column_items', 'table', 'matrix', 'church_table', 'repeating_table', 'blocks', 'sign_off'], required: true }),
  def('letter', 'text'),
  def('title', 'label'),
  def('instructions', 'label'),
  def('visible_if', 'formula'),
  bool('page_break_before'),
  bool('keep_together'),
  bool('review_panel'),
  def('personal_data', 'enum', { values: ['giving'] }),
  def('_notes', 'notes'),
];

export const SECTION_LAYOUT_PROPS: Record<string, PropertyDef[]> = {
  fields: [def('fields', 'elements'), def('print_as', 'enum', { values: ['row'] })],
  narrative: [def('fields', 'elements')],
  two_column_items: [def('items', 'elements')],
  table: [def('columns', 'list:table_column'), def('rows', 'elements')],
  matrix: [
    def('rows', 'list:matrix_row'), def('columns', 'list:column'), def('column_groups', 'list:column_group'),
    def('row_label_column', 'object:row_label_column'), def('totals_label', 'label'), def('row_checks', 'list:check'),
  ],
  church_table: [
    def('columns', 'list:column'), def('column_groups', 'list:column_group'), def('row_label_column', 'object:row_label_column'),
    def('totals_label', 'label'), bool('card_layout'), bool('require_church_rows'), def('row_numbers', 'bool', { default: false }), def('row_checks', 'list:check'),
  ],
  repeating_table: [
    def('columns', 'list:column'), def('column_groups', 'list:column_group'), def('printed_rows', 'integer'), def('min_rows', 'integer'),
    def('derive_rows', 'object:derive_rows'), def('row_numbers', 'bool', { default: true }), def('row_checks', 'list:check'),
  ],
  blocks: [def('block_sections', 'sections'), def('block_checks', 'list:check')],
  sign_off: [def('entries', 'list:sign_off_entry')],
};

/** The properties of a section of this layout: the common keys, then the layout's. */
export function sectionProps(layout: string | undefined): PropertyDef[] {
  return [...SECTION_COMMON, ...(SECTION_LAYOUT_PROPS[layout ?? 'fields'] ?? SECTION_LAYOUT_PROPS.fields)];
}

// ---- elements ---------------------------------------------------------------------------------------

const ELEMENT_BASE: PropertyDef[] = [
  def('key', 'key', { required: true }),
  def('no', 'text'),
  def('label', 'label', { required: true }),
  def('type', 'enum', { values: ELEMENT_ENUM, default: 'integer' }),
  bool('required'),
  bool('na'),
  bool('read_only'),
  def('visible_if', 'formula'),
  def('default_expr', 'formula'),
  def('prefill', 'enum', { values: ['church_count.<type>', 'last_membership', 'districts_in_zone', 'user.name', 'period.label', 'target'], open: true }),
  def('suggest_from', 'object:suggest_from'),
  def('_notes', 'notes'),
];
const NUMERIC_EXTRA: PropertyDef[] = [
  def('zero', 'enum', { values: ['allowed', 'not_allowed'], default: 'allowed' }),
  def('min', 'number'),
  def('max', 'number'),
  def('calc', 'formula'),
];
const without = (list: PropertyDef[], keys: string[]) => list.filter((p) => !keys.includes(p.key));

/** The properties of an element (a field, item or table row) of this type. */
export function elementProps(type: string | undefined): PropertyDef[] {
  switch (type ?? 'integer') {
    case 'integer':
    case 'currency':
      return [...ELEMENT_BASE, ...NUMERIC_EXTRA];
    case 'decimal':
    case 'percent':
      return [...ELEMENT_BASE, ...NUMERIC_EXTRA, def('decimals', 'integer')];
    case 'calculated':
      return [...without(ELEMENT_BASE, ['required', 'na', 'read_only', 'default_expr', 'prefill']), def('calc', 'formula'), bool('blank_as_zero'), def('decimals', 'integer')];
    case 'single_choice':
    case 'multi_choice':
    case 'checkbox_group':
      return [...ELEMENT_BASE, def('options', 'list:option')];
    case 'rating':
      return [...ELEMENT_BASE, def('min', 'number', { default: 1 }), def('max', 'number', { default: 5 }), def('step', 'number', { default: 1 }), def('labels', 'object:rating_labels')];
    case 'auto':
      return [
        ...without(ELEMENT_BASE, ['na', 'default_expr', 'suggest_from', 'prefill']),
        def('prefill', 'text'),
        def('source', 'enum', { values: ['period.label', 'period.year', 'district.name', 'zone.name', 'church.name', 'pastor.name', 'submission.date', 'submission.received_date', 'submission.reference'] }),
      ];
    case 'static_text':
      return [...without(ELEMENT_BASE, ['no', 'required', 'na', 'read_only', 'default_expr', 'prefill', 'suggest_from']), def('text', 'label')];
    case 'heading':
      return without(ELEMENT_BASE, ['required', 'na', 'read_only', 'visible_if', 'default_expr', 'prefill', 'suggest_from']);
    case 'blank':
      return [def('type', 'enum', { values: ELEMENT_ENUM }), def('_notes', 'notes')];
    default:
      return ELEMENT_BASE; // text, long_text, date, month, yes_no, declaration, attachment
  }
}

/** Keys an item inside a `two_column_items` list adds. */
export const ITEM_PROPS: PropertyDef[] = [def('column', 'enum', { values: ['left', 'right'], default: 'left' })];

/** A matrix row: only a key and a label (values live in the columns). */
export const MATRIX_ROW_PROPS: PropertyDef[] = [def('key', 'key', { required: true }), def('no', 'text'), def('label', 'label', { required: true }), def('visible_if', 'formula'), def('_notes', 'notes')];

/** A table's header column: it labels the printed table and holds no value. */
export const TABLE_HEADER_PROPS: PropertyDef[] = [
  def('key', 'key', { required: true }), def('label', 'label', { required: true }),
  def('width', 'number', { default: 1 }), def('align', 'enum', { values: ['left', 'center', 'right'] }), def('_notes', 'notes'),
];

const COLUMN_TYPED: PropertyDef[] = [
  def('key', 'key', { required: true }),
  def('label', 'label', { required: true }),
  def('type', 'enum', { values: TYPED, default: 'integer' }),
  bool('required'),
  bool('na'),
  bool('read_only'),
  def('zero', 'enum', { values: ['allowed', 'not_allowed'], default: 'allowed' }),
  def('min', 'number'),
  def('max', 'number'),
  def('calc', 'formula'),
  def('default_expr', 'formula'),
  bool('blank_as_zero'),
  def('decimals', 'integer'),
  def('prefill', 'text'),
  def('total', 'enum', { values: ['sum'] }),
  def('width', 'number', { default: 1 }),
  def('align', 'enum', { values: ['left', 'center', 'right'] }),
  def('visible_if', 'formula'),
  def('options', 'list:option', { whenType: CHOICE }),
  def('step', 'number', { whenType: ['rating'] }),
  def('labels', 'object:rating_labels', { whenType: ['rating'] }),
  def('_notes', 'notes'),
];
const CHURCH_COLUMN_EXTRA: PropertyDef[] = [bool('carry_forward'), def('carry_from', 'text'), bool('running_total'), def('suggest_from', 'object:suggest_from')];

/** The properties of a typed column; church-table columns add the carry-forward keys. Keys that suit some types only are filtered by `type`. */
export function columnProps(type: string | undefined, layout?: string): PropertyDef[] {
  const t = type ?? 'integer';
  const all = layout === 'church_table' ? [...COLUMN_TYPED, ...CHURCH_COLUMN_EXTRA] : COLUMN_TYPED;
  return all.filter((p) => !p.whenType || p.whenType.includes(t));
}

/** Every column key, whatever the type (for the coverage test and the "all keys" listing). */
export function allColumnProps(layout?: string): PropertyDef[] {
  return layout === 'church_table' ? [...COLUMN_TYPED, ...CHURCH_COLUMN_EXTRA] : COLUMN_TYPED;
}

/** The properties of an item of a container, by its kind. */
export function propsForItem(kind: ContainerKind, item: { type?: string } | undefined, layout?: string): PropertyDef[] {
  switch (kind) {
    case 'element': return elementProps(item?.type);
    case 'column': return columnProps(item?.type, layout);
    case 'table_column': return TABLE_HEADER_PROPS;
    case 'matrix_row': return MATRIX_ROW_PROPS;
    case 'entry': return OBJECT_PROPS.sign_off_entry;
    case 'section': return sectionProps((item as { layout?: string } | undefined)?.layout);
  }
}

// ---- nested objects ---------------------------------------------------------------------------------

export const OBJECT_PROPS: Record<string, PropertyDef[]> = {
  print: [def('paper', 'enum', { values: ['A4'], default: 'A4' }), def('orientation', 'enum', { values: ['portrait', 'landscape'], default: 'portrait' }), def('font_pt', 'number', { default: 10 }), def('margins_mm', 'margins')],
  margins: [def('top', 'number', { default: 18 }), def('right', 'number', { default: 14 }), def('bottom', 'number', { default: 18 }), def('left', 'number', { default: 14 })],
  page: [def('no', 'integer'), def('title', 'label'), def('sections', 'list:section_key')],
  check: [def('id', 'text'), def('severity', 'enum', { values: ['error', 'warning'] }), def('expr', 'formula'), def('message', 'label')],
  option: [def('value', 'text'), def('label', 'label')],
  rating_labels: [def('min', 'label'), def('max', 'label')],
  column_group: [def('label', 'label'), def('columns', 'list:column_key'), def('_notes', 'notes')],
  row_label_column: [def('key', 'key'), def('label', 'label'), def('width', 'number')],
  sign_off_entry: [def('role', 'enum', { values: ['submitter', 'treasurer', 'pastor', 'receiver'] }), def('label', 'label')],
  derive_rows: [def('from', 'text'), def('copy', 'list:text')],
  due_rule: [def('offset_days', 'integer')],
  suggest_from: [def('form', 'key'), def('path', 'text')],
};

/** Kinds the panel does not edit: they are drawn and edited on the canvas. */
export function isStructure(kind: string): boolean {
  return kind === 'elements' || kind === 'sections' || kind === 'list:column' || kind === 'list:matrix_row' || kind === 'list:table_column';
}

export const GROUP_ORDER: PropertyGroup[] = ['general', 'rules', 'print', 'advanced'];

export function byGroup(props: readonly PropertyDef[]): { group: PropertyGroup; props: PropertyDef[] }[] {
  return GROUP_ORDER.map((group) => ({ group, props: props.filter((p) => p.group === group && !isStructure(p.kind)) })).filter((g) => g.props.length > 0);
}

export { containersOf };

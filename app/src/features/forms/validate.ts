/**
 * Client validator of the form definition (schema v2, docs/form-definition-v2.md section 10).
 * TypeScript mirror of api/app/Forms/DefinitionValidator.php; both are held to the same error
 * codes by tests/definition-vectors.json. Callers upgrade first (toV2), so a v1 key left in a
 * document that says it is v2 is reported as `removed_key`. The server stays the authority: the
 * builder uses this for instant feedback while editing, the PUT draft check decides.
 */
import { parse, type AstNode } from '../../lib/formula/parser';
import { strictP5Issues } from './validateP5';

export type DefinitionIssue = {
  path: string | null;
  code: string;
  message: string;
  /** `error` unless stated; only the phase 5 warnings are `warning` (L154). */
  severity?: 'error' | 'warning';
  /** `unknown_reference` {ref}, `circular_formula` {cycle}, `missing_translation` {locale}. */
  meta?: { ref?: string; cycle?: string[]; locale?: string };
};
type Obj = Record<string, unknown>;

export const FIELD_TYPES = [
  'integer', 'decimal', 'percent', 'currency', 'text', 'long_text', 'date', 'month',
  'yes_no', 'single_choice', 'multi_choice', 'checkbox_group', 'rating', 'static_text',
  'attachment', 'auto', 'calculated', 'declaration',
] as const;
/** Row markers inside rows/fields/items: no key, no answer. */
export const MARKER_TYPES = ['heading', 'blank'] as const;
export const CHOICE_TYPES = ['single_choice', 'multi_choice', 'checkbox_group'] as const;
export const LAYOUTS = [
  'fields', 'table', 'repeating_table', 'church_table', 'two_column_items', 'matrix', 'blocks', 'narrative', 'sign_off',
] as const;
export const ENTRY_MODES = ['district', 'per_church', 'both'] as const;
export const PAPERS = ['A4'] as const;
export const ORIENTATIONS = ['portrait', 'landscape'] as const;
export const SIGN_OFF_ROLES = ['submitter', 'treasurer', 'pastor', 'receiver'] as const;
export const CYCLES = ['weekly', 'monthly', 'quarterly', 'biannual', 'annual'] as const;
export const MIN_FONT_PT = 8;

const ALIGNS = ['left', 'center', 'right'];
const ZERO_RULES = ['allowed', 'not_allowed'];
const HOST_FUNCTIONS = ['prev', 'prev_year', 'church_count', 'stats_metric', 'monthly_sum', 'church_stat_count', 'dept_reports_count'];

const has = (o: Obj, k: string) => Object.prototype.hasOwnProperty.call(o, k);
const isObj = (v: unknown): v is Obj => typeof v === 'object' && v !== null && !Array.isArray(v);
/** PHP is_array: a JSON list or object. */
const isArr = (v: unknown): v is Obj | unknown[] => Array.isArray(v) || isObj(v);
/** PHP array_is_list on decoded JSON: a list, or the empty object (which PHP decodes to []). */
const isList = (v: unknown): boolean => Array.isArray(v) || (isObj(v) && Object.keys(v).length === 0);
const isNum = (v: unknown): v is number => typeof v === 'number' && Number.isFinite(v);
const isScalar = (v: unknown) => ['string', 'number', 'boolean'].includes(typeof v);
const isBlankArr = (v: unknown) => (Array.isArray(v) ? v.length === 0 : isObj(v) && Object.keys(v).length === 0);
/** PHP empty(). */
const empty = (v: unknown): boolean => v == null || v === false || v === 0 || v === '' || v === '0' || isBlankArr(v);
/** PHP (array)$v: entries as [key, value]. */
const entries = (v: unknown): [string, unknown][] => {
  if (v == null) return [];
  if (Array.isArray(v)) return v.map((x, i) => [String(i), x]);
  if (isObj(v)) return Object.entries(v);
  return [['0', v]];
};
const isLabel = (l: unknown): boolean => {
  if (typeof l === 'string') return l.trim() !== '';
  return isObj(l) && typeof l.en === 'string' && l.en.trim() !== '';
};
const str = (v: unknown) => (isScalar(v) ? String(v) : '?');

export function definitionIssues(def: unknown, complete = true): DefinitionIssue[] {
  const v = new Validator();
  v.document(isObj(def) ? def : {}, complete);
  // Phase 5 strict checks (docs/form-definition-v2.md 10.1): labels, references and cycles.
  return [...v.issues, ...strictP5Issues(def)];
}

class Validator {
  issues: DefinitionIssue[] = [];
  private fieldKeys = new Map<string, string>();

  add(path: string | null, code: string, message: string) {
    this.issues.push({ path, code, message });
  }

  document(def: Obj, complete: boolean) {
    const required = complete ? ['key', 'title', 'cycle', 'subject_level', 'sections'] : ['key', 'cycle', 'sections'];
    for (const name of required) {
      if (empty(def[name])) this.add(name, `missing_${name}`, `missing '${name}'`);
    }
    if (has(def, 'schema_version') && def.schema_version !== 2) {
      this.add('schema_version', 'invalid_schema_version', 'schema_version must be 2');
    }
    if (def.cycle != null && !(CYCLES as readonly unknown[]).includes(def.cycle)) {
      this.add('cycle', 'unknown_cycle', `unknown cycle '${str(def.cycle)}'`);
    }
    if (has(def, 'applies_from') && def.applies_from !== null && !validDate(def.applies_from)) {
      this.add('applies_from', 'invalid_applies_from', 'applies_from must be a date written YYYY-MM-DD');
    }
    if (!has(def, 'entry_mode')) {
      this.add('entry_mode', 'missing_entry_mode', "missing 'entry_mode'");
    } else if (!(ENTRY_MODES as readonly unknown[]).includes(def.entry_mode)) {
      this.add('entry_mode', 'invalid_entry_mode', 'entry_mode must be district, per_church or both');
    }
    for (const removed of ['scope_switch', 'visible_to', 'assigned_role']) {
      if (has(def, removed)) this.add(removed, 'removed_key', `'${removed}' is not part of schema v2`);
    }
    this.print(def);

    let sections: unknown = def.sections ?? [];
    if (!isArr(sections) || !isList(sections)) {
      this.add('sections', 'invalid_sections', 'sections must be a list');
      sections = [];
    }
    const sectionKeys: string[] = [];
    entries(sections).forEach(([i, section]) => {
      const path = `sections[${i}]`;
      if (!isObj(section)) {
        this.add(path, 'invalid_section', 'a section must be an object');
        return;
      }
      this.section(section, path, false);
      const key = section.key;
      if (typeof key === 'string' && key !== '') {
        if (sectionKeys.includes(key)) this.add(`${path}.key`, 'duplicate_section_key', `duplicate section key '${key}'`);
        else sectionKeys.push(key);
      }
    });

    entries(def.checks).forEach(([j, check]) => this.check(check, `checks[${j}]`));
    this.pages(def, sectionKeys);
  }

  private print(def: Obj) {
    if (!has(def, 'print')) return;
    const print = def.print;
    if (!isArr(print) || (!isBlankArr(print) && isList(print))) {
      this.add('print', 'invalid_print', 'print must be an object');
      return;
    }
    const p = (Array.isArray(print) ? {} : print) as Obj;
    if (has(p, 'template')) this.add('print.template', 'removed_key', "'print.template' is not part of schema v2");
    if (has(p, 'paper') && !(PAPERS as readonly unknown[]).includes(p.paper)) this.add('print.paper', 'invalid_paper', 'paper must be A4');
    if (has(p, 'orientation') && !(ORIENTATIONS as readonly unknown[]).includes(p.orientation)) {
      this.add('print.orientation', 'invalid_orientation', 'orientation must be portrait or landscape');
    }
    if (has(p, 'font_pt') && (!isNum(p.font_pt) || p.font_pt < MIN_FONT_PT)) {
      this.add('print.font_pt', 'invalid_font_pt', `font_pt must be a number of at least ${MIN_FONT_PT}`);
    }
    if (has(p, 'margins_mm')) {
      const m = p.margins_mm;
      let ok = isNum(m) ? m >= 0 : isObj(m) && Object.keys(m).length > 0;
      if (ok && isObj(m)) {
        for (const [side, value] of Object.entries(m)) {
          if (!['top', 'right', 'bottom', 'left'].includes(side) || !isNum(value) || value < 0) ok = false;
        }
      }
      if (!ok) this.add('print.margins_mm', 'invalid_margins', 'margins_mm must be a number or {top, right, bottom, left} of non-negative numbers');
    }
  }

  private section(section: Obj, base: string, inBlock: boolean) {
    if (empty(section.key) || typeof section.key !== 'string') this.add(`${base}.key`, 'missing_section_key', 'section is missing a key');
    const layout = section.layout ?? null;
    if (empty(layout)) {
      this.add(`${base}.layout`, 'missing_layout', 'section is missing a layout');
    } else if (!(LAYOUTS as readonly unknown[]).includes(layout)) {
      this.add(`${base}.layout`, 'unknown_layout', `unknown layout '${str(layout)}'`);
    } else if (inBlock && (layout === 'blocks' || layout === 'church_table')) {
      this.add(`${base}.layout`, 'blocks_nesting', 'blocks cannot nest blocks or church tables');
    }
    for (const removed of ['visible_to', 'assigned_role']) {
      if (has(section, removed)) this.add(`${base}.${removed}`, 'removed_key', `'${removed}' is not part of schema v2`);
    }
    if (has(section, 'letter') && section.letter !== null && !(typeof section.letter === 'string' && /^[A-Z0-9]{1,3}$/.test(section.letter))) {
      this.add(`${base}.letter`, 'invalid_letter', 'letter must be 1 to 3 capital letters or digits');
    }
    for (const flag of ['page_break_before', 'keep_together', 'review_panel']) {
      if (has(section, flag) && typeof section[flag] !== 'boolean') this.add(`${base}.${flag}`, 'invalid_boolean', `${flag} must be true or false`);
    }
    if (has(section, 'print_as') && !(section.print_as === 'row' && layout === 'fields')) {
      this.add(`${base}.print_as`, 'invalid_print_as', "print_as must be 'row', on a fields section");
    }
    this.visibleIf(section, base);

    for (const container of ['fields', 'rows', 'items']) {
      entries(section[container]).forEach(([j, element]) => {
        this.element(element, `${base}.${container}[${j}]`, layout === 'matrix' && container === 'rows');
      });
    }
    const columnKeys = new Set<string>();
    entries(section.columns).forEach(([j, column]) => {
      const path = `${base}.columns[${j}]`;
      if (!isObj(column)) {
        this.add(path, 'invalid_column', 'a column must be an object');
        return;
      }
      if (empty(column.key)) {
        this.add(`${path}.key`, 'missing_column_key', 'column is missing a key');
      } else if (columnKeys.has(str(column.key))) {
        this.add(`${path}.key`, 'duplicate_column_key', `duplicate column key '${str(column.key)}'`);
      } else {
        columnKeys.add(str(column.key));
      }
      const type = column.type ?? 'integer';
      if (['static_text', ...MARKER_TYPES].includes(type as string)) {
        this.add(`${path}.type`, 'invalid_column_type', `a column cannot be '${str(type)}'`);
      } else {
        this.typed(column, path);
      }
      if (has(column, 'width') && (!isNum(column.width) || column.width <= 0)) this.add(`${path}.width`, 'invalid_width', 'width must be a positive number');
      if (has(column, 'align') && !ALIGNS.includes(column.align as string)) this.add(`${path}.align`, 'invalid_align', 'align must be left, center or right');
    });

    for (const container of ['row_checks', 'block_checks', 'checks']) {
      entries(section[container]).forEach(([j, check]) => this.check(check, `${base}.${container}[${j}]`));
    }
    entries(section.block_sections).forEach(([j, inner]) => {
      if (isObj(inner)) this.section(inner, `${base}.block_sections[${j}]`, true);
    });

    if (layout === 'sign_off') {
      const list = section.entries;
      if (!isArr(list) || isBlankArr(list) || !isList(list)) {
        this.add(`${base}.entries`, 'missing_sign_off_entries', 'a sign_off section needs entries');
      } else {
        entries(list).forEach(([j, entry]) => {
          const path = `${base}.entries[${j}]`;
          if (!isObj(entry) || !isLabel(entry.label)) {
            this.add(path, 'invalid_sign_off_entry', 'a sign_off entry needs role and label');
          } else if (!(SIGN_OFF_ROLES as readonly unknown[]).includes(entry.role ?? null)) {
            this.add(`${path}.role`, 'invalid_sign_off_role', `role must be one of ${SIGN_OFF_ROLES.join(', ')}`);
          }
        });
      }
    }
  }

  private element(element: unknown, path: string, matrixRow: boolean) {
    if (!isObj(element)) {
      this.add(path, 'invalid_field', 'an element must be an object');
      return;
    }
    const type = element.type ?? null;
    if ((MARKER_TYPES as readonly unknown[]).includes(type)) return;
    const key = element.key ?? null;
    if (empty(key) || !isScalar(key)) {
      this.add(`${path}.key`, 'missing_field_key', 'element is missing a key');
    } else if (this.fieldKeys.has(String(key))) {
      this.add(`${path}.key`, 'duplicate_field_key', `duplicate field key '${String(key)}' (first at ${this.fieldKeys.get(String(key))})`);
    } else {
      this.fieldKeys.set(String(key), path);
    }
    if (matrixRow) {
      this.visibleIf(element, path);
      return;
    }
    this.typed(element, path);
    if (type === 'static_text') {
      if (!isLabel(element.text) && !isLabel(element.label)) this.add(`${path}.text`, 'missing_text', 'static_text needs text');
      if (!empty(element.required)) this.add(`${path}.required`, 'invalid_static_text', 'static_text has no answer and cannot be required');
    }
  }

  private typed(element: Obj, path: string) {
    const type = element.type ?? 'integer';
    if (!(FIELD_TYPES as readonly unknown[]).includes(type)) this.add(`${path}.type`, 'unknown_type', `unknown type '${str(type)}'`);
    for (const removed of ['label_source', 'system_count']) {
      if (has(element, removed)) this.add(`${path}.${removed}`, 'removed_key', `'${removed}' belongs under _notes in schema v2`);
    }
    if ((CHOICE_TYPES as readonly unknown[]).includes(type)) this.options(element, path);
    if (type === 'rating') this.rating(element, path);
    if (has(element, 'zero') && !ZERO_RULES.includes(element.zero as string)) this.add(`${path}.zero`, 'invalid_zero', 'zero must be allowed or not_allowed');
    if (type !== 'rating') {
      const min = element.min ?? null;
      const max = element.max ?? null;
      if ((min !== null && !isNum(min)) || (max !== null && !isNum(max)) || (isNum(min) && isNum(max) && min > max)) {
        this.add(`${path}.min`, 'invalid_range', 'min and max must be numbers with min not above max');
      }
    }
    for (const name of ['calc', 'expr', 'default_expr']) this.formula(element[name] ?? null, `${path}.${name}`);
    this.visibleIf(element, path);
  }

  private options(element: Obj, path: string) {
    const options = element.options ?? null;
    if (!isArr(options) || isBlankArr(options)) {
      this.add(`${path}.options`, 'missing_options', 'a choice needs options');
      return;
    }
    const seen = new Set<string>();
    for (const [, option] of entries(options)) {
      const value = isObj(option) ? (option.value ?? null) : null;
      if (!isList(options) || typeof value !== 'string' || value === '' || seen.has(value) || !isLabel((option as Obj).label ?? null)) {
        this.add(`${path}.options`, 'invalid_options', 'options must be a list of {value, label} with unique non-empty text values');
        return;
      }
      seen.add(value);
    }
  }

  private rating(element: Obj, path: string) {
    const min = element.min ?? 1;
    const max = element.max ?? 5;
    const step = element.step ?? 1;
    let ok = isNum(min) && isNum(max) && isNum(step) && step > 0 && min < max;
    if (ok) {
      const steps = ((max as number) - (min as number)) / (step as number);
      ok = Math.abs(steps - Math.round(steps)) < 1e-9;
    }
    if (ok && has(element, 'labels')) {
      const labels = element.labels;
      ok = isObj(labels);
      if (ok) {
        for (const [end, label] of Object.entries(labels as Obj)) {
          if (!['min', 'max'].includes(end) || !isLabel(label)) ok = false;
        }
      }
    }
    if (!ok) this.add(path, 'invalid_rating', 'rating needs min < max, a positive step that divides the range, and labels {min?, max?}');
  }

  private visibleIf(element: Obj, path: string) {
    if (!has(element, 'visible_if')) return;
    const ast = this.formula(element.visible_if, `${path}.visible_if`, true);
    if (ast !== null && usesHostFunction(ast)) this.add(`${path}.visible_if`, 'invalid_visible_if', "visible_if may only read this report's own answers");
  }

  private check(check: unknown, path: string) {
    if (!isObj(check)) {
      this.add(path, 'invalid_check', 'a check must be an object');
      return;
    }
    for (const name of ['id', 'severity', 'expr']) {
      if (empty(check[name])) this.add(`${path}.${name}`, `missing_check_${name}`, `check missing '${name}'`);
    }
    if (!empty(check.severity) && !['error', 'warning'].includes(check.severity as string)) {
      this.add(`${path}.severity`, 'invalid_severity', 'severity must be error or warning');
    }
    if (!empty(check.expr)) this.formula(check.expr, `${path}.expr`);
  }

  private pages(def: Obj, sectionKeys: string[]) {
    if (!has(def, 'pages')) return;
    const pages = def.pages;
    if (!isArr(pages) || isBlankArr(pages) || !isList(pages)) {
      this.add('pages', 'invalid_pages', 'pages must be a non-empty list');
      return;
    }
    const placed = new Set<string>();
    const numbers = new Set<number>();
    entries(pages).forEach(([i, page]) => {
      const path = `pages[${i}]`;
      const p = isObj(page) ? page : null;
      if (
        !p || !Number.isInteger(p.no) || (p.no as number) < 1 ||
        !isArr(p.sections) || isBlankArr(p.sections) || !isList(p.sections) ||
        (has(p, 'title') && p.title !== null && !isLabel(p.title))
      ) {
        this.add(path, 'invalid_page', 'a page needs no (a positive integer) and a list of section keys');
        return;
      }
      const no = p.no as number;
      if (numbers.has(no)) this.add(`${path}.no`, 'duplicate_page_no', `page ${no} appears twice`);
      numbers.add(no);
      for (const [, key] of entries(p.sections)) {
        if (typeof key !== 'string' || !sectionKeys.includes(key)) {
          this.add(`${path}.sections`, 'unknown_page_section', `page ${no} names unknown section '${str(key)}'`);
        } else if (placed.has(key)) {
          this.add(`${path}.sections`, 'section_in_two_pages', `section '${key}' is on more than one page`);
        } else {
          placed.add(key);
        }
      }
    });
    for (const key of sectionKeys) {
      if (!placed.has(key)) this.add('pages', 'section_not_in_page', `section '${key}' is on no page`);
    }
  }

  private formula(expr: unknown, path: string, required = false): AstNode | null {
    if (expr === null && !required) return null;
    if (typeof expr !== 'string' || expr.trim() === '') {
      this.add(path, 'invalid_formula', 'expression must be a non-empty string');
      return null;
    }
    try {
      return parse(expr);
    } catch (e) {
      this.add(path, 'invalid_formula', `bad formula '${expr}': ${e instanceof Error ? e.message : 'error'}`);
      return null;
    }
  }
}

function validDate(v: unknown): boolean {
  if (typeof v !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(v)) return false;
  const d = new Date(`${v}T00:00:00Z`);
  return !Number.isNaN(d.getTime()) && d.toISOString().slice(0, 10) === v;
}

function usesHostFunction(node: unknown): boolean {
  if (Array.isArray(node)) return node.some(usesHostFunction);
  if (!isObj(node)) return false;
  if (node.type === 'call' && HOST_FUNCTIONS.includes(node.name as string)) return true;
  return Object.values(node).some((child) => isArr(child) && usesHostFunction(child));
}

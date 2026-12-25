/**
 * Phase 5 definition checks (docs/form-definition-v2.md 10.1): the strict checks `missing_label`,
 * `unknown_reference` and `circular_formula`, the review and publish checks `missing_owner` and
 * `unknown_owner`, and the `missing_translation` warnings. A mirror of the PHP validator; the shared
 * vectors in tests/definition-vectors.json keep the two in step. Stored versions are never held to these
 * (L120): `structural()` on the server does not run them.
 */
import { parse, type AstNode } from '../../lib/formula/parser';
import type { DefinitionIssue } from './validate';

type Obj = Record<string, unknown>;

const isObj = (v: unknown): v is Obj => typeof v === 'object' && v !== null && !Array.isArray(v);
const list = (v: unknown): unknown[] => (Array.isArray(v) ? v : isObj(v) ? Object.values(v) : []);
const has = (o: Obj, k: string) => Object.prototype.hasOwnProperty.call(o, k);

/** English text of a label (plain text or {en, ...}); '' when there is none. */
function english(label: unknown): string {
  if (typeof label === 'string') return label;
  return isObj(label) && typeof label.en === 'string' ? label.en : '';
}

const TABLE_LIKE = ['matrix', 'church_table', 'repeating_table'];
const ELEMENT_CONTAINERS = ['fields', 'items', 'rows'] as const;

type SectionCtx = { obj: Obj; path: string; key: string; layout: string };
type Item = { obj: Obj; path: string; kind: 'field' | 'column' | 'matrix_row' | 'header'; section: SectionCtx | null };

/** The form flattened once: sections (blocks included), their items in document order, and the lookup tables. */
class Model {
  sections: SectionCtx[] = [];
  items: Item[] = [];
  fieldKeys = new Set<string>();
  /** Column keys of every matrix, church table and repeating table (row scope). */
  columnKeys = new Set<string>();
  byKey = new Map<string, SectionCtx>();
  columnsOf = new Map<string, Set<string>>();
  rowKeysOf = new Map<string, Set<string>>();

  constructor(def: Obj) {
    list(def.header).forEach((h, i) => {
      if (isObj(h)) {
        this.items.push({ obj: h, path: `header[${i}]`, kind: 'header', section: null });
        if (typeof h.key === 'string') this.fieldKeys.add(h.key);
      }
    });
    list(def.sections).forEach((s, i) => {
      if (isObj(s)) this.walk(s, `sections[${i}]`);
    });
  }

  private walk(section: Obj, path: string) {
    const layout = typeof section.layout === 'string' ? section.layout : '';
    const ctx: SectionCtx = { obj: section, path, key: typeof section.key === 'string' ? section.key : '', layout };
    this.sections.push(ctx);
    if (ctx.key !== '' && !this.byKey.has(ctx.key)) this.byKey.set(ctx.key, ctx);
    const tableLike = TABLE_LIKE.includes(layout);
    for (const c of ELEMENT_CONTAINERS) {
      list(section[c]).forEach((el, j) => {
        if (!isObj(el)) return;
        const matrixRow = layout === 'matrix' && c === 'rows';
        this.items.push({ obj: el, path: `${path}.${c}[${j}]`, kind: matrixRow ? 'matrix_row' : 'field', section: ctx });
        if (typeof el.key === 'string' && el.key !== '') {
          if (matrixRow) {
            if (!this.rowKeysOf.has(ctx.key)) this.rowKeysOf.set(ctx.key, new Set());
            this.rowKeysOf.get(ctx.key)!.add(el.key);
          } else {
            this.fieldKeys.add(el.key);
          }
        }
      });
    }
    list(section.columns).forEach((col, j) => {
      if (!isObj(col)) return;
      this.items.push({ obj: col, path: `${path}.columns[${j}]`, kind: 'column', section: ctx });
      if (tableLike && typeof col.key === 'string' && col.key !== '') {
        this.columnKeys.add(col.key);
        if (!this.columnsOf.has(ctx.key)) this.columnsOf.set(ctx.key, new Set());
        this.columnsOf.get(ctx.key)!.add(col.key);
      }
    });
    list(section.block_sections).forEach((inner, j) => {
      if (isObj(inner)) this.walk(inner, `${path}.block_sections[${j}]`);
    });
  }
}

// ---- formulas --------------------------------------------------------------------------------------

type Ref = { path: string[]; inPrev: boolean };

function refsOf(node: AstNode, inPrev: boolean, out: Ref[]): void {
  switch (node.type) {
    case 'field': out.push({ path: node.path, inPrev }); return;
    case 'neg': case 'not': refsOf(node.operand, inPrev, out); return;
    case 'arith': case 'cmp': case 'and': case 'or': refsOf(node.left, inPrev, out); refsOf(node.right, inPrev, out); return;
    case 'call': {
      const prev = inPrev || node.name === 'prev' || node.name === 'prev_year';
      for (const a of node.args) refsOf(a, prev, out);
      return;
    }
    default: return;
  }
}

/** The references of a formula; null when it does not parse (that is `invalid_formula`, not ours). */
function formulaRefs(expr: unknown): Ref[] | null {
  if (typeof expr !== 'string' || expr.trim() === '') return null;
  try {
    const out: Ref[] = [];
    refsOf(parse(expr), false, out);
    return out;
  } catch {
    return null;
  }
}

/** The reference as written after `$`: "zz", "g.zz", "m[r9].v". */
function refText(p: string[]): string {
  return p.length === 3 ? `${p[0]}[${p[1]}].${p[2]}` : p.join('.');
}

type Formula = { path: string; refs: Ref[]; owner: Item | null; section: SectionCtx | null; edge: boolean };

/** Every formula of the form with the thing it belongs to. `edge` formulas (calc, default_expr, visible_if) feed the dependency graph. */
function formulas(m: Model, def: Obj): Formula[] {
  const out: Formula[] = [];
  const add = (path: string, expr: unknown, owner: Item | null, section: SectionCtx | null, edge: boolean) => {
    const refs = formulaRefs(expr);
    if (refs) out.push({ path, refs, owner, section, edge });
  };
  for (const item of m.items) {
    for (const name of ['calc', 'default_expr', 'visible_if']) {
      if (has(item.obj, name)) add(`${item.path}.${name}`, item.obj[name], item, item.section, true);
    }
  }
  for (const s of m.sections) {
    if (has(s.obj, 'visible_if')) add(`${s.path}.visible_if`, s.obj.visible_if, null, s, true);
    for (const c of ['row_checks', 'block_checks', 'checks']) {
      list(s.obj[c]).forEach((check, k) => { if (isObj(check)) add(`${s.path}.${c}[${k}].expr`, check.expr, null, s, false); });
    }
  }
  list(def.checks).forEach((check, k) => { if (isObj(check)) add(`checks[${k}].expr`, check.expr, null, null, false); });
  return out;
}

/** Is this reference one the form can resolve? */
function resolves(m: Model, p: string[]): boolean {
  if (p.length === 1) return m.fieldKeys.has(p[0]) || m.columnKeys.has(p[0]);
  const section = m.byKey.get(p[0]);
  if (!section || !TABLE_LIKE.includes(section.layout)) return false;
  const column = p.length === 3 ? p[2] : p[1];
  if (!m.columnsOf.get(p[0])?.has(column)) return false;
  if (p.length === 3 && section.layout === 'matrix') return p[1] === '_totals' || !!m.rowKeysOf.get(p[0])?.has(p[1]);
  return true;
}

// ---- strict checks ----------------------------------------------------------------------------------

export function strictP5Issues(def: unknown): DefinitionIssue[] {
  if (!isObj(def)) return [];
  const issues: DefinitionIssue[] = [];
  const m = new Model(def);
  missingLabels(def, m, issues);
  unknownReferences(m, def, issues);
  circularFormulas(m, def, issues);
  return issues;
}

function missingLabels(def: Obj, m: Model, issues: DefinitionIssue[]) {
  const add = (path: string) => issues.push({ path, code: 'missing_label', message: 'an English label is required', severity: 'error' });
  if (has(def, 'title') && isObj(def.title) && Object.keys(def.title).length > 0 && english(def.title).trim() === '') add('title.en');
  for (const s of m.sections) {
    if (has(s.obj, 'title') && s.obj.title !== null && english(s.obj.title).trim() === '') add(`${s.path}.title`);
  }
  for (const item of m.items) {
    const type = item.obj.type;
    if (type === 'blank' || type === 'static_text') continue;
    if (english(item.obj.label).trim() === '') add(`${item.path}.label`);
  }
}

function unknownReferences(m: Model, def: Obj, issues: DefinitionIssue[]) {
  for (const f of formulas(m, def)) {
    const seen = new Set<string>();
    for (const r of f.refs) {
      const text = refText(r.path);
      if (seen.has(text) || resolves(m, r.path)) continue;
      seen.add(text);
      issues.push({ path: f.path, code: 'unknown_reference', message: `'$${text}' names nothing in the form`, severity: 'error', meta: { ref: text } });
    }
  }
}

/** The graph node an item stands for: a field by its key, a column of a table as "section.column". */
function nodeOf(item: Item): string | null {
  const key = typeof item.obj.key === 'string' ? item.obj.key : '';
  if (key === '' || item.kind === 'matrix_row') return null;
  if (item.kind === 'column') return item.section && TABLE_LIKE.includes(item.section.layout) ? `${item.section.key}.${key}` : null;
  return key;
}

function circularFormulas(m: Model, def: Obj, issues: DefinitionIssue[]) {
  // nodes in document order, each with the path of its element
  const order: string[] = [];
  const pathOf = new Map<string, string>();
  const itemOf = new Map<string, Item>();
  for (const item of m.items) {
    const node = nodeOf(item);
    if (node === null || pathOf.has(node)) continue;
    order.push(node);
    pathOf.set(node, item.path);
    itemOf.set(node, item);
  }
  const edges = new Map<string, Set<string>>(order.map((n) => [n, new Set<string>()]));

  const targets = (f: Formula): string[] => {
    const out: string[] = [];
    for (const r of f.refs) {
      if (r.inPrev) continue; // prev() and prev_year() read another period
      const p = r.path;
      if (p.length === 1) {
        const own = f.owner?.kind === 'column' ? f.owner.section : null;
        if (own && TABLE_LIKE.includes(own.layout) && m.columnsOf.get(own.key)?.has(p[0])) out.push(`${own.key}.${p[0]}`);
        else if (m.fieldKeys.has(p[0])) out.push(p[0]);
      } else if (resolves(m, p)) {
        out.push(`${p[0]}.${p.length === 3 ? p[2] : p[1]}`);
      }
    }
    return out;
  };

  /** All nodes inside a section, inner block sections included. */
  const nodesIn = (s: SectionCtx): string[] =>
    order.filter((n) => {
      const it = itemOf.get(n)!;
      return it.section !== null && (it.section === s || it.section.path.startsWith(`${s.path}.block_sections[`));
    });

  for (const f of formulas(m, def)) {
    if (!f.edge) continue;
    const to = targets(f);
    if (to.length === 0) continue;
    let from: string[] = [];
    if (f.owner === null && f.section) from = nodesIn(f.section); // a section's visible_if
    else if (f.owner?.kind === 'matrix_row') from = order.filter((n) => itemOf.get(n)!.kind === 'column' && itemOf.get(n)!.section === f.owner!.section);
    else if (f.owner) { const n = nodeOf(f.owner); if (n !== null) from = [n]; }
    for (const a of from) for (const b of to) edges.get(a)?.add(b);
  }

  // Tarjan's strongly connected components
  let index = 0;
  const idx = new Map<string, number>();
  const low = new Map<string, number>();
  const onStack = new Set<string>();
  const stack: string[] = [];
  const groups: string[][] = [];
  const visit = (v: string) => {
    idx.set(v, index); low.set(v, index); index++;
    stack.push(v); onStack.add(v);
    for (const w of edges.get(v) ?? []) {
      if (!idx.has(w)) { visit(w); low.set(v, Math.min(low.get(v)!, low.get(w)!)); }
      else if (onStack.has(w)) low.set(v, Math.min(low.get(v)!, idx.get(w)!));
    }
    if (low.get(v) === idx.get(v)) {
      const group: string[] = [];
      let w: string;
      do { w = stack.pop()!; onStack.delete(w); group.push(w); } while (w !== v);
      if (group.length > 1 || edges.get(v)?.has(v)) groups.push(group);
    }
  };
  for (const n of order) if (!idx.has(n)) visit(n);

  for (const group of groups) {
    const cycle = [...group].sort((a, b) => order.indexOf(a) - order.indexOf(b));
    issues.push({ path: pathOf.get(cycle[0]) ?? null, code: 'circular_formula', message: `formulas depend on each other: ${cycle.join(', ')}`, severity: 'error', meta: { cycle } });
  }
}

// ---- review and publish -----------------------------------------------------------------------------

/** `missing_owner` and `unknown_owner` (D27): exactly one existing department or office key. */
export function reviewIssues(def: unknown, unitKeys: readonly string[]): DefinitionIssue[] {
  if (!isObj(def)) return [];
  const owner = def.owner_department;
  const absent = owner === undefined || owner === null || owner === '' || (Array.isArray(owner) && owner.length === 0) || (isObj(owner) && Object.keys(owner).length === 0);
  if (absent) return [{ path: 'owner_department', code: 'missing_owner', message: 'the form needs an owner', severity: 'error' }];
  if (typeof owner !== 'string' || !unitKeys.includes(owner)) {
    return [{ path: 'owner_department', code: 'unknown_owner', message: 'the owner must be one department or office', severity: 'error' }];
  }
  return [];
}

// ---- warnings ---------------------------------------------------------------------------------------

/** Labels whose English holds no letter once `{tokens}` are removed ("12", "No.", "%") need no translation. */
function needsTranslation(label: unknown): boolean {
  return /\p{L}/u.test(english(label).replace(/\{[^}]*\}/g, ''));
}

/** Every label of the definition that can carry a translation: its path and its current value (the Translations tab and `missing_translation`). */
export function translatableLabels(def: unknown): { path: string; label: unknown }[] {
  if (!isObj(def)) return [];
  const out: { path: string; label: unknown }[] = [];
  const check = (path: string, label: unknown) => {
    if (typeof label !== 'string' && !isObj(label)) return;
    out.push({ path, label });
  };
  const m = new Model(def);
  for (const k of ['title', 'subtitle', 'description', 'instruction', 'instructions', 'notes']) if (has(def, k)) check(k, def[k]);
  list(def.pages).forEach((p, i) => { if (isObj(p) && has(p, 'title')) check(`pages[${i}].title`, p.title); });
  list(def.checks).forEach((c, i) => { if (isObj(c) && has(c, 'message')) check(`checks[${i}].message`, c.message); });
  for (const s of m.sections) {
    for (const k of ['title', 'instructions', 'totals_label']) if (has(s.obj, k)) check(`${s.path}.${k}`, s.obj[k]);
    const rlc = s.obj.row_label_column;
    if (isObj(rlc) && has(rlc, 'label')) check(`${s.path}.row_label_column.label`, rlc.label);
    else if (rlc !== undefined && rlc !== null) check(`${s.path}.row_label_column`, rlc);
    list(s.obj.column_groups).forEach((g, i) => { if (isObj(g) && has(g, 'label')) check(`${s.path}.column_groups[${i}].label`, g.label); });
    list(s.obj.entries).forEach((e, i) => { if (isObj(e) && has(e, 'label')) check(`${s.path}.entries[${i}].label`, e.label); });
    for (const c of ['row_checks', 'block_checks', 'checks']) {
      list(s.obj[c]).forEach((chk, i) => { if (isObj(chk) && has(chk, 'message')) check(`${s.path}.${c}[${i}].message`, chk.message); });
    }
  }
  for (const item of m.items) {
    const o = item.obj;
    if (o.type !== 'blank' && has(o, 'label')) check(`${item.path}.label`, o.label);
    if (o.type === 'static_text' && has(o, 'text')) check(`${item.path}.text`, o.text);
    list(o.options).forEach((opt, i) => { if (isObj(opt) && has(opt, 'label')) check(`${item.path}.options[${i}].label`, opt.label); });
    if (isObj(o.labels)) for (const k of ['min', 'max']) if (has(o.labels, k)) check(`${item.path}.labels.${k}`, o.labels[k]);
  }
  return out;
}

/** True when a label's English holds a letter, so it needs a translation. */
export const labelNeedsTranslation = needsTranslation;

/** `missing_translation` for each enabled language other than English (L154): warnings, never errors. */
export function definitionWarnings(def: unknown, locales: readonly string[] = ['lg']): DefinitionIssue[] {
  const out: DefinitionIssue[] = [];
  for (const { path, label } of translatableLabels(def)) {
    if (!needsTranslation(label)) continue;
    for (const locale of locales) {
      const text = isObj(label) && typeof label[locale] === 'string' ? (label[locale] as string) : '';
      if (text.trim() === '') out.push({ path, code: 'missing_translation', message: `no ${locale} text`, severity: 'warning', meta: { locale } });
    }
  }
  return out;
}

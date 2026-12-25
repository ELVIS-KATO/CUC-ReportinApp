/**
 * Upgrades a form definition to schema v2 (L106; docs/form-definition-v2.md section 11).
 * TypeScript mirror of api/app/Forms/DefinitionUpgrader.php: pure, idempotent, never mutates its
 * input. The API already sends v2, so on real responses this is a no-op safety net (a v2
 * document comes back as the same object); both implementations are held to
 * tests/definition-vectors.json.
 */

type Obj = Record<string, unknown>;

export const SCHEMA_VERSION = 2;

const NOTE_KEYS = ['label_source', 'system_count'] as const;
const DROPPED_SECTION_KEYS = ['visible_to', 'assigned_role'] as const;
const ELEMENT_CONTAINERS = ['fields', 'items', 'rows', 'columns'] as const;

const isObj = (v: unknown): v is Obj => typeof v === 'object' && v !== null && !Array.isArray(v);
const isEmpty = (v: unknown): boolean => (Array.isArray(v) ? v.length === 0 : isObj(v) && Object.keys(v).length === 0);

export function isV2(definition: unknown): boolean {
  return isObj(definition) && definition.schema_version === SCHEMA_VERSION;
}

/** Returns the definition in v2 shape. A v2 (or unknown-marker) document is returned unchanged. */
export function toV2<T = Obj>(definition: T): T {
  if (!isObj(definition)) return definition;
  const marker = definition.schema_version ?? null;
  if (marker !== null && marker !== 1) return definition;

  const out = structuredClone(definition) as Obj;
  delete out.schema_version;
  delete out.visible_to;
  delete out.assigned_role;

  const scopeSwitch = out.scope_switch ?? null;
  delete out.scope_switch;
  if (!('entry_mode' in out)) out.entry_mode = scopeSwitch === true ? 'both' : 'district';

  if (out.print != null && (isObj(out.print) || Array.isArray(out.print))) {
    if (isObj(out.print)) delete out.print.template;
    if (isEmpty(out.print)) delete out.print;
  }

  if (Array.isArray(out.sections)) {
    out.sections = out.sections.map((s) => (isObj(s) ? section(s) : s));
  }
  if (Array.isArray(out.header)) out.header = elements(out.header);

  return { schema_version: SCHEMA_VERSION, ...out } as T;
}

function section(s: Obj): Obj {
  for (const key of DROPPED_SECTION_KEYS) delete s[key];

  if ('title' in s) {
    s.title = stripDepartmentTag(s.title);
    if (!('letter' in s)) {
      const [letter, title] = splitLetter(s.title);
      if (letter !== null) {
        s.letter = letter;
        s.title = title;
      }
    }
  }

  for (const container of ELEMENT_CONTAINERS) {
    if (Array.isArray(s[container])) s[container] = elements(s[container] as unknown[]);
  }
  if (Array.isArray(s.block_sections)) {
    s.block_sections = s.block_sections.map((inner) => (isObj(inner) ? section(inner) : inner));
  }
  return s;
}

function elements(list: unknown[]): unknown[] {
  return list.map((element) => {
    if (!isObj(element)) return element;
    if (element.type === 'choice') element.type = 'single_choice';
    for (const key of NOTE_KEYS) {
      if (key in element) {
        const notes: Obj = isObj(element._notes) ? element._notes : {};
        notes[key] = element[key];
        element._notes = notes;
        delete element[key];
      }
    }
    return element;
  });
}

/** "A. GENERAL INFORMATION" -> ["A", "GENERAL INFORMATION"]; any other title is kept as written (D44). */
function splitLetter(title: unknown): [string | null, unknown] {
  const english = isObj(title) ? title.en : title;
  const m = typeof english === 'string' ? /^([A-Z])\.\s+(\S.*)$/su.exec(english) : null;
  if (!m) return [null, title];
  const letter = m[1];
  if (!isObj(title)) return [letter, m[2]];
  const prefix = new RegExp(`^${letter}\\.\\s+(\\S.*)$`, 'su');
  for (const [locale, text] of Object.entries(title)) {
    if (typeof text === 'string') {
      const mm = prefix.exec(text);
      if (mm) title[locale] = mm[1];
    }
  }
  return [letter, title];
}

/** D71: a trailing bracketed department tag ("... [Stewardship]") is routing, never printed. */
function stripDepartmentTag(title: unknown): unknown {
  const strip = (text: unknown) => (typeof text === 'string' ? text.replace(/\s*\[[^[\]]+\]\s*$/u, '') : text);
  if (isObj(title)) return Object.fromEntries(Object.entries(title).map(([k, v]) => [k, strip(v)]));
  return strip(title);
}

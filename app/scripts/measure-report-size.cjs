const fs = require('fs');
/**
 * Size of the report bodies the app sends (L24), phase 3 measurements. Run from app/:  node scripts/measure-report-size.cjs
 * Fills every input of the real form definitions in api/database/forms/ and prints the JSON byte size of one autosave
 * body (the app sends the whole answers document on every save) and of the submit call.
 */
const path = require('path');
const dir = path.resolve(__dirname, '../../api/database/forms') + path.sep;
let seed = 7; const rnd = () => (seed = (seed * 1103515245 + 12345) & 0x7fffffff) / 0x7fffffff;
const val = (c) => {
  if (c.type === 'money') return String(Math.round(rnd() * 4_000_000) + 100000) + '.0000';
  if (c.type === 'integer' || c.type === 'number') return Math.round(rnd() * 120);
  if (c.type === 'declaration') return true;
  if (c.type === 'long_text') return 'Placeholder narrative sentence about the month. '.repeat(14).trim();
  if (c.type === 'date') return '2026-12-19';
  if (c.type === 'heading' || c.type === 'auto' || c.read_only) return undefined;
  return 'Placeholder text value';
};
function fill(def, churches) {
  const a = {};
  for (const s of def.sections) {
    const o = {};
    if (s.layout === 'church_table') {
      for (let i = 1; i <= churches; i++) { const row = {}; for (const c of s.columns) row[c.key] = val(c); o[String(1000 + i)] = row; }
    } else if (s.layout === 'table') {
      for (const r of s.rows) { const v = val(r); if (v !== undefined) o[r.key] = v; }
    } else if (s.layout === 'repeating_table') {
      o.rows = Array.from({ length: Math.max(s.printed_rows || 4, 4) }, () => Object.fromEntries(s.columns.map((c) => [c.key, val(c)])));
    } else {
      for (const f of s.fields || []) { const v = val(f); if (v !== undefined) o[f.key] = v; }
    }
    a[s.key] = o;
  }
  return a;
}
for (const [key, churches] of [['church_monthly', 15], ['church_monthly', 40], ['church_monthly', 80], ['district_monthly', 0]]) {
  const def = JSON.parse(fs.readFileSync(dir + key + '.json', 'utf8'));
  const answers = fill(def, churches);
  const save = JSON.stringify({ answers, changed_paths: [], base_version: 12 });
  const submit = JSON.stringify({ acknowledged_warnings: [], warning_notes: {} });
  console.log(key, churches ? churches + ' churches' : '', 'PUT answers body', Buffer.byteLength(save), 'bytes', (Buffer.byteLength(save) / 1024).toFixed(1) + ' KB', '| submit body', Buffer.byteLength(submit), 'bytes');
}

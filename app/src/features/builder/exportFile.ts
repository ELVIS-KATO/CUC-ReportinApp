/**
 * The form export file (design section 6, API_CONTRACT.md "Export and import"): canonical JSON, the
 * SHA-256 checksum of a definition and the first import checks, in the app. The server writes and checks
 * the same things; `tests/form-export-vectors.json` runs against both so the two cannot drift. The app
 * uses it to refuse a damaged or foreign file before it is sent.
 */

type Json = null | boolean | number | string | Json[] | { [k: string]: Json };

const MAX_BYTES = 1024 * 1024;
const MAX_DEPTH = 64;

/** Order of code points, as PHP `ksort(SORT_STRING)` orders UTF-8 bytes (a UTF-16 sort differs above U+FFFF). */
function byCodePoint(a: string, b: string): number {
  const x = Array.from(a);
  const y = Array.from(b);
  const n = Math.min(x.length, y.length);
  for (let i = 0; i < n; i++) {
    const d = x[i].codePointAt(0)! - y[i].codePointAt(0)!;
    if (d !== 0) return d;
  }
  return x.length - y.length;
}

function writeString(s: string): string {
  // JSON.stringify writes control characters as \u00xx in lower case and the short forms, as json_encode does.
  // json_encode also escapes U+2028 and U+2029 (without JSON_UNESCAPED_LINE_TERMINATORS); JSON.stringify does not.
  return JSON.stringify(s).replace(/\u2028/g, '\\u2028').replace(/\u2029/g, '\\u2029');
}

/** No whitespace, keys sorted at every depth, lists in order, an empty object written `[]`, whole numbers without a fraction. */
export function canonicalJson(value: unknown): string {
  if (value === null || value === undefined) return 'null';
  if (typeof value === 'boolean') return value ? 'true' : 'false';
  if (typeof value === 'number') return Object.is(value, -0) ? '0' : String(value);
  if (typeof value === 'string') return writeString(value);
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(',')}]`;
  const obj = value as Record<string, unknown>;
  const keys = Object.keys(obj).sort(byCodePoint);
  if (keys.length === 0) return '[]';
  return `{${keys.map((k) => `${writeString(k)}:${canonicalJson(obj[k])}`).join(',')}}`;
}

// ---- SHA-256 (FIPS 180-4) on UTF-8 bytes, in plain code so it runs on web and native alike ---------------

const K = new Uint32Array([
  0x428a2f98, 0x71374491, 0xb5c0fbcf, 0xe9b5dba5, 0x3956c25b, 0x59f111f1, 0x923f82a4, 0xab1c5ed5, 0xd807aa98, 0x12835b01, 0x243185be, 0x550c7dc3, 0x72be5d74, 0x80deb1fe, 0x9bdc06a7, 0xc19bf174,
  0xe49b69c1, 0xefbe4786, 0x0fc19dc6, 0x240ca1cc, 0x2de92c6f, 0x4a7484aa, 0x5cb0a9dc, 0x76f988da, 0x983e5152, 0xa831c66d, 0xb00327c8, 0xbf597fc7, 0xc6e00bf3, 0xd5a79147, 0x06ca6351, 0x14292967,
  0x27b70a85, 0x2e1b2138, 0x4d2c6dfc, 0x53380d13, 0x650a7354, 0x766a0abb, 0x81c2c92e, 0x92722c85, 0xa2bfe8a1, 0xa81a664b, 0xc24b8b70, 0xc76c51a3, 0xd192e819, 0xd6990624, 0xf40e3585, 0x106aa070,
  0x19a4c116, 0x1e376c08, 0x2748774c, 0x34b0bcb5, 0x391c0cb3, 0x4ed8aa4a, 0x5b9cca4f, 0x682e6ff3, 0x748f82ee, 0x78a5636f, 0x84c87814, 0x8cc70208, 0x90befffa, 0xa4506ceb, 0xbef9a3f7, 0xc67178f2,
]);

export function utf8Bytes(text: string): Uint8Array {
  const out: number[] = [];
  for (const ch of text) {
    const c = ch.codePointAt(0)!;
    if (c < 0x80) out.push(c);
    else if (c < 0x800) out.push(0xc0 | (c >> 6), 0x80 | (c & 63));
    else if (c < 0x10000) out.push(0xe0 | (c >> 12), 0x80 | ((c >> 6) & 63), 0x80 | (c & 63));
    else out.push(0xf0 | (c >> 18), 0x80 | ((c >> 12) & 63), 0x80 | ((c >> 6) & 63), 0x80 | (c & 63));
  }
  return Uint8Array.from(out);
}

const rotr = (x: number, n: number) => (x >>> n) | (x << (32 - n));

export function sha256Hex(text: string): string {
  const bytes = utf8Bytes(text);
  const bitLen = bytes.length * 8;
  const padded = new Uint8Array(((bytes.length + 9 + 63) >> 6) << 6);
  padded.set(bytes);
  padded[bytes.length] = 0x80;
  const view = new DataView(padded.buffer);
  view.setUint32(padded.length - 8, Math.floor(bitLen / 0x100000000));
  view.setUint32(padded.length - 4, bitLen >>> 0);

  const h = new Uint32Array([0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19]);
  const w = new Uint32Array(64);
  for (let off = 0; off < padded.length; off += 64) {
    for (let i = 0; i < 16; i++) w[i] = view.getUint32(off + i * 4);
    for (let i = 16; i < 64; i++) {
      const s0 = rotr(w[i - 15], 7) ^ rotr(w[i - 15], 18) ^ (w[i - 15] >>> 3);
      const s1 = rotr(w[i - 2], 17) ^ rotr(w[i - 2], 19) ^ (w[i - 2] >>> 10);
      w[i] = (w[i - 16] + s0 + w[i - 7] + s1) >>> 0;
    }
    let [a, b, c, d, e, f, g, hh] = h;
    for (let i = 0; i < 64; i++) {
      const t1 = (hh + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + ((e & f) ^ (~e & g)) + K[i] + w[i]) >>> 0;
      const t2 = ((rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + ((a & b) ^ (a & c) ^ (b & c))) >>> 0;
      hh = g; g = f; f = e; e = (d + t1) >>> 0; d = c; c = b; b = a; a = (t1 + t2) >>> 0;
    }
    h[0] += a; h[1] += b; h[2] += c; h[3] += d; h[4] += e; h[5] += f; h[6] += g; h[7] += hh;
  }
  return Array.from(h, (x) => x.toString(16).padStart(8, '0')).join('');
}

/** The file's checksum: SHA-256 of the canonical JSON of the definition only (so an export, import and export agree). */
export function definitionChecksum(definition: unknown): string {
  return sha256Hex(canonicalJson(definition));
}

function depthOf(v: unknown, d = 0): number {
  if (v === null || typeof v !== 'object') return d;
  let max = d + 1;
  for (const child of Array.isArray(v) ? v : Object.values(v)) max = Math.max(max, depthOf(child, d + 1));
  return max;
}

export type ExportCheck =
  | { ok: true; checksum: string; file: Record<string, Json> }
  | { ok: false; error: 'file_too_large' | 'invalid_file' | 'unsupported_format' | 'checksum_mismatch' };

/** The first import checks, in order (API_CONTRACT.md): size, parse and depth, format, checksum. */
export function checkExportFile(text: string): ExportCheck {
  if (utf8Bytes(text).length > MAX_BYTES) return { ok: false, error: 'file_too_large' };
  let parsed: unknown;
  try {
    parsed = JSON.parse(text);
  } catch {
    return { ok: false, error: 'invalid_file' };
  }
  if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) return { ok: false, error: 'invalid_file' };
  if (depthOf(parsed) > MAX_DEPTH) return { ok: false, error: 'invalid_file' };
  const file = parsed as Record<string, Json>;
  if (file.format !== 'cuc-form' || file.format_version !== 1) return { ok: false, error: 'unsupported_format' };
  const checksum = definitionChecksum(file.definition);
  if (file.checksum !== checksum) return { ok: false, error: 'checksum_mismatch' };
  return { ok: true, checksum, file };
}

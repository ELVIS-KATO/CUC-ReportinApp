/**
 * The export file (design section 6): canonical JSON, the checksum and the first import checks, against
 * tests/form-export-vectors.json that the Pest tests read too. A drift between the app and the server
 * would make a valid file look damaged (or a damaged one valid).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { canonicalJson, checkExportFile, definitionChecksum, sha256Hex } from '../src/features/builder/exportFile';
import { exportFileName } from '../src/features/builder/importReport';

type Vectors = {
  canonical: { name: string; input_json: string; canonical: string; sha256: string }[];
  files: { name: string; file_json: string; expect: { ok: boolean; checksum?: string; error?: string } }[];
};
const vectors = JSON.parse(readFileSync(resolve(__dirname, '../../tests/form-export-vectors.json'), 'utf8')) as Vectors;

describe('canonical JSON and SHA-256 follow the shared vectors', () => {
  for (const c of vectors.canonical) {
    it(c.name, () => {
      const out = canonicalJson(JSON.parse(c.input_json));
      expect(out).toBe(c.canonical);
      expect(sha256Hex(out)).toBe(c.sha256);
    });
  }
});

describe('the first import checks follow the shared vectors', () => {
  for (const f of vectors.files) {
    it(f.name, () => {
      const res = checkExportFile(f.file_json);
      expect(res.ok).toBe(f.expect.ok);
      if (res.ok) expect(res.checksum).toBe(f.expect.checksum);
      else expect(res.error).toBe(f.expect.error);
    });
  }
});

describe('sha256', () => {
  it('matches the FIPS test strings', () => {
    expect(sha256Hex('')).toBe('e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855');
    expect(sha256Hex('abc')).toBe('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
    // 56 bytes: the padding spills into a second block.
    expect(sha256Hex('abcdbcdecdefdefgefghfghighijhijkijkljklmklmnlmnomnopnopq')).toBe('248d6a61d20638b8e5c026930c3e6039a33ce45964ff2167f6ecedd419db06c1');
  });
  it('hashes UTF-8 bytes, not code units', () => {
    expect(sha256Hex('é')).not.toBe(sha256Hex('e'));
    expect(sha256Hex('🙂')).toHaveLength(64);
  });
});

describe('the checksum covers the definition only', () => {
  it('is the same for any key order', () => {
    expect(definitionChecksum({ b: 1, a: { d: 2, c: 3 } })).toBe(definitionChecksum({ a: { c: 3, d: 2 }, b: 1 }));
  });
  it('changes with a label', () => {
    expect(definitionChecksum({ t: { en: 'A' } })).not.toBe(definitionChecksum({ t: { en: 'B' } }));
  });
});

describe('the export file name', () => {
  it('is <key>.v<n>.cucform.json', () => expect(exportFileName('youth_m', 3)).toBe('youth_m.v3.cucform.json'));
});

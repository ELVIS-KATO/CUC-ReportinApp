/**
 * Runs the shared definition vectors (tests/definition-vectors.json at the repository root)
 * against the TypeScript upgrader and validator. The PHP suite (DefinitionVectorsTest) runs the
 * same file; a case that passes in one language and fails in the other is a bug in one of them.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { toV2 } from '../src/features/forms/upgrade';
import { definitionIssues } from '../src/features/forms/validate';
import { definitionWarnings, reviewIssues } from '../src/features/forms/validateP5';

type ExpectedIssue = { code: string; path: string | null; severity: string; meta?: unknown };
type ValidationVector = {
  name: string;
  input: unknown;
  /** Phase 5: "publish" also runs the review checks, with `unit_keys` the existing department and office keys. */
  mode?: 'publish';
  unit_keys?: string[];
  locales?: string[];
  expect: { valid: boolean; errors?: string[]; warnings?: string[]; issues?: ExpectedIssue[] };
};
type UpgradeVector = { name: string; v1: unknown; v2: unknown };

const path = resolve(__dirname, '../../tests/definition-vectors.json');
const data = JSON.parse(readFileSync(path, 'utf8')) as { version: number; validation: ValidationVector[]; upgrades: UpgradeVector[] };

describe('definition vectors (shared with PHP)', () => {
  it('has enough cases', () => {
    expect(data.version).toBe(1);
    expect(data.validation.length + data.upgrades.length).toBeGreaterThanOrEqual(40);
  });

  for (const v of data.validation) {
    it(`validation: ${v.name}`, () => {
      const upgraded = toV2(v.input);
      const errors = [...definitionIssues(upgraded), ...(v.mode === 'publish' ? reviewIssues(upgraded, v.unit_keys ?? []) : [])];
      const warnings = definitionWarnings(upgraded, v.locales ?? ['lg']);
      expect([...new Set(errors.map((i) => i.code))].sort()).toEqual(v.expect.valid ? [] : [...(v.expect.errors ?? [])].sort());
      // warnings are compared only when the case lists them (they never decide `valid`)
      if (v.expect.warnings !== undefined) expect([...new Set(warnings.map((i) => i.code))].sort()).toEqual([...v.expect.warnings].sort());
      if (v.expect.issues !== undefined) {
        const shape = (i: { code: string; path: string | null; severity?: string; meta?: unknown }): ExpectedIssue => ({
          code: i.code, path: i.path, severity: i.severity ?? 'error', ...(i.meta !== undefined ? { meta: i.meta } : {}),
        });
        const actual = [...errors, ...(v.expect.warnings !== undefined ? warnings : [])].map(shape);
        const order = (a: ExpectedIssue, b: ExpectedIssue) => JSON.stringify(a).localeCompare(JSON.stringify(b));
        expect(actual.sort(order)).toEqual([...v.expect.issues].sort(order));
      }
    });
  }

  for (const v of data.upgrades) {
    it(`upgrade: ${v.name}`, () => {
      const before = JSON.stringify(v.v1);
      expect(toV2(v.v1)).toEqual(v.v2);
      expect(JSON.stringify(v.v1)).toBe(before);
      expect(toV2(v.v2)).toEqual(v.v2);
    });
  }
});

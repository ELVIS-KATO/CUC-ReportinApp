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

type ValidationVector = { name: string; input: unknown; expect: { valid: boolean; errors?: string[] } };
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
      const codes = [...new Set(definitionIssues(toV2(v.input)).map((i) => i.code))].sort();
      expect(codes).toEqual(v.expect.valid ? [] : [...(v.expect.errors ?? [])].sort());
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

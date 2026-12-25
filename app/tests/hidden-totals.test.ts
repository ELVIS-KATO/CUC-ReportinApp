/**
 * L122: hidden items count as blank in the live recalculation, as on the server (Calculator + Visibility::mask).
 * The cases are the shared fixture tests/hidden-totals-vectors.json at the repository root.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { recalculate } from '../src/features/forms/calc';
import type { Answers, SectionDef } from '../src/features/forms/types';

type Case = { name: string; answers: Answers; expect: Record<string, unknown> };
const data = JSON.parse(readFileSync(resolve(__dirname, '../../tests/hidden-totals-vectors.json'), 'utf8')) as {
  definition: { sections: SectionDef[] };
  cases: Case[];
};

function at(answers: Answers, path: string): unknown {
  return path.split('.').reduce<unknown>((o, k) => (o && typeof o === 'object' ? (o as Record<string, unknown>)[k] : undefined), answers);
}

describe('hidden items in totals (shared fixture)', () => {
  for (const c of data.cases) {
    it(c.name, () => {
      const answers = JSON.parse(JSON.stringify(c.answers)) as Answers;
      recalculate(data.definition.sections, answers);
      for (const [path, want] of Object.entries(c.expect)) {
        if (want === 'absent') expect(at(answers, path), path).toBeUndefined();
        else expect(at(answers, path), path).toBe(want);
      }
    });
  }
});

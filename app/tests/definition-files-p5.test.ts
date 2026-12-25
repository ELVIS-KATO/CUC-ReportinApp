/**
 * The form definitions the seeder publishes pass the phase 5 strict checks (labels, references, cycles), so
 * a version the app shows in the builder is never blocked by a rule it was written before (L144).
 * History files are frozen (L106, L120) and are not held to them.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

import { describe, expect, it } from 'vitest';

import { toV2 } from '../src/features/forms/upgrade';
import { definitionIssues } from '../src/features/forms/validate';

const dir = resolve(__dirname, '../../api/database/forms');
const files = [
  ...readdirSync(dir).filter((f) => f.endsWith('.json')).map((f) => join(dir, f)),
  ...readdirSync(join(dir, 'drafts')).filter((f) => f.endsWith('.json')).map((f) => join(dir, 'drafts', f)),
];

describe('database/forms pass the phase 5 strict checks', () => {
  it('has files to check', () => expect(files.length).toBeGreaterThanOrEqual(15));
  for (const file of files) {
    it(file.slice(dir.length + 1), () => {
      const issues = definitionIssues(toV2(JSON.parse(readFileSync(file, 'utf8')))).filter((i) => ['missing_label', 'unknown_reference', 'circular_formula'].includes(i.code));
      expect(issues.map((i) => `${i.code} ${i.path} ${JSON.stringify(i.meta ?? {})}`)).toEqual([]);
    });
  }
});

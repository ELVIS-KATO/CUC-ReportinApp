import { describe, expect, it } from 'vitest';

import en from '../src/i18n/en.json';
import lg from '../src/i18n/lg.json';

function keys(obj: Record<string, unknown>, prefix = ''): string[] {
  return Object.entries(obj).flatMap(([k, v]) =>
    v !== null && typeof v === 'object' && !Array.isArray(v) ? keys(v as Record<string, unknown>, `${prefix}${k}.`) : [`${prefix}${k}`],
  );
}

describe('lg.json mirrors en.json (docs/luganda-review.md)', () => {
  it('has the same key set, so nothing hides behind the English fallback', () => {
    const e = new Set(keys(en));
    const l = new Set(keys(lg));
    expect([...e].filter((k) => !l.has(k))).toEqual([]);
    expect([...l].filter((k) => !e.has(k))).toEqual([]);
  });
});

import { describe, expect, it } from 'vitest';

import { rowsOfContent } from '../e2e/pdf-rows';

const rule = (x: number, y0: number, y1: number) => `${x} ${y0} m ${x} ${y1} l S`;

describe('rowsOfContent', () => {
  it('counts the left-edge rules of a table, a header row apart', () => {
    const content = [
      '0.941 0.941 0.941 rg',
      '40.285 622.401 30.319 19.005 re f',
      '0.200 0.200 0.200 RG',
      '0.6 w 0 J [  ] 0 d',
      rule(39.985, 642.006, 621.801),
      rule(70.904, 642.006, 621.801),
      rule(39.985, 622.401, 586.191),
      rule(70.904, 622.401, 586.191),
      rule(39.985, 586.191, 560.0),
    ].join('\n');
    expect(rowsOfContent(content)).toEqual({ rows: 2, headers: 1 });
  });

  it('ignores a rule in another colour and a short stroke', () => {
    const content = ['0.000 0.200 0.396 RG', rule(39.985, 700, 600), '0.200 0.200 0.200 RG', rule(39.985, 600, 598)].join('\n');
    expect(rowsOfContent(content)).toEqual({ rows: 0, headers: 0 });
  });
});

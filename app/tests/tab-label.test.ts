import { describe, expect, it } from 'vitest';

import { tabLabelBreaks, tabLabelFit, TAB_FONT_MAX, TAB_FONT_MIN } from '../src/lib/tab-label';

describe('tabLabelFit', () => {
  it('keeps the full size when the label fits', () => {
    expect(tabLabelFit('Home', 78)).toEqual({ fontSize: TAB_FONT_MAX, lines: 1 });
  });
  it('shrinks between the maximum and the 10 px floor before wrapping', () => {
    const fit = tabLabelFit('Reports', 62);
    expect(fit.lines).toBe(1);
    expect(fit.fontSize).toBeGreaterThanOrEqual(TAB_FONT_MIN);
    expect(fit.fontSize).toBeLessThanOrEqual(TAB_FONT_MAX);
  });
  it('wraps to two lines at the floor size when it still does not fit', () => {
    expect(tabLabelFit('Announcements', 72)).toEqual({ fontSize: TAB_FONT_MIN, lines: 2 });
  });
  it('never goes below the floor on very narrow slots', () => {
    expect(tabLabelFit('Announcements', 40).fontSize).toBe(TAB_FONT_MIN);
  });
  it('adds a soft hyphen only to a word too long for one line', () => {
    expect(tabLabelBreaks('Announcements', 72, 10)).toBe('Announc\u00ADements');
    expect(tabLabelBreaks('Home', 72, 10)).toBe('Home');
  });
});

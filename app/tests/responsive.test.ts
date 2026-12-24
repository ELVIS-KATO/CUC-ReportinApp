import { describe, expect, it } from 'vitest';

import { formOrientation, shellLayout, shouldSuggestRotate, sizeClass } from '../src/lib/responsive';

describe('responsive rules', () => {
  it('classes by width: phone < 768 <= tablet < 1200 <= desktop', () => {
    expect(sizeClass(390)).toBe('phone');
    expect(sizeClass(767)).toBe('phone');
    expect(sizeClass(768)).toBe('tablet');
    expect(sizeClass(1199)).toBe('tablet');
    expect(sizeClass(1200)).toBe('desktop');
    expect(sizeClass(1440)).toBe('desktop');
  });
  it('shell: tabs on phone, slim sidebar on tablet, expanded sidebar and search on PC', () => {
    expect(shellLayout(390)).toMatchObject({ sidebar: false, tabBar: true, searchInTopBar: false });
    expect(shellLayout(1024)).toMatchObject({ sidebar: true, sidebarExpanded: false, tabBar: false });
    expect(shellLayout(1440)).toMatchObject({ sidebar: true, sidebarExpanded: true, searchInTopBar: true });
  });
  it('suggests turning only a portrait phone for a landscape form', () => {
    expect(shouldSuggestRotate(390, 844, 'landscape')).toBe(true);
    expect(shouldSuggestRotate(844, 390, 'landscape')).toBe(false);
    expect(shouldSuggestRotate(390, 844, 'portrait')).toBe(false);
    expect(shouldSuggestRotate(820, 1180, 'landscape')).toBe(false);
  });
});

describe('formOrientation (D30)', () => {
  it('reads the definition print orientation and defaults to portrait', () => {
    expect(formOrientation({ print: { orientation: 'landscape' } })).toBe('landscape');
    expect(formOrientation({ print: { orientation: 'portrait' } })).toBe('portrait');
    expect(formOrientation({})).toBe('portrait');
    expect(formOrientation(undefined)).toBe('portrait');
  });
  it('drives the rotate suggestion on a phone held upright', () => {
    expect(shouldSuggestRotate(390, 844, formOrientation({ print: { orientation: 'landscape' } }))).toBe(true);
    expect(shouldSuggestRotate(390, 844, formOrientation({}))).toBe(false);
  });
});

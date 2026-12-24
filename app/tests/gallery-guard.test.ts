import { describe, expect, it } from 'vitest';

import { galleryAllowed } from '../src/lib/gallery-guard';

describe('gallery guard', () => {
  it('lets the IT admin in on a development build', () => {
    expect(galleryAllowed({ roles: ['it_admin'], dev: true })).toBe(true);
    expect(galleryAllowed({ roles: ['system_owner'], dev: true })).toBe(true);
  });

  it('keeps everyone else out, even in development', () => {
    for (const role of ['president', 'executive_treasurer', 'church_treasurer', 'district_pastor', 'departmental_director']) {
      expect(galleryAllowed({ roles: [role], dev: true })).toBe(false);
    }
    expect(galleryAllowed({ roles: [], dev: true })).toBe(false);
  });

  it('hides it in a production build unless the review flag is set', () => {
    expect(galleryAllowed({ roles: ['it_admin'], dev: false })).toBe(false);
    expect(galleryAllowed({ roles: ['it_admin'], dev: false, flag: '0' })).toBe(false);
    expect(galleryAllowed({ roles: ['it_admin'], dev: false, flag: '1' })).toBe(true);
    expect(galleryAllowed({ roles: ['president'], dev: false, flag: '1' })).toBe(false);
  });
});

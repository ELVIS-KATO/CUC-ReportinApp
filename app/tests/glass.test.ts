import { describe, expect, it } from 'vitest';

import { glassMode, type GlassInput } from '../src/lib/glass';

const base: GlassInput = { platform: 'web', liteLook: false, reduceTransparency: false, backdropFilterSupported: true, nativeGlassAvailable: true };

describe('glassMode (L26)', () => {
  it('web blurs only where backdrop-filter is supported', () => {
    expect(glassMode(base)).toBe('blur');
    expect(glassMode({ ...base, backdropFilterSupported: false })).toBe('solid');
    expect(glassMode({ ...base, backdropFilterSupported: undefined })).toBe('solid');
  });

  it('iOS uses native glass where the OS has it, solid otherwise', () => {
    expect(glassMode({ ...base, platform: 'ios' })).toBe('native');
    expect(glassMode({ ...base, platform: 'ios', nativeGlassAvailable: false })).toBe('solid');
  });

  it('iOS needs the glass API too: some iOS 26 builds report Liquid Glass but lack it and crash', () => {
    expect(glassMode({ ...base, platform: 'ios', glassApiAvailable: true })).toBe('native');
    expect(glassMode({ ...base, platform: 'ios', glassApiAvailable: false })).toBe('solid');
  });

  it('Android is always solid', () => {
    expect(glassMode({ ...base, platform: 'android' })).toBe('solid');
    expect(glassMode({ ...base, platform: 'android', backdropFilterSupported: true, nativeGlassAvailable: true })).toBe('solid');
  });

  it.each(['web', 'ios', 'android'] as const)('%s: lite look and reduce transparency force solid', (platform) => {
    expect(glassMode({ ...base, platform, liteLook: true })).toBe('solid');
    expect(glassMode({ ...base, platform, reduceTransparency: true })).toBe('solid');
    expect(glassMode({ ...base, platform, liteLook: true, reduceTransparency: true })).toBe('solid');
  });
});

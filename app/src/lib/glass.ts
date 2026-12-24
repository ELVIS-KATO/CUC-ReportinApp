/**
 * Glass decision (L26, D5, D18). Pure: the component asks what to draw, this answers.
 *  - 'blur'   web: translucent fill plus CSS backdrop-filter.
 *  - 'native' iOS: expo-glass-effect (Liquid Glass).
 *  - 'solid'  everything else: an opaque tinted surface (Android always, and the fallback
 *             whenever lite look or reduce transparency is on).
 */
export type GlassPlatform = 'web' | 'ios' | 'android';
export type GlassMode = 'blur' | 'native' | 'solid';

export type GlassInput = {
  platform: GlassPlatform;
  /** The user's "lite look" toggle or the auto-detected low-end device. */
  liteLook: boolean;
  /** System "reduce transparency" (iOS setting, prefers-reduced-transparency on web). */
  reduceTransparency: boolean;
  /** Web: CSS.supports('backdrop-filter', ...). */
  backdropFilterSupported?: boolean;
  /** iOS: isLiquidGlassAvailable(). */
  nativeGlassAvailable?: boolean;
  /** iOS: isGlassEffectAPIAvailable(); some iOS 26 builds lack the API and crash without this check. */
  glassApiAvailable?: boolean;
};

export function glassMode(i: GlassInput): GlassMode {
  if (i.liteLook || i.reduceTransparency) return 'solid';
  if (i.platform === 'web') return i.backdropFilterSupported ? 'blur' : 'solid';
  if (i.platform === 'ios') return i.nativeGlassAvailable && i.glassApiAvailable !== false ? 'native' : 'solid';
  return 'solid';
}

/** Blur radius in px for the web backdrop-filter. */
export const GLASS_BLUR_PX = 18;

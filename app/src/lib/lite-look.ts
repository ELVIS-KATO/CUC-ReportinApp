import { Platform } from 'react-native';
import * as Device from 'expo-device';

import { isLowMemory } from './low-memory';

/**
 * "Lite look" fallback detection (spec 7.9): where blur is expensive or
 * unsupported, glass collapses to a solid surface of the same tint. Detected
 * once per app run and cached.
 * Native heuristic: low-memory devices (<= 3 GB, where expo-device reports it)
 * get the solid look; blur is cheap enough elsewhere.
 */
let cached: boolean | null = null;

export function detectLiteLook(): boolean {
  if (cached !== null) return cached;
  if (Platform.OS === 'web') {
    cached = false; // web: glassMode already checks backdrop-filter support and prefers-reduced-transparency
  } else {
    cached = isLowMemory(Device.totalMemory);
  }
  return cached;
}

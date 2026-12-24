import type { Theme } from '../constants/theme';
import type { GlassMode } from '../lib/glass';

/** bar: top bar and tab bar. card: dashboard cards. raised: sheets, dialogs, menus. */
export type GlassLevel = 'bar' | 'card' | 'raised';
/** surface: normal glass. rail: the navy sidebar. */
export type GlassTone = 'surface' | 'rail';

/** Fill and border for a glass surface in a given mode. Pure, so it can be tested. */
export function glassColors(theme: Theme, level: GlassLevel, tone: GlassTone, mode: GlassMode): { backgroundColor: string; borderColor: string } {
  if (tone === 'rail') {
    return { backgroundColor: mode === 'blur' || mode === 'native' ? theme.rail.fill : theme.rail.solid, borderColor: theme.rail.border };
  }
  const solid = level === 'raised' ? theme.surface2 : theme.surface1;
  const translucent = level === 'raised' ? theme.glass.fillRaised : theme.glass.fill;
  return { backgroundColor: mode === 'solid' ? solid : translucent, borderColor: mode === 'solid' ? theme.border : theme.glass.border };
}

/**
 * Responsive rules (L33, D30). Pure, so Vitest can check them.
 *
 *   phone   < 768 px      bottom tab bar (no sidebar), one column, 44 px touch targets, sheets for pickers.
 *   tablet  768 - 1199    slim icon sidebar (the user can expand it), two columns where useful.
 *   PC      >= 1200       expanded sidebar, search box in the top bar, widest layouts.
 *
 * The tokens are `Breakpoint` in constants/theme.ts. Both orientations are allowed (app.config.ts):
 * the width decides the class, so a phone turned sideways that is 768 px or wider behaves as a tablet.
 */
import { Breakpoint } from '../constants/theme';

export type SizeClass = 'phone' | 'tablet' | 'desktop';

export function sizeClass(width: number): SizeClass {
  if (width >= Breakpoint.desktop) return 'desktop';
  if (width >= Breakpoint.tablet) return 'tablet';
  return 'phone';
}

export type ShellLayout = {
  sizeClass: SizeClass;
  sidebar: boolean;
  /** Sidebar starts expanded (labels shown). */
  sidebarExpanded: boolean;
  tabBar: boolean;
  searchInTopBar: boolean;
};

export function shellLayout(width: number): ShellLayout {
  const size = sizeClass(width);
  return {
    sizeClass: size,
    sidebar: size !== 'phone',
    sidebarExpanded: size === 'desktop',
    tabBar: size === 'phone',
    searchInTopBar: size === 'desktop',
  };
}

/**
 * D30: a wide (landscape) paper form on a phone held upright is cramped; suggest turning it.
 * Only a phone-sized, portrait window gets the hint.
 */
export function shouldSuggestRotate(width: number, height: number, formOrientation: 'portrait' | 'landscape'): boolean {
  return formOrientation === 'landscape' && sizeClass(width) === 'phone' && height > width;
}

/** The orientation a form definition prints in; anything but "landscape" is portrait. */
export function formOrientation(definition: { print?: { orientation?: string } } | null | undefined): 'portrait' | 'landscape' {
  return definition?.print?.orientation === 'landscape' ? 'landscape' : 'portrait';
}

import { LightTheme } from '../constants/theme';

/**
 * Web print stylesheet (L26): glass prints solid, and the app chrome (sidebar, top bar, tabs)
 * does not print. Print is always the light palette, whatever the screen theme.
 * Elements opt in through data attributes set by GlassSurface and the shell:
 * data-glass and data-chrome.
 */
export function printCss(): string {
  const paper = LightTheme.surface1;
  const ink = LightTheme.text;
  return [
    '@media print {',
    `  html, body, #root { background: ${paper} !important; color: ${ink} !important; }`,
    '  [data-chrome] { display: none !important; }',
    `  [data-glass] { background-color: ${paper} !important; backdrop-filter: none !important; -webkit-backdrop-filter: none !important; box-shadow: none !important; border-color: ${LightTheme.border} !important; }`,
    '}',
  ].join('\n');
}

/** Keyboard focus ring for every focusable element on web (one rule, so no control is missed). */
export function focusCss(colors: { focus: string; railFocus: string }): string {
  return [
    `:focus-visible { outline: 2px solid ${colors.focus} !important; outline-offset: 2px !important; }`,
    `[data-rail] :focus-visible, [data-rail]:focus-visible { outline-color: ${colors.railFocus} !important; }`,
    '@media (prefers-reduced-motion: reduce) { * { scroll-behavior: auto !important; } }',
  ].join('\n');
}

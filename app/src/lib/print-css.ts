import { LightTheme } from '../constants/theme';

/**
 * Web print stylesheet (L26): glass prints solid, and the app chrome (sidebar, top bar, tabs)
 * does not print. Print is always the light palette, whatever the screen theme:
 * the web build switches the theme to light on `beforeprint` (hooks/use-printing.web.ts).
 * The page is released from the screen's fixed height so a long page prints in full.
 * Elements opt in through data attributes set by GlassSurface and the shell:
 * data-glass and data-chrome.
 */
export function printCss(): string {
  const paper = LightTheme.surface1;
  const ink = LightTheme.text;
  return [
    '@media print {',
    `  html, body, #root { background: ${paper} !important; color: ${ink} !important; }`,
    '  html, body, #root { height: auto !important; min-height: 0 !important; overflow: visible !important; }',
    '  [data-print-flow] { height: auto !important; min-height: 0 !important; max-height: none !important; overflow: visible !important; flex: none !important; display: block !important; }',
    '  [data-chrome] { display: none !important; }',
    `  [data-glass] { background-color: ${paper} !important; backdrop-filter: none !important; -webkit-backdrop-filter: none !important; box-shadow: none !important; border-color: ${LightTheme.border} !important; }`,
    '}',
  ].join('\n');
}

/** Keyboard focus ring for every focusable element on web (one rule, so no control is missed). */
export function focusCss(colors: { focus: string; railFocus: string }): string {
  return [
    `:focus-visible { outline: 2px solid ${colors.focus} !important; outline-offset: 2px !important; }`,
    // A text field shows focus once, on its container (underline field), not on the inner input too.
    '[data-field-input]:focus-visible { outline: none !important; }',
    `[data-field]:has([data-field-input]:focus-visible) { outline: 2px solid ${colors.focus} !important; outline-offset: 2px !important; }`,
    `[data-rail] :focus-visible, [data-rail]:focus-visible { outline-color: ${colors.railFocus} !important; }`,
    '@media (prefers-reduced-motion: reduce) { * { scroll-behavior: auto !important; } }',
  ].join('\n');
}

/** Calls `onChange(true)` before the browser prints and `onChange(false)` after. Returns the unsubscribe. */
export type PrintTarget = {
  addEventListener: (type: 'beforeprint' | 'afterprint', listener: () => void) => void;
  removeEventListener: (type: 'beforeprint' | 'afterprint', listener: () => void) => void;
};

export function subscribePrint(target: PrintTarget, onChange: (printing: boolean) => void): () => void {
  const before = () => onChange(true);
  const after = () => onChange(false);
  target.addEventListener('beforeprint', before);
  target.addEventListener('afterprint', after);
  return () => {
    target.removeEventListener('beforeprint', before);
    target.removeEventListener('afterprint', after);
  };
}

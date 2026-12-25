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
    '  [data-no-print] { display: none !important; }',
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

/**
 * Print stylesheet of the paper view (L110): only the paper prints. While the paper prints, the viewer mounts a
 * copy of its pages directly under `body` (`data-paper-portal`) and marks the body (`data-paper-printing`); the
 * whole app root is hidden for that print. `@page` carries A4 and the form's orientation; every sheet is exactly one
 * printed page, drawn edge to edge (its margins are its own padding).
 */
export function paperPrintCss(orientation: 'portrait' | 'landscape'): string {
  const landscape = orientation === 'landscape';
  const w = landscape ? '297mm' : '210mm';
  const h = landscape ? '210mm' : '297mm';
  return [
    `@page { size: A4 ${orientation}; margin: 0; }`,
    '@media print {',
    '  body[data-paper-printing] > #root { display: none !important; }',
    '  body[data-paper-printing] { background: #ffffff !important; margin: 0 !important; }',
    '  [data-paper-portal] { display: block !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }',
    `  [data-paper-portal] [data-paper-page] { width: ${w} !important; height: ${h} !important; box-sizing: border-box; overflow: hidden !important; border: 0 !important; box-shadow: none !important; break-after: page; page-break-after: always; }`,
    '  [data-paper-portal] [data-paper-page]:last-child { break-after: auto; page-break-after: auto; }',
    '}',
  ].join('\n');
}

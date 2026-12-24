import { useEffect } from 'react';

import { focusCss, printCss } from '../lib/print-css';
import { useTheme } from '../lib/theme';

const STYLE_ID = 'cuc-global-styles';

/**
 * Web only: one style element with the keyboard focus ring for every focusable control
 * (the ring colour follows the theme) and the print stylesheet (glass prints solid, chrome
 * does not print). Rendered once under ThemeProvider.
 */
export function WebGlobalStyles() {
  const { theme } = useTheme();
  useEffect(() => {
    let el = document.getElementById(STYLE_ID);
    if (!el) {
      el = document.createElement('style');
      el.id = STYLE_ID;
      document.head.appendChild(el);
    }
    el.textContent = `${focusCss({ focus: theme.focus, railFocus: theme.rail.focus })}\n${printCss()}`;
  }, [theme.focus, theme.rail.focus]);
  return null;
}

import { useEffect, useState } from 'react';
import { flushSync } from 'react-dom';

import { subscribePrint } from '../lib/print-css';

/** True between the browser's `beforeprint` and `afterprint`: print is always the light palette. */
export function usePrinting(): boolean {
  const [printing, setPrinting] = useState(false);
  useEffect(
    // flushSync so the light theme is painted before the browser takes its print snapshot
    () => subscribePrint(window, (on) => flushSync(() => setPrinting(on))),
    [],
  );
  return printing;
}

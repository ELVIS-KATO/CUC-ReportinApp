import type { ReactNode } from 'react';

import type { PaperModel } from './types';

export type PaperViewerProps = {
  paper: PaperModel;
  /** Extra buttons next to the zoom controls (PDF, Excel, details switch). They do not print. */
  actions?: ReactNode;
};

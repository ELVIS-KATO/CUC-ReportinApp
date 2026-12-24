import type { ReactNode } from 'react';

import { Overlay } from './Overlay';

type Props = {
  visible: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
};

/** Bottom-anchored glass sheet (spec 7.3) for pickers and quick actions on phones. */
export function GlassSheet({ visible, title, onClose, children }: Props) {
  return (
    <Overlay visible={visible} onClose={onClose} variant="sheet" title={title}>
      {children}
    </Overlay>
  );
}

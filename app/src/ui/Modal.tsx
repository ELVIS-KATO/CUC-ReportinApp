import type { ReactNode } from 'react';

import { Overlay } from './Overlay';

/** Centred dialog for notes and confirmations: glass panel, scrim, Reanimated open/close (see Overlay). */
export function Modal({
  visible,
  title,
  onClose,
  children,
}: {
  visible: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
}) {
  return (
    <Overlay visible={visible} onClose={onClose} variant="dialog" title={title}>
      {children}
    </Overlay>
  );
}

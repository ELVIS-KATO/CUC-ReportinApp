import type { ReactNode } from 'react';

import { Overlay } from './Overlay';

type Props = {
  visible: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
};

/** Centred glass dialog (spec 7.3/7.7): same frame as Modal. */
export function GlassModal({ visible, title, onClose, children }: Props) {
  return (
    <Overlay visible={visible} onClose={onClose} variant="dialog" title={title}>
      {children}
    </Overlay>
  );
}

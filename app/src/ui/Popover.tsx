import { Overlay } from './Overlay';
import type { PopoverProps } from './popover-types';

/** Native: a popover is a bottom sheet (phones have no hover or pointer to anchor to). The web file anchors it to the field. */
export function Popover({ visible, onClose, title, children }: PopoverProps) {
  return (
    <Overlay visible={visible} onClose={onClose} variant="sheet" title={title}>
      {children}
    </Overlay>
  );
}

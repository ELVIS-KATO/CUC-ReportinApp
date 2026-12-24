import type { ReactNode, RefObject } from 'react';
import type { HostInstance } from 'react-native';

export type PopoverProps = {
  visible: boolean;
  onClose: () => void;
  /** The field the popover hangs under (web). On phones the content opens as a bottom sheet instead. */
  anchorRef: RefObject<HostInstance | null>;
  /** Sheet title on phones (and the dialog's accessible name). */
  title?: string;
  /** Web: make the popover as wide as the anchor (list boxes); otherwise at least `minWidth`. */
  matchWidth?: boolean;
  minWidth?: number;
  /** Web: tallest the popover grows before it scrolls. */
  maxHeight?: number;
  /** Id for aria-controls on the anchor. */
  nativeID?: string;
  children: ReactNode;
};

import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { StyleSheet, View, useWindowDimensions } from 'react-native';

import { Breakpoint, Radius, elevation } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { Overlay } from './Overlay';
import type { PopoverProps } from './popover-types';

type Place = { top: number; left: number; width: number; maxHeight: number };

const GAP = 4;
const EDGE = 8;

/**
 * Web: a portal (into the dialog's overlay root when the field sits in one, else the page body) anchored under (or above, when there is no room) the field, closed by an outside
 * press or Escape. Escape is caught in the capture phase so it closes only the popover and not the
 * dialog behind it. Narrow windows (a phone browser) get the bottom sheet, like the native build.
 */
export function Popover(props: PopoverProps) {
  const { width } = useWindowDimensions();
  if (width < Breakpoint.tablet) {
    return (
      <Overlay visible={props.visible} onClose={props.onClose} variant="sheet" title={props.title}>
        {props.children}
      </Overlay>
    );
  }
  return props.visible ? <AnchoredPopover {...props} /> : null;
}

function AnchoredPopover({ onClose, anchorRef, matchWidth, minWidth = 280, maxHeight = 360, nativeID, title, children }: PopoverProps) {
  const { theme } = useTheme();
  const panel = useRef<HTMLDivElement | null>(null);
  const [place, setPlace] = useState<Place | null>(null);
  const [host, setHost] = useState<Element | null>(null);

  useEffect(() => {
    const anchor = anchorRef.current as unknown as HTMLElement | null;
    if (!anchor) return undefined;
    // Inside a dialog the portal goes into the overlay root: the Modal traps focus within its own tree.
    setHost(anchor.closest('[data-overlay-root]') ?? document.body);
    const measure = () => {
      const r = anchor.getBoundingClientRect();
      const w = matchWidth ? r.width : Math.max(r.width, minWidth);
      const below = window.innerHeight - r.bottom - EDGE - GAP;
      const above = r.top - EDGE - GAP;
      const useBelow = below >= Math.min(maxHeight, 240) || below >= above;
      const room = Math.max(120, Math.min(maxHeight, useBelow ? below : above));
      setPlace({
        width: w,
        left: Math.max(EDGE, Math.min(r.left, window.innerWidth - w - EDGE)),
        top: useBelow ? r.bottom + GAP : Math.max(EDGE, r.top - GAP - Math.min(room, panel.current?.offsetHeight ?? room)),
        maxHeight: room,
      });
    };
    measure();
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
    return () => {
      window.removeEventListener('resize', measure);
      window.removeEventListener('scroll', measure, true);
    };
  }, [anchorRef, matchWidth, minWidth, maxHeight]);

  useEffect(() => {
    const anchor = anchorRef.current as unknown as HTMLElement | null;
    const down = (e: MouseEvent) => {
      const target = e.target as Node | null;
      if (target && (panel.current?.contains(target) || anchor?.contains(target))) return;
      onClose();
    };
    const key = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        e.stopPropagation();
        onClose();
      }
    };
    document.addEventListener('mousedown', down);
    document.addEventListener('keydown', key, true);
    return () => {
      document.removeEventListener('mousedown', down);
      document.removeEventListener('keydown', key, true);
    };
  }, [anchorRef, onClose]);

  if (!place || !host) return null;
  return createPortal(
    <div
      ref={panel}
      id={nativeID}
      role="dialog"
      aria-label={title}
      style={{ position: 'fixed', top: place.top, left: place.left, width: place.width, maxHeight: place.maxHeight, zIndex: 100000, display: 'flex' }}
    >
      <View style={[styles.panel, elevation(theme, 3), { backgroundColor: theme.surface2, borderColor: theme.border, maxHeight: place.maxHeight }]}>
        {children}
      </View>
    </div>,
    host,
  );
}

const styles = StyleSheet.create({
  panel: { flex: 1, borderRadius: Radius.control, borderWidth: 1, overflow: 'hidden' },
});

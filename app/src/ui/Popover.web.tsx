import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { StyleSheet, View, useWindowDimensions } from 'react-native';

import { Breakpoint, Radius, elevation } from '../constants/theme';
import { useTheme } from '../lib/theme';
import { Overlay } from './Overlay';
import type { PopoverProps } from './popover-types';

type Place = { top?: number; bottom?: number; left: number; width: number; maxHeight: number };

const FOCUSABLE = 'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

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

function AnchoredPopover({ onClose, anchorRef, matchWidth, minWidth = 280, maxHeight = 360, nativeID, title, manageFocus = true, wrapperRole = 'dialog', children }: PopoverProps) {
  const { theme } = useTheme();
  const panel = useRef<HTMLDivElement | null>(null);
  const [place, setPlace] = useState<Place | null>(null);
  const [host, setHost] = useState<Element | null>(null);

  const measure = useCallback(() => {
    const anchor = anchorRef.current as unknown as HTMLElement | null;
    if (!anchor) return;
    const r = anchor.getBoundingClientRect();
    const w = matchWidth ? r.width : Math.max(r.width, minWidth);
    const below = window.innerHeight - r.bottom - EDGE - GAP;
    const above = r.top - EDGE - GAP;
    const useBelow = below >= Math.min(maxHeight, 240) || below >= above;
    const room = Math.max(120, Math.min(maxHeight, useBelow ? below : above));
    const next: Place = {
      width: w,
      left: Math.max(EDGE, Math.min(r.left, window.innerWidth - w - EDGE)),
      // Above the field the panel hangs from its bottom edge, so its real height never leaves a gap.
      ...(useBelow ? { top: r.bottom + GAP } : { bottom: window.innerHeight - r.top + GAP }),
      maxHeight: room,
    };
    setPlace((prev) => (prev && prev.top === next.top && prev.bottom === next.bottom && prev.left === next.left && prev.width === next.width && prev.maxHeight === next.maxHeight ? prev : next));
  }, [anchorRef, matchWidth, minWidth, maxHeight]);

  useEffect(() => {
    const anchor = anchorRef.current as unknown as HTMLElement | null;
    if (!anchor) return undefined;
    // Inside a dialog the portal goes into the overlay root: the Modal traps focus within its own tree.
    setHost(anchor.closest('[data-overlay-root]') ?? document.body);
    measure();
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', measure, true);
    // The field grows (chips wrap) or the list shortens: place the panel again.
    const ro = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => measure());
    ro?.observe(anchor);
    return () => {
      window.removeEventListener('resize', measure);
      window.removeEventListener('scroll', measure, true);
      ro?.disconnect();
    };
  }, [anchorRef, measure]);

  const mounted = place !== null && host !== null;
  useEffect(() => {
    const el = panel.current;
    if (!mounted || !el) return undefined;
    const ro = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => measure());
    ro?.observe(el);
    return () => ro?.disconnect();
  }, [mounted, measure]);

  // Keyboard users: focus moves into the panel on open and back to the trigger on close.
  useEffect(() => {
    const el = panel.current;
    if (!mounted || !el || !manageFocus) return undefined;
    const opener = document.activeElement as HTMLElement | null;
    const target = el.querySelector<HTMLElement>('[data-popover-focus]') ?? el.querySelector<HTMLElement>(FOCUSABLE);
    target?.focus();
    return () => {
      const a = document.activeElement;
      if (!a || a === document.body || el.contains(a)) opener?.focus?.();
    };
  }, [mounted, manageFocus]);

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
      role={wrapperRole === 'dialog' ? 'dialog' : 'presentation'}
      aria-label={wrapperRole === 'dialog' ? title : undefined}
      onBlur={manageFocus ? (e) => {
        const next = e.relatedTarget as Node | null;
        const anchor = anchorRef.current as unknown as HTMLElement | null;
        if (next && !e.currentTarget.contains(next) && !anchor?.contains(next)) onClose();
      } : undefined}
      style={{ position: 'fixed', top: place.top, bottom: place.bottom, left: place.left, width: place.width, maxHeight: place.maxHeight, zIndex: 100000, display: 'flex' }}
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

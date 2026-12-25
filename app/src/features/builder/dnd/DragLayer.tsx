/**
 * Drag and drop for the builder canvas, outline and palette (docs/p5/DESIGN.md 4.2, L156): a Pan gesture
 * from react-native-gesture-handler on a handle, a ghost label drawn with Reanimated, and drop areas
 * measured with `measureInWindow`. No library is added. Every move that can be dragged also has a button
 * (WCAG 2.5.7); this file only feeds the same pure functions in `ops.ts`.
 */
import { createContext, useCallback, useContext, useEffect, useId, useMemo, useRef, useState, type ReactNode, type RefObject } from 'react';
import { StyleSheet, Text, View, type HostInstance, type ScrollViewInstance } from 'react-native';
import { GestureDetector, GestureHandlerRootView, usePanGesture } from 'react-native-gesture-handler';
import Animated, { useAnimatedStyle, useSharedValue } from 'react-native-reanimated';

import { FontSize } from '../../../constants/theme';
import { useTheme } from '../../../lib/theme';
import { dropTarget, pathId, samePath, type DropArea, type ItemRef, type PaletteItem, type Path, type Rect } from './ops';

export type DragPayload = { label: string } & ({ from: ItemRef } | { palette: PaletteItem });

type Registered = { list: Path; index: number; empty?: boolean; ref: RefObject<HostInstance | null> };
type DragContextValue = {
  dragging: DragPayload | null;
  hover: ItemRef | null;
  register: (id: string, area: Registered) => () => void;
  begin: (payload: DragPayload) => void;
  move: (x: number, y: number) => void;
  end: () => void;
};

const DragContext = createContext<DragContextValue | null>(null);

const EDGE = 56;
const SCROLL_STEP = 16;
const REMEASURE_MS = 120;

export type AutoScroll = { ref: RefObject<ScrollViewInstance | null>; pane: RefObject<HostInstance | null>; getY: () => number };

export function DragProvider({ children, onDrop, autoScroll }: { children: ReactNode; onDrop: (payload: DragPayload, target: ItemRef) => void; autoScroll?: AutoScroll }) {
  const { theme } = useTheme();
  const [dragging, setDragging] = useState<DragPayload | null>(null);
  const [hover, setHover] = useState<ItemRef | null>(null);
  const areas = useRef(new Map<string, Registered>());
  const rects = useRef(new Map<string, DropArea>());
  const rootRef = useRef<HostInstance>(null);
  const rootOffset = useRef({ x: 0, y: 0 });
  const paneRect = useRef<Rect | null>(null);
  const lastMeasure = useRef(0);
  const hoverRef = useRef<ItemRef | null>(null);
  const payloadRef = useRef<DragPayload | null>(null);
  const gx = useSharedValue(0);
  const gy = useSharedValue(0);

  const measureAll = useCallback(() => {
    lastMeasure.current = Date.now();
    areas.current.forEach((a, id) => {
      a.ref.current?.measureInWindow((x, y, width, height) => {
        rects.current.set(id, { list: a.list, index: a.index, empty: a.empty, rect: { x, y, width, height } });
      });
    });
    autoScroll?.pane.current?.measureInWindow((x, y, width, height) => { paneRect.current = { x, y, width, height }; });
  }, [autoScroll]);

  const register = useCallback((id: string, area: Registered) => {
    areas.current.set(id, area);
    return () => { areas.current.delete(id); rects.current.delete(id); };
  }, []);

  const begin = useCallback((payload: DragPayload) => {
    payloadRef.current = payload;
    rects.current.clear();
    rootRef.current?.measureInWindow((x, y) => { rootOffset.current = { x, y }; });
    measureAll();
    setDragging(payload);
  }, [measureAll]);

  const move = useCallback((x: number, y: number) => {
    gx.set(x - rootOffset.current.x);
    gy.set(y - rootOffset.current.y);
    if (Date.now() - lastMeasure.current > REMEASURE_MS) measureAll();
    const pane = paneRect.current;
    if (autoScroll && pane && x >= pane.x && x <= pane.x + pane.width) {
      const top = pane.y + EDGE;
      const bottom = pane.y + pane.height - EDGE;
      if (y < top && y > pane.y - EDGE) autoScroll.ref.current?.scrollTo({ y: Math.max(0, autoScroll.getY() - SCROLL_STEP), animated: false });
      else if (y > bottom && y < pane.y + pane.height + EDGE) autoScroll.ref.current?.scrollTo({ y: autoScroll.getY() + SCROLL_STEP, animated: false });
    }
    const next = dropTarget([...rects.current.values()], x, y);
    const prev = hoverRef.current;
    if ((next === null) !== (prev === null) || (next && prev && (!samePath(next.list, prev.list) || next.index !== prev.index))) {
      hoverRef.current = next;
      setHover(next);
    }
  }, [autoScroll, gx, gy, measureAll]);

  const end = useCallback(() => {
    const payload = payloadRef.current;
    const target = hoverRef.current;
    payloadRef.current = null;
    hoverRef.current = null;
    setDragging(null);
    setHover(null);
    if (payload && target) onDrop(payload, target);
  }, [onDrop]);

  const value = useMemo(() => ({ dragging, hover, register, begin, move, end }), [dragging, hover, register, begin, move, end]);
  const ghost = useAnimatedStyle(() => ({ transform: [{ translateX: gx.get() + 12 }, { translateY: gy.get() + 12 }] }));

  return (
    <DragContext.Provider value={value}>
      <GestureHandlerRootView style={styles.root}>
        <View ref={rootRef} collapsable={false} style={styles.root}>{children}</View>
        {dragging ? (
          <Animated.View pointerEvents="none" style={[styles.ghost, { backgroundColor: theme.accent }, ghost]}>
            <Text style={[styles.ghostText, { color: theme.onAccent }]} numberOfLines={1}>{dragging.label}</Text>
          </Animated.View>
        ) : null}
      </GestureHandlerRootView>
    </DragContext.Provider>
  );
}

function useDragContext(): DragContextValue {
  const ctx = useContext(DragContext);
  if (!ctx) throw new Error('DragProvider is missing');
  return ctx;
}

/** Register an element as a place something can be dropped. `empty` areas accept a drop as the first item of their list. */
export function useDropArea(list: Path, index: number, empty = false): RefObject<HostInstance | null> {
  const ctx = useContext(DragContext);
  const ref = useRef<HostInstance | null>(null);
  const id = useId();
  const listId = pathId(list);
  useEffect(() => {
    if (!ctx) return undefined;
    return ctx.register(id, { list, index, empty, ref });
    // `list` is identified by its string form: a new array with the same path is the same place.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ctx?.register, id, listId, index, empty]);
  return ref;
}

/** Where the drop line shows for an item: above it, and (last item only) below it. */
export function useDropLine(list: Path, index: number, count: number): { before: boolean; after: boolean } {
  const ctx = useContext(DragContext);
  const h = ctx?.hover;
  if (!ctx?.dragging || !h || !samePath(h.list, list)) return { before: false, after: false };
  return { before: h.index === index, after: index === count - 1 && h.index === count };
}

/** True while the given list is the drop target of an empty list. */
export function useEmptyHover(list: Path): boolean {
  const ctx = useContext(DragContext);
  return !!ctx?.dragging && !!ctx.hover && samePath(ctx.hover.list, list);
}

export function useIsDragging(): boolean {
  return !!useContext(DragContext)?.dragging;
}

/** A pan gesture that drags `payload`. Wrap the handle (or the palette tile) in a GestureDetector with it. */
export function useDragGesture(payload: DragPayload, disabled = false) {
  const ctx = useDragContext();
  return usePanGesture({
    runOnJS: true,
    enabled: !disabled,
    minDistance: 4,
    onActivate: () => ctx.begin(payload),
    onUpdate: (e) => ctx.move(e.absoluteX, e.absoluteY),
    onFinalize: () => ctx.end(),
  });
}

/** A handle (six dots) that starts a drag of `payload`. */
export function DragHandle({ payload, disabled, accessibilityLabel }: { payload: DragPayload; disabled?: boolean; accessibilityLabel: string }) {
  const { theme } = useTheme();
  const gesture = useDragGesture(payload, disabled);
  return (
    <GestureDetector gesture={gesture}>
      <View
        collapsable={false}
        accessibilityLabel={accessibilityLabel}
        style={[styles.handle, disabled && { opacity: 0.4 }]}
      >
        <Text style={[styles.dots, { color: theme.textSoft }]}>⠿</Text>
      </View>
    </GestureDetector>
  );
}

/** A horizontal line that marks the gap a drop would fill. */
export function DropLine() {
  const { theme } = useTheme();
  return <View pointerEvents="none" style={[styles.line, { backgroundColor: theme.accent }]} />;
}

const styles = StyleSheet.create({
  root: { flex: 1 },
  ghost: { position: 'absolute', top: 0, left: 0, maxWidth: 260, paddingHorizontal: 12, paddingVertical: 8, zIndex: 1000, opacity: 0.92 },
  ghostText: { fontSize: FontSize.sm, fontWeight: '700' },
  handle: { width: 32, minHeight: 44, alignItems: 'center', justifyContent: 'center', cursor: 'grab' },
  dots: { fontSize: 20 },
  line: { height: 3, marginVertical: 2 },
});

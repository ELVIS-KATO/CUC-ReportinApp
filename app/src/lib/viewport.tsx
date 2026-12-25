import { createContext, useContext, type ReactNode } from 'react';
import { useWindowDimensions } from 'react-native';

const ViewportContext = createContext<number | null>(null);

/**
 * Width the layout rules read. A pane that previews another screen size (the builder's phone frame,
 * docs/p5/DESIGN.md 4.1) wraps its content in this provider, so the form engine lays out as it would
 * on that width instead of the window's.
 */
export function ViewportWidth({ width, children }: { width: number; children: ReactNode }) {
  return <ViewportContext.Provider value={width}>{children}</ViewportContext.Provider>;
}

/** The pane width when inside a {@link ViewportWidth}, else the window width. */
export function useViewportWidth(): number {
  const override = useContext(ViewportContext);
  const { width } = useWindowDimensions();
  return override ?? width;
}

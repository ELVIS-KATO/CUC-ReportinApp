import { useCallback, useRef, useState } from 'react';
import { StyleSheet, Text, useWindowDimensions, View, type LayoutChangeEvent } from 'react-native';
import { GestureDetector, GestureHandlerRootView, usePanGesture, usePinchGesture, useSimultaneousGestures } from 'react-native-gesture-handler';
import Animated, { useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../../constants/theme';
import { useReducedMotion } from '../../../hooks/use-reduced-motion';
import { useTheme } from '../../../lib/theme';
import { RotateHint } from '../../../ui/RotateHint';
import { clampOffset, clampZoom, fitScale, MAX_ZOOM_FACTOR, pagePx, stepZoom, zoomOffset } from './layout';
import { PaperPages, usePaperDocument } from './PaperPage';
import type { PaperViewerProps } from './viewerTypes';
import { ZoomControls } from './ViewerControls';

const PAGE_GAP = 16;

/**
 * Native paper view (L110): the fixed A4 sheet scaled to the screen width. Pinch zooms 1x to 4x of that fit
 * (focus stays under the fingers) and a drag pans, through react-native-gesture-handler and Reanimated.
 * The buttons do the same without a gesture. "Reduce motion" turns the animated button zoom into a jump.
 */
export function PaperViewer({ paper, actions }: PaperViewerProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const reduceMotion = useReducedMotion();
  const { height: windowHeight } = useWindowDimensions();
  const doc = usePaperDocument(paper);
  const size = pagePx(paper.page);
  const [width, setWidth] = useState(0);

  const fit = fitScale(width, size.width);
  const pageCount = doc.pages?.length ?? 1;
  const totalHeight = pageCount * size.height + (pageCount - 1) * PAGE_GAP;
  const viewH = Math.max(240, Math.min(windowHeight * 0.72, totalHeight * fit));

  // Absolute scale and the offset of the page's top left corner inside the viewport.
  const scale = useSharedValue(1);
  const tx = useSharedValue(0);
  const ty = useSharedValue(0);
  const [zoomLabel, setZoomLabel] = useState(1);
  const pinchStartScale = useRef(1);
  const lastPan = useRef({ x: 0, y: 0 });

  const place = useCallback(
    (s: number, x: number, y: number, animate: boolean, updateLabel = true) => {
      const nx = clampOffset(x, width, size.width * s);
      const ny = clampOffset(y, viewH, totalHeight * s);
      if (animate && !reduceMotion) {
        scale.set(withTiming(s, { duration: 160 }));
        tx.set(withTiming(nx, { duration: 160 }));
        ty.set(withTiming(ny, { duration: 160 }));
      } else {
        scale.set(s);
        tx.set(nx);
        ty.set(ny);
      }
      if (updateLabel) setZoomLabel(s / fit);
    },
    [width, viewH, size.width, totalHeight, fit, reduceMotion, scale, tx, ty],
  );

  // First layout and every change of the fit: start at "fit".
  const onLayout = (e: LayoutChangeEvent) => {
    const w = e.nativeEvent.layout.width;
    if (Math.abs(w - width) < 1) return;
    setWidth(w);
    const f = fitScale(w, size.width);
    scale.set(f);
    tx.set(0);
    ty.set(0);
    setZoomLabel(1);
  };

  // Pinch and pan both change the current offset by a delta (one source of truth), so the two can run at once
  // without overwriting each other. The % label is set when the gesture ends, not on every frame.
  const pinch = usePinchGesture({
    runOnJS: true,
    onBegin: () => { pinchStartScale.current = scale.get(); },
    onUpdate: (e) => {
      const from = scale.get();
      const next = clampZoom(pinchStartScale.current * e.scale, fit);
      place(next, zoomOffset(tx.get(), e.focalX, from, next), zoomOffset(ty.get(), e.focalY, from, next), false, false);
    },
    onFinalize: () => setZoomLabel(scale.get() / fit),
  });
  const pan = usePanGesture({
    runOnJS: true,
    minDistance: 4,
    onBegin: () => { lastPan.current = { x: 0, y: 0 }; },
    onUpdate: (e) => {
      const dx = e.translationX - lastPan.current.x;
      const dy = e.translationY - lastPan.current.y;
      lastPan.current = { x: e.translationX, y: e.translationY };
      place(scale.get(), tx.get() + dx, ty.get() + dy, false, false);
    },
  });
  const gesture = useSimultaneousGestures(pinch, pan);

  const zoomBy = (direction: 1 | -1) => {
    const next = stepZoom(scale.get(), direction, fit);
    place(next, zoomOffset(tx.get(), width / 2, scale.get(), next), zoomOffset(ty.get(), viewH / 2, scale.get(), next), true);
  };
  const toFit = () => place(fit, 0, 0, true);

  const animated = useAnimatedStyle(() => ({
    transform: [{ translateX: tx.get() }, { translateY: ty.get() }, { scale: scale.get() }],
  }));

  return (
    <View onLayout={onLayout} style={styles.root}>
      <View style={styles.bar}>
        <ZoomControls
          label={`${Math.round(zoomLabel * 100)}%`}
          onFit={toFit}
          onIn={() => zoomBy(1)}
          onOut={() => zoomBy(-1)}
          canIn={zoomLabel < MAX_ZOOM_FACTOR - 0.001}
          canOut={zoomLabel > 1.001}
        />
        {actions ? <View style={styles.actions}>{actions}</View> : null}
      </View>
      <RotateHint formOrientation={paper.page.orientation} />
      {doc.measure}
      <GestureHandlerRootView style={[styles.viewport, { height: viewH, backgroundColor: theme.surface0, borderColor: theme.border }]}>
        {doc.pages ? (
          <GestureDetector gesture={gesture}>
            <View style={styles.fill} collapsable={false} accessibilityLabel={paper.title}>
              <Animated.View style={[{ width: size.width, position: 'absolute', left: 0, top: 0, transformOrigin: 'top left' }, animated]}>
                <PaperPages doc={doc} gap={PAGE_GAP} />
              </Animated.View>
            </View>
          </GestureDetector>
        ) : (
          <Text style={[styles.loading, { color: theme.textSoft }]}>{t('paper.preparing')}</Text>
        )}
      </GestureHandlerRootView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { width: '100%' },
  bar: { gap: 10, marginBottom: 10 },
  actions: { flexDirection: 'row', gap: 8, flexWrap: 'wrap', alignItems: 'center' },
  viewport: { borderWidth: 1, borderRadius: 8, overflow: 'hidden' },
  fill: { flex: 1 },
  loading: { fontFamily: Fonts.body, fontSize: FontSize.sm, padding: 24, textAlign: 'center' },
});

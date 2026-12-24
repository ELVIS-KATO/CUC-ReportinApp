import { useEffect, useLayoutEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { StyleSheet, Text, View, type LayoutChangeEvent } from 'react-native';
import { useTranslation } from 'react-i18next';

import { FontSize, Fonts } from '../../../constants/theme';
import { usePrinting } from '../../../hooks/use-printing';
import { paperPrintCss } from '../../../lib/print-css';
import { useTheme } from '../../../lib/theme';
import { NeuButton } from '../../../ui/NeuButton';
import { RotateHint } from '../../../ui/RotateHint';
import { clampZoom, fitScale, pagePx, stepZoom } from './layout';
import { PaperPages, usePaperDocument } from './PaperPage';
import type { PaperViewerProps } from './viewerTypes';
import { ZoomControls } from './ViewerControls';

const STYLE_ID = 'cuc-paper-print';
const PAGE_GAP = 16;
const PAD = 12;

/**
 * Web paper view (L110): the fixed A4 sheet scaled to the width of the screen, zoom buttons (fit, 100%, +, -),
 * scrolling inside the view, a Print button that prints the paper only (and Ctrl+P does the same), and a rotate
 * hint for landscape forms on a phone held upright.
 */
export function PaperViewer({ paper, actions }: PaperViewerProps) {
  const { t } = useTranslation();
  const { theme } = useTheme();
  const doc = usePaperDocument(paper);
  const printing = usePrinting();
  const size = pagePx(paper.page);
  const [width, setWidth] = useState(0);
  const [zoom, setZoom] = useState<'fit' | number>('fit');

  const fit = fitScale(width - PAD * 2, size.width);
  const scale = zoom === 'fit' ? fit : clampZoom(zoom, fit);
  const pageCount = doc.pages?.length ?? 1;
  const totalHeight = pageCount * size.height + (pageCount - 1) * PAGE_GAP;

  // `@page` carries A4 and this form's orientation while the viewer is on screen; Ctrl+P prints the paper only.
  useEffect(() => {
    const el = document.createElement('style');
    el.id = STYLE_ID;
    el.textContent = paperPrintCss(paper.page.orientation);
    document.head.appendChild(el);
    return () => el.remove();
  }, [paper.page.orientation]);

  useLayoutEffect(() => {
    if (!printing) return undefined;
    document.body.setAttribute('data-paper-printing', '1');
    return () => document.body.removeAttribute('data-paper-printing');
  }, [printing]);

  const onLayout = (e: LayoutChangeEvent) => setWidth(e.nativeEvent.layout.width);
  const label = `${Math.round(scale * 100)}%`;

  return (
    <View onLayout={onLayout} style={styles.root}>
      <View style={styles.bar} {...({ dataSet: { noPrint: '1' } } as object)}>
        <ZoomControls
          label={label}
          onFit={() => setZoom('fit')}
          onActual={() => setZoom(1)}
          onIn={() => setZoom(stepZoom(scale, 1, fit))}
          onOut={() => setZoom(stepZoom(scale, -1, fit))}
          canIn={scale < fit * 4 - 0.001}
          canOut={scale > fit + 0.001}
        />
        <View style={styles.actions}>
          <NeuButton title={t('paper.print')} variant="secondary" onPress={() => window.print()} />
          {actions}
        </View>
      </View>
      <View {...({ dataSet: { noPrint: '1' } } as object)}>
        <RotateHint formOrientation={paper.page.orientation} />
      </View>
      {doc.measure}
      <View
        style={[styles.viewport, { backgroundColor: theme.surface0, borderColor: theme.border }]}
        {...({ dataSet: { noPrint: '1' } } as object)}
      >
        {doc.pages ? (
          <View style={{ width: size.width * scale, height: totalHeight * scale, marginLeft: 'auto', marginRight: 'auto' } as object}>
            <View style={{ width: size.width, transform: [{ scale }], transformOrigin: 'top left' }}>
              <PaperPages doc={doc} gap={PAGE_GAP} />
            </View>
          </View>
        ) : (
          <Text style={[styles.loading, { color: theme.textSoft }]}>{t('paper.preparing')}</Text>
        )}
      </View>
      {printing && doc.pages
        ? createPortal(
            <div data-paper-portal="1" style={{ display: 'none' }}>
              <PaperPages doc={doc} gap={0} shadow={false} />
            </div>,
            document.body,
          )
        : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { width: '100%' },
  bar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 10, marginBottom: 10 },
  actions: { flexDirection: 'row', gap: 8, flexWrap: 'wrap', alignItems: 'center' },
  viewport: {
    padding: PAD,
    borderWidth: 1,
    borderRadius: 8,
    maxHeight: '80vh',
    overflow: 'auto',
  } as object,
  loading: { fontFamily: Fonts.body, fontSize: FontSize.sm, padding: 24, textAlign: 'center' },
});

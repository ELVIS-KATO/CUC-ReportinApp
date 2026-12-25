import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { Platform, StyleSheet, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { Paper } from '../../../constants/theme';
import { termFor } from '../../../i18n/terms';
import { buildUnits, contentHeight, fontSizes, marginsPx, mmToPx, pagePx, paginate, type PaperPageLayout, type PaperUnit } from './layout';
import type { PaperModel } from './types';
import { PaperFooter, UnitView, usePaperStyles, type PaperCtx } from './Units';

export type PaperDocument = {
  ctx: PaperCtx;
  units: PaperUnit[];
  /** Null until every unit has been measured. */
  pages: PaperPageLayout[] | null;
  /** Hidden, zero-height tree that measures the units; render it once, anywhere. Null when done. */
  measure: ReactNode;
};

/**
 * The unit's height as drawn. React Native Web's layout event rounds heights to whole px, and a page holds 20 to 30 units, so
 * the rounding adds up to several px: more than the slack, enough to put a row on the wrong side of a break (L129). On the
 * web the element's own box gives the exact height (undone from the sheet's zoom); elsewhere the event's height stands.
 */
function exactHeight(target: unknown, fallback: number): number {
  const el = target as { getBoundingClientRect?: () => { width: number; height: number }; offsetWidth?: number } | null;
  if (Platform.OS !== 'web' || !el?.getBoundingClientRect || !el.offsetWidth) return fallback;
  const box = el.getBoundingClientRect();
  const scale = box.width / el.offsetWidth;
  return scale > 0 ? box.height / scale : fallback;
}

/** The app's own address for the verify link text: the web origin, else nothing (the path alone is shown). */
function appOrigin(): string {
  if (Platform.OS === 'web' && typeof window !== 'undefined' && window.location?.origin) return window.location.origin;
  return '';
}

/**
 * Lays the paper model out on its fixed page (L110): measures every unit once at the page's own width, then
 * fills pages with `paginate`. The page is never reflowed: a narrow screen scales it, it does not re-wrap it.
 */
export function usePaperDocument(paper: PaperModel): PaperDocument {
  const { i18n } = useTranslation();
  const lng = paper.locale ?? 'en';
  const t = useMemo<PaperCtx['t']>(() => {
    const fixed = i18n.getFixedT(lng);
    return (key, options) => String(fixed(key, options as never));
  }, [i18n, lng]);
  const fs = useMemo(() => fontSizes(paper.page.font_pt), [paper.page.font_pt]);
  const size = pagePx(paper.page);
  const m = marginsPx(paper.page);
  const width = size.width - m.left - m.right;
  const ctx = useMemo<PaperCtx>(
    () => ({
      paper,
      t,
      level: (level) => termFor(lng, `level.${level}`),
      origin: appOrigin(),
      width,
      fs,
      fontPt: Math.max(8, paper.page.font_pt || 10),
    }),
    [paper, t, lng, width, fs],
  );
  const s = usePaperStyles(ctx);
  const units = useMemo(() => buildUnits(paper), [paper]);

  const [measured, setMeasured] = useState<{ units: PaperUnit[]; heights: Record<number, number> }>({ units, heights: {} });
  const heights = measured.units === units ? measured.heights : {};
  const onUnitLayout = useCallback(
    (index: number, h: number) => {
      setMeasured((prev) => {
        const base = prev.units === units ? prev.heights : {};
        if (base[index] !== undefined && Math.abs(base[index] - h) < 0.01) return prev;
        return { units, heights: { ...base, [index]: h } };
      });
    },
    [units],
  );

  const complete = units.every((u, i) => u.kind === 'page_break' || heights[i] !== undefined);
  const pages = useMemo(
    () => (complete ? paginate(units, units.map((_, i) => heights[i] ?? 0), contentHeight(paper.page)) : null),
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `heights` changes with `measured`
    [complete, units, measured, paper.page],
  );

  const measure = complete ? null : (
    <View pointerEvents="none" style={styles.measureBox} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <View style={[styles.measureInner, { width }]}>
        {units.map((u, i) => (u.kind === 'page_break' ? null : (
          <View key={i} onLayout={(e) => onUnitLayout(i, exactHeight((e.nativeEvent as { target?: unknown }).target, e.nativeEvent.layout.height))}>
            <UnitView unit={u} ctx={ctx} s={s} afterTitle={units[i - 1]?.kind === 'section_title'} />
          </View>
        )))}
      </View>
    </View>
  );

  return { ctx, units, pages, measure };
}

/**
 * The pages, each a fixed sheet in the paper colours (Paper token) in both themes: margins, the units
 * of that page (a continued table starts with its header again), the footer. `gap` separates sheets on screen;
 * print draws them edge to edge.
 */
export function PaperPages({ doc, gap = 16, shadow = true }: { doc: PaperDocument; gap?: number; shadow?: boolean }) {
  const { ctx, units, pages } = doc;
  const s = usePaperStyles(ctx);
  const size = pagePx(ctx.paper.page);
  const m = marginsPx(ctx.paper.page);
  const orient = ctx.paper.page.orientation;
  if (!pages) return null;
  return (
    <View style={{ gap }} {...({ dataSet: { paperPages: '1' } } as object)}>
      {pages.map((page, pi) => (
        <View
          key={pi}
          accessibilityLabel={ctx.t('paper.page_n', { n: pi + 1, total: pages.length })}
          style={[
            styles.page,
            shadow ? styles.pageShadow : null,
            { width: size.width, height: size.height, paddingTop: m.top, paddingBottom: m.bottom, paddingLeft: m.left, paddingRight: m.right },
          ]}
          {...({ dataSet: { paperPage: '1', orient } } as object)}
        >
          {page.repeat.map((ui) => <UnitView key={`r${ui}`} unit={units[ui]} ctx={ctx} s={s} pageTop />)}
          {page.units.map((ui, k) => {
            const u = units[ui];
            const next = units[page.units[k + 1]];
            const sameTable = (a: PaperUnit, b: PaperUnit | undefined) =>
              !!b && (b.kind === 'table_row' || b.kind === 'table_totals') && (a.kind === 'table_row' || a.kind === 'table_totals') && a.tableId === b.tableId;
            const closing = (u.kind === 'table_row' || u.kind === 'table_totals') && !sameTable(u, next);
            return <UnitView key={ui} unit={u} ctx={ctx} s={s} closing={closing} afterTitle={units[page.units[k - 1]]?.kind === 'section_title'} />;
          })}
          <PaperFooter ctx={ctx} s={s} bottom={mmToPx(3)} left={m.left} right={m.right} />
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  measureBox: { height: 0, overflow: 'hidden' },
  measureInner: { position: 'absolute', left: 0, top: 0 },
  page: { backgroundColor: Paper.bg, overflow: 'hidden' },
  // The edge is a shadow ring, not a border: a border would take 1 px of the sheet's content box, which the units are measured in.
  pageShadow: { boxShadow: `0 0 0 1px ${Paper.border}, 0 2px 10px ${Paper.shadow}` },
});

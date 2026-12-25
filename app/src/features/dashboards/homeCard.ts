/**
 * Home statistics (D41, L149): how a card from the API is drawn. One pure mapping, used by the department
 * dashboard and by the builder's Home tab (the same `HomeStatCard`), so the preview is the real Home.
 *   kpi            a KPI tile: this period against the previous one
 *   line           a line over the periods of the fiscal year
 *   bars_zone      bars, one per zone, for the latest period
 *   bars_district  bars, one per district, for the latest period
 *   donut          a donut by zone
 */
import type { HomeCard } from '../builder/api';

export type HomeCardView =
  | { shape: 'kpi'; title: string; value: number | null; previous: number | null; unit: string | null; deltaPct: number | null; sample: boolean }
  | { shape: 'line'; title: string; labels: string[]; data: number[]; sample: boolean; empty: boolean }
  | { shape: 'bar'; title: string; data: { label: string; value: number }[]; sample: boolean; empty: boolean }
  | { shape: 'donut'; title: string; data: { label: string; value: number }[]; total: number; sample: boolean; empty: boolean };

export function pctChange(value: number | null, previous: number | null): number | null {
  if (value === null || previous === null || previous === 0) return null;
  return ((value - previous) / Math.abs(previous)) * 100;
}

export function homeCardView(card: HomeCard): HomeCardView {
  const sample = card.sample === true;
  const title = card.label;
  switch (card.kind) {
    case 'kpi':
      return { shape: 'kpi', title, value: card.value, previous: card.previous, unit: card.unit, deltaPct: pctChange(card.value, card.previous), sample };
    case 'line':
      return { shape: 'line', title, labels: card.series.map((p) => p.label), data: card.series.map((p) => p.value), sample, empty: card.series.length < 2 };
    case 'bars_zone':
    case 'bars_district': {
      const data = card.by.map((b) => ({ label: b.name, value: b.value }));
      return { shape: 'bar', title, data, sample, empty: data.length === 0 };
    }
    case 'donut': {
      const data = card.by.filter((b) => b.value > 0).map((b) => ({ label: b.name, value: b.value }));
      return { shape: 'donut', title, data, total: data.reduce((n, d) => n + d.value, 0), sample, empty: data.length === 0 };
    }
  }
}

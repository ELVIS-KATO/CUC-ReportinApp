import { describe, expect, it } from 'vitest';

import { Colors, DarkTheme, LightTheme, statusTone, kpiTone, type KpiTone, type StatusKey, type Theme } from '../src/constants/theme';
import { compositeOver, contrast, luminance, parseColor } from '../src/lib/contrast';
import { focusCss, printCss, subscribePrint } from '../src/lib/print-css';
import { glassColors } from '../src/ui/glass-style';

const THEMES: [string, Theme][] = [['light', LightTheme], ['dark', DarkTheme]];
const SURFACES = ['surface0', 'surface1', 'surface2', 'surface3'] as const;
const STATUS: StatusKey[] = ['submitted', 'on_time', 'late', 'returned', 'received', 'not_submitted', 'edited', 'draft', 'due_soon', 'overdue', 'not_started'];
const KPI: KpiTone[] = ['blue', 'green', 'amber', 'red', 'violet', 'neutral'];

function lum(color: string, under = '#ffffff') {
  return luminance(compositeOver(color, under));
}

describe('token completeness (L29)', () => {
  it('both themes define exactly the same keys, with no empty value', () => {
    const keys = (t: Theme) => Object.keys(t).sort();
    expect(keys(DarkTheme)).toEqual(keys(LightTheme));
    const walk = (o: unknown, path: string) => {
      if (typeof o === 'string') expect(o, path).not.toBe('');
      else if (Array.isArray(o)) o.forEach((v, i) => walk(v, `${path}[${i}]`));
      else if (o && typeof o === 'object') for (const [k, v] of Object.entries(o)) walk(v, `${path}.${k}`);
    };
    walk(LightTheme, 'light');
    walk(DarkTheme, 'dark');
  });

  it('page and card are the surface0 and surface1 aliases', () => {
    for (const [, t] of THEMES) {
      expect(t.page).toBe(t.surface0);
      expect(t.card).toBe(t.surface1);
    }
  });

  it('every colour value parses', () => {
    for (const [, t] of THEMES) {
      const flat = JSON.stringify(t).match(/"(#[0-9a-fA-F]{3,8}|rgba?\([^)]*\))"/g) ?? [];
      expect(flat.length).toBeGreaterThan(40);
      for (const c of flat) expect(() => parseColor(c.slice(1, -1))).not.toThrow();
    }
  });

  it('the brand colours and the light page and card do not change', () => {
    expect(Colors.navy).toBe('#003365');
    expect(Colors.teal).toBe('#2c6e8a');
    expect(LightTheme.surface0).toBe('#f3f5fb');
    expect(LightTheme.surface1).toBe('#ffffff');
  });

  it('dark surfaces are a visible step apart and never pure black', () => {
    const l = SURFACES.map((k) => lum(DarkTheme[k]));
    for (let i = 1; i < l.length; i++) {
      expect(l[i]).toBeGreaterThan(l[i - 1]);
      expect(contrast(DarkTheme[SURFACES[i]], DarkTheme[SURFACES[i - 1]])).toBeGreaterThanOrEqual(1.1);
    }
    for (const k of SURFACES) expect(DarkTheme[k].toLowerCase()).not.toBe('#000000');
    expect(DarkTheme.shadow).toBe('#000000');
  });

  it('light surfaces never get darker going up the stack', () => {
    const l = SURFACES.map((k) => lum(LightTheme[k]));
    for (let i = 1; i < l.length; i++) expect(l[i]).toBeGreaterThanOrEqual(l[i - 1]);
  });

  it('dark borders stay visible on every surface layer', () => {
    for (const k of SURFACES) expect(contrast(DarkTheme.border, DarkTheme[k])).toBeGreaterThanOrEqual(1.5);
  });

  it('the underline input fill keeps text AA and its bottom border 3:1 in both themes (L25)', () => {
    for (const [, t] of THEMES) {
      for (const fg of [t.text, t.textSoft, t.danger, t.link]) expect(contrast(fg, t.field), fg).toBeGreaterThanOrEqual(4.5);
      expect(contrast(t.borderStrong, t.field)).toBeGreaterThanOrEqual(3);
      expect(contrast(t.borderStrong, t.surface1)).toBeGreaterThanOrEqual(3);
    }
  });

  it('input borders reach 3:1 on the card in both themes', () => {
    for (const [, t] of THEMES) expect(contrast(t.borderStrong, t.surface1)).toBeGreaterThanOrEqual(3);
  });
});

describe('contrast, WCAG AA', () => {
  it.each(THEMES)('%s: text, soft text, accent, link on every surface', (_n, t) => {
    for (const s of SURFACES) {
      for (const fg of [t.text, t.textSoft, t.accent, t.link, t.danger]) {
        expect(contrast(fg, t[s]), `${fg} on ${s}`).toBeGreaterThanOrEqual(4.5);
      }
    }
  });

  // The light palette is fixed by the owner (L29): its amber series (#e0a43a, 2.2:1) and amber
  // `warn` (#b26a00, 4.2:1) are chart and fill colours only. Amber as TEXT is `warnText` (AA).
  const LIGHT_CHART_BELOW_3 = ['#e0a43a'];

  it.each(THEMES)('%s: semantic text colours read on the card and page', (_n, t) => {
    for (const fg of [t.good, t.warnText, t.bad]) {
      expect(contrast(fg, t.surface1), fg).toBeGreaterThanOrEqual(4.5);
      expect(contrast(fg, t.surface0), fg).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each(THEMES)('%s: chart series reach 3:1 against the card', (_n, t) => {
    for (const c of t.chart) {
      if (t === LightTheme && LIGHT_CHART_BELOW_3.includes(c)) continue;
      expect(contrast(c, t.surface1), c).toBeGreaterThanOrEqual(3);
    }
  });

  it.each(THEMES)('%s: status and chart colours on every surface layer', (_n, t) => {
    for (const s of SURFACES) {
      for (const fg of [t.good, t.warnText, t.bad]) {
        expect(contrast(fg, t[s]), `${fg} on ${s}`).toBeGreaterThanOrEqual(4.5);
      }
      for (const c of t.chart) {
        // Charts sit on cards. The fixed light palette's green is 2.8:1 on the page tint (surface0), so light is checked on cards only.
        if (t === LightTheme && (LIGHT_CHART_BELOW_3.includes(c) || s !== 'surface1')) continue;
        expect(contrast(c, t[s]), `chart ${c} on ${s}`).toBeGreaterThanOrEqual(3);
      }
    }
  });

  it.each(THEMES)('%s: focus ring reaches 3:1 on every surface', (_n, t) => {
    for (const s of SURFACES) expect(contrast(t.focus, t[s]), s).toBeGreaterThanOrEqual(3);
  });

  it.each(THEMES)('%s: status pills, KPI tiles and report pills', (_n, t) => {
    for (const k of STATUS) {
      const tone = statusTone(k, t);
      expect(contrast(tone.fg, tone.bg), k).toBeGreaterThanOrEqual(4.5);
    }
    for (const k of KPI) {
      const tone = kpiTone(k, t);
      expect(contrast(tone.fg, tone.bg), k).toBeGreaterThanOrEqual(4.5);
    }
    const r = t.report;
    for (const pill of [r.pillGood, r.pillWarn, r.pillBad, r.pillDraft]) {
      expect(contrast(pill.fg, pill.bg, t.surface1), pill.fg).toBeGreaterThanOrEqual(4.5);
    }
    for (const fg of [r.submitted, r.late, r.missing, r.bad]) {
      expect(contrast(fg, t.surface1), fg).toBeGreaterThanOrEqual(4.5);
    }
  });

  it.each(THEMES)('%s: text on filled controls and badges', (_n, t) => {
    expect(contrast(t.onAccent, t.accent)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.onDanger, t.danger)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.badge.fg, t.badge.bg)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.fab.fg, t.fab.bg)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.sectionBadge.fg, t.sectionBadge.bg, t.surface1)).toBeGreaterThanOrEqual(4.5);
  });

  it.each(THEMES)('%s: notices on their tinted backgrounds', (_n, t) => {
    expect(contrast(t.danger, t.dangerBg, t.surface0)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.accent, t.infoBg, t.surface0)).toBeGreaterThanOrEqual(4.5);
  });
});

describe('text on glass, worst case (blur off, any backdrop)', () => {
  // What can sit behind glass: dark theme, anything from black to white; light theme, white content or
  // the page dimmed by a dialog scrim (a light page never has pure black behind a bar or a sheet).
  const backdropsOf = (t: Theme) => (t === LightTheme ? ['#ffffff', ((c) => `rgb(${c.r},${c.g},${c.b})`)(compositeOver(t.scrim, t.surface0))] : ['#000000', '#ffffff']);
  const BACKDROPS = ['#000000', '#ffffff']; // rail: navy glass over anything
  // Blur is not modelled: it only helps. iOS native Liquid Glass is a system material that tintColor merely
  // hints at, so its real contrast is checked on a device screenshot, not by this arithmetic.
  it.each(THEMES)('%s: text, status text and controls on glass fill', (_n, t) => {
    for (const fill of [t.glass.fill, t.glass.fillRaised]) {
      for (const backdrop of backdropsOf(t)) {
        for (const fg of [t.text, t.textSoft, t.accent, t.link, t.danger, t.good, t.warnText]) {
          expect(contrast(fg, fill, backdrop), `${fg} on ${fill} over ${backdrop}`).toBeGreaterThanOrEqual(4.5);
        }
        for (const ui of [t.focus, t.borderStrong]) {
          expect(contrast(ui, fill, backdrop), `${ui} on ${fill} over ${backdrop}`).toBeGreaterThanOrEqual(3);
        }
      }
    }
  });

  it.each(THEMES)('%s: rail text on the translucent and the solid rail', (_n, t) => {
    for (const backdrop of BACKDROPS) {
      for (const fg of [t.rail.fg, t.rail.fgActive]) {
        expect(contrast(fg, t.rail.fill, backdrop), `${fg} over ${backdrop}`).toBeGreaterThanOrEqual(4.5);
      }
    }
    for (const fg of [t.rail.fg, t.rail.fgActive]) expect(contrast(fg, t.rail.solid)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(t.rail.focus, t.rail.solid)).toBeGreaterThanOrEqual(3);
  });

  it.each(THEMES)('%s: the solid fallback is surface1 for bars and cards, surface2 for raised', (_n, t) => {
    expect(glassColors(t, 'bar', 'surface', 'solid').backgroundColor).toBe(t.surface1);
    expect(glassColors(t, 'card', 'surface', 'solid').backgroundColor).toBe(t.surface1);
    expect(glassColors(t, 'raised', 'surface', 'solid').backgroundColor).toBe(t.surface2);
    expect(glassColors(t, 'bar', 'rail', 'solid').backgroundColor).toBe(t.rail.solid);
    expect(glassColors(t, 'raised', 'surface', 'blur').backgroundColor).toBe(t.glass.fillRaised);
    expect(glassColors(t, 'bar', 'rail', 'native').backgroundColor).toBe(t.rail.fill);
  });
});

describe('web stylesheets', () => {
  it('print makes glass solid and hides the chrome', () => {
    const css = printCss();
    expect(css).toContain('@media print');
    expect(css).toMatch(/\[data-chrome\]\s*\{\s*display:\s*none/);
    expect(css).toMatch(/\[data-glass\][^}]*backdrop-filter:\s*none/);
    expect(css).toContain(LightTheme.surface1);
  });

  it('print releases the page from the screen height so a long page prints in full', () => {
    const css = printCss();
    expect(css).toMatch(/html, body, #root \{[^}]*height:\s*auto/);
    expect(css).toMatch(/\[data-print-flow\] \{[^}]*overflow:\s*visible/);
  });

  it('beforeprint and afterprint switch the printing flag, and unsubscribing removes both', () => {
    const handlers = new Map<string, () => void>();
    const target = {
      addEventListener: (t: 'beforeprint' | 'afterprint', l: () => void) => void handlers.set(t, l),
      removeEventListener: (t: 'beforeprint' | 'afterprint') => void handlers.delete(t),
    };
    const seen: boolean[] = [];
    const off = subscribePrint(target, (on) => seen.push(on));
    handlers.get('beforeprint')?.();
    handlers.get('afterprint')?.();
    expect(seen).toEqual([true, false]);
    off();
    expect(handlers.size).toBe(0);
  });

  it('the focus ring is one rule with a separate colour on the rail', () => {
    const css = focusCss({ focus: '#112233', railFocus: '#ffffff' });
    expect(css).toContain(':focus-visible');
    expect(css).toContain('#112233');
    expect(css).toMatch(/\[data-rail\]/);
    expect(css).toContain('[data-field-input]:focus-visible { outline: none');
    expect(css).toMatch(/\[data-field\]:has\(\[data-field-input\]:focus-visible\)/);
  });
});

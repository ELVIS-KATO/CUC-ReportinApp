import { useTheme } from '../../lib/theme';

/**
 * Colours of the Reports inbox (mockup Reports.dc.html). Every value lives in the theme
 * (`theme.report`, tuned per theme for AA); this hook only flattens them for the screens.
 */
export function useReportsPalette() {
  const { theme, resolved } = useTheme();
  const r = theme.report;
  return {
    theme,
    dark: resolved === 'dark',
    submitted: r.submitted,
    late: r.late,
    missing: r.missing,
    bad: r.bad,
    noData: r.noData,
    lateSegment: r.lateSegment,
    /** Thin separators between tree rows. */
    line: r.line,
    /** Church-table outline and header rule. */
    tableBorder: r.tableBorder,
    tableRow: r.tableRow,
    /** Raised table header/footer fill. */
    raised: r.raised,
    track: r.track,
    chipBg: r.chipBg,
    chipBorder: r.chipBorder,
    pillGood: r.pillGood,
    pillWarn: r.pillWarn,
    pillBad: r.pillBad,
    pillDraft: r.pillDraft,
  };
}

export type ReportsPalette = ReturnType<typeof useReportsPalette>;

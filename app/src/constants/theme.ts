/**
 * Design tokens (spec section 7.1). Light theme default; dark derived.
 */
export const Colors = {
  navy: '#003365',
  white: '#ffffff',
  mist: '#c8cee9',
  teal: '#2c6e8a',
  ink: '#0b1f33',
  inkSoft: '#3d5166',
  neuBase: '#e8ebf7',
  success: '#1e7f5c',
  warning: '#b26a00',
  danger: '#b3261e',
  chartPalette: ['#003365', '#2c6e8a', '#7a86c9', '#e0a43a', '#c0504d', '#4aa37b', '#8d6bb0'],
};

/** Radii: Carbon-style, modest rounding. `card` frames content, `control` is inputs/buttons. */
export const Radius = { card: 14, control: 8, tile: 12, pill: 999 };

/** 4-pt spacing scale. Use these instead of raw numbers in new code. */
export const Space = { xxs: 2, xs: 4, sm: 8, md: 12, lg: 16, xl: 24, xxl: 32, xxxl: 48 } as const;

/** Layout breakpoints (px): phone < 768 <= tablet < 1200 <= desktop. */
export const Breakpoint = { tablet: 768, desktop: 1200 } as const;

/** Max content width on large screens so lines stay readable. */
export const MaxContentWidth = 1280;

export const FontSize = { xs: 12, sm: 14, base: 16, lg: 20, xl: 24, xxl: 32, hero: 44 };

/** Type scale roles — size, line height and family together. */
export const Type = {
  pageTitle: { fontSize: 32, lineHeight: 40 },
  pageTitleSmall: { fontSize: 26, lineHeight: 32 },
  cardTitle: { fontSize: 18, lineHeight: 24 },
  body: { fontSize: 16, lineHeight: 24 },
  helper: { fontSize: 12, lineHeight: 16 },
  label: { fontSize: 13, lineHeight: 18 },
  kpi: { fontSize: 40, lineHeight: 46 },
} as const;

/**
 * Bundled type families (spec 7.1): Plus Jakarta Sans for headings, Inter for
 * body text. Loaded locally via expo-font in src/app/_layout.tsx — the @expo-
 * google-fonts packages ship .ttf files in the bundle, so nothing is fetched
 * at runtime.
 */
export const Fonts = {
  heading: 'PlusJakartaSans_700Bold',
  headingSemi: 'PlusJakartaSans_600SemiBold',
  headingExtra: 'PlusJakartaSans_800ExtraBold',
  body: 'Inter_400Regular',
  bodyMedium: 'Inter_500Medium',
  bodySemi: 'Inter_600SemiBold',
  bodyBold: 'Inter_700Bold',
};

export const Spacing = (n: number) => n * 4;

/** Text and fills that sit on brand-coloured areas (navy hero, teal buttons); the same in both themes. */
export const OnBrand = {
  text: '#ffffff',
  textSoft: 'rgba(255,255,255,0.85)',
  tint: 'rgba(255,255,255,0.16)',
  tintStrong: 'rgba(255,255,255,0.22)',
  border: 'rgba(255,255,255,0.25)',
  ring: 'rgba(255,255,255,0.9)',
  /** Light navy hero gradient used behind the profile header swatches. */
  swatchFrom: '#ffffff',
  swatchTo: '#dfe4f5',
  swatchAlt: '#eef0fa',
  swatchBorder: 'rgba(0,0,0,0.12)',
};

/** The white sheet of paper in print previews (letterhead): paper stays white in both themes. */
export const Paper = {
  bg: '#ffffff',
  border: '#c9cfdd',
  ink: '#1b2433',
  muted: '#475066',
  rule: '#c9cfdd',
  /** The paper view (L110) draws what the PDF draws: the same greys and the letterhead rule. */
  cellHead: '#f0f0f0',
  cellHeading: '#f6f6f6',
  cellCalc: '#fafafa',
  grid: '#333333',
  dots: '#333333',
  letterRule: '#003365',
  shadow: 'rgba(0,0,0,0.25)',
};

type Tint = { bg: string; fg: string };

export type Theme = {
  background: string;
  gradientEnd: string;
  surface: string;
  /**
   * Surface layers (L29). Each is a visible step from the one before it:
   * surface0 page, surface1 card, surface2 raised (sheets, menus, popovers),
   * surface3 overlay (dialogs, tooltips). In the light theme the steps are carried by the
   * border and the elevation shadow because the card is already white.
   */
  surface0: string;
  surface1: string;
  surface2: string;
  surface3: string;
  /**
   * Glass (L26). `fill` and `fillRaised` are translucent; they are chosen so text passes
   * WCAG AA even when the blur is off and the backdrop is pure black or pure white.
   * The opaque fallback is surface1 / surface2.
   */
  glass: { fill: string; fillRaised: string; border: string };
  /** The sidebar rail: a navy tinted glass with light text. */
  rail: {
    fill: string;
    solid: string;
    border: string;
    fg: string;
    fgActive: string;
    hover: string;
    indicator: string;
    /** Focus ring colour on the rail (the page focus colour does not show on navy). */
    focus: string;
  };
  glassBorder: string;
  /** Modal / sheet backdrop. */
  scrim: string;
  /** Drag handle on a bottom sheet. */
  handle: string;
  /** Keyboard focus ring colour: at least 3:1 on every surface. */
  focus: string;
  /** Text on an `accent`-filled control (selected chip, primary action). */
  onAccent: string;
  /** Text on a `danger`-filled control. */
  onDanger: string;
  /** Unread-count badge. */
  badge: { bg: string; fg: string };
  /** "x of y filled" badge on a form section while it is still open. */
  sectionBadge: { bg: string; border: string; fg: string };
  /** Floating "continue" button. */
  fab: { bg: string; fg: string };
  /** Tinted banner backgrounds and borders for error / info / warning / success notices. */
  dangerBg: string;
  infoBg: string;
  warnBorder: string;
  dangerBorder: string;
  okBorder: string;
  text: string;
  textSoft: string;
  /** Emphasis text (active tabs, unread titles, section accents) — stays AA-legible on each background. */
  accent: string;
  inputBg: string;
  /** Fill of an underline input (L25): a step off the card so the field reads as a field; the bottom border carries the state. */
  field: string;
  /** Page background behind cards (alias of surface0). */
  page: string;
  /** Card / panel fill (alias of surface1). */
  card: string;
  /** 1px hairline around cards, tables and inputs. */
  border: string;
  /** Stronger border for inputs (Carbon bottom-contrast). */
  borderStrong: string;
  /** Hover / selected row tint. */
  hover: string;
  /** Links and focus ring — AA on both backgrounds. */
  link: string;
  /** Shadow colour for elevation. */
  shadow: string;
  /** Skeleton shimmer base. */
  skeleton: string;
  /** Error text/border — AA on the card and page backgrounds. */
  danger: string;
  /** Chart series colours, tuned for each background. */
  chart: string[];
  /** Semantic chart colours (good / watch / bad) legible on the card. */
  good: string;
  warn: string;
  /** Amber as TEXT (AA on every surface). `warn` stays the chart/fill amber; the light one is below 4.5:1 as text. */
  warnText: string;
  bad: string;
  /** Colours of the Reports inbox and zone cards. */
  report: {
    submitted: string;
    late: string;
    missing: string;
    bad: string;
    noData: string;
    lateSegment: string;
    line: string;
    tableBorder: string;
    tableRow: string;
    raised: string;
    track: string;
    chipBg: string;
    chipBorder: string;
    pillGood: Tint;
    pillWarn: Tint;
    pillBad: Tint;
    pillDraft: Tint;
  };
};

export const LightTheme: Theme = {
  background: '#ffffff',
  gradientEnd: Colors.mist,
  surface: '#ffffff',
  surface0: '#f3f5fb',
  surface1: '#ffffff',
  surface2: '#ffffff',
  surface3: '#ffffff',
  glass: { fill: 'rgba(255,255,255,0.9)', fillRaised: 'rgba(255,255,255,0.94)', border: '#d9deee' },
  rail: {
    fill: 'rgba(0,51,101,0.92)',
    solid: Colors.navy,
    border: 'rgba(255,255,255,0.12)',
    fg: '#d6dcf2',
    fgActive: '#ffffff',
    hover: 'rgba(255,255,255,0.14)',
    indicator: Colors.mist,
    focus: '#ffffff',
  },
  glassBorder: '#d9deee',
  scrim: 'rgba(11,31,51,0.4)',
  handle: 'rgba(0,51,101,0.25)',
  focus: '#00508f',
  onAccent: '#ffffff',
  onDanger: '#ffffff',
  badge: { bg: '#c8102e', fg: '#ffffff' },
  sectionBadge: { bg: 'rgba(44,110,138,0.14)', border: 'rgba(44,110,138,0.35)', fg: Colors.teal },
  fab: { bg: Colors.teal, fg: '#ffffff' },
  dangerBg: 'rgba(179,38,30,0.08)',
  infoBg: 'rgba(0,128,128,0.10)',
  warnBorder: 'rgba(178,106,0,0.5)',
  dangerBorder: 'rgba(178,59,59,0.5)',
  okBorder: 'rgba(0,140,90,0.4)',
  text: Colors.ink,
  textSoft: Colors.inkSoft,
  accent: Colors.navy,
  inputBg: '#ffffff',
  field: '#eef1fa',
  page: '#f3f5fb',
  card: '#ffffff',
  border: '#d9deee',
  borderStrong: '#7d8aa3',
  hover: '#eef1fa',
  link: '#00508f',
  shadow: Colors.navy,
  skeleton: '#e4e8f4',
  danger: '#b3261e',
  chart: ['#003365', '#2c6e8a', '#7a86c9', '#e0a43a', '#c0504d', '#4aa37b', '#8d6bb0'],
  good: '#1e7f5c',
  warn: '#b26a00',
  warnText: '#8a5200',
  bad: '#b3261e',
  report: {
    submitted: Colors.teal,
    late: '#9a5b00',
    missing: '#4b56a8',
    bad: '#c1333f',
    noData: '#c3ccd4',
    lateSegment: '#e0970e',
    line: 'rgba(0,51,101,0.10)',
    tableBorder: 'rgba(0,51,101,0.14)',
    tableRow: 'rgba(0,51,101,0.08)',
    raised: 'rgba(0,51,101,0.05)',
    track: 'rgba(0,51,101,0.10)',
    chipBg: 'rgba(255,255,255,0.65)',
    chipBorder: 'rgba(0,51,101,0.18)',
    pillGood: { bg: 'rgba(20,124,113,0.14)', fg: '#0e6f64' },
    pillWarn: { bg: 'rgba(224,151,14,0.16)', fg: '#9a5b00' },
    pillBad: { bg: 'rgba(193,51,63,0.12)', fg: '#c1333f' },
    pillDraft: { bg: 'rgba(75,86,168,0.12)', fg: '#4b56a8' },
  },
};

export const DarkTheme: Theme = {
  background: '#061528',
  gradientEnd: '#0a2340',
  surface: '#0e2a4a',
  surface0: '#061528',
  surface1: '#0e2a4a',
  surface2: '#163d68',
  surface3: '#1f4d82',
  glass: { fill: 'rgba(14,42,74,0.86)', fillRaised: 'rgba(22,61,104,0.95)', border: '#4672a8' },
  rail: {
    fill: 'rgba(3,16,31,0.92)',
    solid: '#03101f',
    border: 'rgba(200,214,236,0.14)',
    fg: '#d6dcf2',
    fgActive: '#ffffff',
    hover: 'rgba(255,255,255,0.12)',
    indicator: '#8ecbff',
    focus: '#ffffff',
  },
  glassBorder: '#4672a8',
  scrim: 'rgba(2,9,18,0.66)',
  handle: 'rgba(200,214,236,0.4)',
  focus: '#8ecbff',
  onAccent: '#061528',
  onDanger: '#4d1713',
  badge: { bg: '#ff8f8a', fg: '#3d0a07' },
  sectionBadge: { bg: 'rgba(108,195,230,0.16)', border: 'rgba(108,195,230,0.45)', fg: '#6cc3e6' },
  fab: { bg: '#2c6e8a', fg: '#ffffff' },
  dangerBg: 'rgba(255,168,160,0.12)',
  infoBg: 'rgba(79,195,201,0.14)',
  warnBorder: 'rgba(242,184,75,0.55)',
  dangerBorder: 'rgba(255,143,138,0.55)',
  okBorder: 'rgba(111,208,160,0.5)',
  text: '#f2f6ff',
  textSoft: '#b9c6dd',
  accent: '#8ecbff',
  inputBg: '#0a2038',
  field: '#0a2038',
  page: '#061528',
  card: '#0e2a4a',
  border: '#4672a8',
  borderStrong: '#7f9bc2',
  hover: '#1a4271',
  link: '#8ecbff',
  shadow: '#000000',
  skeleton: '#18395f',
  danger: '#ffa8a0',
  chart: ['#6cb4ff', '#4fc3c9', '#a9b4f2', '#f2b84b', '#ff8f8a', '#6fd0a0', '#c6a3ea'],
  good: '#5fd6aa',
  warn: '#f2b84b',
  warnText: '#f2b84b',
  bad: '#ffaaa5',
  report: {
    submitted: '#6cc3e6',
    late: '#e0a43a',
    missing: '#a9b4f0',
    bad: '#ff9d98',
    noData: '#5a7396',
    lateSegment: '#e0970e',
    line: 'rgba(200,206,233,0.15)',
    tableBorder: 'rgba(200,206,233,0.22)',
    tableRow: 'rgba(200,206,233,0.12)',
    raised: 'rgba(255,255,255,0.10)',
    track: 'rgba(255,255,255,0.14)',
    chipBg: 'rgba(255,255,255,0.08)',
    chipBorder: 'rgba(200,206,233,0.30)',
    pillGood: { bg: 'rgba(79,195,201,0.18)', fg: '#6fd9c8' },
    pillWarn: { bg: 'rgba(242,184,75,0.18)', fg: '#f2b84b' },
    pillBad: { bg: 'rgba(255,143,138,0.18)', fg: '#ff9d98' },
    pillDraft: { bg: 'rgba(169,180,242,0.18)', fg: '#b9c2f6' },
  },
};

/** Elevation levels: 1 resting card, 2 raised / popover, 3 modal. */
export function elevation(theme: Theme, level: 1 | 2 | 3) {
  const dark = theme === DarkTheme;
  const o = dark ? [0.35, 0.45, 0.55] : [0.06, 0.12, 0.2];
  const r = [8, 18, 32];
  const y = [2, 6, 12];
  return {
    shadowColor: theme.shadow,
    shadowOpacity: o[level - 1],
    shadowRadius: r[level - 1],
    shadowOffset: { width: 0, height: y[level - 1] },
    elevation: level * 2,
  };
}

export type StatusKey =
  | 'submitted'
  | 'on_time'
  | 'late'
  | 'returned'
  | 'received'
  | 'not_submitted'
  | 'edited'
  | 'draft'
  | 'due_soon'
  | 'overdue'
  | 'not_started';

export type Tone = { fg: string; bg: string; border: string };

/**
 * Status pill colours. Every fg/bg pair is >= 4.5:1 (WCAG AA) in its theme.
 * Colour never carries meaning alone — pills always include the label text.
 */
const STATUS_LIGHT: Record<StatusKey, Tone> = {
  submitted: { fg: '#0e5a40', bg: '#def5ea', border: '#9fd9bd' },
  on_time: { fg: '#0e5a40', bg: '#def5ea', border: '#9fd9bd' },
  late: { fg: '#7a4800', bg: '#fdebc8', border: '#efc77a' },
  returned: { fg: '#8c1c15', bg: '#fde1df', border: '#f0a9a4' },
  received: { fg: '#00508f', bg: '#dcebfb', border: '#9ec6ee' },
  not_submitted: { fg: '#3d5166', bg: '#e8ebf3', border: '#c5ccdc' },
  edited: { fg: '#5b3a8c', bg: '#ece3f8', border: '#cbb6ea' },
  draft: { fg: '#3d5166', bg: '#e8ebf3', border: '#c5ccdc' },
  due_soon: { fg: '#7a4800', bg: '#fdebc8', border: '#efc77a' },
  overdue: { fg: '#8c1c15', bg: '#fde1df', border: '#f0a9a4' },
  not_started: { fg: '#3d5166', bg: '#e8ebf3', border: '#c5ccdc' },
};

const STATUS_DARK: Record<StatusKey, Tone> = {
  submitted: { fg: '#8fe3bd', bg: '#0f3a2c', border: '#1d6a50' },
  on_time: { fg: '#8fe3bd', bg: '#0f3a2c', border: '#1d6a50' },
  late: { fg: '#ffd27a', bg: '#4a3205', border: '#7f5a12' },
  returned: { fg: '#ffb4ae', bg: '#4d1713', border: '#8a3029' },
  received: { fg: '#a9d4ff', bg: '#10335c', border: '#2a5c96' },
  not_submitted: { fg: '#c4d0e4', bg: '#1d3a5e', border: '#37587f' },
  edited: { fg: '#d9c3f5', bg: '#33214f', border: '#5d4390' },
  draft: { fg: '#c4d0e4', bg: '#1d3a5e', border: '#37587f' },
  due_soon: { fg: '#ffd27a', bg: '#4a3205', border: '#7f5a12' },
  overdue: { fg: '#ffb4ae', bg: '#4d1713', border: '#8a3029' },
  not_started: { fg: '#c4d0e4', bg: '#1d3a5e', border: '#37587f' },
};

export function statusTone(key: StatusKey, theme: Theme): Tone {
  return (theme === DarkTheme ? STATUS_DARK : STATUS_LIGHT)[key] ?? STATUS_LIGHT.not_started;
}

export type KpiTone = 'blue' | 'green' | 'amber' | 'red' | 'violet' | 'neutral';

/** Tinted KPI card surfaces (home-dashboard-insights.png): blue = neutral metric, red = needs attention. */
const KPI_LIGHT: Record<KpiTone, { bg: string; border: string; fg: string }> = {
  blue: { bg: '#eef4ff', border: '#b9d0f5', fg: '#0b4a9e' },
  green: { bg: '#eaf8f1', border: '#a8dcc2', fg: '#0e5a40' },
  amber: { bg: '#fff5e0', border: '#f0d28f', fg: '#7a4800' },
  red: { bg: '#fff0f3', border: '#f2b4c0', fg: '#a4122f' },
  violet: { bg: '#f3edfc', border: '#d3c2f0', fg: '#5b3a8c' },
  neutral: { bg: '#f3f5fb', border: '#d9deee', fg: '#0b1f33' },
};
const KPI_DARK: Record<KpiTone, { bg: string; border: string; fg: string }> = {
  blue: { bg: '#0f2f58', border: '#2a5c96', fg: '#a9d4ff' },
  green: { bg: '#0f3a2c', border: '#1d6a50', fg: '#8fe3bd' },
  amber: { bg: '#40300a', border: '#7f5a12', fg: '#ffd27a' },
  red: { bg: '#4a1522', border: '#8a2c42', fg: '#ffb3c2' },
  violet: { bg: '#2c1f48', border: '#5d4390', fg: '#d9c3f5' },
  neutral: { bg: '#0e2a4a', border: '#24436a', fg: '#f2f6ff' },
};
export function kpiTone(tone: KpiTone, theme: Theme) {
  return (theme === DarkTheme ? KPI_DARK : KPI_LIGHT)[tone];
}
